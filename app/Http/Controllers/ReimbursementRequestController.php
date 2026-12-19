<?php

namespace App\Http\Controllers;

use App\Actions\RetryRequest;
use App\Actions\SaveDraft;
use App\Actions\SubmitRequest;
use App\Enums\ExpenseCategory;
use App\Enums\RejectionReason;
use App\Enums\RequestStatus;
use App\Http\Requests\Reimbursements\SaveExpensesRequest;
use App\Http\Requests\Reimbursements\SaveRequesterRequest;
use App\Models\Expense;
use App\Models\ProcessingAttempt;
use App\Models\ReimbursementRequest;
use App\Rules\Cpf;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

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
     * Detalhes de uma solicitação: totais, resultado de cada despesa e o histórico
     * de tentativas. Os totais aprovado/reprovado só existem depois do processamento.
     */
    public function show(Request $request, ReimbursementRequest $reimbursementRequest): Response
    {
        Gate::authorize('view', $reimbursementRequest);

        $item = $reimbursementRequest->load([
            'expenses' => fn ($query) => $query->orderBy('id'),
            'processingAttempts' => fn ($query) => $query->orderBy('attempt'),
        ]);
        $isProcessed = $item->status === RequestStatus::Processed;

        return Inertia::render('reimbursements/show', [
            'request' => [
                'id' => $item->id,
                'protocol' => $item->protocol,
                'status' => $item->status->value,
                'statusLabel' => $item->status->label(),
                'createdAt' => $item->created_at->format('d/m/Y H:i'),
                'submittedAt' => $item->submitted_at?->format('d/m/Y H:i'),
                'processedAt' => $item->processed_at?->format('d/m/Y H:i'),
                'requesterName' => $item->requester_name,
                'cpf' => Cpf::format($item->cpf),
                'email' => $item->email,
                'department' => $item->department,
                'justification' => $item->justification,
                'expensesCount' => $item->expenses->count(),
                'totalRequested' => $item->total_requested,
                'totalApproved' => $isProcessed ? $item->total_approved : null,
                'totalRejected' => $isProcessed ? $item->total_rejected : null,
                'approvedCount' => $item->approved_count,
                'rejectedCount' => $item->rejected_count,
            ],
            'expenses' => $item->expenses->map(fn (Expense $expense) => [
                'id' => $expense->id,
                'category' => $expense->category->label(),
                'description' => $expense->description,
                'notes' => $expense->notes,
                'spentOn' => $expense->spent_on->format('d/m/Y'),
                'receiptNumber' => $expense->receipt_number,
                'amount' => $expense->amount,
                'result' => $expense->result?->value,
                'resultLabel' => $expense->result?->label(),
                'rejectionReasons' => $expense->rejection_reasons?->map(fn (RejectionReason $reason) => $reason->label())->values()->all() ?? [],
            ])->all(),
            'attempts' => $item->processingAttempts->map(fn (ProcessingAttempt $attempt) => [
                'id' => $attempt->id,
                'attempt' => $attempt->attempt,
                'status' => $attempt->status->value,
                'statusLabel' => $attempt->status->label(),
                'startedAt' => $attempt->started_at->format('d/m/Y H:i:s'),
                'finishedAt' => $attempt->finished_at?->format('d/m/Y H:i:s'),
                'error' => $attempt->error,
            ])->all(),
            'can' => [
                'update' => $request->user()->can('update', $item),
                'retry' => $request->user()->can('retry', $item),
            ],
            // A tela se atualiza sozinha só enquanto a solicitação está na fila.
            'shouldPoll' => in_array($item->status, [RequestStatus::Pending, RequestStatus::Processing], true),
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
    public function submit(ReimbursementRequest $reimbursementRequest, SubmitRequest $submitRequest): RedirectResponse
    {
        Gate::authorize('submit', $reimbursementRequest);

        if (! $submitRequest->handle($reimbursementRequest)) {
            return back()->withErrors(['submit' => 'Não foi possível enviar: a solicitação já foi enviada ou não tem despesas.']);
        }

        session()->flash('status', "Solicitação enviada. Protocolo {$reimbursementRequest->protocol}.");

        return to_route('reimbursements.show', $reimbursementRequest);
    }

    /**
     * Devolve para a fila uma solicitação que falhou por erro técnico. Se outra aba
     * já reprocessou, a Policy barra (o status deixou de ser "falha").
     */
    public function retry(ReimbursementRequest $reimbursementRequest, RetryRequest $retryRequest): RedirectResponse
    {
        Gate::authorize('retry', $reimbursementRequest);

        if (! $retryRequest->handle($reimbursementRequest)) {
            return back()->withErrors(['retry' => 'Esta solicitação já voltou para a fila.']);
        }

        return to_route('reimbursements.show', $reimbursementRequest)
            ->with('status', 'Solicitação enviada para reprocessamento.');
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
