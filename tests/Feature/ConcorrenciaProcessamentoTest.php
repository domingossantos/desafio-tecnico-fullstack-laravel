<?php

use App\Enums\EtapaSolicitacao;
use App\Enums\ResultadoDespesa;
use App\Enums\SituacaoSolicitacao;
use App\Enums\SituacaoTentativa;
use App\Jobs\ProcessarSolicitacaoReembolso;
use App\Models\CategoriaDespesa;
use App\Models\Despesa;
use App\Models\SolicitacaoReembolso;
use App\Models\TentativaProcessamento;
use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

/**
 * Os registros são confirmados na base isolada para ficarem visíveis aos
 * processos independentes. A limpeza remove somente os dados deste cenário.
 */
final class CenarioConcorrenciaReembolso
{
    public readonly string $fila;

    private ?User $usuario = null;

    private ?CategoriaDespesa $categoria = null;

    private ?Connection $bloqueio = null;

    /** @var list<Process> */
    private array $processos = [];

    public function __construct()
    {
        $this->fila = 'reembolsos-concorrencia-'.strtolower((string) Str::ulid());
    }

    public function criarSolicitacao(SituacaoSolicitacao $situacao, int $tentativasFalhas = 0): SolicitacaoReembolso
    {
        $this->usuario = User::factory()->create();
        $this->categoria = CategoriaDespesa::factory()->create([
            'nome' => 'Concorrência '.$this->fila,
        ]);
        $solicitacao = SolicitacaoReembolso::factory()->for($this->usuario, 'usuario')->create([
            'cpf' => '52998224725',
            'situacao' => $situacao,
            'etapa_atual' => EtapaSolicitacao::REVISAO,
            'ciclo_processamento' => $situacao === SituacaoSolicitacao::RASCUNHO ? 0 : 1,
            'enviada_em' => $situacao === SituacaoSolicitacao::RASCUNHO ? null : now()->subDay(),
            'total_solicitado_centavos' => 100001,
        ]);

        foreach ([[60001, 'A01'], [25000, 'A01'], [15000, 'B02']] as [$valor, $comprovante]) {
            Despesa::factory()
                ->for($solicitacao, 'solicitacaoReembolso')
                ->for($this->categoria, 'categoria')
                ->create([
                    'valor_centavos' => $valor,
                    'data_despesa' => now()->subDay()->toDateString(),
                    'numero_comprovante' => $comprovante,
                ]);
        }

        for ($numero = 1; $numero <= $tentativasFalhas; $numero++) {
            TentativaProcessamento::factory()->for($solicitacao, 'solicitacaoReembolso')->create([
                'numero_tentativa' => $numero,
                'situacao' => SituacaoTentativa::FALHA,
                'iniciada_em' => now()->subDay(),
                'finalizada_em' => now()->subDay()->addSeconds(5),
                'data_referencia' => now()->subDay()->toDateString(),
                'erro' => RuntimeException::class,
            ]);
        }

        return $solicitacao;
    }

    public function enfileirar(int $solicitacaoId, int $ciclo): void
    {
        Bus::dispatch((new ProcessarSolicitacaoReembolso($solicitacaoId, $ciclo))->onQueue($this->fila));
    }

    public function bloquear(string $tabela, int $id): void
    {
        config(['database.connections.concorrencia_bloqueio' => config('database.connections.pgsql')]);
        $this->bloqueio = DB::connection('concorrencia_bloqueio');
        $this->bloqueio->beginTransaction();
        $this->bloqueio->table($tabela)->where('id', $id)->lockForUpdate()->first();
    }

    public function liberarBloqueio(): void
    {
        if ($this->bloqueio !== null && $this->bloqueio->transactionLevel() > 0) {
            $this->bloqueio->rollBack();
        }
    }

    public function iniciarWorker(string $nome): Process
    {
        return $this->iniciarProcesso($nome, <<<'PHP'
            $codigo = $kernel->call('queue:work', [
                'connection' => 'database',
                '--queue' => $argv[2],
                '--once' => true,
                '--sleep' => 0,
                '--tries' => 3,
                '--timeout' => 60,
                '--no-interaction' => true,
            ]);
            echo $kernel->output();
            exit($codigo);
            PHP, [$this->fila]);
    }

    /**
     * @param  array<string, array{rota: string, dados: array}>  $pedidos
     * @return array<string, array{status: int, erros: array, mensagem: ?string}>
     */
    public function executarRequisicoesConcorrentes(SolicitacaoReembolso $solicitacao, array $pedidos): array
    {
        $this->bloquear('solicitacoes_reembolso', $solicitacao->id);
        $processos = [];

        foreach ($pedidos as $nome => $pedido) {
            $processos[$nome] = $this->iniciarRequisicao($nome, $solicitacao, $pedido['rota'], $pedido['dados']);
            $this->aguardarBloqueio($nome, $processos[$nome]);
        }

        $this->liberarBloqueio();

        return array_map(fn (Process $processo): array => json_decode(
            $this->aguardarConclusao($processo), true, flags: JSON_THROW_ON_ERROR,
        ), $processos);
    }

    private function iniciarRequisicao(string $nome, SolicitacaoReembolso $solicitacao, string $rota, array $dados): Process
    {
        return $this->iniciarProcesso($nome, <<<'PHP'
            $fila = $argv[2];
            $usuarioId = (int) $argv[3];
            $solicitacaoId = (int) $argv[4];
            $protocolo = $argv[5];
            $rota = $argv[6];
            $dados = json_decode($argv[7], true, flags: JSON_THROW_ON_ERROR);

            Illuminate\Support\Facades\Auth::guard('web')->setUser(
                App\Models\User::findOrFail($usuarioId)
            );

            // Isola a mensagem real criada pelo endpoint na fila deste teste.
            Illuminate\Support\Facades\Event::listen(
                Illuminate\Queue\Events\JobQueued::class,
                function ($evento) use ($fila, $solicitacaoId) {
                    if ($evento->job instanceof App\Jobs\ProcessarSolicitacaoReembolso
                        && $evento->job->solicitacaoId === $solicitacaoId) {
                        Illuminate\Support\Facades\DB::table('jobs')
                            ->where('id', $evento->id)
                            ->update(['queue' => $fila]);
                    }
                }
            );

            $http = $app->make(Illuminate\Contracts\Http\Kernel::class);
            $request = Illuminate\Http\Request::create(
                route($rota, $protocolo, false),
                'POST',
                $dados,
                [],
                [],
                ['HTTP_ACCEPT' => 'application/json'],
            );
            $resposta = $http->handle($request);
            $http->terminate($request, $resposta);
            echo json_encode([
                'status' => $resposta->getStatusCode(),
                'erros' => json_decode($resposta->getContent(), true)['errors'] ?? [],
                'mensagem' => $request->session()->get('mensagem_confirmacao'),
            ], JSON_THROW_ON_ERROR);
            PHP, [
            $this->fila,
            (string) $solicitacao->usuario_id,
            (string) $solicitacao->id,
            $solicitacao->protocolo,
            $rota,
            json_encode($dados, JSON_THROW_ON_ERROR),
        ]);
    }

    public function aguardarBloqueio(string $nome, Process $processo): void
    {
        $limite = microtime(true) + 15;

        do {
            $bloqueado = DB::table('pg_stat_activity')
                ->where('datname', 'reembolsos_teste')
                ->where('application_name', $this->fila.'-'.$nome)
                ->where('wait_event_type', 'Lock')
                ->exists();

            if ($bloqueado) {
                return;
            }

            if (! $processo->isRunning()) {
                throw new RuntimeException('Processo encerrou antes de disputar o bloqueio. '.$processo->getOutput().$processo->getErrorOutput());
            }

            usleep(20000);
        } while (microtime(true) < $limite);

        throw new RuntimeException('O processo não alcançou o bloqueio esperado: '.$nome);
    }

    public function aguardarConclusao(Process $processo): string
    {
        if ($processo->wait() !== 0) {
            throw new RuntimeException('Falha no processo concorrente. '.$processo->getOutput().$processo->getErrorOutput());
        }

        return $processo->getOutput();
    }

    public function limpar(): void
    {
        foreach ($this->processos as $processo) {
            if ($processo->isRunning()) {
                $processo->stop(0, SIGKILL);
            }
        }

        $this->liberarBloqueio();

        if ($this->bloqueio !== null) {
            DB::purge('concorrencia_bloqueio');
        }

        DB::table('jobs')->where('queue', $this->fila)->delete();
        DB::table('failed_jobs')->where('queue', $this->fila)->delete();
        $this->usuario?->delete();
        $this->categoria?->delete();
    }

    /** @param list<string> $argumentos */
    private function iniciarProcesso(string $nome, string $codigo, array $argumentos): Process
    {
        $bootstrap = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
            $kernel->bootstrap();
            if (!$app->environment('testing')
                || config('database.default') !== 'pgsql'
                || config('database.connections.pgsql.database') !== 'reembolsos_teste'
                || config('database.connections.pgsql.url')
                || config('queue.connections.database.connection') !== 'pgsql'
                || Illuminate\Support\Facades\DB::selectOne('select current_database() as nome')->nome !== 'reembolsos_teste') {
                throw new LogicException('O processo concorrente exige a base isolada de testes.');
            }
            Illuminate\Support\Facades\DB::selectOne("select set_config('application_name', ?, false)", [$argv[1]]);
            PHP;

        $processo = new Process(
            [PHP_BINARY, '-r', $bootstrap."\n".$codigo, $this->fila.'-'.$nome, ...$argumentos],
            base_path(),
            [
                'APP_ENV' => 'testing',
                'DB_CONNECTION' => 'pgsql',
                'DB_DATABASE' => 'reembolsos_teste',
                'DB_URL' => '',
                'DB_QUEUE_CONNECTION' => 'pgsql',
                'QUEUE_CONNECTION' => 'database',
                'CACHE_STORE' => 'array',
                'SESSION_DRIVER' => 'array',
                'TELESCOPE_ENABLED' => 'false',
                'LOG_LEVEL' => 'critical',
            ],
            null,
            40,
        );
        $this->processos[] = $processo;
        $processo->start();

        return $processo;
    }
}

function verificarResultadoDaAnaliseConcorrente(SolicitacaoReembolso $solicitacao, int $ciclo, int $valorAprovado = 15000): void
{
    $solicitacao->refresh();
    expect($solicitacao->situacao)->toBe(SituacaoSolicitacao::PROCESSADA);
    expect($solicitacao->ciclo_processamento)->toBe($ciclo);
    expect($solicitacao->total_solicitado_centavos)->toBe(85001 + $valorAprovado);
    expect($solicitacao->total_aprovado_centavos)->toBe($valorAprovado);
    expect($solicitacao->total_reprovado_centavos)->toBe(85001);
    expect($solicitacao->quantidade_aprovada)->toBe(1);
    expect($solicitacao->quantidade_reprovada)->toBe(2);
    expect($solicitacao->concluida_em)->not->toBeNull();

    $despesas = $solicitacao->despesas()->orderBy('id')->get();
    expect($despesas->pluck('resultado')->all())->toBe([
        ResultadoDespesa::REPROVADA,
        ResultadoDespesa::REPROVADA,
        ResultadoDespesa::APROVADA,
    ]);
    expect($despesas[0]->motivosReprovacao()->orderBy('codigo')->pluck('codigo')->all())
        ->toBe(['comprovante_duplicado', 'valor_acima_limite']);
    expect($despesas[1]->motivosReprovacao()->sole()->codigo)->toBe('comprovante_duplicado');
    expect($despesas[2]->motivosReprovacao()->count())->toBe(0);
}

test('duas confirmações concorrentes do mesmo rascunho enfileiram um único Job e iniciam um único ciclo', function () {
    $cenario = new CenarioConcorrenciaReembolso;

    try {
        $solicitacao = $cenario->criarSolicitacao(SituacaoSolicitacao::RASCUNHO);

        $respostas = $cenario->executarRequisicoesConcorrentes($solicitacao, [
            'envio-a' => ['rota' => 'solicitacoes.confirmar', 'dados' => []],
            'envio-b' => ['rota' => 'solicitacoes.confirmar', 'dados' => []],
        ]);

        expect(array_column($respostas, 'status'))->toBe([302, 302]);
        $mensagens = array_column($respostas, 'mensagem');
        expect($mensagens)->toContain('Solicitação enviada com sucesso. Aguarde o processamento.', 'Esta solicitação já foi enviada.');
        $solicitacao->refresh();
        expect($solicitacao->situacao)->toBe(SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO);
        expect($solicitacao->ciclo_processamento)->toBe(1);
        expect($solicitacao->enviada_em)->not->toBeNull();
        expect($solicitacao->total_solicitado_centavos)->toBe(100001);
        expect($solicitacao->tentativasProcessamento()->count())->toBe(0);
        expect(DB::table('jobs')->where('queue', $cenario->fila)->count())->toBe(1);

        $cenario->aguardarConclusao($cenario->iniciarWorker('envio-worker'));

        verificarResultadoDaAnaliseConcorrente($solicitacao, 1);
        expect($solicitacao->tentativasProcessamento()->sole()->situacao)->toBe(SituacaoTentativa::SUCESSO);
        $this->assertDatabaseMissing('jobs', ['queue' => $cenario->fila]);
    } finally {
        $cenario->limpar();
    }
});

test('a confirmação concorrente com a edição de despesas processa integralmente a versão confirmada', function (bool $editarPrimeiro) {
    $cenario = new CenarioConcorrenciaReembolso;

    try {
        $solicitacao = $cenario->criarSolicitacao(SituacaoSolicitacao::RASCUNHO);
        $despesas = $solicitacao->despesas()->orderBy('id')->get();
        $ultimaDespesa = $despesas->last();
        $itensEditados = $despesas->map(fn (Despesa $despesa): array => [
            ...$despesa->only(['id', 'categoria_id', 'descricao', 'numero_comprovante', 'observacoes']),
            'data_despesa' => $despesa->data_despesa->toDateString(),
            'valor_centavos' => $despesa->id === $ultimaDespesa->id ? 20000 : $despesa->valor_centavos,
        ])->all();
        $pedidos = [
            'edicao' => ['rota' => 'solicitacoes.salvar-despesas', 'dados' => ['acao' => 'avancar', 'despesas' => $itensEditados]],
            'confirmacao' => ['rota' => 'solicitacoes.confirmar', 'dados' => []],
        ];

        $respostas = $cenario->executarRequisicoesConcorrentes($solicitacao, $editarPrimeiro ? $pedidos : array_reverse($pedidos, true));

        expect($respostas['confirmacao']['status'])->toBe(302);
        expect($respostas['edicao']['status'])->toBe($editarPrimeiro ? 302 : 403);
        $valorAprovado = $editarPrimeiro ? 20000 : 15000;
        $solicitacao->refresh();
        expect($solicitacao->situacao)->toBe(SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO);
        expect($solicitacao->ciclo_processamento)->toBe(1);
        expect($solicitacao->total_solicitado_centavos)->toBe($editarPrimeiro ? 105001 : 100001);
        expect($ultimaDespesa->fresh()->valor_centavos)->toBe($valorAprovado);
        expect(DB::table('jobs')->where('queue', $cenario->fila)->count())->toBe(1);

        $cenario->aguardarConclusao($cenario->iniciarWorker('despesas'));

        verificarResultadoDaAnaliseConcorrente($solicitacao, 1, $valorAprovado);
        expect($solicitacao->tentativasProcessamento()->sole()->situacao)->toBe(SituacaoTentativa::SUCESSO);
        $this->assertDatabaseMissing('jobs', ['queue' => $cenario->fila]);
    } finally {
        $cenario->limpar();
    }
})->with([
    'edição antes da confirmação' => [true],
    'confirmação antes da edição' => [false],
]);

test('a confirmação concorrente com a edição da identificação preserva os dados da versão enviada', function (bool $editarPrimeiro) {
    $cenario = new CenarioConcorrenciaReembolso;

    try {
        $solicitacao = $cenario->criarSolicitacao(SituacaoSolicitacao::RASCUNHO);
        $departamentoOriginal = $solicitacao->departamento;
        $identificacaoEditada = [
            ...$solicitacao->only(['nome_solicitante', 'cpf', 'email', 'justificativa']),
            'departamento' => 'Departamento atualizado',
            'acao' => 'revisar',
        ];
        $pedidos = [
            'edicao' => ['rota' => 'solicitacoes.salvar-identificacao', 'dados' => $identificacaoEditada],
            'confirmacao' => ['rota' => 'solicitacoes.confirmar', 'dados' => []],
        ];

        $respostas = $cenario->executarRequisicoesConcorrentes($solicitacao, $editarPrimeiro ? $pedidos : array_reverse($pedidos, true));

        expect($respostas['confirmacao']['status'])->toBe(302);
        expect($respostas['edicao']['status'])->toBe($editarPrimeiro ? 302 : 403);
        $solicitacao->refresh();
        expect($solicitacao->situacao)->toBe(SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO);
        expect($solicitacao->ciclo_processamento)->toBe(1);
        expect($solicitacao->etapa_atual)->toBe(EtapaSolicitacao::REVISAO);
        expect($solicitacao->departamento)->toBe($editarPrimeiro ? 'Departamento atualizado' : $departamentoOriginal);
        expect($solicitacao->total_solicitado_centavos)->toBe(100001);
        expect(DB::table('jobs')->where('queue', $cenario->fila)->count())->toBe(1);
    } finally {
        $cenario->limpar();
    }
})->with([
    'edição antes da confirmação' => [true],
    'confirmação antes da edição' => [false],
]);

test('dois workers concorrentes publicam um único resultado e uma única tentativa bem-sucedida', function () {
    $cenario = new CenarioConcorrenciaReembolso;

    try {
        $solicitacao = $cenario->criarSolicitacao(SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO);
        $ultimaDespesa = $solicitacao->despesas()->orderByDesc('id')->firstOrFail();
        $cenario->enfileirar($solicitacao->id, 1);
        $cenario->enfileirar($solicitacao->id, 1);

        $cenario->bloquear('despesas', $ultimaDespesa->id);
        $primeiro = $cenario->iniciarWorker('worker-a');
        $cenario->aguardarBloqueio('worker-a', $primeiro);
        expect($solicitacao->fresh()->situacao)->toBe(SituacaoSolicitacao::PROCESSANDO);

        $segundo = $cenario->iniciarWorker('worker-b');
        $cenario->aguardarBloqueio('worker-b', $segundo);
        expect(DB::table('jobs')->where('queue', $cenario->fila)->whereNotNull('reserved_at')->count())->toBe(2);

        $cenario->liberarBloqueio();
        $cenario->aguardarConclusao($primeiro);
        $cenario->aguardarConclusao($segundo);

        $this->assertDatabaseMissing('jobs', ['queue' => $cenario->fila]);
        verificarResultadoDaAnaliseConcorrente($solicitacao, 1);
        expect($solicitacao->tentativasProcessamento()->sole()->situacao)->toBe(SituacaoTentativa::SUCESSO);
    } finally {
        $cenario->limpar();
    }
});

test('a interrupção real do worker durante a publicação reverte os resultados e respeita o limite de tentativas', function (int $tentativasAnteriores) {
    $cenario = new CenarioConcorrenciaReembolso;

    try {
        $solicitacao = $cenario->criarSolicitacao(SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO, $tentativasAnteriores);
        $ultimaDespesa = $solicitacao->despesas()->orderByDesc('id')->firstOrFail();
        $cenario->enfileirar($solicitacao->id, 1);
        DB::table('jobs')->where('queue', $cenario->fila)->update(['attempts' => $tentativasAnteriores]);
        $cenario->bloquear('despesas', $ultimaDespesa->id);

        $worker = $cenario->iniciarWorker('interrompido');
        $cenario->aguardarBloqueio('interrompido', $worker);
        $tentativa = $solicitacao->tentativasProcessamento()->orderByDesc('numero_tentativa')->firstOrFail();
        expect($tentativa->numero_tentativa)->toBe($tentativasAnteriores + 1);
        expect($tentativa->situacao)->toBe(SituacaoTentativa::EM_ANDAMENTO);
        expect($solicitacao->fresh()->situacao)->toBe(SituacaoSolicitacao::PROCESSANDO);

        $worker->signal(SIGKILL);
        $worker->wait();
        expect($worker->getTermSignal())->toBe(SIGKILL);
        $cenario->liberarBloqueio();

        $this->assertDatabaseHas('solicitacoes_reembolso', [
            'id' => $solicitacao->id,
            'situacao' => SituacaoSolicitacao::PROCESSANDO->value,
            'total_aprovado_centavos' => null,
            'total_reprovado_centavos' => null,
            'quantidade_aprovada' => null,
            'quantidade_reprovada' => null,
            'concluida_em' => null,
        ]);
        foreach ($solicitacao->despesas as $despesa) {
            expect($despesa->resultado)->toBeNull();
            $this->assertDatabaseMissing('motivos_reprovacao', ['despesa_id' => $despesa->id]);
        }
        $registro = DB::table('jobs')->where('queue', $cenario->fila)->sole();
        expect($registro->attempts)->toBe($tentativasAnteriores + 1);
        expect($registro->reserved_at)->not->toBeNull();

        // Antecipa a expiração da reserva real para evitar uma espera de 90 segundos.
        DB::table('jobs')->where('id', $registro->id)->update([
            'reserved_at' => now()->subSeconds(config('queue.connections.database.retry_after') + 1)->timestamp,
        ]);
        $cenario->aguardarConclusao($cenario->iniciarWorker('recuperacao'));

        $this->assertDatabaseMissing('jobs', ['queue' => $cenario->fila]);
        expect($tentativa->fresh()->situacao)->toBe(SituacaoTentativa::INTERROMPIDA);

        if ($tentativasAnteriores === 0) {
            verificarResultadoDaAnaliseConcorrente($solicitacao, 1);
            expect($solicitacao->tentativasProcessamento()->orderBy('numero_tentativa')->get()->pluck('situacao')->all())
                ->toBe([SituacaoTentativa::INTERROMPIDA, SituacaoTentativa::SUCESSO]);
        } else {
            $this->assertDatabaseHas('solicitacoes_reembolso', [
                'id' => $solicitacao->id,
                'situacao' => SituacaoSolicitacao::FALHA->value,
                'total_aprovado_centavos' => null,
                'total_reprovado_centavos' => null,
                'quantidade_aprovada' => null,
                'quantidade_reprovada' => null,
                'concluida_em' => null,
            ]);
            expect($solicitacao->tentativasProcessamento()->orderBy('numero_tentativa')->get()->pluck('situacao')->all())
                ->toBe([SituacaoTentativa::FALHA, SituacaoTentativa::FALHA, SituacaoTentativa::INTERROMPIDA]);
            expect($solicitacao->despesas()->whereNull('resultado')->count())->toBe(3);
            $this->assertDatabaseHas('failed_jobs', ['queue' => $cenario->fila]);
        }
    } finally {
        $cenario->limpar();
    }
})->with([
    'interrupção da primeira tentativa' => [0],
    'interrupção da última tentativa' => [2],
]);

test('dois pedidos concorrentes de reprocessamento iniciam um único ciclo e uma mensagem antiga não altera o resultado atual', function () {
    $cenario = new CenarioConcorrenciaReembolso;

    try {
        $solicitacao = $cenario->criarSolicitacao(SituacaoSolicitacao::FALHA, 3);
        $historico = $solicitacao->tentativasProcessamento()->orderBy('id')->get()->map->getAttributes()->all();
        $cenario->enfileirar($solicitacao->id, 1);

        $respostas = $cenario->executarRequisicoesConcorrentes($solicitacao, [
            'pedido-a' => ['rota' => 'solicitacoes.reprocessar', 'dados' => ['ciclo_processamento' => 1]],
            'pedido-b' => ['rota' => 'solicitacoes.reprocessar', 'dados' => ['ciclo_processamento' => 1]],
        ]);
        $status = array_column($respostas, 'status');
        sort($status);
        expect($status)->toBe([302, 422]);

        $this->assertDatabaseHas('solicitacoes_reembolso', [
            'id' => $solicitacao->id,
            'situacao' => SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO->value,
            'ciclo_processamento' => 2,
        ]);
        expect(DB::table('jobs')->where('queue', $cenario->fila)->count())->toBe(2);
        expect($solicitacao->tentativasProcessamento()->count())->toBe(3);

        $cenario->aguardarConclusao($cenario->iniciarWorker('job-antigo'));

        expect($solicitacao->fresh()->situacao)->toBe(SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO);
        expect($solicitacao->tentativasProcessamento()->count())->toBe(3);
        expect(DB::table('jobs')->where('queue', $cenario->fila)->count())->toBe(1);

        $cenario->aguardarConclusao($cenario->iniciarWorker('novo-ciclo'));

        verificarResultadoDaAnaliseConcorrente($solicitacao, 2);
        expect($solicitacao->tentativasProcessamento()->where('ciclo', 1)->orderBy('id')->get()->map->getAttributes()->all())->toBe($historico);
        $tentativa = $solicitacao->tentativasProcessamento()->where('ciclo', 2)->sole();
        expect($tentativa->numero_tentativa)->toBe(1);
        expect($tentativa->situacao)->toBe(SituacaoTentativa::SUCESSO);
        $this->assertDatabaseMissing('jobs', ['queue' => $cenario->fila]);
    } finally {
        $cenario->limpar();
    }
});
