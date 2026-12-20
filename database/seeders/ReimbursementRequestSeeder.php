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
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

class ReimbursementRequestSeeder extends Seeder
{
    /**
     * Seed the fictitious reimbursement scenarios (idempotent).
     *
     * Each demo user receives at least three requests in every RequestStatus
     * with varied dates (November/December 2026), categories, amounts and
     * outcomes so status/period filters can be exercised.
     */
    public function run(): void
    {
        $this->call(DemoUserSeeder::class);

        $demo = User::query()->where('email', DemoUserSeeder::DEMO_EMAIL)->firstOrFail();
        $other = User::query()->where('email', DemoUserSeeder::OTHER_EMAIL)->firstOrFail();

        $this->seedDemoData($demo);
        $this->seedOtherUserData($other);
    }

    private function seedDemoData(User $user): void
    {
        $this->seedIncompleteDraft($user);
        $this->seedCompleteDraft($user);
        $this->seedAdditionalDraft($user);
        $this->seedProcessedReadmeExample($user);
        $this->seedProcessedAllRejectionReasons($user);
        $this->seedAdditionalProcessed($user);
        $this->seedFailedWithAttempts($user);
        $this->seedAdditionalFailed($user);
        $this->seedPendingScenarios($user);
        $this->seedProcessingScenarios($user);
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
            'created_at' => CarbonImmutable::parse('2026-11-03 08:30:00'),
            'updated_at' => CarbonImmutable::parse('2026-11-03 08:30:00'),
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
            'created_at' => CarbonImmutable::parse('2026-11-18 14:20:00'),
            'updated_at' => CarbonImmutable::parse('2026-11-19 09:10:00'),
        ]);

        $this->upsertExpense($request, [
            'category' => ExpenseCategory::Food,
            'description' => 'Almoço durante viagem comercial',
            'spent_on' => '2026-11-18',
            'amount_cents' => 15000,
            'receipt_number' => 'REC-DRAFT-001',
            'notes' => 'Almoço de negócios',
            'result' => null,
            'rejection_reasons' => null,
        ]);

        $this->upsertExpense($request, [
            'category' => ExpenseCategory::Transport,
            'description' => 'Transporte até o cliente',
            'spent_on' => '2026-11-18',
            'amount_cents' => 25000,
            'receipt_number' => 'REC-DRAFT-002',
            'notes' => null,
            'result' => null,
            'rejection_reasons' => null,
        ]);
    }

    private function seedAdditionalDraft(User $user): void
    {
        $this->seedDraftScenario(
            $user,
            cpf: '52998224725',
            department: 'Eventos',
            justification: 'Reserva de hotel para evento interno de dezembro.',
            createdAt: '2026-12-10 10:00:00',
            updatedAt: '2026-12-10 10:00:00',
            expenses: [
                [
                    'category' => ExpenseCategory::Lodging,
                    'description' => 'Hospedagem para evento interno',
                    'spent_on' => '2026-12-09',
                    'amount_cents' => 35000,
                    'receipt_number' => 'REC-DRAFT-003',
                    'notes' => 'Diária única',
                ],
            ],
        );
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
            'created_at' => CarbonImmutable::parse('2026-11-28 08:00:00'),
            'updated_at' => CarbonImmutable::parse('2026-12-01 09:05:00'),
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
            'created_at' => CarbonImmutable::parse('2026-12-01 16:00:00'),
            'updated_at' => CarbonImmutable::parse('2026-12-02 10:03:00'),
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

    private function seedAdditionalProcessed(User $user): void
    {
        $this->seedProcessedScenario($user, [
            'protocol' => 'REQ-2026-0011',
            'cpf' => '52998224725',
            'department' => 'Comercial',
            'justification' => 'Reunião regional com hospedagem adicional.',
            'created_at' => '2026-11-12 09:00:00',
            'submitted_at' => '2026-11-14 10:15:00',
            'processed_at' => '2026-11-14 10:18:00',
            'attempt_started_at' => '2026-11-14 10:15:30',
            'attempt_finished_at' => '2026-11-14 10:18:00',
            'expenses' => [
                [
                    'category' => ExpenseCategory::Food,
                    'description' => 'Almoço com cliente regional',
                    'spent_on' => '2026-11-13',
                    'amount_cents' => 12000,
                    'receipt_number' => 'REC-0011-01',
                    'result' => ExpenseResult::Approved,
                    'rejection_reasons' => null,
                ],
                [
                    'category' => ExpenseCategory::Transport,
                    'description' => 'Táxi para reunião',
                    'spent_on' => '2026-11-13',
                    'amount_cents' => 8500,
                    'receipt_number' => 'REC-0011-02',
                    'result' => ExpenseResult::Approved,
                    'rejection_reasons' => null,
                ],
                [
                    'category' => ExpenseCategory::Lodging,
                    'description' => 'Hospedagem adicional',
                    'spent_on' => '2026-11-13',
                    'amount_cents' => 60000,
                    'receipt_number' => 'REC-0011-03',
                    'result' => ExpenseResult::Rejected,
                    'rejection_reasons' => [RejectionReason::AmountAboveLimit],
                ],
            ],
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
            'created_at' => CarbonImmutable::parse('2026-11-30 09:15:00'),
            'updated_at' => CarbonImmutable::parse('2026-12-03 11:03:30'),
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

    private function seedAdditionalFailed(User $user): void
    {
        $this->seedFailedScenario($user, [
            'protocol' => 'REQ-2026-0012',
            'cpf' => '52998224725',
            'department' => 'Operações',
            'justification' => 'Reembolso de viagem com erro técnico na fila.',
            'created_at' => '2026-11-21 10:00:00',
            'submitted_at' => '2026-11-22 09:30:00',
            'expenses' => [
                [
                    'category' => ExpenseCategory::Fuel,
                    'description' => 'Combustível para viagem operacional',
                    'spent_on' => '2026-11-21',
                    'amount_cents' => 23000,
                    'receipt_number' => 'REC-0012-01',
                ],
                [
                    'category' => ExpenseCategory::Transport,
                    'description' => 'Pedágio da rota operacional',
                    'spent_on' => '2026-11-21',
                    'amount_cents' => 4500,
                    'receipt_number' => 'REC-0012-02',
                ],
            ],
        ]);

        $this->seedFailedScenario($user, [
            'protocol' => 'REQ-2026-0013',
            'cpf' => '52998224725',
            'department' => 'Comercial',
            'justification' => 'Reembolso de hospedagem com falha técnica.',
            'created_at' => '2026-12-17 08:10:00',
            'submitted_at' => '2026-12-18 10:00:00',
            'expenses' => [
                [
                    'category' => ExpenseCategory::Lodging,
                    'description' => 'Hospedagem em viagem comercial',
                    'spent_on' => '2026-12-17',
                    'amount_cents' => 38000,
                    'receipt_number' => 'REC-0013-01',
                ],
            ],
        ]);
    }

    private function seedPendingScenarios(User $user): void
    {
        $this->seedPendingScenario($user, [
            'protocol' => 'REQ-2026-0005',
            'cpf' => '52998224725',
            'department' => 'Comercial',
            'justification' => 'Reembolso de deslocamento para feira regional.',
            'created_at' => '2026-11-08 09:00:00',
            'submitted_at' => '2026-11-10 08:45:00',
            'expenses' => [
                [
                    'category' => ExpenseCategory::Transport,
                    'description' => 'Ônibus intermunicipal',
                    'spent_on' => '2026-11-08',
                    'amount_cents' => 9500,
                    'receipt_number' => 'REC-0005-01',
                ],
                [
                    'category' => ExpenseCategory::Food,
                    'description' => 'Café durante feira regional',
                    'spent_on' => '2026-11-08',
                    'amount_cents' => 3200,
                    'receipt_number' => 'REC-0005-02',
                ],
            ],
        ]);

        $this->seedPendingScenario($user, [
            'protocol' => 'REQ-2026-0006',
            'cpf' => '52998224725',
            'department' => 'Operações',
            'justification' => 'Compra de materiais para treinamento interno.',
            'created_at' => '2026-12-06 13:10:00',
            'submitted_at' => '2026-12-07 09:20:00',
            'expenses' => [
                [
                    'category' => ExpenseCategory::OfficeSupplies,
                    'description' => 'Cadernos e canetas para treinamento',
                    'spent_on' => '2026-12-05',
                    'amount_cents' => 7800,
                    'receipt_number' => 'REC-0006-01',
                ],
                [
                    'category' => ExpenseCategory::Food,
                    'description' => 'Lanches para treinamento',
                    'spent_on' => '2026-12-06',
                    'amount_cents' => 14500,
                    'receipt_number' => 'REC-0006-02',
                ],
            ],
        ]);

        $this->seedPendingScenario($user, [
            'protocol' => 'REQ-2026-0007',
            'cpf' => '52998224725',
            'department' => 'Tecnologia',
            'justification' => 'Deslocamento para manutenção de servidor remoto.',
            'created_at' => '2026-12-12 15:40:00',
            'submitted_at' => '2026-12-13 10:05:00',
            'expenses' => [
                [
                    'category' => ExpenseCategory::Fuel,
                    'description' => 'Combustível para deslocamento técnico',
                    'spent_on' => '2026-12-12',
                    'amount_cents' => 18000,
                    'receipt_number' => 'REC-0007-01',
                ],
                [
                    'category' => ExpenseCategory::Transport,
                    'description' => 'Estacionamento em manutenção',
                    'spent_on' => '2026-12-12',
                    'amount_cents' => 4500,
                    'receipt_number' => 'REC-0007-02',
                ],
            ],
        ]);
    }

    private function seedProcessingScenarios(User $user): void
    {
        $this->seedProcessingScenario($user, [
            'protocol' => 'REQ-2026-0008',
            'cpf' => '52998224725',
            'department' => 'Operações',
            'justification' => 'Almoço e transporte de equipe em visita externa.',
            'created_at' => '2026-11-16 08:20:00',
            'submitted_at' => '2026-11-17 09:10:00',
            'started_at' => '2026-11-17 09:10:15',
            'expenses' => [
                [
                    'category' => ExpenseCategory::Food,
                    'description' => 'Almoço de equipe em visita',
                    'spent_on' => '2026-11-16',
                    'amount_cents' => 22000,
                    'receipt_number' => 'REC-0008-01',
                ],
                [
                    'category' => ExpenseCategory::Transport,
                    'description' => 'Transporte urbano de equipe',
                    'spent_on' => '2026-11-16',
                    'amount_cents' => 7800,
                    'receipt_number' => 'REC-0008-02',
                ],
            ],
        ]);

        $this->seedProcessingScenario($user, [
            'protocol' => 'REQ-2026-0009',
            'cpf' => '52998224725',
            'department' => 'Comercial',
            'justification' => 'Visita a cliente com hospedagem em outra cidade.',
            'created_at' => '2026-12-04 11:30:00',
            'submitted_at' => '2026-12-05 08:50:00',
            'started_at' => '2026-12-05 08:50:40',
            'expenses' => [
                [
                    'category' => ExpenseCategory::Lodging,
                    'description' => 'Hospedagem em cidade de cliente',
                    'spent_on' => '2026-12-04',
                    'amount_cents' => 42000,
                    'receipt_number' => 'REC-0009-01',
                ],
                [
                    'category' => ExpenseCategory::Food,
                    'description' => 'Jantar de negócios com cliente',
                    'spent_on' => '2026-12-04',
                    'amount_cents' => 18500,
                    'receipt_number' => 'REC-0009-02',
                ],
                [
                    'category' => ExpenseCategory::Transport,
                    'description' => 'Translado aeroporto e cliente',
                    'spent_on' => '2026-12-04',
                    'amount_cents' => 9500,
                    'receipt_number' => 'REC-0009-03',
                ],
            ],
        ]);

        $this->seedProcessingScenario($user, [
            'protocol' => 'REQ-2026-0010',
            'cpf' => '52998224725',
            'department' => 'Financeiro',
            'justification' => 'Reembolso de despesas postais e materiais de escritório.',
            'created_at' => '2026-12-14 09:45:00',
            'submitted_at' => '2026-12-15 14:30:00',
            'started_at' => '2026-12-15 14:30:25',
            'expenses' => [
                [
                    'category' => ExpenseCategory::OfficeSupplies,
                    'description' => 'Material de escritório do financeiro',
                    'spent_on' => '2026-12-13',
                    'amount_cents' => 16500,
                    'receipt_number' => 'REC-0010-01',
                ],
                [
                    'category' => ExpenseCategory::Other,
                    'description' => 'Envio de documentos financeiros',
                    'spent_on' => '2026-12-13',
                    'amount_cents' => 5400,
                    'receipt_number' => 'REC-0010-02',
                ],
            ],
        ]);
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
            'created_at' => CarbonImmutable::parse('2026-12-02 11:30:00'),
            'updated_at' => CarbonImmutable::parse('2026-12-04 14:02:00'),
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
            'created_at' => CarbonImmutable::parse('2026-11-05 10:00:00'),
            'updated_at' => CarbonImmutable::parse('2026-11-05 10:00:00'),
        ]);

        $this->seedDraftScenario(
            $user,
            cpf: '11144477735',
            department: 'Tecnologia',
            justification: 'Rascunho de deslocamento para suporte técnico.',
            createdAt: '2026-11-25 15:30:00',
            updatedAt: '2026-11-25 15:30:00',
            expenses: [
                [
                    'category' => ExpenseCategory::Transport,
                    'description' => 'Deslocamento para suporte técnico',
                    'spent_on' => '2026-11-24',
                    'amount_cents' => 12000,
                    'receipt_number' => 'REC-OTHER-DRAFT-01',
                ],
            ],
        );

        $this->seedDraftScenario(
            $user,
            cpf: '11144477735',
            department: 'Tecnologia',
            justification: 'Rascunho de compra de equipamentos de teste.',
            createdAt: '2026-12-09 11:20:00',
            updatedAt: '2026-12-09 11:20:00',
            expenses: [
                [
                    'category' => ExpenseCategory::Other,
                    'description' => 'Adaptador de rede para testes',
                    'spent_on' => '2026-12-08',
                    'amount_cents' => 9000,
                    'receipt_number' => 'REC-OTHER-DRAFT-02',
                ],
            ],
        );

        $this->seedOtherPendingScenarios($user);
        $this->seedOtherProcessingScenarios($user);
        $this->seedOtherProcessedScenarios($user);
        $this->seedOtherFailedScenarios($user);
    }

    private function seedOtherPendingScenarios(User $user): void
    {
        $this->seedPendingScenario($user, [
            'protocol' => 'REQ-2026-0014',
            'cpf' => '11144477735',
            'department' => 'Tecnologia',
            'justification' => 'Reembolso de internet para trabalho remoto.',
            'created_at' => '2026-11-07 09:00:00',
            'submitted_at' => '2026-11-08 10:00:00',
            'expenses' => [
                [
                    'category' => ExpenseCategory::Other,
                    'description' => 'Internet residencial para trabalho remoto',
                    'spent_on' => '2026-11-06',
                    'amount_cents' => 12000,
                    'receipt_number' => 'REC-0014-01',
                ],
            ],
        ]);

        $this->seedPendingScenario($user, [
            'protocol' => 'REQ-2026-0015',
            'cpf' => '11144477735',
            'department' => 'Suporte',
            'justification' => 'Deslocamento para atendimento em cliente.',
            'created_at' => '2026-12-05 10:15:00',
            'submitted_at' => '2026-12-06 08:40:00',
            'expenses' => [
                [
                    'category' => ExpenseCategory::Transport,
                    'description' => 'Passagem de ônibus para atendimento',
                    'spent_on' => '2026-12-05',
                    'amount_cents' => 11000,
                    'receipt_number' => 'REC-0015-01',
                ],
                [
                    'category' => ExpenseCategory::Food,
                    'description' => 'Almoço rápido em atendimento',
                    'spent_on' => '2026-12-05',
                    'amount_cents' => 4800,
                    'receipt_number' => 'REC-0015-02',
                ],
            ],
        ]);

        $this->seedPendingScenario($user, [
            'protocol' => 'REQ-2026-0016',
            'cpf' => '11144477735',
            'department' => 'Tecnologia',
            'justification' => 'Compra de periféricos para estação de teste.',
            'created_at' => '2026-12-11 14:00:00',
            'submitted_at' => '2026-12-12 09:00:00',
            'expenses' => [
                [
                    'category' => ExpenseCategory::OfficeSupplies,
                    'description' => 'Periféricos para estação de teste',
                    'spent_on' => '2026-12-10',
                    'amount_cents' => 27500,
                    'receipt_number' => 'REC-0016-01',
                ],
            ],
        ]);
    }

    private function seedOtherProcessingScenarios(User $user): void
    {
        $this->seedProcessingScenario($user, [
            'protocol' => 'REQ-2026-0017',
            'cpf' => '11144477735',
            'department' => 'Suporte',
            'justification' => 'Visita técnica com despesas de transporte e alimentação.',
            'created_at' => '2026-11-14 08:30:00',
            'submitted_at' => '2026-11-15 09:00:00',
            'started_at' => '2026-11-15 09:00:20',
            'expenses' => [
                [
                    'category' => ExpenseCategory::Transport,
                    'description' => 'Transporte até cliente em suporte',
                    'spent_on' => '2026-11-14',
                    'amount_cents' => 16000,
                    'receipt_number' => 'REC-0017-01',
                ],
                [
                    'category' => ExpenseCategory::Food,
                    'description' => 'Almoço em campo de suporte',
                    'spent_on' => '2026-11-14',
                    'amount_cents' => 7500,
                    'receipt_number' => 'REC-0017-02',
                ],
            ],
        ]);

        $this->seedProcessingScenario($user, [
            'protocol' => 'REQ-2026-0018',
            'cpf' => '11144477735',
            'department' => 'Tecnologia',
            'justification' => 'Instalação de equipamentos em filial.',
            'created_at' => '2026-12-07 13:00:00',
            'submitted_at' => '2026-12-08 09:30:00',
            'started_at' => '2026-12-08 09:30:15',
            'expenses' => [
                [
                    'category' => ExpenseCategory::Fuel,
                    'description' => 'Combustível para instalação em filial',
                    'spent_on' => '2026-12-07',
                    'amount_cents' => 19000,
                    'receipt_number' => 'REC-0018-01',
                ],
                [
                    'category' => ExpenseCategory::Lodging,
                    'description' => 'Hospedagem em filial',
                    'spent_on' => '2026-12-07',
                    'amount_cents' => 32000,
                    'receipt_number' => 'REC-0018-02',
                ],
            ],
        ]);

        $this->seedProcessingScenario($user, [
            'protocol' => 'REQ-2026-0019',
            'cpf' => '11144477735',
            'department' => 'Suporte',
            'justification' => 'Manutenção preventiva com deslocamento.',
            'created_at' => '2026-12-18 10:00:00',
            'submitted_at' => '2026-12-19 08:20:00',
            'started_at' => '2026-12-19 08:20:30',
            'expenses' => [
                [
                    'category' => ExpenseCategory::Other,
                    'description' => 'Peças de reposição para manutenção',
                    'spent_on' => '2026-12-18',
                    'amount_cents' => 22500,
                    'receipt_number' => 'REC-0019-01',
                ],
            ],
        ]);
    }

    private function seedOtherProcessedScenarios(User $user): void
    {
        $this->seedProcessedScenario($user, [
            'protocol' => 'REQ-2026-0020',
            'cpf' => '11144477735',
            'department' => 'Tecnologia',
            'justification' => 'Despesas de deslocamento para instalação de sistema.',
            'created_at' => '2026-11-10 08:00:00',
            'submitted_at' => '2026-11-11 09:00:00',
            'processed_at' => '2026-11-11 09:02:00',
            'attempt_started_at' => '2026-11-11 09:00:30',
            'attempt_finished_at' => '2026-11-11 09:02:00',
            'expenses' => [
                [
                    'category' => ExpenseCategory::Transport,
                    'description' => 'Passagem rodoviária para instalação',
                    'spent_on' => '2026-11-10',
                    'amount_cents' => 14500,
                    'receipt_number' => 'REC-0020-01',
                    'result' => ExpenseResult::Approved,
                    'rejection_reasons' => null,
                ],
                [
                    'category' => ExpenseCategory::Food,
                    'description' => 'Almoço durante instalação de sistema',
                    'spent_on' => '2026-11-10',
                    'amount_cents' => 9000,
                    'receipt_number' => 'REC-0020-02',
                    'result' => ExpenseResult::Approved,
                    'rejection_reasons' => null,
                ],
                [
                    'category' => ExpenseCategory::Fuel,
                    'description' => 'Combustível extra da instalação',
                    'spent_on' => '2026-11-10',
                    'amount_cents' => 55000,
                    'receipt_number' => 'REC-0020-03',
                    'result' => ExpenseResult::Rejected,
                    'rejection_reasons' => [RejectionReason::AmountAboveLimit],
                ],
            ],
        ]);

        $this->seedProcessedScenario($user, [
            'protocol' => 'REQ-2026-0021',
            'cpf' => '11144477735',
            'department' => 'Tecnologia',
            'justification' => 'Curso técnico com material incluso.',
            'created_at' => '2026-12-15 09:00:00',
            'submitted_at' => '2026-12-16 10:30:00',
            'processed_at' => '2026-12-16 10:32:00',
            'attempt_started_at' => '2026-12-16 10:30:20',
            'attempt_finished_at' => '2026-12-16 10:32:00',
            'expenses' => [
                [
                    'category' => ExpenseCategory::Other,
                    'description' => 'Material do curso técnico',
                    'spent_on' => '2026-12-15',
                    'amount_cents' => 30000,
                    'receipt_number' => 'REC-0021-01',
                    'result' => ExpenseResult::Approved,
                    'rejection_reasons' => null,
                ],
                [
                    'category' => ExpenseCategory::Food,
                    'description' => 'Café e lanche no curso técnico',
                    'spent_on' => '2026-12-15',
                    'amount_cents' => 6500,
                    'receipt_number' => 'REC-0021-02',
                    'result' => ExpenseResult::Approved,
                    'rejection_reasons' => null,
                ],
            ],
        ]);
    }

    private function seedOtherFailedScenarios(User $user): void
    {
        $this->seedFailedScenario($user, [
            'protocol' => 'REQ-2026-0022',
            'cpf' => '11144477735',
            'department' => 'Tecnologia',
            'justification' => 'Reembolso de treinamento com erro técnico.',
            'created_at' => '2026-11-19 10:30:00',
            'submitted_at' => '2026-11-20 09:00:00',
            'expenses' => [
                [
                    'category' => ExpenseCategory::Other,
                    'description' => 'Inscrição em treinamento técnico',
                    'spent_on' => '2026-11-19',
                    'amount_cents' => 35000,
                    'receipt_number' => 'REC-0022-01',
                ],
            ],
        ]);

        $this->seedFailedScenario($user, [
            'protocol' => 'REQ-2026-0023',
            'cpf' => '11144477735',
            'department' => 'Suporte',
            'justification' => 'Reembolso de transporte com falha no processamento.',
            'created_at' => '2026-12-03 08:40:00',
            'submitted_at' => '2026-12-04 10:00:00',
            'expenses' => [
                [
                    'category' => ExpenseCategory::Transport,
                    'description' => 'Deslocamento urbano de suporte',
                    'spent_on' => '2026-12-03',
                    'amount_cents' => 13500,
                    'receipt_number' => 'REC-0023-01',
                ],
                [
                    'category' => ExpenseCategory::Food,
                    'description' => 'Almoço em atendimento de suporte',
                    'spent_on' => '2026-12-03',
                    'amount_cents' => 6200,
                    'receipt_number' => 'REC-0023-02',
                ],
            ],
        ]);

        $this->seedFailedScenario($user, [
            'protocol' => 'REQ-2026-0024',
            'cpf' => '11144477735',
            'department' => 'Tecnologia',
            'justification' => 'Reembolso de hospedagem com erro na análise.',
            'created_at' => '2026-12-16 14:20:00',
            'submitted_at' => '2026-12-17 11:00:00',
            'expenses' => [
                [
                    'category' => ExpenseCategory::Lodging,
                    'description' => 'Hospedagem para evento técnico',
                    'spent_on' => '2026-12-16',
                    'amount_cents' => 45000,
                    'receipt_number' => 'REC-0024-01',
                ],
            ],
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $expenses
     */
    private function seedDraftScenario(
        User $user,
        string $cpf,
        string $department,
        string $justification,
        string $createdAt,
        string $updatedAt,
        array $expenses = [],
    ): void {
        $request = $this->upsertRequest($user, [
            'requester_name' => $user->name,
            'justification' => $justification,
        ], [
            'cpf' => $cpf,
            'email' => $user->email,
            'department' => $department,
            'protocol' => null,
            'status' => RequestStatus::Draft,
            'total_requested_cents' => $this->sumExpenseAmounts($expenses),
            'total_approved_cents' => 0,
            'total_rejected_cents' => 0,
            'approved_count' => 0,
            'rejected_count' => 0,
            'submitted_at' => null,
            'processed_at' => null,
            'created_at' => CarbonImmutable::parse($createdAt),
            'updated_at' => CarbonImmutable::parse($updatedAt),
        ]);

        $this->upsertUnanalyzedExpenses($request, $expenses);
    }

    /**
     * @param  array<string, mixed>  $scenario
     */
    private function seedPendingScenario(User $user, array $scenario): void
    {
        $request = $this->upsertRequest($user, [
            'protocol' => $scenario['protocol'],
        ], [
            'requester_name' => $user->name,
            'cpf' => $scenario['cpf'],
            'email' => $user->email,
            'department' => $scenario['department'],
            'justification' => $scenario['justification'],
            'status' => RequestStatus::Pending,
            'total_requested_cents' => $this->sumExpenseAmounts($scenario['expenses']),
            'total_approved_cents' => 0,
            'total_rejected_cents' => 0,
            'approved_count' => 0,
            'rejected_count' => 0,
            'submitted_at' => CarbonImmutable::parse($scenario['submitted_at']),
            'processed_at' => null,
            'created_at' => CarbonImmutable::parse($scenario['created_at']),
            'updated_at' => CarbonImmutable::parse($scenario['submitted_at']),
        ]);

        $this->upsertUnanalyzedExpenses($request, $scenario['expenses']);
    }

    /**
     * @param  array<string, mixed>  $scenario
     */
    private function seedProcessingScenario(User $user, array $scenario): void
    {
        $startedAt = CarbonImmutable::parse($scenario['started_at']);

        $request = $this->upsertRequest($user, [
            'protocol' => $scenario['protocol'],
        ], [
            'requester_name' => $user->name,
            'cpf' => $scenario['cpf'],
            'email' => $user->email,
            'department' => $scenario['department'],
            'justification' => $scenario['justification'],
            'status' => RequestStatus::Processing,
            'total_requested_cents' => $this->sumExpenseAmounts($scenario['expenses']),
            'total_approved_cents' => 0,
            'total_rejected_cents' => 0,
            'approved_count' => 0,
            'rejected_count' => 0,
            'submitted_at' => CarbonImmutable::parse($scenario['submitted_at']),
            'processed_at' => null,
            'created_at' => CarbonImmutable::parse($scenario['created_at']),
            'updated_at' => $startedAt,
        ]);

        $this->upsertUnanalyzedExpenses($request, $scenario['expenses']);

        $this->upsertAttempt($request, 1, [
            'status' => AttemptStatus::Running,
            'started_at' => $startedAt,
            'finished_at' => null,
            'error' => null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $scenario
     */
    private function seedProcessedScenario(User $user, array $scenario): void
    {
        $processedAt = CarbonImmutable::parse($scenario['processed_at']);
        $expenses = $scenario['expenses'];
        $approved = array_values(array_filter(
            $expenses,
            fn (array $expense): bool => $expense['result'] === ExpenseResult::Approved,
        ));
        $rejected = array_values(array_filter(
            $expenses,
            fn (array $expense): bool => $expense['result'] === ExpenseResult::Rejected,
        ));

        $request = $this->upsertRequest($user, [
            'protocol' => $scenario['protocol'],
        ], [
            'requester_name' => $user->name,
            'cpf' => $scenario['cpf'],
            'email' => $user->email,
            'department' => $scenario['department'],
            'justification' => $scenario['justification'],
            'status' => RequestStatus::Processed,
            'total_requested_cents' => $this->sumExpenseAmounts($expenses),
            'total_approved_cents' => $this->sumExpenseAmounts($approved),
            'total_rejected_cents' => $this->sumExpenseAmounts($rejected),
            'approved_count' => count($approved),
            'rejected_count' => count($rejected),
            'submitted_at' => CarbonImmutable::parse($scenario['submitted_at']),
            'processed_at' => $processedAt,
            'created_at' => CarbonImmutable::parse($scenario['created_at']),
            'updated_at' => $processedAt,
        ]);

        foreach ($expenses as $expense) {
            $this->upsertExpense($request, [
                'category' => $expense['category'],
                'description' => $expense['description'],
                'spent_on' => $expense['spent_on'],
                'amount_cents' => $expense['amount_cents'],
                'receipt_number' => $expense['receipt_number'],
                'notes' => $expense['notes'] ?? null,
                'result' => $expense['result'],
                'rejection_reasons' => $expense['rejection_reasons'],
            ]);
        }

        $this->upsertAttempt($request, 1, [
            'status' => AttemptStatus::Succeeded,
            'started_at' => CarbonImmutable::parse($scenario['attempt_started_at']),
            'finished_at' => CarbonImmutable::parse($scenario['attempt_finished_at']),
            'error' => null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $scenario
     */
    private function seedFailedScenario(User $user, array $scenario): void
    {
        $submittedAt = CarbonImmutable::parse($scenario['submitted_at']);
        $firstAttemptAt = $submittedAt->addMinute();
        $lastFinishedAt = $firstAttemptAt->addSeconds(2 * 40 + 30);

        $request = $this->upsertRequest($user, [
            'protocol' => $scenario['protocol'],
        ], [
            'requester_name' => $user->name,
            'cpf' => $scenario['cpf'],
            'email' => $user->email,
            'department' => $scenario['department'],
            'justification' => $scenario['justification'],
            'status' => RequestStatus::Failed,
            'total_requested_cents' => $this->sumExpenseAmounts($scenario['expenses']),
            'total_approved_cents' => 0,
            'total_rejected_cents' => 0,
            'approved_count' => 0,
            'rejected_count' => 0,
            'submitted_at' => $submittedAt,
            'processed_at' => null,
            'created_at' => CarbonImmutable::parse($scenario['created_at']),
            'updated_at' => $lastFinishedAt,
        ]);

        $this->upsertUnanalyzedExpenses($request, $scenario['expenses']);

        foreach ([1, 2, 3] as $number) {
            $startedAt = $firstAttemptAt->addSeconds(($number - 1) * 40);
            $finishedAt = $startedAt->addSeconds(30);

            $this->upsertAttempt($request, $number, [
                'status' => AttemptStatus::Failed,
                'started_at' => $startedAt,
                'finished_at' => $finishedAt,
                'error' => "Erro técnico simulado: tempo esgotado ao analisar despesas (tentativa {$number} de 3).",
            ]);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $expenses
     */
    private function upsertUnanalyzedExpenses(ReimbursementRequest $request, array $expenses): void
    {
        foreach ($expenses as $expense) {
            $this->upsertExpense($request, [
                'category' => $expense['category'],
                'description' => $expense['description'],
                'spent_on' => $expense['spent_on'],
                'amount_cents' => $expense['amount_cents'],
                'receipt_number' => $expense['receipt_number'],
                'notes' => $expense['notes'] ?? null,
                'result' => null,
                'rejection_reasons' => null,
            ]);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $expenses
     */
    private function sumExpenseAmounts(array $expenses): int
    {
        return (int) array_sum(array_column($expenses, 'amount_cents'));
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

        $this->saveWithFixedTimestamps($request, [
            'user_id' => $user->uuid,
            ...$lookup,
            ...$attributes,
        ]);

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

        $this->saveWithFixedTimestamps($expense, [
            'reimbursement_request_id' => $request->uuid,
            ...$attributes,
            'created_at' => $attributes['created_at'] ?? $request->created_at,
            'updated_at' => $attributes['updated_at'] ?? $request->updated_at,
        ]);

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

        $startedAt = $attributes['started_at'] ?? $request->created_at;

        $this->saveWithFixedTimestamps($model, [
            'reimbursement_request_id' => $request->uuid,
            'attempt' => $attempt,
            ...$attributes,
            'created_at' => $attributes['created_at'] ?? $startedAt,
            'updated_at' => $attributes['updated_at'] ?? $attributes['finished_at'] ?? $startedAt,
        ]);

        return $model;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function saveWithFixedTimestamps(Model $model, array $attributes): void
    {
        $model->forceFill($attributes);
        $model->timestamps = false;
        $model->save();
        $model->timestamps = true;
    }
}
