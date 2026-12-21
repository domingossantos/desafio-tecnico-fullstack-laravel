<?php

use App\DTOs\FalhaDefinitivaProcessamentoDTO;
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
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;

pest()->use(DatabaseTransactions::class);

function criarSolicitacaoParaObservabilidade(): SolicitacaoReembolso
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

/** @return array{fila: string, uuid: string} */
function enfileirarJobParaObservabilidade(SolicitacaoReembolso $solicitacao): array
{
    $fila = 'reembolsos-observabilidade-teste-'.$solicitacao->id;
    Bus::dispatch((new ProcessarSolicitacaoReembolso(
        $solicitacao->id,
        $solicitacao->ciclo_processamento,
    ))->onQueue($fila));
    $registro = DB::table('jobs')->where('queue', $fila)->sole();
    $payload = json_decode($registro->payload, true, flags: JSON_THROW_ON_ERROR);

    return ['fila' => $fila, 'uuid' => $payload['uuid']];
}

test('registra a falha técnica com os identificadores do Job e da tentativa sem expor dados pessoais no contexto', function () {
    $this->travelTo(Carbon::parse('2026-12-20 09:00:00', config('app.timezone')));
    $solicitacao = criarSolicitacaoParaObservabilidade();
    Event::listen('eloquent.updating: '.SolicitacaoReembolso::class, function (SolicitacaoReembolso $registro) use ($solicitacao): void {
        if ($registro->id === $solicitacao->id && $registro->situacao === SituacaoSolicitacao::PROCESSADA) {
            throw new RuntimeException('Falha simulada para CPF 52998224725.', 123);
        }
    });
    config(['logging.default' => 'null']);
    Event::fake([MessageLogged::class]);
    Exceptions::fake([RuntimeException::class]);
    $job = enfileirarJobParaObservabilidade($solicitacao);

    app('queue.worker')->runNextJob('database', $job['fila'], new WorkerOptions(sleep: 0, maxTries: 3));

    $tentativa = $solicitacao->tentativasProcessamento()->sole();
    expect($tentativa->situacao)->toBe(SituacaoTentativa::FALHA);
    expect($solicitacao->fresh()->situacao)->toBe(SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO);
    Event::assertDispatched(MessageLogged::class, function (MessageLogged $evento) use ($solicitacao, $tentativa, $job): bool {
        $contexto = $evento->context;

        return $evento->level === 'error'
            && $evento->message === 'Falha técnica no processamento da solicitação.'
            && $contexto['solicitacao_id'] === $solicitacao->id
            && $contexto['ciclo'] === 1
            && $contexto['job_uuid'] === $job['uuid']
            && $contexto['numero_reserva_fila'] === 1
            && $contexto['tentativa_id'] === $tentativa->id
            && $contexto['numero_tentativa'] === 1
            && $contexto['erro'] === RuntimeException::class
            && $contexto['codigo_erro'] === 123
            && $contexto['situacao_solicitacao'] === SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO->value
            && in_array('solicitacao:'.$solicitacao->id, $contexto['telescope'], true)
            && ! str_contains(json_encode($contexto, JSON_THROW_ON_ERROR), '52998224725');
    });
    Exceptions::assertReported(RuntimeException::class);
    $this->travelBack();
});

test('uma reserva expirada é retomada pela fila real registrando a interrupção e a conclusão no mesmo ciclo', function () {
    $this->travelTo(Carbon::parse('2026-12-20 09:00:00', config('app.timezone')));
    $solicitacao = criarSolicitacaoParaObservabilidade();
    $solicitacao->forceFill(['situacao' => SituacaoSolicitacao::PROCESSANDO])->save();
    $interrompida = TentativaProcessamento::factory()->for($solicitacao, 'solicitacaoReembolso')->create([
        'numero_tentativa' => 1,
        'data_referencia' => '2026-12-19',
        'iniciada_em' => '2026-12-19 23:59:00',
    ]);
    config(['logging.default' => 'null']);
    Event::fake([MessageLogged::class]);
    $job = enfileirarJobParaObservabilidade($solicitacao);
    DB::table('jobs')->where('queue', $job['fila'])->update([
        'attempts' => 1,
        'reserved_at' => now()->subSeconds(config('queue.connections.database.retry_after') + 1)->timestamp,
    ]);

    app('queue.worker')->runNextJob('database', $job['fila'], new WorkerOptions(sleep: 0, maxTries: 3));

    $this->assertDatabaseMissing('jobs', ['queue' => $job['fila']]);
    expect($interrompida->fresh()->situacao)->toBe(SituacaoTentativa::INTERROMPIDA);
    $concluida = $solicitacao->tentativasProcessamento()->where('numero_tentativa', 2)->sole();
    expect($concluida->situacao)->toBe(SituacaoTentativa::SUCESSO);
    expect($solicitacao->fresh()->situacao)->toBe(SituacaoSolicitacao::PROCESSADA);
    expect($solicitacao->despesas()->sole()->resultado)->toBe(ResultadoDespesa::REPROVADA);

    Event::assertDispatched(MessageLogged::class, fn (MessageLogged $evento): bool => $evento->level === 'warning'
        && $evento->message === 'Tentativa de processamento interrompida.'
        && $evento->context['tentativa_id'] === $interrompida->id
        && $evento->context['numero_tentativa'] === 1
        && $evento->context['job_uuid'] === $job['uuid']
        && $evento->context['numero_reserva_fila'] === 2
        && $evento->context['situacao_tentativa'] === SituacaoTentativa::INTERROMPIDA->value
    );
    Event::assertDispatched(MessageLogged::class, fn (MessageLogged $evento): bool => $evento->level === 'info'
        && $evento->message === 'Tentativa de processamento iniciada.'
        && $evento->context['tentativa_id'] === $concluida->id
        && $evento->context['numero_tentativa'] === 2
        && $evento->context['job_uuid'] === $job['uuid']
    );
    Event::assertDispatched(MessageLogged::class, fn (MessageLogged $evento): bool => $evento->level === 'info'
        && $evento->message === 'Processamento da solicitação concluído.'
        && $evento->context['tentativa_id'] === $concluida->id
        && $evento->context['situacao_solicitacao'] === SituacaoSolicitacao::PROCESSADA->value
    );
    $this->travelBack();
});

test('uma nova entrega durante uma tentativa em andamento é ignorada e registrada sem interromper a execução', function () {
    $solicitacao = criarSolicitacaoParaObservabilidade();
    $solicitacao->forceFill(['situacao' => SituacaoSolicitacao::PROCESSANDO])->save();
    $tentativa = TentativaProcessamento::factory()->for($solicitacao, 'solicitacaoReembolso')->create();
    config(['logging.default' => 'null']);
    Event::fake([MessageLogged::class]);
    $job = enfileirarJobParaObservabilidade($solicitacao);

    app('queue.worker')->runNextJob('database', $job['fila'], new WorkerOptions(sleep: 0, maxTries: 3));

    $this->assertDatabaseMissing('jobs', ['queue' => $job['fila']]);
    expect($solicitacao->fresh()->situacao)->toBe(SituacaoSolicitacao::PROCESSANDO);
    expect($solicitacao->tentativasProcessamento()->count())->toBe(1);
    expect($tentativa->fresh()->situacao)->toBe(SituacaoTentativa::EM_ANDAMENTO);
    Event::assertDispatched(MessageLogged::class, fn (MessageLogged $evento): bool => $evento->message === 'Entrega repetida ignorada durante o processamento.'
        && $evento->context['tentativa_id'] === $tentativa->id
        && $evento->context['job_uuid'] === $job['uuid']
    );
});

test('registra uma falha ao iniciar o processamento mesmo quando a tentativa não chegou a ser persistida', function () {
    $solicitacao = criarSolicitacaoParaObservabilidade();
    Event::listen('eloquent.creating: '.TentativaProcessamento::class, function (TentativaProcessamento $tentativa) use ($solicitacao): void {
        if ($tentativa->solicitacao_reembolso_id === $solicitacao->id) {
            throw new RuntimeException('Falha durante a criação da tentativa.');
        }
    });
    config(['logging.default' => 'null']);
    Event::fake([MessageLogged::class]);

    expect(fn () => app(ProcessamentoReembolsoService::class)->processar(new ProcessarSolicitacaoDTO(
        solicitacaoId: $solicitacao->id,
        cicloProcessamento: 1,
    )))->toThrow(RuntimeException::class, 'Falha durante a criação da tentativa.');

    expect($solicitacao->fresh()->situacao)->toBe(SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO);
    $this->assertDatabaseMissing('tentativas_processamento', ['solicitacao_reembolso_id' => $solicitacao->id]);
    Event::assertDispatched(MessageLogged::class, fn (MessageLogged $evento): bool => $evento->message === 'Falha técnica no processamento da solicitação.'
        && $evento->context['solicitacao_id'] === $solicitacao->id
        && $evento->context['tentativa_id'] === null
        && $evento->context['erro'] === RuntimeException::class
    );
});

test('o callback de uma reserva anterior preserva uma tentativa mais recente em andamento no mesmo ciclo', function () {
    $solicitacao = criarSolicitacaoParaObservabilidade();
    $solicitacao->forceFill(['situacao' => SituacaoSolicitacao::PROCESSANDO])->save();
    $tentativa = TentativaProcessamento::factory()->for($solicitacao, 'solicitacaoReembolso')->create(['numero_tentativa' => 2]);

    app(ProcessamentoReembolsoService::class)->encerrarPorFalha(new FalhaDefinitivaProcessamentoDTO(
        solicitacaoId: $solicitacao->id,
        cicloProcessamento: 1,
        erro: RuntimeException::class,
        numeroReservaFila: 1,
    ));

    expect($solicitacao->fresh()->situacao)->toBe(SituacaoSolicitacao::PROCESSANDO);
    expect($tentativa->fresh()->situacao)->toBe(SituacaoTentativa::EM_ANDAMENTO);
});
