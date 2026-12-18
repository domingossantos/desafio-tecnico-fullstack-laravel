<?php

namespace App\Http\Controllers;

use App\Actions\SaveDraft;
use App\Actions\SubmitRequest;
use App\Enums\ExpenseCategory;
use App\Enums\RequestStatus;
use App\Http\Requests\Reimbursements\SaveExpensesRequest;
use App\Http\Requests\Reimbursements\SaveRequesterRequest;
use App\Models\Expense;
use App\Models\ReimbursementRequest;
use App\Rules\Cpf;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class ReimbursementRequestController extends Controller
{
    public const PER_PAGE = 10;

    /**
     * Lista as solicitações do usuário logado, 10 por página. Os filtros ficam na
     * query string (?status=pending&de=2026-01-01&ate=2026-01-31&page=2), então
     * dá para recarregar ou compartilhar o endereço sem perder a busca.
     * O período considera a data de criação; valores inválidos são ignorados.
     */
    public function index(Request $request): Response
    {
        $status = RequestStatus::tryFrom($this->queryString($request, 'status'));
        $from = $this->date($this->queryString($request, 'de'));
        $to = $this->date($this->queryString($request, 'ate'));

        $page = $request->user()->reimbursementRequests()
            ->when($status, fn ($query, RequestStatus $status) => $query->where('status', $status))
            ->when($from, fn ($query, CarbonImmutable $from) => $query->where('created_at', '>=', $from->startOfDay()))
            ->when($to, fn ($query, CarbonImmutable $to) => $query->where('created_at', '<=', $to->endOfDay()))
            ->latest()
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // A tela se atualiza sozinha só enquanto alguma solicitação da página está na fila.
        $shouldPoll = $page->getCollection()->contains(
            fn (ReimbursementRequest $item) => in_array($item->status, [RequestStatus::Pending, RequestStatus::Processing], true),
        );

        return Inertia::render('reimbursements/index', [
            'requests' => $page->through(fn (ReimbursementRequest $item) => [
                'id' => $item->id,
                'protocol' => $item->protocol,
                'createdAt' => $item->created_at->format('d/m/Y'),
                'department' => $item->department,
                'status' => $item->status->value,
                'statusLabel' => $item->status->label(),
                'processedAt' => $item->processed_at?->format('d/m/Y H:i'),
                'totalRequested' => $item->total_requested,
                'totalApproved' => $item->status === RequestStatus::Processed ? $item->total_approved : null,
                'showUrl' => route('reimbursements.show', $item),
            ]),
            'filters' => [
                'status' => $status?->value ?? '',
                'de' => $from?->format('Y-m-d') ?? '',
                'ate' => $to?->format('Y-m-d') ?? '',
            ],
            'statuses' => array_map(
                fn (RequestStatus $case) => ['value' => $case->value, 'label' => $case->label()],
                RequestStatus::cases(),
            ),
            'shouldPoll' => $shouldPoll,
        ]);
    }

    /**
     * Formulário em 3 etapas (1. solicitante, 2. despesas, 3. revisão) para uma
     * solicitação nova. O rascunho só passa a existir no primeiro "Avançar".
     */
    public function create(Request $request): Response
    {
        return $this->form(null, 1, [
            'requester_name' => $request->user()->name,
            'cpf' => '',
            'email' => $request->user()->email,
            'department' => '',
            'justification' => '',
        ]);
    }

    /**
     * Retoma um rascunho na etapa da URL (?etapa=2). Sem despesas salvas não dá
     * para abrir a revisão: volta para a etapa 2.
     */
    public function edit(Request $request, ReimbursementRequest $reimbursementRequest): Response
    {
        Gate::authorize('update', $reimbursementRequest);

        $step = min(max((int) $this->queryString($request, 'etapa'), 1), 3);

        if ($step === 3 && ! $reimbursementRequest->expenses()->exists()) {
            $step = 2;
        }

        return $this->form($reimbursementRequest, $step, [
            'requester_name' => $reimbursementRequest->requester_name,
            'cpf' => Cpf::format($reimbursementRequest->cpf),
            'email' => $reimbursementRequest->email,
            'department' => $reimbursementRequest->department,
            'justification' => $reimbursementRequest->justification,
        ]);
    }

    /**
     * Etapa 1 de uma solicitação nova: cria o rascunho, que ganha endereço próprio.
     */
    public function store(SaveRequesterRequest $request, SaveDraft $saveDraft): RedirectResponse
    {
        $draft = $saveDraft->handle($request->user(), null, $request->validated());

        return to_route('reimbursements.edit', ['reimbursementRequest' => $draft, 'etapa' => 2]);
    }

    /**
     * Etapa 1 de um rascunho existente.
     */
    public function update(SaveRequesterRequest $request, ReimbursementRequest $reimbursementRequest, SaveDraft $saveDraft): RedirectResponse
    {
        $saveDraft->handle($request->user(), $reimbursementRequest, $request->validated());

        return to_route('reimbursements.edit', ['reimbursementRequest' => $reimbursementRequest, 'etapa' => 2]);
    }

    /**
     * Etapa 2: grava a lista completa de despesas (cria, altera e remove).
     */
    public function updateExpenses(SaveExpensesRequest $request, ReimbursementRequest $reimbursementRequest, SaveDraft $saveDraft): RedirectResponse
    {
        $saveDraft->handle($request->user(), $reimbursementRequest, expenses: $request->validated('expenses'));

        return to_route('reimbursements.edit', ['reimbursementRequest' => $reimbursementRequest, 'etapa' => 3]);
    }

    /**
     * Etapa 3: envia para a fila. Se já foi enviada (outra aba, duplo clique),
     * a Policy barra; se o envio não acontecer por outro motivo, volta com o erro.
     */
    public function submit(ReimbursementRequest $reimbursementRequest, SubmitRequest $submitRequest): HttpResponse
    {
        Gate::authorize('submit', $reimbursementRequest);

        if (! $submitRequest->handle($reimbursementRequest)) {
            return back()->withErrors(['submit' => 'Não foi possível enviar: a solicitação já foi enviada ou não tem despesas.']);
        }

        session()->flash('status', "Solicitação enviada. Protocolo {$reimbursementRequest->protocol}.");

        // A tela de detalhes ainda é Livewire: Inertia::location faz uma navegação completa.
        return Inertia::location(route('reimbursements.show', $reimbursementRequest));
    }

    /**
     * @param  array{requester_name: string, cpf: string, email: string, department: string, justification: string}  $requester
     */
    private function form(?ReimbursementRequest $draft, int $step, array $requester): Response
    {
        $expenses = $draft?->expenses()->orderBy('id')->get() ?? collect();

        return Inertia::render('reimbursements/form', [
            'draft' => $draft ? [
                'id' => $draft->id,
                'updatedAt' => $draft->updated_at->format('d/m/Y H:i'),
                'totalRequested' => $draft->total_requested,
            ] : null,
            'step' => $step,
            'requester' => $requester,
            'expenses' => $expenses->map(fn (Expense $expense) => [
                'id' => $expense->id,
                'category' => $expense->category->value,
                'description' => $expense->description,
                'spent_on' => $expense->spent_on->format('Y-m-d'),
                'amount' => $expense->amount,
                'receipt_number' => $expense->receipt_number,
                'notes' => $expense->notes ?? '',
            ])->all(),
            'categories' => array_map(
                fn (ExpenseCategory $case) => ['value' => $case->value, 'label' => $case->label()],
                ExpenseCategory::cases(),
            ),
        ]);
    }

    private function queryString(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_string($value) ? $value : '';
    }

    /**
     * Datas inválidas na URL (ex.: 2026-02-31) são ignoradas.
     */
    private function date(string $value): ?CarbonImmutable
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }
}
