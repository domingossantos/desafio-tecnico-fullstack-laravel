<?php

use App\Enums\EtapaSolicitacao;
use App\Enums\ResultadoDespesa;
use App\Enums\SituacaoSolicitacao;
use App\Enums\SituacaoTentativa;
use App\Models\CategoriaDespesa;
use App\Models\Despesa;
use App\Models\MotivoReprovacao;
use App\Models\SolicitacaoReembolso;
use App\Models\TentativaProcessamento;
use App\Models\User;
use Database\Seeders\CategoriaDespesaSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

pest()->use(DatabaseTransactions::class);

test('persiste um rascunho incompleto com protocolo e titularidade', function () {
    $usuario = User::factory()->create();
    $outroUsuario = User::factory()->create();

    $solicitacao = SolicitacaoReembolso::factory()
        ->for($usuario, 'usuario')
        ->incompleta()
        ->create()
        ->refresh();

    expect($solicitacao->situacao)->toBe(SituacaoSolicitacao::RASCUNHO)
        ->and($solicitacao->etapa_atual)->toBe(EtapaSolicitacao::IDENTIFICACAO)
        ->and($solicitacao->ciclo_processamento)->toBe(0)
        ->and($solicitacao->total_solicitado_centavos)->toBe(0)
        ->and($solicitacao->total_aprovado_centavos)->toBeNull()
        ->and($solicitacao->nome_solicitante)->toBeNull()
        ->and($solicitacao->cpf)->toBeNull()
        ->and($solicitacao->email)->toBeNull()
        ->and($solicitacao->departamento)->toBeNull()
        ->and($solicitacao->justificativa)->toBeNull()
        ->and($solicitacao->despesas)->toBeEmpty()
        ->and($solicitacao->usuario->is($usuario))->toBeTrue()
        ->and($usuario->solicitacoesReembolso()->sole()->is($solicitacao))->toBeTrue()
        ->and($outroUsuario->solicitacoesReembolso)->toBeEmpty()
        ->and(Str::isUlid($solicitacao->protocolo))->toBeTrue();

    $protocolo = $solicitacao->protocolo;
    $solicitacao->update(['nome_solicitante' => 'Solicitante de teste']);

    expect($solicitacao->refresh()->protocolo)->toBe($protocolo);
});

test('persiste e recupera os relacionamentos e resultados da solicitação', function () {
    $inicio = now()->startOfSecond()->subMinute();
    $fim = $inicio->copy()->addMinute();
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'situacao' => SituacaoSolicitacao::PROCESSADA,
        'etapa_atual' => EtapaSolicitacao::REVISAO,
        'ciclo_processamento' => 1,
        'total_solicitado_centavos' => 75001,
        'total_aprovado_centavos' => 25000,
        'total_reprovado_centavos' => 50001,
        'quantidade_aprovada' => 1,
        'quantidade_reprovada' => 1,
        'enviada_em' => $inicio,
        'concluida_em' => $fim,
    ]);
    $categoria = CategoriaDespesa::factory()->create();

    $aprovada = Despesa::factory()
        ->for($solicitacao, 'solicitacaoReembolso')
        ->for($categoria, 'categoria')
        ->create(['valor_centavos' => 25000, 'resultado' => ResultadoDespesa::APROVADA, 'numero_comprovante' => '00123']);

    $reprovada = Despesa::factory()
        ->for($solicitacao, 'solicitacaoReembolso')
        ->for($categoria, 'categoria')
        ->create(['valor_centavos' => 50001, 'resultado' => ResultadoDespesa::REPROVADA, 'numero_comprovante' => '00124']);

    $motivo = MotivoReprovacao::factory()->for($reprovada, 'despesa')->create();
    $tentativa = TentativaProcessamento::factory()
        ->for($solicitacao, 'solicitacaoReembolso')
        ->create([
            'situacao' => SituacaoTentativa::SUCESSO,
            'data_referencia' => $inicio->toDateString(),
            'iniciada_em' => $inicio,
            'finalizada_em' => $fim,
        ]);

    $registro = $solicitacao->fresh(['usuario', 'despesas.categoria', 'despesas.motivosReprovacao', 'tentativasProcessamento']);

    expect($registro->situacao)->toBe(SituacaoSolicitacao::PROCESSADA)
        ->and($registro->total_solicitado_centavos)->toBe(75001)
        ->and($registro->total_aprovado_centavos)->toBe(25000)
        ->and($registro->total_reprovado_centavos)->toBe(50001)
        ->and($registro->quantidade_aprovada)->toBe(1)
        ->and($registro->quantidade_reprovada)->toBe(1)
        ->and($registro->despesas)->toHaveCount(2)
        ->and($registro->despesas->contains($aprovada))->toBeTrue()
        ->and($registro->despesas->contains($reprovada))->toBeTrue()
        ->and($registro->tentativasProcessamento->sole()->is($tentativa))->toBeTrue()
        ->and($registro->usuario->solicitacoesReembolso()->sole()->is($registro))->toBeTrue()
        ->and($categoria->despesas()->count())->toBe(2)
        ->and($aprovada->refresh()->resultado)->toBe(ResultadoDespesa::APROVADA)
        ->and($aprovada->motivosReprovacao)->toBeEmpty()
        ->and($aprovada->numero_comprovante)->toBe('00123')
        ->and($reprovada->refresh()->resultado)->toBe(ResultadoDespesa::REPROVADA)
        ->and($reprovada->solicitacaoReembolso->is($registro))->toBeTrue()
        ->and($reprovada->categoria->is($categoria))->toBeTrue()
        ->and($reprovada->motivosReprovacao->sole()->is($motivo))->toBeTrue()
        ->and($motivo->despesa->is($reprovada))->toBeTrue()
        ->and($tentativa->refresh()->situacao)->toBe(SituacaoTentativa::SUCESSO)
        ->and($tentativa->solicitacaoReembolso->is($registro))->toBeTrue()
        ->and($tentativa->data_referencia->toDateString())->toBe($inicio->toDateString());
});

test('permite despesas incompletas e comprovantes repetidos no rascunho', function () {
    $solicitacao = SolicitacaoReembolso::factory()->incompleta()->create();
    $solicitacao->despesas()->create();

    Despesa::factory()->count(2)
        ->for($solicitacao, 'solicitacaoReembolso')
        ->create(['numero_comprovante' => '00123']);

    expect($solicitacao->despesas()->count())->toBe(3)
        ->and($solicitacao->despesas()->where('numero_comprovante', '00123')->count())->toBe(2)
        ->and($solicitacao->despesas()->whereNull('valor_centavos')->sole()->categoria_id)->toBeNull();
});

test('rejeita a associação de uma solicitação a um usuário inexistente', function () {
    $usuario = User::factory()->create();
    $usuarioId = $usuario->id;
    $usuario->delete();

    expect(fn () => DB::transaction(fn () => SolicitacaoReembolso::factory()->create(['usuario_id' => $usuarioId])))
        ->toThrow(QueryException::class, 'solicitacoes_reembolso_usuario_id_foreign');
});

test('rejeita valores fora das restrições da solicitação', function (string $coluna, mixed $valor, string $restricao) {
    $solicitacao = SolicitacaoReembolso::factory()->create();

    expect(fn () => DB::transaction(fn () => DB::table('solicitacoes_reembolso')
        ->where('id', $solicitacao->id)
        ->update([$coluna => $valor])))
        ->toThrow(QueryException::class, $restricao);
})->with([
    'etapa inválida' => ['etapa_atual', 4, 'solicitacoes_reembolso_etapa_check'],
    'situação inválida' => ['situacao', 'desconhecida', 'solicitacoes_reembolso_situacao_check'],
    'ciclo negativo' => ['ciclo_processamento', -1, 'solicitacoes_reembolso_ciclo_check'],
    'CPF inválido' => ['cpf', '123', 'solicitacoes_reembolso_cpf_check'],
    'total negativo' => ['total_solicitado_centavos', -1, 'solicitacoes_reembolso_total_solicitado_check'],
]);

test('rejeita despesas com valores monetários fora do intervalo permitido', function (int $valor) {
    expect(fn () => DB::transaction(fn () => Despesa::factory()->create(['valor_centavos' => $valor])))
        ->toThrow(QueryException::class, 'despesas_valor_check');
})->with([0, -1, 1000000000000]);

test('garante a unicidade dos nomes de categorias independentemente da caixa', function () {
    $nome = 'Categoria de teste '.Str::ulid();
    CategoriaDespesa::factory()->create(['nome' => $nome]);

    expect(fn () => DB::transaction(fn () => CategoriaDespesa::factory()->create(['nome' => Str::lower($nome)])))
        ->toThrow(QueryException::class, 'categorias_despesa_nome_unique');
});

test('permite executar o seeder de categorias repetidamente', function () {
    $this->seed(CategoriaDespesaSeeder::class);
    $this->seed(CategoriaDespesaSeeder::class);

    expect(CategoriaDespesa::query()->whereRaw('lower(btrim(nome)) = lower(?)', ['Alimentação'])->count())->toBe(1);
});

test('permite motivos distintos e rejeita a repetição do mesmo código na despesa', function () {
    $motivo = MotivoReprovacao::factory()->create();
    MotivoReprovacao::factory()->for($motivo->despesa, 'despesa')->create([
        'codigo' => 'data_futura',
        'mensagem' => 'Data da despesa posterior à data do processamento.',
    ]);

    expect($motivo->despesa->motivosReprovacao()->count())->toBe(2);

    expect(fn () => DB::transaction(fn () => MotivoReprovacao::factory()
        ->for($motivo->despesa, 'despesa')->create(['codigo' => $motivo->codigo])))
        ->toThrow(QueryException::class, 'motivos_reprovacao_despesa_id_codigo_unique');
});

test('distingue os ciclos de processamento e impede tentativas duplicadas', function () {
    $inicio = now()->startOfSecond()->subMinute();
    $primeira = TentativaProcessamento::factory()->create([
        'situacao' => SituacaoTentativa::FALHA,
        'data_referencia' => $inicio->toDateString(),
        'iniciada_em' => $inicio,
        'finalizada_em' => $inicio->copy()->addSeconds(30),
        'erro' => 'Falha técnica simulada.',
    ]);
    $solicitacao = $primeira->solicitacaoReembolso;
    $solicitacao->ciclo_processamento = 2;
    $solicitacao->save();

    $segunda = TentativaProcessamento::factory()->for($solicitacao, 'solicitacaoReembolso')->create(['ciclo' => 2]);

    expect($solicitacao->tentativasProcessamento()->count())->toBe(2)
        ->and($segunda->numero_tentativa)->toBe(1)
        ->and($segunda->situacao)->toBe(SituacaoTentativa::EM_ANDAMENTO);

    expect(fn () => DB::transaction(fn () => TentativaProcessamento::factory()
        ->for($solicitacao, 'solicitacaoReembolso')->create(['ciclo' => 2])))
        ->toThrow(QueryException::class, 'tentativas_processamento_solicitacao_ciclo_numero_unique');
});

test('exige datas coerentes com o estado da tentativa de processamento', function () {
    $tentativa = TentativaProcessamento::factory()->create();

    expect(fn () => DB::transaction(fn () => DB::table('tentativas_processamento')->where('id', $tentativa->id)
        ->update(['situacao' => 'sucesso'])))
        ->toThrow(QueryException::class, 'tentativas_processamento_datas_check');

    expect(fn () => DB::transaction(fn () => DB::table('tentativas_processamento')->where('id', $tentativa->id)
        ->update(['finalizada_em' => now()])))
        ->toThrow(QueryException::class, 'tentativas_processamento_datas_check');
});

test('preserva o catálogo de categorias e remove os registros dependentes ao excluir o titular', function () {
    $motivo = MotivoReprovacao::factory()->create();
    $despesa = $motivo->despesa;
    $categoria = $despesa->categoria;
    $solicitacao = $despesa->solicitacaoReembolso;
    $tentativa = TentativaProcessamento::factory()->for($solicitacao, 'solicitacaoReembolso')->create();

    expect(fn () => DB::transaction(fn () => $categoria->delete()))
        ->toThrow(QueryException::class, 'despesas_categoria_id_foreign');

    $solicitacao->usuario->delete();

    expect($solicitacao->fresh())->toBeNull()
        ->and($despesa->fresh())->toBeNull()
        ->and($motivo->fresh())->toBeNull()
        ->and($tentativa->fresh())->toBeNull()
        ->and($categoria->fresh())->not->toBeNull();
});
