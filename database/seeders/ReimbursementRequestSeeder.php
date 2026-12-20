<?php

namespace Database\Seeders;

use App\Enums\AttemptStatus;
use App\Enums\ExpenseCategory;
use App\Enums\ExpenseResult;
use App\Enums\RejectionReason;
use App\Enums\RequestStatus;
use App\Models\Expense;
use App\Models\ProcessingAttempt;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

class ReimbursementRequestSeeder extends Seeder
{
    /**
     * Seed the fictitious reimbursement scenarios (idempotent).
     */
    public function run(): void
    {
        $this->call(DemoUserSeeder::class);

        $demo = User::query()->where('email', DemoUserSeeder::DEMO_EMAIL)->firstOrFail();
        $other = User::query()->where('email', DemoUserSeeder::OTHER_EMAIL)->firstOrFail();

        $this->seedIncompleteDraft($demo);
        $this->seedCompleteDraft($demo);
        $this->seedProcessedReadmeExample($demo);
        $this->seedProcessedAllRejectionReasons($demo);
        $this->seedFailedWithAttempts($demo);
        $this->seedOtherUserData($other);
    }

    private function seedIncompleteDraft(User $user): void
    {
        $this->upsertRequest($user, [
            'requester_name' => $user->name,
            'justification' => 'Solicitação iniciada; despesas ainda não cadastradas.',
        ], [
            'cpf' => '52998224725',
            'email' => $user->email,
            'department' => 'Financeiro',
            'protocol' => null,
            'status' => RequestStatus::Draft,
            'total_requested_cents' => 0,
            'total_approved_cents' => 0,
            'total_rejected_cents' => 0,
            'approved_count' => 0,
            'rejected_count' => 0,
            'submitted_at' => null,
            'processed_at' => null,
        ]);
    }

    private function seedCompleteDraft(User $user): void
    {
        $request = $this->upsertRequest($user, [
            'requester_name' => $user->name,
            'justification' => 'Viagem comercial para visita a cliente em Campinas.',
        ], [
            'cpf' => '52998224725',
            'email' => $user->email,
            'department' => 'Comercial',
            'protocol' => null,
            'status' => RequestStatus::Draft,
            'total_requested_cents' => 40000,
            'total_approved_cents' => 0,
            'total_rejected_cents' => 0,
            'approved_count' => 0,
            'rejected_count' => 0,
            'submitted_at' => null,
            'processed_at' => null,
        ]);

        $this->upsertExpense($request, [
            'category' => ExpenseCategory::Food,
            'description' => 'Almoço durante viagem comercial',
            'spent_on' => '2026-12-05',
            'amount_cents' => 15000,
            'receipt_number' => 'REC-DRAFT-001',
            'notes' => 'Almoço de negócios',
            'result' => null,
            'rejection_reasons' => null,
        ]);

        $this->upsertExpense($request, [
            'category' => ExpenseCategory::Transport,
            'description' => 'Transporte até o cliente',
            'spent_on' => '2026-12-05',
            'amount_cents' => 25000,
            'receipt_number' => 'REC-DRAFT-002',
            'notes' => null,
            'result' => null,
            'rejection_reasons' => null,
        ]);
    }

    private function seedProcessedReadmeExample(User $user): void
    {
        $request = $this->upsertRequest($user, [
            'protocol' => 'REQ-2026-0001',
        ], [
            'requester_name' => $user->name,
            'cpf' => '52998224725',
            'email' => $user->email,
            'department' => 'Comercial',
            'justification' => 'Despesas da viagem a São Paulo para reunião comercial.',
            'status' => RequestStatus::Processed,
            'total_requested_cents' => 135000,
            'total_approved_cents' => 65000,
            'total_rejected_cents' => 70000,
            'approved_count' => 3,
            'rejected_count' => 1,
            'submitted_at' => CarbonImmutable::parse('2026-12-01 09:00:00'),
            'processed_at' => CarbonImmutable::parse('2026-12-01 09:05:00'),
        ]);

        $this->upsertExpense($request, [
            'category' => ExpenseCategory::Food,
            'description' => 'Alimentação em viagem',
            'spent_on' => '2026-11-29',
            'amount_cents' => 15000,
            'receipt_number' => 'REC-0001-01',
            'notes' => null,
            'result' => ExpenseResult::Approved,
            'rejection_reasons' => null,
        ]);

        $this->upsertExpense($request, [
            'category' => ExpenseCategory::Transport,
            'description' => 'Transporte urbano',
            'spent_on' => '2026-11-29',
            'amount_cents' => 25000,
            'receipt_number' => 'REC-0001-02',
            'notes' => null,
            'result' => ExpenseResult::Approved,
            'rejection_reasons' => null,
        ]);

        $this->upsertExpense($request, [
            'category' => ExpenseCategory::Lodging,
            'description' => 'Hospedagem em São Paulo',
            'spent_on' => '2026-11-30',
            'amount_cents' => 70000,
            'receipt_number' => 'REC-0001-03',
            'notes' => 'Diária única',
            'result' => ExpenseResult::Rejected,
            'rejection_reasons' => [RejectionReason::AmountAboveLimit],
        ]);

        $this->upsertExpense($request, [
            'category' => ExpenseCategory::OfficeSupplies,
            'description' => 'Material de escritório',
            'spent_on' => '2026-11-30',
            'amount_cents' => 25000,
            'receipt_number' => 'REC-0001-04',
            'notes' => null,
            'result' => ExpenseResult::Approved,
            'rejection_reasons' => null,
        ]);

        $this->upsertAttempt($request, 1, [
            'status' => AttemptStatus::Succeeded,
            'started_at' => CarbonImmutable::parse('2026-12-01 09:01:00'),
            'finished_at' => CarbonImmutable::parse('2026-12-01 09:05:00'),
            'error' => null,
        ]);
    }

    private function seedProcessedAllRejectionReasons(User $user): void
    {
        $request = $this->upsertRequest($user, [
            'protocol' => 'REQ-2026-0002',
        ], [
            'requester_name' => $user->name,
            'cpf' => '52998224725',
            'email' => $user->email,
            'department' => 'Operações',
            'justification' => 'Despesas diversas com pendências para análise.',
            'status' => RequestStatus::Processed,
            'total_requested_cents' => 80000,
            'total_approved_cents' => 0,
            'total_rejected_cents' => 80000,
            'approved_count' => 0,
            'rejected_count' => 4,
            'submitted_at' => CarbonImmutable::parse('2026-12-02 10:00:00'),
            'processed_at' => CarbonImmutable::parse('2026-12-02 10:03:00'),
        ]);

        $this->upsertExpense($request, [
            'category' => ExpenseCategory::Food,
            'description' => 'Jantar de equipe',
            'spent_on' => '2026-12-01',
            'amount_cents' => 60000,
            'receipt_number' => 'REC-0002-01',
            'notes' => null,
            'result' => ExpenseResult::Rejected,
            'rejection_reasons' => [RejectionReason::AmountAboveLimit],
        ]);

        $this->upsertExpense($request, [
            'category' => ExpenseCategory::Transport,
            'description' => 'Passagem com data futura',
            'spent_on' => '2026-12-03',
            'amount_cents' => 10000,
            'receipt_number' => 'REC-0002-02',
            'notes' => 'Data posterior ao processamento',
            'result' => ExpenseResult::Rejected,
            'rejection_reasons' => [RejectionReason::DateAfterProcessing],
        ]);

        $this->upsertExpense($request, [
            'category' => ExpenseCategory::OfficeSupplies,
            'description' => 'Material duplicado (primeiro lançamento)',
            'spent_on' => '2026-12-01',
            'amount_cents' => 5000,
            'receipt_number' => 'REC-0002-DUP',
            'notes' => null,
            'result' => ExpenseResult::Rejected,
            'rejection_reasons' => [RejectionReason::DuplicateReceipt],
        ]);

        $this->upsertExpense($request, [
            'category' => ExpenseCategory::OfficeSupplies,
            'description' => 'Material duplicado (segundo lançamento)',
            'spent_on' => '2026-12-01',
            'amount_cents' => 5000,
            'receipt_number' => 'REC-0002-DUP',
            'notes' => null,
            'result' => ExpenseResult::Rejected,
            'rejection_reasons' => [RejectionReason::DuplicateReceipt],
        ]);

        $this->upsertAttempt($request, 1, [
            'status' => AttemptStatus::Succeeded,
            'started_at' => CarbonImmutable::parse('2026-12-02 10:00:30'),
            'finished_at' => CarbonImmutable::parse('2026-12-02 10:03:00'),
            'error' => null,
        ]);
    }

    private function seedFailedWithAttempts(User $user): void
    {
        $request = $this->upsertRequest($user, [
            'protocol' => 'REQ-2026-0003',
        ], [
            'requester_name' => $user->name,
            'cpf' => '52998224725',
            'email' => $user->email,
            'department' => 'Financeiro',
            'justification' => 'Reembolso de viagem com falha técnica no processamento.',
            'status' => RequestStatus::Failed,
            'total_requested_cents' => 25000,
            'total_approved_cents' => 0,
            'total_rejected_cents' => 0,
            'approved_count' => 0,
            'rejected_count' => 0,
            'submitted_at' => CarbonImmutable::parse('2026-12-03 11:00:00'),
            'processed_at' => null,
        ]);

        $this->upsertExpense($request, [
            'category' => ExpenseCategory::Fuel,
            'description' => 'Combustível da viagem',
            'spent_on' => '2026-12-01',
            'amount_cents' => 20000,
            'receipt_number' => 'REC-0003-01',
            'notes' => null,
            'result' => null,
            'rejection_reasons' => null,
        ]);

        $this->upsertExpense($request, [
            'category' => ExpenseCategory::Transport,
            'description' => 'Pedágio',
            'spent_on' => '2026-12-01',
            'amount_cents' => 5000,
            'receipt_number' => 'REC-0003-02',
            'notes' => null,
            'result' => null,
            'rejection_reasons' => null,
        ]);

        $attempts = [
            1 => [
                'started_at' => CarbonImmutable::parse('2026-12-03 11:01:00'),
                'finished_at' => CarbonImmutable::parse('2026-12-03 11:01:30'),
            ],
            2 => [
                'started_at' => CarbonImmutable::parse('2026-12-03 11:02:00'),
                'finished_at' => CarbonImmutable::parse('2026-12-03 11:02:30'),
            ],
            3 => [
                'started_at' => CarbonImmutable::parse('2026-12-03 11:03:00'),
                'finished_at' => CarbonImmutable::parse('2026-12-03 11:03:30'),
            ],
        ];

        foreach ($attempts as $number => $dates) {
            $this->upsertAttempt($request, $number, [
                'status' => AttemptStatus::Failed,
                'started_at' => $dates['started_at'],
                'finished_at' => $dates['finished_at'],
                'error' => "Erro técnico simulado: tempo esgotado ao analisar despesas (tentativa {$number} de 3).",
            ]);
        }
    }

    private function seedOtherUserData(User $user): void
    {
        $processed = $this->upsertRequest($user, [
            'protocol' => 'REQ-2026-0004',
        ], [
            'requester_name' => $user->name,
            'cpf' => '11144477735',
            'email' => $user->email,
            'department' => 'Tecnologia',
            'justification' => 'Participação em conferência técnica.',
            'status' => RequestStatus::Processed,
            'total_requested_cents' => 8000,
            'total_approved_cents' => 8000,
            'total_rejected_cents' => 0,
            'approved_count' => 1,
            'rejected_count' => 0,
            'submitted_at' => CarbonImmutable::parse('2026-12-04 14:00:00'),
            'processed_at' => CarbonImmutable::parse('2026-12-04 14:02:00'),
        ]);

        $this->upsertExpense($processed, [
            'category' => ExpenseCategory::Food,
            'description' => 'Café e água na conferência',
            'spent_on' => '2026-12-03',
            'amount_cents' => 8000,
            'receipt_number' => 'REC-0004-01',
            'notes' => null,
            'result' => ExpenseResult::Approved,
            'rejection_reasons' => null,
        ]);

        $this->upsertAttempt($processed, 1, [
            'status' => AttemptStatus::Succeeded,
            'started_at' => CarbonImmutable::parse('2026-12-04 14:00:30'),
            'finished_at' => CarbonImmutable::parse('2026-12-04 14:02:00'),
            'error' => null,
        ]);

        $this->upsertRequest($user, [
            'requester_name' => $user->name,
            'justification' => 'Rascunho do usuário secundário sem despesas.',
        ], [
            'cpf' => '11144477735',
            'email' => $user->email,
            'department' => 'Tecnologia',
            'protocol' => null,
            'status' => RequestStatus::Draft,
            'total_requested_cents' => 0,
            'total_approved_cents' => 0,
            'total_rejected_cents' => 0,
            'approved_count' => 0,
            'rejected_count' => 0,
            'submitted_at' => null,
            'processed_at' => null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $lookup
     * @param  array<string, mixed>  $attributes
     */
    private function upsertRequest(User $user, array $lookup, array $attributes): ReimbursementRequest
    {
        $query = ReimbursementRequest::query()->where('user_id', $user->uuid);

        foreach ($lookup as $column => $value) {
            $query->where($column, $value);
        }

        $request = $query->first() ?? new ReimbursementRequest;

        $request->forceFill([
            'user_id' => $user->uuid,
            ...$lookup,
            ...$attributes,
        ])->save();

        return $request;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function upsertExpense(ReimbursementRequest $request, array $attributes): Expense
    {
        $expense = Expense::query()
            ->where('reimbursement_request_id', $request->uuid)
            ->where('description', $attributes['description'])
            ->first() ?? new Expense;

        $expense->forceFill([
            'reimbursement_request_id' => $request->uuid,
            ...$attributes,
        ])->save();

        return $expense;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function upsertAttempt(ReimbursementRequest $request, int $attempt, array $attributes): ProcessingAttempt
    {
        $model = ProcessingAttempt::query()
            ->where('reimbursement_request_id', $request->uuid)
            ->where('attempt', $attempt)
            ->first() ?? new ProcessingAttempt;

        $model->forceFill([
            'reimbursement_request_id' => $request->uuid,
            'attempt' => $attempt,
            ...$attributes,
        ])->save();

        return $model;
    }
}
