<?php

use App\DTOs\ProcessarSolicitacaoDTO;
use App\Enums\CodigoMotivoReprovacao;
use App\Enums\EtapaSolicitacao;
use App\Enums\ResultadoDespesa;
use App\Enums\SituacaoSolicitacao;
use App\Enums\SituacaoTentativa;
use App\Models\CategoriaDespesa;
use App\Models\Despesa;
use App\Models\SolicitacaoReembolso;
use App\Models\TentativaProcessamento;
use App\Services\ProcessamentoReembolsoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

pest()->use(DatabaseTransactions::class);

function criarSolicitacaoAguardandoProcessamento(int $totalCentavos): SolicitacaoReembolso
{
    return SolicitacaoReembolso::factory()->create([
        'situacao' => SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO,
        'etapa_atual' => EtapaSolicitacao::REVISAO,
        'ciclo_processamento' => 1,
        'enviada_em' => '2026-12-18 12:00:00',
        'total_solicitado_centavos' => $totalCentavos,
    ]);
}

test('consome o Job da fila real e publica os resultados e totais do exemplo do desafio', function () {
    $this->travelTo(Carbon::parse('2026-12-20 09:00:00', config('app.timezone')));
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'etapa_atual' => EtapaSolicitacao::REVISAO,
        'cpf' => '52998224725',
    ]);
    $categoria = CategoriaDespesa::factory()->create();
    $despesas = [];

    foreach ([15000, 25000, 70000, 25000] as $indice => $valor) {
        $despesas[] = Despesa::factory()
            ->for($solicitacao, 'solicitacaoReembolso')
            ->for($categoria, 'categoria')
            ->create([
                'valor_centavos' => $valor,
                'data_despesa' => '2026-12-19',
                'numero_comprovante' => 'A00'.$indice,
            ]);
    }

    $ultimoJobId = DB::table('jobs')->max('id') ?? 0;
    $this->actingAs($solicitacao->usuario)
        ->post(route('solicitacoes.confirmar', $solicitacao->protocolo))
        ->assertRedirect(route('dashboard'));

    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'situacao' => SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO->value,
        'total_solicitado_centavos' => 135000,
        'total_aprovado_centavos' => null,
    ]);
    expect($solicitacao->despesas()->whereNull('resultado')->count())->toBe(4);
    $this->assertDatabaseMissing('tentativas_processamento', ['solicitacao_reembolso_id' => $solicitacao->id]);
    $registro = DB::table('jobs')->where('id', '>', $ultimoJobId)->sole();
    expect($registro->queue)->toBe('reembolsos');

    $situacoesDuranteAnalise = [];
    Event::listen('eloquent.retrieved: '.Despesa::class, function (Despesa $despesa) use ($solicitacao, &$situacoesDuranteAnalise): void {
        if ($despesa->solicitacao_reembolso_id === $solicitacao->id) {
            $situacoesDuranteAnalise[] = DB::table('solicitacoes_reembolso')->where('id', $solicitacao->id)->value('situacao');
        }
    });

    // Isola apenas o Job criado pelo teste, inclusive se a base contiver outros Jobs.
    $fila = 'reembolsos-teste-'.$solicitacao->id;
    DB::table('jobs')->where('id', $registro->id)->update(['queue' => $fila]);
    app('queue.worker')->runNextJob('database', $fila, new WorkerOptions(sleep: 0, maxTries: 3));

    expect($situacoesDuranteAnalise)->not->toBeEmpty();
    expect(array_values(array_unique($situacoesDuranteAnalise)))->toBe([SituacaoSolicitacao::PROCESSANDO->value]);
    $this->assertDatabaseMissing('jobs', ['id' => $registro->id]);
    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'situacao' => SituacaoSolicitacao::PROCESSADA->value,
        'ciclo_processamento' => 1,
        'total_solicitado_centavos' => 135000,
        'total_aprovado_centavos' => 65000,
        'total_reprovado_centavos' => 70000,
        'quantidade_aprovada' => 3,
        'quantidade_reprovada' => 1,
        'concluida_em' => '2026-12-20 09:00:00',
    ]);
    expect($solicitacao->despesas()->orderBy('id')->get()->pluck('resultado')->all())->toBe([
        ResultadoDespesa::APROVADA,
        ResultadoDespesa::APROVADA,
        ResultadoDespesa::REPROVADA,
        ResultadoDespesa::APROVADA,
    ]);
    $this->assertDatabaseHas('motivos_reprovacao', [
        'despesa_id' => $despesas[2]->id,
        'codigo' => CodigoMotivoReprovacao::VALOR_ACIMA_LIMITE->value,
        'mensagem' => 'Valor superior ao limite de R$ 500,00.',
    ]);
    expect($despesas[2]->motivosReprovacao()->count())->toBe(1);
    foreach ([$despesas[0], $despesas[1], $despesas[3]] as $aprovada) {
        $this->assertDatabaseMissing('motivos_reprovacao', ['despesa_id' => $aprovada->id]);
    }

    $tentativa = $solicitacao->tentativasProcessamento()->sole();
    expect($tentativa->situacao)->toBe(SituacaoTentativa::SUCESSO);
    expect($tentativa->ciclo)->toBe(1);
    expect($tentativa->numero_tentativa)->toBe(1);
    expect($tentativa->data_referencia->toDateString())->toBe('2026-12-20');
    expect($tentativa->finalizada_em->toDateTimeString())->toBe('2026-12-20 09:00:00');
    $this->travelBack();
});

test('consolida todas as despesas reprovadas contando cada despesa apenas uma vez', function () {
    $this->travelTo(Carbon::parse('2026-12-20 09:00:00', config('app.timezone')));
    $solicitacao = criarSolicitacaoAguardandoProcessamento(58001);
    $despesa = Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create([
        'valor_centavos' => 50001,
        'data_despesa' => '2026-12-21',
        'numero_comprovante' => 'A01',
    ]);
    $outraDespesa = Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create([
        'valor_centavos' => 8000,
        'data_despesa' => '2026-12-20',
        'numero_comprovante' => 'A01',
    ]);

    app(ProcessamentoReembolsoService::class)->processar(new ProcessarSolicitacaoDTO($solicitacao->id, 1));

    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'situacao' => SituacaoSolicitacao::PROCESSADA->value,
        'total_solicitado_centavos' => 58001,
        'total_aprovado_centavos' => 0,
        'total_reprovado_centavos' => 58001,
        'quantidade_aprovada' => 0,
        'quantidade_reprovada' => 2,
    ]);
    expect($despesa->fresh()->resultado)->toBe(ResultadoDespesa::REPROVADA);
    expect($despesa->motivosReprovacao()->orderBy('id')->pluck('codigo')->all())->toBe([
        'valor_acima_limite',
        'data_futura',
        'comprovante_duplicado',
    ]);
    expect($outraDespesa->fresh()->resultado)->toBe(ResultadoDespesa::REPROVADA);
    expect($outraDespesa->motivosReprovacao()->sole()->codigo)->toBe('comprovante_duplicado');
    $this->travelBack();
});

test('consolida despesas aprovadas com valores fracionários e mantém o grupo reprovado zerado', function () {
    $this->travelTo(Carbon::parse('2026-12-20 09:00:00', config('app.timezone')));
    $solicitacao = criarSolicitacaoAguardandoProcessamento(30);
    $categoria = CategoriaDespesa::factory()->create();
    foreach ([10, 20] as $valor) {
        Despesa::factory()
            ->for($solicitacao, 'solicitacaoReembolso')
            ->for($categoria, 'categoria')
            ->create([
                'valor_centavos' => $valor,
                'data_despesa' => '2026-12-18',
                'numero_comprovante' => 'A'.$valor,
            ]);
    }

    app(ProcessamentoReembolsoService::class)->processar(new ProcessarSolicitacaoDTO($solicitacao->id, 1));

    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'situacao' => SituacaoSolicitacao::PROCESSADA->value,
        'total_solicitado_centavos' => 30,
        'total_aprovado_centavos' => 30,
        'total_reprovado_centavos' => 0,
        'quantidade_aprovada' => 2,
        'quantidade_reprovada' => 0,
    ]);
    expect($solicitacao->despesas()->where('resultado', ResultadoDespesa::APROVADA->value)->count())->toBe(2);
    $this->travelBack();
});

test('ignora a repetição do Job depois que a análise foi concluída', function () {
    $this->travelTo(Carbon::parse('2026-12-20 09:00:00', config('app.timezone')));
    $solicitacao = criarSolicitacaoAguardandoProcessamento(1000);
    $despesa = Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create([
        'valor_centavos' => 1000,
        'data_despesa' => '2026-12-21',
    ]);
    $dados = new ProcessarSolicitacaoDTO($solicitacao->id, 1);
    $service = app(ProcessamentoReembolsoService::class);
    $service->processar($dados);

    $this->travel(2)->days();
    $service->processar($dados);

    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'situacao' => SituacaoSolicitacao::PROCESSADA->value,
        'total_reprovado_centavos' => 1000,
        'concluida_em' => '2026-12-20 09:00:00',
    ]);
    expect($solicitacao->tentativasProcessamento()->count())->toBe(1);
    expect($despesa->fresh()->resultado)->toBe(ResultadoDespesa::REPROVADA);
    expect($despesa->motivosReprovacao()->sole()->codigo)->toBe('data_futura');
    $this->travelBack();
});

test('ignora Jobs de ciclos obsoletos, solicitações excluídas ou situações inelegíveis', function (SituacaoSolicitacao $situacao, int $ciclo, int $cicloJob) {
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'situacao' => $situacao,
        'ciclo_processamento' => $ciclo,
    ]);
    $despesa = Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create();
    $solicitacaoExcluida = criarSolicitacaoAguardandoProcessamento(1000);
    $solicitacaoExcluida->delete();
    $service = app(ProcessamentoReembolsoService::class);

    $service->processar(new ProcessarSolicitacaoDTO($solicitacao->id, $cicloJob));
    $service->processar(new ProcessarSolicitacaoDTO($solicitacaoExcluida->id, 1));

    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'situacao' => $situacao->value,
        'ciclo_processamento' => $ciclo,
    ]);
    expect($despesa->fresh()->resultado)->toBeNull();
    $this->assertDatabaseMissing('tentativas_processamento', ['solicitacao_reembolso_id' => $solicitacao->id]);
    $this->assertDatabaseMissing('tentativas_processamento', ['solicitacao_reembolso_id' => $solicitacaoExcluida->id]);
})->with([
    'ciclo anterior' => [SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO, 2, 1],
    'rascunho' => [SituacaoSolicitacao::RASCUNHO, 0, 0],
    'falha definitiva' => [SituacaoSolicitacao::FALHA, 1, 1],
]);

test('reverte toda a publicação quando ocorre uma falha técnica e permite uma nova tentativa', function () {
    $this->travelTo(Carbon::parse('2026-12-20 09:00:00', config('app.timezone')));
    $solicitacao = criarSolicitacaoAguardandoProcessamento(60000);
    $despesa = Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create([
        'valor_centavos' => 60000,
        'data_despesa' => '2026-12-18',
    ]);
    $falhar = true;
    Event::listen('eloquent.updating: '.SolicitacaoReembolso::class, function (SolicitacaoReembolso $registro) use ($solicitacao, &$falhar): void {
        if ($falhar && $registro->id === $solicitacao->id && $registro->situacao === SituacaoSolicitacao::PROCESSADA) {
            throw new RuntimeException('Falha durante a publicação.');
        }
    });
    $dados = new ProcessarSolicitacaoDTO($solicitacao->id, 1);
    $service = app(ProcessamentoReembolsoService::class);

    expect(fn () => $service->processar($dados))->toThrow(RuntimeException::class, 'Falha durante a publicação.');

    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'situacao' => SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO->value,
        'total_solicitado_centavos' => 60000,
        'total_aprovado_centavos' => null,
        'total_reprovado_centavos' => null,
        'quantidade_aprovada' => null,
        'quantidade_reprovada' => null,
        'concluida_em' => null,
    ]);
    expect($despesa->fresh()->resultado)->toBeNull();
    $this->assertDatabaseMissing('motivos_reprovacao', ['despesa_id' => $despesa->id]);
    $this->assertDatabaseHas('tentativas_processamento', [
        'solicitacao_reembolso_id' => $solicitacao->id,
        'ciclo' => 1,
        'numero_tentativa' => 1,
        'situacao' => SituacaoTentativa::FALHA->value,
        'erro' => RuntimeException::class,
    ]);

    $falhar = false;
    $service->processar($dados);

    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'situacao' => SituacaoSolicitacao::PROCESSADA->value,
        'total_reprovado_centavos' => 60000,
    ]);
    expect($solicitacao->tentativasProcessamento()->orderBy('numero_tentativa')->get()->pluck('situacao')->all())
        ->toBe([SituacaoTentativa::FALHA, SituacaoTentativa::SUCESSO]);
    expect($despesa->motivosReprovacao()->sole()->codigo)->toBe('valor_acima_limite');
    $this->travelBack();
});

test('retoma uma solicitação cuja tentativa anterior ficou interrompida', function () {
    $this->travelTo(Carbon::parse('2026-12-20 09:00:00', config('app.timezone')));
    $solicitacao = criarSolicitacaoAguardandoProcessamento(1000);
    $solicitacao->forceFill(['situacao' => SituacaoSolicitacao::PROCESSANDO])->save();
    $tentativa = TentativaProcessamento::factory()->for($solicitacao, 'solicitacaoReembolso')->create([
        'data_referencia' => '2026-12-19',
        'iniciada_em' => '2026-12-19 23:59:00',
    ]);
    $despesa = Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create([
        'valor_centavos' => 1000,
        'data_despesa' => '2026-12-20',
    ]);

    app(ProcessamentoReembolsoService::class)->processar(new ProcessarSolicitacaoDTO($solicitacao->id, 1));

    expect($tentativa->fresh()->situacao)->toBe(SituacaoTentativa::INTERROMPIDA);
    $this->assertDatabaseHas('tentativas_processamento', [
        'solicitacao_reembolso_id' => $solicitacao->id,
        'ciclo' => 1,
        'numero_tentativa' => 2,
        'situacao' => SituacaoTentativa::SUCESSO->value,
        'data_referencia' => '2026-12-20',
    ]);
    expect($despesa->fresh()->resultado)->toBe(ResultadoDespesa::APROVADA);
    expect($solicitacao->fresh()->situacao)->toBe(SituacaoSolicitacao::PROCESSADA);
    $this->travelBack();
});
