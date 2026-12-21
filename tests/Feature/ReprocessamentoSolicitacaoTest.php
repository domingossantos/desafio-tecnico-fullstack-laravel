<?php

use App\DTOs\ReprocessarSolicitacaoDTO;
use App\Enums\EtapaSolicitacao;
use App\Enums\ResultadoDespesa;
use App\Enums\SituacaoSolicitacao;
use App\Enums\SituacaoTentativa;
use App\Jobs\ProcessarSolicitacaoReembolso;
use App\Models\Despesa;
use App\Models\MotivoReprovacao;
use App\Models\SolicitacaoReembolso;
use App\Models\TentativaProcessamento;
use App\Models\User;
use App\Services\SolicitacaoReembolsoService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Queue\Events\JobQueued;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

pest()->use(DatabaseTransactions::class);

function criarSolicitacaoEmFalhaParaReprocessar(array $atributos = []): SolicitacaoReembolso
{
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'situacao' => SituacaoSolicitacao::FALHA,
        'etapa_atual' => EtapaSolicitacao::REVISAO,
        'ciclo_processamento' => 1,
        'enviada_em' => '2026-12-18 12:00:00',
        'cpf' => '52998224725',
        'total_solicitado_centavos' => 1000,
        ...$atributos,
    ]);
    Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create([
        'valor_centavos' => 1000,
        'data_despesa' => '2026-12-19',
        'numero_comprovante' => 'A001',
    ]);

    for ($numero = 1; $numero <= 3; $numero++) {
        TentativaProcessamento::factory()->for($solicitacao, 'solicitacaoReembolso')->create([
            'ciclo' => 1,
            'numero_tentativa' => $numero,
            'situacao' => SituacaoTentativa::FALHA,
            'data_referencia' => '2026-12-18',
            'iniciada_em' => '2026-12-18 12:00:00',
            'finalizada_em' => '2026-12-18 12:00:05',
            'erro' => RuntimeException::class,
        ]);
    }

    return $solicitacao->refresh();
}

test('reprocessa pelos detalhes e permanece na solicitação com o novo ciclo e a situação atualizada', function () {
    $solicitacao = criarSolicitacaoEmFalhaParaReprocessar();
    $urlDetalhes = route('solicitacoes.detalhes', $solicitacao->protocolo);
    $urlListagem = route('dashboard', ['situacao' => 'falha']);
    $mensagem = 'Solicitação reenviada com sucesso. Aguarde o processamento.';
    $this->actingAs($solicitacao->usuario)->get($urlListagem)->assertOk();
    $this->get($urlDetalhes)->assertOk();

    $this->from($urlDetalhes)->post(route('solicitacoes.reprocessar', $solicitacao->protocolo), [
        'ciclo_processamento' => 1,
        'retornar_aos_detalhes' => true,
    ])->assertRedirect($urlDetalhes)
        ->assertSessionHas('mensagem_confirmacao', $mensagem);

    $this->get($urlDetalhes)->assertInertia(fn (Assert $pagina) => $pagina
        ->component('solicitacoes/detalhes')
        ->where('solicitacao.protocolo', $solicitacao->protocolo)
        ->where('solicitacao.situacao', 'aguardando_processamento')
        ->where('solicitacao.ciclo_processamento', 2)
        ->where('mensagemConfirmacao', $mensagem));

    $this->get(route('dashboard'))->assertRedirect($urlListagem);
});

test('mantém os filtros e a mensagem de confirmação ao reprocessar e ajusta a página quando o registro sai do resultado', function () {
    $solicitacao = criarSolicitacaoEmFalhaParaReprocessar();
    $solicitacao->forceFill([
        'nome_solicitante' => 'Mariana Souza',
        'created_at' => '2026-12-19 09:00:00',
    ])->save();
    SolicitacaoReembolso::factory()->count(15)->for($solicitacao->usuario, 'usuario')->create([
        'nome_solicitante' => 'Mariana Souza',
        'situacao' => SituacaoSolicitacao::FALHA,
        'created_at' => '2026-12-20 09:00:00',
    ]);
    $filtros = ['nome_solicitante' => 'souza', 'situacao' => 'falha', 'inicio' => '2026-12-19', 'fim' => '2026-12-20'];
    $urlFiltrada = route('dashboard', [...$filtros, 'pagina' => 2]);
    $urlAjustada = route('dashboard', [...$filtros, 'pagina' => 1]);
    $mensagem = 'Solicitação reenviada com sucesso. Aguarde o processamento.';

    $this->actingAs($solicitacao->usuario)->get($urlFiltrada)
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('solicitacoes.0.protocolo', $solicitacao->protocolo)
            ->where('paginacao.pagina_atual', 2));

    $this->from($urlFiltrada)->post(route('solicitacoes.reprocessar', $solicitacao->protocolo), [
        'ciclo_processamento' => 1,
    ])->assertRedirect(route('dashboard'));

    $this->get(route('dashboard'))->assertRedirect($urlFiltrada);
    $this->get($urlFiltrada)->assertRedirect($urlAjustada);
    $this->get($urlAjustada)->assertInertia(fn (Assert $pagina) => $pagina
        ->where('filtros', ['protocolo' => '', ...$filtros])
        ->where('paginacao.pagina_atual', 1)
        ->where('paginacao.total_registros', 15)
        ->where('mensagemConfirmacao', $mensagem));
});

test('reprocessa pelo endpoint e conclui um novo ciclo pela fila real preservando os dados enviados e o histórico', function () {
    $this->travelTo(Carbon::parse('2026-12-20 09:00:00', config('app.timezone')));
    $solicitacao = criarSolicitacaoEmFalhaParaReprocessar();
    $despesa = $solicitacao->despesas()->sole();
    $historico = $solicitacao->tentativasProcessamento()->orderBy('id')->get()->map->getAttributes()->all();
    $ultimoJobId = DB::table('jobs')->max('id') ?? 0;

    $this->actingAs($solicitacao->usuario)->post(route('solicitacoes.reprocessar', $solicitacao->protocolo), [
        'ciclo_processamento' => 1,
        'protocolo' => (string) Str::ulid(),
    ])->assertRedirect(route('dashboard'))
        ->assertSessionHas('mensagem_confirmacao', 'Solicitação reenviada com sucesso. Aguarde o processamento.');

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('dashboard')
            ->where('mensagemConfirmacao', 'Solicitação reenviada com sucesso. Aguarde o processamento.')
            ->where('solicitacoes.0.protocolo', $solicitacao->protocolo)
            ->where('solicitacoes.0.ciclo_processamento', 2)
            ->where('solicitacoes.0.situacao', SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO->value)
        );

    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'protocolo' => $solicitacao->protocolo,
        'usuario_id' => $solicitacao->usuario_id,
        'nome_solicitante' => $solicitacao->nome_solicitante,
        'cpf' => $solicitacao->cpf,
        'email' => $solicitacao->email,
        'departamento' => $solicitacao->departamento,
        'justificativa' => $solicitacao->justificativa,
        'enviada_em' => '2026-12-18 12:00:00',
        'etapa_atual' => EtapaSolicitacao::REVISAO->value,
        'situacao' => SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO->value,
        'ciclo_processamento' => 2,
        'total_solicitado_centavos' => 1000,
        'total_aprovado_centavos' => null,
        'total_reprovado_centavos' => null,
        'concluida_em' => null,
    ]);
    expect($solicitacao->despesas()->sole()->getAttributes())->toBe($despesa->getAttributes());
    expect($solicitacao->tentativasProcessamento()->orderBy('id')->get()->map->getAttributes()->all())->toBe($historico);

    $registro = DB::table('jobs')->where('id', '>', $ultimoJobId)->sole();
    expect($registro->queue)->toBe('reembolsos');
    $payload = json_decode($registro->payload, true, flags: JSON_THROW_ON_ERROR);
    expect($payload['displayName'])->toBe(ProcessarSolicitacaoReembolso::class);
    $job = unserialize($payload['data']['command'], ['allowed_classes' => [ProcessarSolicitacaoReembolso::class]]);
    expect($job->solicitacaoId)->toBe($solicitacao->id);
    expect($job->cicloProcessamento)->toBe(2);

    config(['logging.default' => 'null']);
    $fila = 'reembolsos-reprocessamento-teste-'.$solicitacao->id;
    DB::table('jobs')->where('id', $registro->id)->update(['queue' => $fila]);
    app('queue.worker')->runNextJob('database', $fila, new WorkerOptions(sleep: 0, maxTries: 3));

    $this->assertDatabaseMissing('jobs', ['id' => $registro->id]);
    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'situacao' => SituacaoSolicitacao::PROCESSADA->value,
        'ciclo_processamento' => 2,
        'total_aprovado_centavos' => 1000,
        'total_reprovado_centavos' => 0,
        'quantidade_aprovada' => 1,
    ]);
    $this->assertDatabaseHas('tentativas_processamento', [
        'solicitacao_reembolso_id' => $solicitacao->id,
        'ciclo' => 2,
        'numero_tentativa' => 1,
        'situacao' => SituacaoTentativa::SUCESSO->value,
        'data_referencia' => '2026-12-20',
    ]);
    expect($solicitacao->tentativasProcessamento()->where('ciclo', 1)->orderBy('id')->get()->map->getAttributes()->all())->toBe($historico);
    expect($despesa->fresh()->resultado)->toBe(ResultadoDespesa::APROVADA);
    $this->travelBack();
});

test('repetir o pedido de um ciclo anterior não inicia outro ciclo mesmo se a nova análise já tiver falhado', function () {
    $solicitacao = criarSolicitacaoEmFalhaParaReprocessar();
    $rota = route('solicitacoes.reprocessar', $solicitacao->protocolo);
    $quantidadeJobs = DB::table('jobs')->count();

    $this->actingAs($solicitacao->usuario)->post($rota, ['ciclo_processamento' => 1])
        ->assertRedirect(route('dashboard'));
    $this->post($rota, ['ciclo_processamento' => 1])->assertSessionHasErrors('reprocessamento');

    $solicitacao->refresh()->forceFill(['situacao' => SituacaoSolicitacao::FALHA])->save();
    $this->post($rota, ['ciclo_processamento' => 1])->assertSessionHasErrors('reprocessamento');

    $this->assertDatabaseCount('jobs', $quantidadeJobs + 1);
    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'ciclo_processamento' => 2,
        'situacao' => SituacaoSolicitacao::FALHA->value,
    ]);

    $this->post($rota, ['ciclo_processamento' => 2])->assertRedirect(route('dashboard'));

    $this->assertDatabaseCount('jobs', $quantidadeJobs + 2);
    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'ciclo_processamento' => 3,
        'situacao' => SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO->value,
    ]);
});

test('protege o reprocessamento contra visitantes e usuários que não são titulares', function () {
    $solicitacao = criarSolicitacaoEmFalhaParaReprocessar();
    $outroUsuario = User::factory()->create();
    $rota = route('solicitacoes.reprocessar', $solicitacao->protocolo);
    $quantidadeJobs = DB::table('jobs')->count();

    $this->post($rota, ['ciclo_processamento' => 1])->assertRedirect(route('login'));
    $this->actingAs($outroUsuario)
        ->post($rota, ['ciclo_processamento' => 1])
        ->assertNotFound();

    expect(fn () => app(SolicitacaoReembolsoService::class)->reprocessar(
        new ReprocessarSolicitacaoDTO($solicitacao->usuario_id, $solicitacao->protocolo, 1),
    ))->toThrow(AuthorizationException::class);

    $this->assertDatabaseCount('jobs', $quantidadeJobs);
    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'situacao' => SituacaoSolicitacao::FALHA->value,
        'ciclo_processamento' => 1,
    ]);
});

test('rejeita o reprocessamento de uma solicitação que não está em falha', function (SituacaoSolicitacao $situacao) {
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'situacao' => $situacao,
        'ciclo_processamento' => 1,
    ]);
    $quantidadeJobs = DB::table('jobs')->count();

    $this->actingAs($solicitacao->usuario)
        ->from(route('dashboard'))
        ->post(route('solicitacoes.reprocessar', $solicitacao->protocolo), ['ciclo_processamento' => 1])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasErrors('reprocessamento');

    $this->assertDatabaseCount('jobs', $quantidadeJobs);
    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'situacao' => $situacao->value,
        'ciclo_processamento' => 1,
    ]);
})->with([
    SituacaoSolicitacao::RASCUNHO,
    SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO,
    SituacaoSolicitacao::PROCESSANDO,
    SituacaoSolicitacao::PROCESSADA,
]);

test('exige um número válido de ciclo de processamento na requisição', function (mixed $ciclo) {
    $solicitacao = criarSolicitacaoEmFalhaParaReprocessar();
    $quantidadeJobs = DB::table('jobs')->count();

    $this->actingAs($solicitacao->usuario)
        ->post(route('solicitacoes.reprocessar', $solicitacao->protocolo), ['ciclo_processamento' => $ciclo])
        ->assertSessionHasErrors('ciclo_processamento');

    $this->assertDatabaseCount('jobs', $quantidadeJobs);
    expect($solicitacao->fresh()->situacao)->toBe(SituacaoSolicitacao::FALHA);
})->with([null, 0, 'abc', 1.5]);

test('elimina resultados residuais de uma análise falha ao enfileirar um novo ciclo', function () {
    $solicitacao = criarSolicitacaoEmFalhaParaReprocessar();
    $despesa = $solicitacao->despesas()->sole();
    $despesa->forceFill(['resultado' => ResultadoDespesa::REPROVADA])->save();
    $motivo = MotivoReprovacao::factory()->for($despesa, 'despesa')->create();
    $solicitacao->forceFill([
        'total_aprovado_centavos' => 0,
        'total_reprovado_centavos' => 1000,
        'quantidade_aprovada' => 0,
        'quantidade_reprovada' => 1,
        'concluida_em' => '2026-12-18 12:00:05',
    ])->save();

    $this->actingAs($solicitacao->usuario)
        ->post(route('solicitacoes.reprocessar', $solicitacao->protocolo), ['ciclo_processamento' => 1])
        ->assertRedirect(route('dashboard'));

    expect($despesa->fresh()->resultado)->toBeNull();
    $this->assertModelMissing($motivo);
    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'ciclo_processamento' => 2,
        'total_solicitado_centavos' => 1000,
        'total_aprovado_centavos' => null,
        'total_reprovado_centavos' => null,
        'quantidade_aprovada' => null,
        'quantidade_reprovada' => null,
        'concluida_em' => null,
    ]);
    expect($solicitacao->tentativasProcessamento()->count())->toBe(3);
});

test('reverte a criação do novo ciclo quando o registro do Job falha', function () {
    $solicitacao = criarSolicitacaoEmFalhaParaReprocessar();
    $despesa = $solicitacao->despesas()->sole();
    $despesa->forceFill(['resultado' => ResultadoDespesa::REPROVADA])->save();
    $motivo = MotivoReprovacao::factory()->for($despesa, 'despesa')->create();
    $quantidadeJobs = DB::table('jobs')->count();
    $this->actingAs($solicitacao->usuario);
    Event::listen(JobQueued::class, function (JobQueued $evento): void {
        if ($evento->job instanceof ProcessarSolicitacaoReembolso) {
            throw new RuntimeException('Falha ao reenfileirar a solicitação.');
        }
    });

    expect(fn () => app(SolicitacaoReembolsoService::class)->reprocessar(
        new ReprocessarSolicitacaoDTO($solicitacao->usuario_id, $solicitacao->protocolo, 1),
    ))->toThrow(RuntimeException::class, 'Falha ao reenfileirar a solicitação.');

    $this->assertDatabaseCount('jobs', $quantidadeJobs);
    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'situacao' => SituacaoSolicitacao::FALHA->value,
        'ciclo_processamento' => 1,
        'enviada_em' => '2026-12-18 12:00:00',
    ]);
    expect($despesa->fresh()->resultado)->toBe(ResultadoDespesa::REPROVADA);
    $this->assertModelExists($motivo);
    expect($solicitacao->tentativasProcessamento()->count())->toBe(3);
});

test('reprocessa as solicitações selecionadas em lote, preservando os filtros e o histórico', function () {
    $primeira = criarSolicitacaoEmFalhaParaReprocessar();
    $segunda = criarSolicitacaoEmFalhaParaReprocessar(['usuario_id' => $primeira->usuario_id]);
    $naoSelecionada = criarSolicitacaoEmFalhaParaReprocessar(['usuario_id' => $primeira->usuario_id]);
    $ultimoJobId = DB::table('jobs')->max('id') ?? 0;
    $mensagem = '2 solicitações reenviadas com sucesso. Aguarde o processamento.';
    $urlFiltrada = route('dashboard', ['situacao' => 'falha']);
    $this->actingAs($primeira->usuario)->get($urlFiltrada)->assertOk();

    $dados = ['solicitacoes' => [
        ['protocolo' => $primeira->protocolo, 'ciclo_processamento' => 1],
        ['protocolo' => $segunda->protocolo, 'ciclo_processamento' => 1],
    ]];
    $this->from($urlFiltrada)->post(route('solicitacoes.reprocessar-em-lote'), $dados)
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('mensagem_confirmacao', $mensagem);

    foreach ([$primeira, $segunda] as $solicitacao) {
        $this->assertDatabaseHas('solicitacoes_reembolso', [
            'id' => $solicitacao->id,
            'situacao' => SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO->value,
            'ciclo_processamento' => 2,
            'total_solicitado_centavos' => 1000,
        ]);
        expect($solicitacao->tentativasProcessamento()->where('ciclo', 1)->count())->toBe(3);
    }
    expect($naoSelecionada->fresh()->situacao)->toBe(SituacaoSolicitacao::FALHA);

    $jobs = DB::table('jobs')->where('id', '>', $ultimoJobId)->get();
    expect($jobs)->toHaveCount(2);
    $ids = $jobs->map(function (object $registro): int {
        expect($registro->queue)->toBe('reembolsos');
        $payload = json_decode($registro->payload, true, flags: JSON_THROW_ON_ERROR);
        $job = unserialize($payload['data']['command'], ['allowed_classes' => [ProcessarSolicitacaoReembolso::class]]);
        expect($job->cicloProcessamento)->toBe(2);

        return $job->solicitacaoId;
    })->sort()->values()->all();
    expect($ids)->toBe([$primeira->id, $segunda->id]);

    $this->get(route('dashboard'))->assertRedirect($urlFiltrada);
    $this->get($urlFiltrada)->assertInertia(fn (Assert $pagina) => $pagina
        ->where('filtros.situacao', 'falha')
        ->has('solicitacoes', 1)
        ->where('solicitacoes.0.protocolo', $naoSelecionada->protocolo)
        ->where('mensagemConfirmacao', $mensagem)
        ->where('temSolicitacoesEmAndamento', true));

    $this->post(route('solicitacoes.reprocessar-em-lote'), $dados)->assertSessionHasErrors('reprocessamento');
    expect(DB::table('jobs')->where('id', '>', $ultimoJobId)->count())->toBe(2);
});

test('reverte o lote inteiro se uma das solicitações não estiver em falha no ciclo esperado', function (SituacaoSolicitacao $situacao, int $cicloEsperado) {
    $protocolos = [strtolower((string) Str::ulid()), strtolower((string) Str::ulid())];
    sort($protocolos);
    $primeira = criarSolicitacaoEmFalhaParaReprocessar(['protocolo' => $protocolos[0]]);
    $segunda = criarSolicitacaoEmFalhaParaReprocessar([
        'protocolo' => $protocolos[1],
        'usuario_id' => $primeira->usuario_id,
        'situacao' => $situacao,
    ]);
    $quantidadeJobs = DB::table('jobs')->count();

    $this->actingAs($primeira->usuario)->post(route('solicitacoes.reprocessar-em-lote'), [
        'solicitacoes' => [
            ['protocolo' => $primeira->protocolo, 'ciclo_processamento' => 1],
            ['protocolo' => $segunda->protocolo, 'ciclo_processamento' => $cicloEsperado],
        ],
    ])->assertSessionHasErrors('reprocessamento');

    $this->assertDatabaseCount('jobs', $quantidadeJobs);
    expect($primeira->fresh()->getAttributes())->toBe($primeira->getAttributes());
    expect($segunda->fresh()->getAttributes())->toBe($segunda->getAttributes());
})->with([
    'solicitação processada' => [SituacaoSolicitacao::PROCESSADA, 1],
    'ciclo desatualizado' => [SituacaoSolicitacao::FALHA, 2],
]);

test('restringe o lote a solicitações do usuário autenticado', function () {
    $protocolos = [strtolower((string) Str::ulid()), strtolower((string) Str::ulid())];
    sort($protocolos);
    $primeira = criarSolicitacaoEmFalhaParaReprocessar(['protocolo' => $protocolos[0]]);
    $alheia = criarSolicitacaoEmFalhaParaReprocessar(['protocolo' => $protocolos[1]]);
    $quantidadeJobs = DB::table('jobs')->count();
    $dados = ['solicitacoes' => [
        ['protocolo' => $primeira->protocolo, 'ciclo_processamento' => 1],
        ['protocolo' => $alheia->protocolo, 'ciclo_processamento' => 1],
    ]];

    $this->post(route('solicitacoes.reprocessar-em-lote'), $dados)->assertRedirect(route('login'));
    $this->actingAs($primeira->usuario)->post(route('solicitacoes.reprocessar-em-lote'), $dados)->assertNotFound();

    $this->assertDatabaseCount('jobs', $quantidadeJobs);
    expect($primeira->fresh()->getAttributes())->toBe($primeira->getAttributes());
    expect($alheia->fresh()->getAttributes())->toBe($alheia->getAttributes());
});

test('valida a estrutura da seleção antes de iniciar o reprocessamento em lote', function (Closure $gerarDados, string $campo) {
    $solicitacao = criarSolicitacaoEmFalhaParaReprocessar();
    $quantidadeJobs = DB::table('jobs')->count();

    $this->actingAs($solicitacao->usuario)->post(route('solicitacoes.reprocessar-em-lote'), [
        'solicitacoes' => $gerarDados($solicitacao->protocolo),
    ])->assertSessionHasErrors($campo);

    $this->assertDatabaseCount('jobs', $quantidadeJobs);
    expect($solicitacao->fresh()->getAttributes())->toBe($solicitacao->getAttributes());
})->with([
    'seleção vazia' => [fn () => [], 'solicitacoes'],
    'formato inválido' => [fn () => 'invalido', 'solicitacoes'],
    'lista associativa' => [fn ($protocolo) => ['item' => ['protocolo' => $protocolo, 'ciclo_processamento' => 1]], 'solicitacoes'],
    'protocolo inválido' => [fn () => [['protocolo' => 'invalido', 'ciclo_processamento' => 1]], 'solicitacoes.0.protocolo'],
    'ciclo inválido' => [fn ($protocolo) => [['protocolo' => $protocolo, 'ciclo_processamento' => 0]], 'solicitacoes.0.ciclo_processamento'],
    'protocolo duplicado' => [fn ($protocolo) => [
        ['protocolo' => $protocolo, 'ciclo_processamento' => 1],
        ['protocolo' => strtoupper($protocolo), 'ciclo_processamento' => 1],
    ], 'solicitacoes.1.protocolo'],
    'campo inesperado' => [fn ($protocolo) => [['protocolo' => $protocolo, 'ciclo_processamento' => 1, 'usuario_id' => 123]], 'solicitacoes.0'],
    'mais de 15 itens' => [fn () => array_map(fn () => ['protocolo' => (string) Str::ulid(), 'ciclo_processamento' => 1], range(1, 16)), 'solicitacoes'],
]);

test('reverte todos os novos ciclos quando o segundo Job do lote falha ao entrar na fila', function () {
    config(['logging.default' => 'null']);
    $primeira = criarSolicitacaoEmFalhaParaReprocessar();
    $segunda = criarSolicitacaoEmFalhaParaReprocessar(['usuario_id' => $primeira->usuario_id]);
    $quantidadeJobs = DB::table('jobs')->count();
    $enfileirados = 0;
    Event::listen(JobQueued::class, function (JobQueued $evento) use (&$enfileirados): void {
        if ($evento->job instanceof ProcessarSolicitacaoReembolso && ++$enfileirados === 2) {
            throw new RuntimeException('Falha ao enfileirar a segunda solicitação.');
        }
    });

    $this->actingAs($primeira->usuario)->post(route('solicitacoes.reprocessar-em-lote'), [
        'solicitacoes' => [
            ['protocolo' => $primeira->protocolo, 'ciclo_processamento' => 1],
            ['protocolo' => $segunda->protocolo, 'ciclo_processamento' => 1],
        ],
    ])->assertServerError();

    expect($enfileirados)->toBe(2);
    $this->assertDatabaseCount('jobs', $quantidadeJobs);
    expect($primeira->fresh()->getAttributes())->toBe($primeira->getAttributes());
    expect($segunda->fresh()->getAttributes())->toBe($segunda->getAttributes());
});
