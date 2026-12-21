<?php

use App\DTOs\ProcessarSolicitacaoDTO;
use App\Enums\EtapaSolicitacao;
use App\Enums\ResultadoDespesa;
use App\Enums\SituacaoSolicitacao;
use App\Enums\SituacaoTentativa;
use App\Jobs\ProcessarSolicitacaoReembolso;
use App\Models\Despesa;
use App\Models\SolicitacaoReembolso;
use App\Models\TentativaProcessamento;
use App\Services\ProcessamentoReembolsoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;

pest()->use(DatabaseTransactions::class);

function criarSolicitacaoParaTentativas(): SolicitacaoReembolso
{
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'situacao' => SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO,
        'etapa_atual' => EtapaSolicitacao::REVISAO,
        'ciclo_processamento' => 1,
        'enviada_em' => '2026-12-18 12:00:00',
        'total_solicitado_centavos' => 60000,
    ]);
    Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create([
        'valor_centavos' => 60000,
        'data_despesa' => '2026-12-18',
        'numero_comprovante' => 'A001',
    ]);

    return $solicitacao;
}

function enfileirarJobParaTentativas(SolicitacaoReembolso $solicitacao): string
{
    $fila = 'reembolsos-tentativas-teste-'.$solicitacao->id;
    Bus::dispatch((new ProcessarSolicitacaoReembolso(
        $solicitacao->id,
        $solicitacao->ciclo_processamento,
    ))->onQueue($fila));

    return $fila;
}

test('a fila respeita os intervalos de 10 e 30 segundos e encerra o ciclo após três falhas técnicas', function (bool $jobLegado) {
    $this->travelTo(Carbon::parse('2026-12-20 09:00:00', config('app.timezone')));
    $solicitacao = criarSolicitacaoParaTentativas();
    $despesa = $solicitacao->despesas()->sole();
    Event::listen('eloquent.updating: '.SolicitacaoReembolso::class, function (SolicitacaoReembolso $registro) use ($solicitacao): void {
        if ($registro->id === $solicitacao->id && $registro->situacao === SituacaoSolicitacao::PROCESSADA) {
            throw new RuntimeException('Falha técnica simulada.');
        }
    });
    Event::fake([JobFailed::class]);
    Exceptions::fake([RuntimeException::class]);
    $fila = enfileirarJobParaTentativas($solicitacao);
    $registro = DB::table('jobs')->where('queue', $fila)->sole();
    $payload = json_decode($registro->payload, true, flags: JSON_THROW_ON_ERROR);
    expect($payload['maxTries'])->toBe(3);
    expect($payload['backoff'])->toBe('10,30');
    expect($payload['timeout'])->toBe(60);

    if ($jobLegado) {
        $payload['maxTries'] = null;
        $payload['backoff'] = null;
        $payload['timeout'] = null;
        DB::table('jobs')->where('id', $registro->id)->update([
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
        ]);
    }

    $worker = app('queue.worker');
    $opcoes = $jobLegado
        ? new WorkerOptions(backoff: '10,30', sleep: 0, maxTries: 3)
        : new WorkerOptions(sleep: 0, maxTries: 1);
    $worker->runNextJob('database', $fila, $opcoes);

    $registro = DB::table('jobs')->where('queue', $fila)->sole();
    expect($registro->attempts)->toBe(1);
    expect($registro->available_at)->toBe(now()->timestamp + 10);
    expect($registro->reserved_at)->toBeNull();
    expect($solicitacao->fresh()->situacao)->toBe(SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO);

    $this->travel(9)->seconds();
    $worker->runNextJob('database', $fila, $opcoes);
    expect(DB::table('jobs')->where('queue', $fila)->sole()->attempts)->toBe(1);
    $this->travel(1)->seconds();
    $worker->runNextJob('database', $fila, $opcoes);

    $registro = DB::table('jobs')->where('queue', $fila)->sole();
    expect($registro->attempts)->toBe(2);
    expect($registro->available_at)->toBe(now()->timestamp + 30);
    expect($solicitacao->fresh()->situacao)->toBe(SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO);

    $this->travel(29)->seconds();
    $worker->runNextJob('database', $fila, $opcoes);
    expect(DB::table('jobs')->where('queue', $fila)->sole()->attempts)->toBe(2);
    $this->travel(1)->seconds();
    $worker->runNextJob('database', $fila, $opcoes);

    $this->assertDatabaseMissing('jobs', ['queue' => $fila]);
    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'situacao' => SituacaoSolicitacao::FALHA->value,
        'ciclo_processamento' => 1,
        'total_solicitado_centavos' => 60000,
        'total_aprovado_centavos' => null,
        'total_reprovado_centavos' => null,
        'quantidade_aprovada' => null,
        'quantidade_reprovada' => null,
        'concluida_em' => null,
    ]);
    $tentativas = $solicitacao->tentativasProcessamento()->orderBy('numero_tentativa')->get();
    expect($tentativas->pluck('numero_tentativa')->all())->toBe([1, 2, 3]);
    expect($tentativas->pluck('situacao')->all())->toBe([
        SituacaoTentativa::FALHA,
        SituacaoTentativa::FALHA,
        SituacaoTentativa::FALHA,
    ]);
    expect($tentativas->whereNull('finalizada_em'))->toBeEmpty();
    expect($despesa->fresh()->resultado)->toBeNull();
    $this->assertDatabaseMissing('motivos_reprovacao', ['despesa_id' => $despesa->id]);
    Event::assertDispatched(JobFailed::class, fn (JobFailed $evento): bool => $evento->job->getQueue() === $fila);
    Exceptions::assertReportedCount(3);
    $this->travelBack();
})->with([
    'configuração do Job atual' => [false],
    'configuração do worker para um payload anterior' => [true],
]);

test('uma nova tentativa automática bem-sucedida conclui a solicitação e encerra os retries', function () {
    $this->travelTo(Carbon::parse('2026-12-20 09:00:00', config('app.timezone')));
    $solicitacao = criarSolicitacaoParaTentativas();
    $despesa = $solicitacao->despesas()->sole();
    $falhar = true;
    Event::listen('eloquent.updating: '.SolicitacaoReembolso::class, function (SolicitacaoReembolso $registro) use ($solicitacao, &$falhar): void {
        if ($falhar && $registro->id === $solicitacao->id && $registro->situacao === SituacaoSolicitacao::PROCESSADA) {
            throw new RuntimeException('Falha recuperável simulada.');
        }
    });
    Exceptions::fake([RuntimeException::class]);
    $fila = enfileirarJobParaTentativas($solicitacao);
    $worker = app('queue.worker');
    $opcoes = new WorkerOptions(sleep: 0, maxTries: 1);
    $worker->runNextJob('database', $fila, $opcoes);

    $falhar = false;
    $this->travel(10)->seconds();
    $worker->runNextJob('database', $fila, $opcoes);

    $this->assertDatabaseMissing('jobs', ['queue' => $fila]);
    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'situacao' => SituacaoSolicitacao::PROCESSADA->value,
        'ciclo_processamento' => 1,
        'total_aprovado_centavos' => 0,
        'total_reprovado_centavos' => 60000,
        'quantidade_reprovada' => 1,
    ]);
    expect($solicitacao->tentativasProcessamento()->orderBy('numero_tentativa')->get()->pluck('situacao')->all())
        ->toBe([SituacaoTentativa::FALHA, SituacaoTentativa::SUCESSO]);
    expect($despesa->fresh()->resultado)->toBe(ResultadoDespesa::REPROVADA);
    expect($despesa->motivosReprovacao()->sole()->codigo)->toBe('valor_acima_limite');
    Exceptions::assertReportedCount(1);
    $this->travelBack();
});

test('uma reserva expirada após a terceira tentativa interrompida resulta em falha definitiva', function () {
    $this->travelTo(Carbon::parse('2026-12-20 09:00:00', config('app.timezone')));
    $solicitacao = criarSolicitacaoParaTentativas();
    $solicitacao->forceFill(['situacao' => SituacaoSolicitacao::PROCESSANDO])->save();

    foreach ([1, 2] as $numero) {
        TentativaProcessamento::factory()->for($solicitacao, 'solicitacaoReembolso')->create([
            'numero_tentativa' => $numero,
            'situacao' => SituacaoTentativa::FALHA,
            'data_referencia' => '2026-12-20',
            'iniciada_em' => '2026-12-20 08:55:00',
            'finalizada_em' => '2026-12-20 08:55:05',
            'erro' => RuntimeException::class,
        ]);
    }
    $interrompida = TentativaProcessamento::factory()->for($solicitacao, 'solicitacaoReembolso')->create([
        'numero_tentativa' => 3,
        'data_referencia' => '2026-12-20',
        'iniciada_em' => '2026-12-20 08:58:00',
    ]);
    $fila = enfileirarJobParaTentativas($solicitacao);
    DB::table('jobs')->where('queue', $fila)->update([
        'attempts' => 3,
        'reserved_at' => now()->subSeconds(config('queue.connections.database.retry_after') + 1)->timestamp,
    ]);
    config(['logging.default' => 'null']);
    Event::fake([JobFailed::class, MessageLogged::class]);
    Exceptions::fake([MaxAttemptsExceededException::class]);

    app('queue.worker')->runNextJob('database', $fila, new WorkerOptions(sleep: 0, maxTries: 1));

    $this->assertDatabaseMissing('jobs', ['queue' => $fila]);
    expect($solicitacao->fresh()->situacao)->toBe(SituacaoSolicitacao::FALHA);
    expect($solicitacao->tentativasProcessamento()->count())->toBe(3);
    $this->assertDatabaseHas('tentativas_processamento', [
        'id' => $interrompida->id,
        'situacao' => SituacaoTentativa::INTERROMPIDA->value,
        'finalizada_em' => '2026-12-20 09:00:00',
        'erro' => MaxAttemptsExceededException::class,
    ]);
    Event::assertDispatched(JobFailed::class, fn (JobFailed $evento): bool => $evento->exception instanceof MaxAttemptsExceededException);
    Event::assertDispatched(MessageLogged::class, fn (MessageLogged $evento): bool => $evento->level === 'error'
        && $evento->message === 'Ciclo de processamento encerrado com falha definitiva.'
        && $evento->context['solicitacao_id'] === $solicitacao->id
        && $evento->context['tentativa_id'] === $interrompida->id
        && $evento->context['numero_tentativa'] === 3
        && $evento->context['erro'] === MaxAttemptsExceededException::class
    );
    Exceptions::assertReported(MaxAttemptsExceededException::class);
    $this->travelBack();
});

test('uma entrega adicional não cria uma quarta tentativa quando o ciclo já consumiu o limite', function (bool $ultimaEmAndamento) {
    $solicitacao = criarSolicitacaoParaTentativas();
    if ($ultimaEmAndamento) {
        $solicitacao->forceFill(['situacao' => SituacaoSolicitacao::PROCESSANDO])->save();
    }

    foreach ([1, 2, 3] as $numero) {
        $emAndamento = $ultimaEmAndamento && $numero === 3;
        TentativaProcessamento::factory()->for($solicitacao, 'solicitacaoReembolso')->create([
            'numero_tentativa' => $numero,
            'situacao' => $emAndamento ? SituacaoTentativa::EM_ANDAMENTO : SituacaoTentativa::FALHA,
            'iniciada_em' => '2026-12-19 09:00:00',
            'data_referencia' => '2026-12-19',
            'finalizada_em' => $emAndamento ? null : '2026-12-19 09:00:05',
            'erro' => $emAndamento ? null : RuntimeException::class,
        ]);
    }

    app(ProcessamentoReembolsoService::class)->processar(new ProcessarSolicitacaoDTO($solicitacao->id, 1));

    expect($solicitacao->fresh()->situacao)->toBe(
        $ultimaEmAndamento ? SituacaoSolicitacao::PROCESSANDO : SituacaoSolicitacao::FALHA,
    );
    expect($solicitacao->tentativasProcessamento()->count())->toBe(3);
    expect($solicitacao->despesas()->sole()->resultado)->toBeNull();
})->with([
    'três tentativas finalizadas com falha' => [false],
    'terceira tentativa ainda em andamento' => [true],
]);

test('a falha definitiva de um Job antigo não encerra a tentativa de um novo ciclo', function () {
    $solicitacao = criarSolicitacaoParaTentativas();
    $solicitacao->forceFill([
        'situacao' => SituacaoSolicitacao::PROCESSANDO,
        'ciclo_processamento' => 2,
    ])->save();
    $tentativa = TentativaProcessamento::factory()->for($solicitacao, 'solicitacaoReembolso')->create(['ciclo' => 2]);

    (new ProcessarSolicitacaoReembolso($solicitacao->id, 1))->failed(new RuntimeException('Falha do ciclo anterior.'));

    expect($solicitacao->fresh()->situacao)->toBe(SituacaoSolicitacao::PROCESSANDO);
    expect($solicitacao->fresh()->ciclo_processamento)->toBe(2);
    expect($tentativa->fresh()->situacao)->toBe(SituacaoTentativa::EM_ANDAMENTO);
});

test('a falha definitiva de um Job repetido preserva um resultado já publicado', function () {
    $this->travelTo(Carbon::parse('2026-12-20 09:00:00', config('app.timezone')));
    $solicitacao = criarSolicitacaoParaTentativas();
    app(ProcessamentoReembolsoService::class)->processar(new ProcessarSolicitacaoDTO($solicitacao->id, 1));

    (new ProcessarSolicitacaoReembolso($solicitacao->id, 1))->failed(new RuntimeException('Falha de execução repetida.'));

    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'situacao' => SituacaoSolicitacao::PROCESSADA->value,
        'total_reprovado_centavos' => 60000,
        'concluida_em' => '2026-12-20 09:00:00',
    ]);
    expect($solicitacao->tentativasProcessamento()->sole()->situacao)->toBe(SituacaoTentativa::SUCESSO);
    $this->travelBack();
});

test('reprocessa manualmente e conclui uma solicitação que esgotou as três tentativas automáticas', function () {
    $this->travelTo(Carbon::parse('2026-12-20 09:00:00', config('app.timezone')));
    $solicitacao = criarSolicitacaoParaTentativas();
    $despesa = $solicitacao->despesas()->sole();
    $falhar = true;

    Event::listen('eloquent.updating: '.SolicitacaoReembolso::class, function (SolicitacaoReembolso $registro) use ($solicitacao, &$falhar): void {
        if ($falhar && $registro->id === $solicitacao->id && $registro->situacao === SituacaoSolicitacao::PROCESSADA) {
            throw new RuntimeException('Falha técnica simulada para homologação.');
        }
    });
    config(['logging.default' => 'null']);
    Exceptions::fake([RuntimeException::class]);
    $fila = enfileirarJobParaTentativas($solicitacao);
    $worker = app('queue.worker');
    $opcoes = new WorkerOptions(sleep: 0, maxTries: 3);

    $worker->runNextJob('database', $fila, $opcoes);
    $this->travel(10)->seconds();
    $worker->runNextJob('database', $fila, $opcoes);
    $this->travel(30)->seconds();
    $worker->runNextJob('database', $fila, $opcoes);

    expect($solicitacao->fresh()->situacao)->toBe(SituacaoSolicitacao::FALHA);
    expect($solicitacao->tentativasProcessamento()->where('ciclo', 1)->count())->toBe(3);
    expect($despesa->fresh()->resultado)->toBeNull();
    $this->assertDatabaseMissing('motivos_reprovacao', ['despesa_id' => $despesa->id]);
    $historico = $solicitacao->tentativasProcessamento()->orderBy('id')->get()->map->getAttributes()->all();

    $falhar = false;
    $ultimoJobId = DB::table('jobs')->max('id') ?? 0;
    $this->actingAs($solicitacao->usuario)
        ->post(route('solicitacoes.reprocessar', $solicitacao->protocolo), ['ciclo_processamento' => 1])
        ->assertRedirect(route('dashboard'));

    $registro = DB::table('jobs')->where('id', '>', $ultimoJobId)->sole();
    DB::table('jobs')->where('id', $registro->id)->update(['queue' => $fila]);
    $worker->runNextJob('database', $fila, $opcoes);

    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'situacao' => SituacaoSolicitacao::PROCESSADA->value,
        'ciclo_processamento' => 2,
        'total_solicitado_centavos' => 60000,
        'total_aprovado_centavos' => 0,
        'total_reprovado_centavos' => 60000,
        'quantidade_reprovada' => 1,
    ]);
    expect($solicitacao->tentativasProcessamento()->where('ciclo', 1)->orderBy('id')->get()->map->getAttributes()->all())->toBe($historico);
    $this->assertDatabaseHas('tentativas_processamento', [
        'solicitacao_reembolso_id' => $solicitacao->id,
        'ciclo' => 2,
        'numero_tentativa' => 1,
        'situacao' => SituacaoTentativa::SUCESSO->value,
    ]);
    expect($despesa->fresh()->resultado)->toBe(ResultadoDespesa::REPROVADA);
    expect($despesa->motivosReprovacao()->sole()->codigo)->toBe('valor_acima_limite');
    $this->assertDatabaseMissing('jobs', ['queue' => $fila]);
    Exceptions::assertReportedCount(3);
    $this->travelBack();
});
