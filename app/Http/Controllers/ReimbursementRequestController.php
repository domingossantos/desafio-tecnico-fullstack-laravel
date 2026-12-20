<?php

namespace App\Http\Controllers;

use App\Actions\ReimbursementRequests\RetryRequest;
use App\Actions\ReimbursementRequests\SaveDraft;
use App\Actions\ReimbursementRequests\SubmitRequest;
use App\Casts\MoneyCast;
use App\Domain\ExpenseAnalyzer;
use App\Enums\ExpenseCategory;
use App\Enums\RequestStatus;
use App\Http\Requests\ReimbursementRequests\SaveDraftRequest;
use App\Http\Requests\ReimbursementRequests\SubmitRequestRequest;
use App\Models\Expense;
use App\Models\ProcessingAttempt;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Fluxo HTTP/Inertia das solicitações e wizard em três etapas.
 *
 * O wizard aceita `?step=1|2|3` em `create`/`edit` e recebe a prop Inertia
 * `step`; `store`/`update` validam `step` opcional (1..3) e redirecionam de
 * volta para `edit` com o mesmo `?step=`, permitindo retomar a etapa atual.
 */
class ReimbursementRequestController extends Controller
{
    private const PER_PAGE = 10;

    private const PROCESSING_ERROR_MESSAGE = 'Falha técnica durante o processamento. Os detalhes foram registrados nos logs.';

    public function index(Request $request): Response
    {
        $user = $request->user();

        $validated = $request->validate([
            'status' => ['nullable', Rule::enum(RequestStatus::class)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $filters = [
            'status' => $validated['status'] ?? null,
            'from' => $validated['from'] ?? null,
            'to' => $validated['to'] ?? null,
        ];

        $requests = $user->reimbursementRequests()
            ->select([
                'uuid',
                'protocol',
                'status',
                'total_requested_cents',
                'created_at',
                'processed_at',
            ])
            ->withCount('expenses')
            ->when($filters['status'] !== null, fn ($query) => $query->where('status', $filters['status']))
            ->when($filters['from'] !== null, fn ($query) => $query->whereDate('created_at', '>=', $filters['from']))
            ->when($filters['to'] !== null, fn ($query) => $query->whereDate('created_at', '<=', $filters['to']))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (ReimbursementRequest $reimbursementRequest): array => $this->serializeSummary($reimbursementRequest));

        return Inertia::render('reimbursement-requests/index', [
            'requests' => $requests->toArray(),
            'filters' => $filters,
            'statusOptions' => $this->statusOptions(),
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('reimbursement-requests/form', [
            'mode' => 'create',
            'request' => null,
            'defaults' => [
                'requester_name' => $user->name,
                'email' => $user->email,
            ],
            ...$this->formOptions(),
            'step' => $this->resolveWizardStep($request),
        ]);
    }

    public function store(SaveDraftRequest $request, SaveDraft $saveDraft): RedirectResponse
    {
        $data = $request->validated();
        $step = $data['step'] ?? null;
        unset($data['step']);

        $draft = $saveDraft->handle($request->user(), null, $data);

        return $this->redirectToDraft($draft, $step)
            ->with('status', 'Rascunho salvo com sucesso.');
    }

    public function edit(Request $request, ReimbursementRequest $reimbursementRequest): Response
    {
        Gate::forUser($request->user())->authorize('update', $reimbursementRequest);

        $reimbursementRequest->load(['expenses' => fn ($query) => $query->orderBy('created_at')->orderBy('uuid')]);

        return Inertia::render('reimbursement-requests/form', [
            'mode' => 'edit',
            'request' => $this->serializeDraft($reimbursementRequest),
            'defaults' => [
                'requester_name' => $request->user()->name,
                'email' => $request->user()->email,
            ],
            ...$this->formOptions(),
            'step' => $this->resolveWizardStep($request),
        ]);
    }

    public function update(
        SaveDraftRequest $request,
        ReimbursementRequest $reimbursementRequest,
        SaveDraft $saveDraft,
    ): RedirectResponse {
        Gate::forUser($request->user())->authorize('update', $reimbursementRequest);

        $data = $request->validated();
        $step = $data['step'] ?? null;
        unset($data['step']);

        $draft = $saveDraft->handle($request->user(), $reimbursementRequest, $data);

        return $this->redirectToDraft($draft, $step)
            ->with('status', 'Rascunho atualizado com sucesso.');
    }

    public function submit(
        SubmitRequestRequest $request,
        ReimbursementRequest $reimbursementRequest,
        SubmitRequest $submitRequest,
    ): RedirectResponse {
        Gate::forUser($request->user())->authorize('submit', $reimbursementRequest);

        $submitted = $submitRequest->handle($request->user(), $reimbursementRequest, $request->validated());

        return to_route('reimbursement-requests.show', $submitted->getKey())
            ->with('status', 'Solicitação enviada para processamento.');
    }

    public function show(Request $request, ReimbursementRequest $reimbursementRequest): Response
    {
        $user = $request->user();

        Gate::forUser($user)->authorize('view', $reimbursementRequest);

        $reimbursementRequest->load([
            'expenses' => fn ($query) => $query->orderBy('created_at')->orderBy('uuid'),
            'processingAttempts' => fn ($query) => $query->orderBy('attempt'),
        ]);

        return Inertia::render('reimbursement-requests/show', [
            'request' => $this->serializeDetail($reimbursementRequest, $user),
        ]);
    }

    public function retry(
        Request $request,
        ReimbursementRequest $reimbursementRequest,
        RetryRequest $retryRequest,
    ): RedirectResponse {
        Gate::forUser($request->user())->authorize('retry', $reimbursementRequest);

        $retried = $retryRequest->handle($request->user(), $reimbursementRequest);

        return to_route('reimbursement-requests.show', $retried->getKey())
            ->with('status', 'Solicitação reenviada para processamento.');
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeSummary(ReimbursementRequest $request): array
    {
        return [
            'uuid' => $request->getKey(),
            'protocol' => $request->protocol,
            'status' => $request->status->value,
            'status_label' => $request->status->label(),
            'total_requested_cents' => (int) $request->total_requested_cents,
            'created_at' => $request->created_at?->toIso8601String(),
            'processed_at' => $request->processed_at?->toIso8601String(),
            'expenses_count' => (int) ($request->expenses_count ?? 0),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeDraft(ReimbursementRequest $request): array
    {
        return [
            ...$this->serializeIdentification($request),
            'expenses' => $request->expenses
                ->map(fn (Expense $expense): array => $this->serializeDraftExpense($expense))
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeIdentification(ReimbursementRequest $request): array
    {
        return [
            'uuid' => $request->getKey(),
            'protocol' => $request->protocol,
            'status' => $request->status->value,
            'status_label' => $request->status->label(),
            'requester_name' => $request->requester_name,
            'cpf' => $request->cpf,
            'email' => $request->email,
            'department' => $request->department,
            'justification' => $request->justification,
            'total_requested_cents' => (int) $request->total_requested_cents,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeDraftExpense(Expense $expense): array
    {
        return [
            'uuid' => $expense->getKey(),
            'category' => $expense->category->value,
            'category_label' => $expense->category->label(),
            'description' => $expense->description,
            'spent_on' => $expense->spent_on?->format('Y-m-d'),
            'amount' => MoneyCast::format((int) $expense->amount_cents),
            'amount_cents' => (int) $expense->amount_cents,
            'receipt_number' => $expense->receipt_number,
            'notes' => $expense->notes,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeDetail(ReimbursementRequest $request, User $user): array
    {
        return [
            ...$this->serializeIdentification($request),
            'total_approved_cents' => (int) $request->total_approved_cents,
            'total_rejected_cents' => (int) $request->total_rejected_cents,
            'approved_count' => (int) $request->approved_count,
            'rejected_count' => (int) $request->rejected_count,
            'submitted_at' => $request->submitted_at?->toIso8601String(),
            'processed_at' => $request->processed_at?->toIso8601String(),
            'created_at' => $request->created_at?->toIso8601String(),
            'updated_at' => $request->updated_at?->toIso8601String(),
            'can' => [
                'update' => Gate::forUser($user)->allows('update', $request),
                'submit' => Gate::forUser($user)->allows('submit', $request),
                'retry' => Gate::forUser($user)->allows('retry', $request),
            ],
            'expenses' => $request->expenses
                ->map(fn (Expense $expense): array => [
                    ...$this->serializeDraftExpense($expense),
                    'result' => $expense->result?->value,
                    'result_label' => $expense->result?->label(),
                    'rejection_reasons' => collect($expense->rejection_reasons ?? [])
                        ->map(fn ($reason): array => [
                            'value' => $reason->value,
                            'label' => $reason->label(),
                        ])
                        ->values()
                        ->all(),
                ])
                ->values()
                ->all(),
            'processingAttempts' => $request->processingAttempts
                ->map(fn (ProcessingAttempt $attempt): array => [
                    'uuid' => $attempt->getKey(),
                    'attempt' => (int) $attempt->attempt,
                    'status' => $attempt->status->value,
                    'status_label' => $attempt->status->label(),
                    'started_at' => $attempt->started_at?->toIso8601String(),
                    'finished_at' => $attempt->finished_at?->toIso8601String(),
                    'error' => $attempt->error !== null ? self::PROCESSING_ERROR_MESSAGE : null,
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'categoryOptions' => array_map(
                fn (ExpenseCategory $category): array => [
                    'value' => $category->value,
                    'label' => $category->label(),
                ],
                ExpenseCategory::cases(),
            ),
            'amountLimitLabel' => 'R$ '.MoneyCast::format(ExpenseAnalyzer::AMOUNT_LIMIT_CENTS),
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function statusOptions(): array
    {
        return array_map(
            fn (RequestStatus $status): array => [
                'value' => $status->value,
                'label' => $status->label(),
            ],
            RequestStatus::cases(),
        );
    }

    /**
     * Resolve a etapa atual do wizard (1 a 3) a partir de `?step=`.
     * Valores ausentes ou fora do intervalo caem na primeira etapa.
     */
    private function resolveWizardStep(Request $request): int
    {
        return $this->normalizeWizardStep($request->query('step')) ?? 1;
    }

    private function normalizeWizardStep(mixed $step): ?int
    {
        if (in_array($step, [1, 2, 3], true) || in_array($step, ['1', '2', '3'], true)) {
            return (int) $step;
        }

        return null;
    }

    private function redirectToDraft(ReimbursementRequest $draft, mixed $step): RedirectResponse
    {
        $parameters = ['reimbursementRequest' => $draft->getKey()];
        $normalizedStep = $this->normalizeWizardStep($step);

        if ($normalizedStep !== null) {
            $parameters['step'] = $normalizedStep;
        }

        return to_route('reimbursement-requests.edit', $parameters);
    }
}
