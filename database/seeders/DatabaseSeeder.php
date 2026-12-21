<?php

namespace Database\Seeders;

use App\Enums\AttemptStatus;
use App\Enums\RequestStatus;
use App\Models\Department;
use App\Models\ProcessingAttempt;
use App\Models\ReimbursementRequest;
use App\Models\User;
use App\Services\Implementation\ExpenseAnalyzerService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Dados de demonstração. Senha de todos os usuários: "password".
 *
 * Gera solicitações em estados diferentes para a listagem já ter o que mostrar:
 * rascunho, processada (exemplo do README), processada com os 3 tipos de
 * reprovação, e uma com falha técnica (para testar o reprocessamento manual).
 *
 * Nenhum Job é despachado aqui: os resultados são gravados direto.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Usuário com acesso ao painel do Horizon (HORIZON_ALLOWED_EMAILS). Fora da checagem
        // abaixo para existir mesmo se o banco já tiver solicitações.
        $this->user('Operador de Filas', 'admin@example.com', '39053344705');

        // Idempotente: rodar db:seed de novo não duplica as solicitações de demonstração.
        if (ReimbursementRequest::exists()) {
            return;
        }

        $departments = collect(['Tecnologia', 'Financeiro', 'Comercial', 'Recursos Humanos'])
            ->map(fn (string $name) => Department::firstOrCreate(['name' => $name]));

        $ana = $this->user('Ana Souza', 'ana@example.com', '52998224725');
        $bruno = $this->user('Bruno Lima', 'bruno@example.com', '11144477735');

        // 1) Rascunho incompleto (só justificativa): para testar a retomada.
        $this->request($ana, null, 'Congresso de contabilidade (em preenchimento)', []);

        // 2) Rascunho completo, pronto para enviar.
        $this->request($ana, $departments[0], 'Viagem a cliente', [
            ['Transporte', 'Táxi até o aeroporto', -2, '89.90', 'NF-1001'],
            ['Alimentação', 'Almoço com cliente', -2, '120.00', 'NF-1002'],
        ]);

        // 3) Processada: exemplo do README (1350 / 650 / 700 / 3 aprovadas / 1 reprovada).
        $this->processed($ana, $departments[1], 'Treinamento externo', [
            ['Alimentação', 'Café da manhã', -10, '150.00', 'NF-2001'],
            ['Transporte', 'Passagens', -10, '250.00', 'NF-2002'],
            ['Hospedagem', 'Hotel (2 diárias)', -10, '700.00', 'NF-2003'],
            ['Material', 'Apostilas', -9, '250.00', 'NF-2004'],
        ]);

        // 4) Processada com os 3 motivos de reprovação.
        $this->processed($bruno, $departments[2], 'Visita comercial', [
            ['Alimentação', 'Jantar', -5, '80.00', 'NF-3001'],
            ['Transporte', 'Aplicativo de carro', -5, '35.00', 'NF-3002'],
            ['Transporte', 'Aplicativo de carro (repetida)', -5, '35.00', 'NF-3002'],
            ['Hospedagem', 'Hotel', -5, '900.00', 'NF-3003'],
            ['Eventos', 'Ingresso de feira', 15, '300.00', 'NF-3004'],
        ]);

        // 5) Falha técnica: 3 tentativas falhas, aguardando reprocessamento manual.
        $failed = $this->request($bruno, $departments[3], 'Reembolso de curso', [
            ['Educação', 'Curso online', -3, '300.00', 'NF-4001'],
        ]);
        $failed->forceFill([
            'status' => RequestStatus::FAILED,
            'total_requested' => '300.00',
        ])->save();
        foreach ([1, 2, 3] as $attempt) {
            ProcessingAttempt::create([
                'reimbursement_request_id' => $failed->id,
                'attempt' => $attempt,
                'status' => AttemptStatus::Failed,
                'error_message' => 'Falha técnica de demonstração',
                'started_at' => now()->subMinutes(10 - $attempt),
                'finished_at' => now()->subMinutes(10 - $attempt),
            ]);
        }
    }

    private function user(string $name, string $email, string $cpf): User
    {
        return User::firstOrCreate(['email' => $email], [
            'name' => $name,
            'cpf' => $cpf,
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
        ]);
    }

    /** @param list<array{0:string,1:string,2:int,3:string,4:string}> $expenses categoria, descrição, dias a partir de hoje, valor, comprovante */
    private function request(User $user, ?Department $department, string $justification, array $expenses): ReimbursementRequest
    {
        $request = ReimbursementRequest::create([
            'user_id' => $user->id,
            'department_id' => $department?->id,
            'justification' => $justification,
        ]);

        foreach ($expenses as [$category, $description, $days, $amount, $receipt]) {
            $request->expenses()->create([
                'category' => $category,
                'description' => $description,
                'expense_date' => now()->addDays($days)->toDateString(),
                'amount' => $amount,
                'receipt_number' => $receipt,
            ]);
        }

        return $request;
    }

    /** Cria a solicitação já processada, usando as mesmas regras do worker. */
    private function processed(User $user, Department $department, string $justification, array $expenses): ReimbursementRequest
    {
        $request = $this->request($user, $department, $justification, $expenses);
        $processedAt = now();
        $result = app(ExpenseAnalyzerService::class)->analyze($request->expenses, $processedAt);

        foreach ($request->expenses as $expense) {
            $expense->forceFill([
                'status' => $result->results[$expense->id]['status'],
                'rejection_reasons' => $result->results[$expense->id]['reasons'] ?: null,
            ])->save();
        }

        $request->forceFill([
            'total_requested' => $result->total_requested,
            'total_approved' => $result->total_approved,
            'total_rejected' => $result->total_rejected,
            'approved_count' => $result->approved_count,
            'rejected_count' => $result->rejected_count,
            'status' => RequestStatus::PROCESSED,
            'processed_at' => $processedAt,
        ])->save();

        ProcessingAttempt::create([
            'reimbursement_request_id' => $request->id,
            'attempt' => 1,
            'status' => AttemptStatus::Succeeded,
            'started_at' => $processedAt,
            'finished_at' => $processedAt,
        ]);

        return $request;
    }
}
