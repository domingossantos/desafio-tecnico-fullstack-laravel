<?php

namespace Database\Seeders;

use App\Enums\ExpenseCategory;
use App\Enums\ExpenseResult;
use App\Enums\RejectionReason;
use App\Models\Expense;
use App\Models\ProcessingAttempt;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Seeder;

class ReimbursementRequestSeeder extends Seeder
{
    /**
     * Cria solicitações fictícias em todos os status para os usuários de demonstração.
     * Usuários que já têm solicitações são ignorados, então o seeder pode rodar de novo.
     */
    public function run(): void
    {
        $demo = User::where('email', 'demo@example.com')->firstOrFail();
        $other = User::where('email', 'outro@example.com')->firstOrFail();

        if (! $demo->reimbursementRequests()->exists()) {
            $this->requestFor($demo)->withExpenses(2)->create();
            $this->requestFor($demo)->pending()->withExpenses(3)->create();
            $this->processedWithRejections($demo);
            $this->failedAfterRetries($demo);
        }

        if (! $other->reimbursementRequests()->exists()) {
            $this->requestFor($other)->withExpenses(1)->create();
            $this->requestFor($other)->pending()->withExpenses(2)->create();
        }
    }

    /**
     * @return Factory<ReimbursementRequest>
     */
    private function requestFor(User $user): Factory
    {
        return ReimbursementRequest::factory()->for($user)->state([
            'requester_name' => $user->name,
            'email' => $user->email,
        ]);
    }

    /**
     * Solicitação processada com um exemplo de cada motivo de reprovação.
     */
    private function processedWithRejections(User $user): void
    {
        $request = $this->requestFor($user)->processed()->create();

        $expenses = Expense::factory()->for($request);

        $expenses->approved()->create([
            'category' => ExpenseCategory::Food,
            'description' => 'Almoço com cliente',
            'amount_cents' => 12_000,
        ]);
        $expenses->approved()->create([
            'category' => ExpenseCategory::Transport,
            'description' => 'Táxi até o aeroporto',
            'amount_cents' => 8_550,
        ]);
        $expenses->rejected(RejectionReason::AmountAboveLimit)->create([
            'category' => ExpenseCategory::Lodging,
            'description' => 'Duas diárias de hotel',
            'amount_cents' => 65_000,
        ]);
        $expenses->rejected(RejectionReason::DateAfterProcessing)->create([
            'category' => ExpenseCategory::OfficeSupplies,
            'description' => 'Cartuchos de impressora',
            'amount_cents' => 4_000,
            'spent_on' => now()->addDays(3),
        ]);
        $expenses->rejected(RejectionReason::DuplicateReceipt)->create([
            'category' => ExpenseCategory::Fuel,
            'description' => 'Abastecimento do veículo',
            'amount_cents' => 18_000,
            'receipt_number' => 'NF-000123',
        ]);
        $expenses->rejected(RejectionReason::DuplicateReceipt)->create([
            'category' => ExpenseCategory::Other,
            'description' => 'Estacionamento',
            'amount_cents' => 2_500,
            'receipt_number' => 'NF-000123',
        ]);

        $this->recordTotals($request);

        ProcessingAttempt::factory()->for($request)->create();
    }

    /**
     * Solicitação que falhou nas três tentativas do job.
     */
    private function failedAfterRetries(User $user): void
    {
        $request = $this->requestFor($user)->failed()->withExpenses(2)->create();

        foreach ([1, 2, 3] as $attempt) {
            ProcessingAttempt::factory()->for($request)->failed()->create([
                'attempt' => $attempt,
                'started_at' => now()->subMinutes(10 - $attempt * 2),
                'finished_at' => now()->subMinutes(10 - $attempt * 2)->addSeconds(5),
            ]);
        }
    }

    private function recordTotals(ReimbursementRequest $request): void
    {
        $expenses = $request->expenses()->get();
        $approved = $expenses->where('result', ExpenseResult::Approved);
        $rejected = $expenses->where('result', ExpenseResult::Rejected);

        $request->forceFill([
            'total_requested_cents' => $expenses->sum('amount_cents'),
            'total_approved_cents' => $approved->sum('amount_cents'),
            'total_rejected_cents' => $rejected->sum('amount_cents'),
            'approved_count' => $approved->count(),
            'rejected_count' => $rejected->count(),
        ])->save();
    }
}
