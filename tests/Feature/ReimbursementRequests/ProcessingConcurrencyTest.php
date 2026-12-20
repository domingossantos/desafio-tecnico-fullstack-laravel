<?php

use App\Enums\AttemptStatus;
use App\Enums\ExpenseResult;
use App\Enums\RequestStatus;
use App\Jobs\ProcessReimbursementRequest;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

uses(DatabaseTruncation::class);

/**
 * Ambiente explícito dos workers filhos: banco/cache/fila de teste derivados
 * da configuração atual, sem herdar o banco local `laravel`.
 *
 * @return array<string, string>
 */
function pcWorkerEnvironment(): array
{
    $connectionName = (string) config('database.default');
    $connection = (array) config("database.connections.{$connectionName}");
    $database = (string) ($connection['database'] ?? '');

    if ($database !== 'testing') {
        throw new RuntimeException("Teste de concorrência exige DB_DATABASE=testing; recebido: {$database}");
    }

    return [
        'APP_ENV' => 'testing',
        'APP_KEY' => (string) config('app.key'),
        'APP_DEBUG' => 'false',
        'APP_TIMEZONE' => (string) config('app.timezone'),
        'APP_LOCALE' => (string) config('app.locale'),
        'APP_FALLBACK_LOCALE' => (string) config('app.fallback_locale'),
        'DB_CONNECTION' => $connectionName,
        'DB_HOST' => (string) ($connection['host'] ?? ''),
        'DB_PORT' => (string) ($connection['port'] ?? ''),
        'DB_DATABASE' => $database,
        'DB_USERNAME' => (string) ($connection['username'] ?? ''),
        'DB_PASSWORD' => (string) ($connection['password'] ?? ''),
        'DB_URL' => '',
        'DB_SSLMODE' => (string) ($connection['sslmode'] ?? 'prefer'),
        'CACHE_STORE' => 'database',
        'CACHE_PREFIX' => (string) config('cache.prefix'),
        'QUEUE_CONNECTION' => 'database',
        'SESSION_DRIVER' => 'array',
        'LOG_CHANNEL' => 'null',
        'REIMBURSEMENT_SIMULATE_FAILURE' => 'false',
    ];
}

/**
 * @return list<string>
 */
function pcWorkerCommand(): array
{
    return [
        PHP_BINARY,
        base_path('artisan'),
        'queue:work',
        'database',
        '--once',
        '--sleep=0',
    ];
}

/**
 * @param  array<string, string>  $env
 */
function pcStartWorker(array $env): Process
{
    $process = new Process(pcWorkerCommand(), base_path(), $env);
    $process->setTimeout(30);
    $process->start();

    return $process;
}

/**
 * @param  array<string, string>  $env
 */
function pcRunWorkerOnce(array $env): Process
{
    $process = new Process(pcWorkerCommand(), base_path(), $env);
    $process->setTimeout(30);
    $process->run();

    return $process;
}

test('dois workers concorrentes processam jobs duplicados uma única vez com lock compartilhado', function () {
    config([
        'queue.default' => 'database',
        'cache.default' => 'database',
    ]);

    $env = pcWorkerEnvironment();

    try {
        $user = User::factory()->create();
        $request = ReimbursementRequest::factory()->forUser($user)->pending()->create([
            'requester_name' => 'Maria Souza',
            'cpf' => '52998224725',
            'email' => 'maria@example.com',
            'department' => 'Financeiro',
            'justification' => 'Viagem a trabalho.',
            'total_requested_cents' => 85000,
            'submitted_at' => now(),
        ]);

        foreach ([
            ['category' => 'food', 'description' => 'Almoço', 'spent_on' => '2026-12-10', 'amount' => '150,00', 'receipt_number' => 'REC-CONC-1', 'notes' => null],
            ['category' => 'lodging', 'description' => 'Hospedagem', 'spent_on' => '2026-12-10', 'amount' => '700,00', 'receipt_number' => 'REC-CONC-2', 'notes' => null],
        ] as $expense) {
            $request->expenses()->create($expense);
        }

        ProcessReimbursementRequest::dispatch($request->uuid);
        ProcessReimbursementRequest::dispatch($request->uuid);

        expect(DB::table('jobs')->count())->toBe(2)
            ->and(DB::table('failed_jobs')->count())->toBe(0);

        $workers = [pcStartWorker($env), pcStartWorker($env)];

        foreach ($workers as $worker) {
            $worker->wait();

            expect($worker->isSuccessful())->toBeTrue(
                'Worker falhou: '.$worker->getErrorOutput().$worker->getOutput(),
            );
        }

        // Se um dos workers encontrou o lock ocupado, o job duplicado ficou
        // liberado na fila: drena com worker real até jobs/cache ficarem limpos.
        $deadline = microtime(true) + 15;

        while (DB::table('jobs')->count() > 0 && microtime(true) < $deadline) {
            $availableAt = (int) DB::table('jobs')->min('available_at');

            if ($availableAt > time()) {
                usleep(200_000);

                continue;
            }

            $drain = pcRunWorkerOnce($env);

            expect($drain->isSuccessful())->toBeTrue(
                'Worker de drenagem falhou: '.$drain->getErrorOutput().$drain->getOutput(),
            );
        }

        $fresh = $request->fresh()->load('expenses', 'processingAttempts');
        $attempts = $fresh->processingAttempts->sortBy('attempt')->values();
        $byReceipt = $fresh->expenses->keyBy('receipt_number');

        expect($fresh->status)->toBe(RequestStatus::Processed)
            ->and($fresh->processed_at)->not->toBeNull()
            ->and($fresh->protocol)->not->toBeNull()
            ->and($fresh->total_requested_cents)->toBe(85000)
            ->and($fresh->total_approved_cents)->toBe(15000)
            ->and($fresh->total_rejected_cents)->toBe(70000)
            ->and($fresh->approved_count)->toBe(1)
            ->and($fresh->rejected_count)->toBe(1)
            ->and($fresh->expenses)->toHaveCount(2)
            ->and($byReceipt['REC-CONC-1']->result)->toBe(ExpenseResult::Approved)
            ->and($byReceipt['REC-CONC-2']->result)->toBe(ExpenseResult::Rejected)
            ->and($attempts)->toHaveCount(1)
            ->and($attempts[0]->attempt)->toBe(1)
            ->and($attempts[0]->status)->toBe(AttemptStatus::Succeeded)
            ->and($attempts[0]->finished_at)->not->toBeNull()
            ->and($attempts[0]->error)->toBeNull()
            ->and(DB::table('jobs')->count())->toBe(0)
            ->and(DB::table('failed_jobs')->count())->toBe(0)
            ->and(DB::table('cache_locks')->count())->toBe(0);
    } finally {
        DB::table('processing_attempts')->delete();
        DB::table('expenses')->delete();
        DB::table('reimbursement_requests')->delete();
        DB::table('users')->delete();
        DB::table('jobs')->delete();
        DB::table('failed_jobs')->delete();
        DB::table('cache_locks')->delete();
        DB::table('cache')->delete();
    }
});
