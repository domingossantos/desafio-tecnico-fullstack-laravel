<?php

use App\Enums\CodigoMotivoReprovacao;
use App\Enums\EtapaSolicitacao;
use App\Enums\ResultadoDespesa;
use App\Enums\SituacaoSolicitacao;
use App\Enums\SituacaoTentativa;
use App\Models\SolicitacaoReembolso;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\SolicitacaoReembolsoSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

pest()->use(DatabaseTransactions::class);

test('a carga inicial gera cento e cinquenta solicitações com situações, despesas e resultados coerentes', function () {
    $agora = Carbon::parse('2026-12-20 10:00:00');
    $this->travelTo($agora);
    config(['logging.default' => 'null']);
    $quantidadeJobs = DB::table('jobs')->count();

    $this->seed(DatabaseSeeder::class);

    $usuario = User::where('email', 'demo@example.com')->sole();
    $solicitacoes = $usuario->solicitacoesReembolso()->with(['despesas.motivosReprovacao', 'tentativasProcessamento'])->get();
    expect(Hash::check('demo-password-123', $usuario->password))->toBeTrue();
    expect($solicitacoes)->toHaveCount(150);
    expect($solicitacoes->countBy(fn (SolicitacaoReembolso $solicitacao) => $solicitacao->situacao->value)->all())->toMatchArray([
        'rascunho' => 30,
        'aguardando_processamento' => 20,
        'processando' => 10,
        'falha' => 20,
        'processada' => 70,
    ]);
    expect($solicitacoes->every(fn (SolicitacaoReembolso $solicitacao) => Str::isUlid($solicitacao->protocolo)))->toBeTrue();
    expect($solicitacoes->pluck('created_at')->map->toDateString()->unique()->count())->toBeGreaterThan(30);
    expect($solicitacoes->every(fn (SolicitacaoReembolso $solicitacao) => $solicitacao->total_solicitado_centavos === $solicitacao->despesas->sum('valor_centavos')))->toBeTrue();
    expect(now()->toDateTimeString())->toBe($agora->toDateTimeString());

    $rascunhos = $solicitacoes->where('situacao', SituacaoSolicitacao::RASCUNHO);
    expect($rascunhos->countBy(fn (SolicitacaoReembolso $solicitacao) => $solicitacao->etapa_atual->value)->all())->toMatchArray([
        EtapaSolicitacao::IDENTIFICACAO->value => 10,
        EtapaSolicitacao::DESPESAS->value => 10,
        EtapaSolicitacao::REVISAO->value => 10,
    ]);
    expect($rascunhos->where('etapa_atual', EtapaSolicitacao::IDENTIFICACAO)->whereNull('nome_solicitante'))->toHaveCount(5);
    expect($rascunhos->where('etapa_atual', EtapaSolicitacao::DESPESAS)->every(fn (SolicitacaoReembolso $solicitacao) => $solicitacao->despesas->contains('valor_centavos', null)))->toBeTrue();

    $processadas = $solicitacoes->where('situacao', SituacaoSolicitacao::PROCESSADA);
    expect($processadas->where('quantidade_reprovada', 0))->toHaveCount(20);
    expect($processadas->where('quantidade_aprovada', 0))->toHaveCount(20);
    expect($processadas->where('quantidade_aprovada', '>', 0)->where('quantidade_reprovada', '>', 0))->toHaveCount(30);
    foreach ($processadas as $solicitacao) {
        $aprovadas = $solicitacao->despesas->where('resultado', ResultadoDespesa::APROVADA);
        $reprovadas = $solicitacao->despesas->where('resultado', ResultadoDespesa::REPROVADA);
        expect($solicitacao->total_aprovado_centavos)->toBe($aprovadas->sum('valor_centavos'))
            ->and($solicitacao->total_reprovado_centavos)->toBe($reprovadas->sum('valor_centavos'))
            ->and($solicitacao->quantidade_aprovada)->toBe($aprovadas->count())
            ->and($solicitacao->quantidade_reprovada)->toBe($reprovadas->count())
            ->and($solicitacao->concluida_em)->not->toBeNull();
        expect($reprovadas->every(fn ($despesa) => $despesa->motivosReprovacao->isNotEmpty()))->toBeTrue();
        expect($aprovadas->every(fn ($despesa) => $despesa->motivosReprovacao->isEmpty()))->toBeTrue();
    }
    $despesas = $processadas->flatMap->despesas;
    $motivos = $despesas->flatMap->motivosReprovacao;
    expect($motivos->pluck('codigo')->unique()->sort()->values()->all())->toBe(collect(CodigoMotivoReprovacao::cases())->pluck('value')->sort()->values()->all());
    expect($despesas->contains(fn ($despesa) => $despesa->motivosReprovacao->count() === 3))->toBeTrue();
    expect($processadas->contains(fn (SolicitacaoReembolso $solicitacao) => $solicitacao->total_solicitado_centavos === 135000
        && $solicitacao->total_aprovado_centavos === 65000
        && $solicitacao->total_reprovado_centavos === 70000
        && $solicitacao->quantidade_aprovada === 3
        && $solicitacao->quantidade_reprovada === 1))->toBeTrue();

    $falhas = $solicitacoes->where('situacao', SituacaoSolicitacao::FALHA);
    expect($falhas->every(fn (SolicitacaoReembolso $solicitacao) => $solicitacao->tentativasProcessamento->count() === 3
        && $solicitacao->tentativasProcessamento->every(fn ($tentativa) => $tentativa->situacao === SituacaoTentativa::FALHA)))->toBeTrue();
    expect($solicitacoes->where('situacao', SituacaoSolicitacao::PROCESSANDO)->every(fn (SolicitacaoReembolso $solicitacao) => $solicitacao->tentativasProcessamento->sole()->situacao === SituacaoTentativa::EM_ANDAMENTO))->toBeTrue();
    expect($processadas->where('ciclo_processamento', 2)->isNotEmpty())->toBeTrue();
    expect($processadas->where('ciclo_processamento', 2)->every(fn (SolicitacaoReembolso $solicitacao) => $solicitacao->tentativasProcessamento->where('ciclo', 1)->count() === 3
        && $solicitacao->tentativasProcessamento->where('ciclo', 2)->sole()->situacao === SituacaoTentativa::SUCESSO))->toBeTrue();
    expect($solicitacoes->where('situacao', '!=', SituacaoSolicitacao::PROCESSADA)->every(fn (SolicitacaoReembolso $solicitacao) => $solicitacao->total_aprovado_centavos === null
        && $solicitacao->concluida_em === null
        && $solicitacao->despesas->every(fn ($despesa) => $despesa->resultado === null)))->toBeTrue();
    expect(DB::table('jobs')->count())->toBe($quantidadeJobs);
    $this->travelBack();
});

test('reexecutar a carga preserva solicitações existentes e não duplica os dados fictícios', function () {
    config(['logging.default' => 'null']);
    $outro = SolicitacaoReembolso::factory()->create();
    $usuario = User::factory()->create(['email' => 'demo@example.com']);
    $manual = SolicitacaoReembolso::factory()->for($usuario, 'usuario')->create();
    $legado = SolicitacaoReembolso::factory()->for($usuario, 'usuario')->create([
        'protocolo' => sprintf('01h0000000d3m0%012d', 1),
        'nome_solicitante' => 'Dados da carga anterior',
    ]);
    $senha = $usuario->password;

    $this->seed(SolicitacaoReembolsoSeeder::class);
    $ids = $usuario->solicitacoesReembolso()->orderBy('id')->pluck('id')->all();
    $rascunho = $usuario->solicitacoesReembolso()->whereNotIn('id', [$manual->id, $legado->id])
        ->where('situacao', SituacaoSolicitacao::RASCUNHO)->firstOrFail();
    $rascunho->update(['nome_solicitante' => 'Nome editado na demonstração']);

    $this->seed(SolicitacaoReembolsoSeeder::class);

    expect($ids)->toHaveCount(151);
    expect($usuario->solicitacoesReembolso()->orderBy('id')->pluck('id')->all())->toBe($ids);
    expect($usuario->fresh()->password)->toBe($senha);
    expect($rascunho->fresh()->nome_solicitante)->toBe('Nome editado na demonstração');
    expect($legado->fresh()->nome_solicitante)->toBe('Dados da carga anterior');
    $this->assertModelExists($manual);
    $this->assertModelExists($outro);
});
