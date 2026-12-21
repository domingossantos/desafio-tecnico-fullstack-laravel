<?php

use App\DTOs\AnalisarSolicitacaoDTO;
use App\Enums\CodigoMotivoReprovacao;
use App\Enums\EtapaSolicitacao;
use App\Enums\ResultadoDespesa;
use App\Enums\SituacaoSolicitacao;
use App\Models\CategoriaDespesa;
use App\Models\Despesa;
use App\Models\SolicitacaoReembolso;
use App\Services\ProcessamentoReembolsoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;

pest()->use(DatabaseTransactions::class);

function criarSolicitacaoParaAnalise(): SolicitacaoReembolso
{
    return SolicitacaoReembolso::factory()->create([
        'situacao' => SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO,
        'etapa_atual' => EtapaSolicitacao::REVISAO,
        'ciclo_processamento' => 1,
        'enviada_em' => '2026-12-18 12:00:00',
    ]);
}

test('analisa o valor em centavos e a data civil de referência', function (
    int $valorCentavos,
    string $dataDespesa,
    array $motivosEsperados,
) {
    $solicitacao = criarSolicitacaoParaAnalise();
    $despesa = Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create([
        'valor_centavos' => $valorCentavos,
        'data_despesa' => $dataDespesa,
        'numero_comprovante' => 'A001',
    ]);

    $resultados = app(ProcessamentoReembolsoService::class)->analisar(
        new AnalisarSolicitacaoDTO($solicitacao->id, '2026-12-19'),
    );

    expect($resultados)->toHaveCount(1);
    expect($resultados[0]->despesaId)->toBe($despesa->id);
    expect($resultados[0]->valorCentavos)->toBe($valorCentavos);
    expect($resultados[0]->resultado)->toBe(
        $motivosEsperados === [] ? ResultadoDespesa::APROVADA : ResultadoDespesa::REPROVADA,
    );
    expect($resultados[0]->motivos)->toBe($motivosEsperados);
})->with([
    'um centavo' => [1, '2026-12-19', []],
    'abaixo do limite' => [49999, '2026-12-19', []],
    'limite exato e data atual' => [50000, '2026-12-19', []],
    'um centavo acima do limite' => [50001, '2026-12-19', [CodigoMotivoReprovacao::VALOR_ACIMA_LIMITE]],
    'data anterior' => [50000, '2026-12-18', []],
    'data futura' => [50000, '2026-12-20', [CodigoMotivoReprovacao::DATA_FUTURA]],
]);

test('reprova todas as ocorrências normalizadas do comprovante apenas na mesma solicitação', function () {
    $solicitacao = criarSolicitacaoParaAnalise();
    $outraSolicitacao = criarSolicitacaoParaAnalise();
    $categoria = CategoriaDespesa::factory()->create();
    $comprovantes = ['00125', ' 00125 ', "\u{00A0}00125\u{00A0}", '125', 'A01', 'a01', 'B02'];
    $despesas = [];

    foreach ($comprovantes as $comprovante) {
        $despesas[] = Despesa::factory()
            ->for($solicitacao, 'solicitacaoReembolso')
            ->for($categoria, 'categoria')
            ->create([
                'valor_centavos' => 1000,
                'data_despesa' => '2026-12-19',
                'numero_comprovante' => $comprovante,
            ]);
    }

    Despesa::factory()
        ->for($outraSolicitacao, 'solicitacaoReembolso')
        ->for($categoria, 'categoria')
        ->create([
            'valor_centavos' => 1000,
            'data_despesa' => '2026-12-19',
            'numero_comprovante' => 'B02',
        ]);

    $resultados = app(ProcessamentoReembolsoService::class)->analisar(
        new AnalisarSolicitacaoDTO($solicitacao->id, '2026-12-19'),
    );

    expect($resultados)->toHaveCount(7);
    expect(array_column($resultados, 'despesaId'))->toBe(array_column($despesas, 'id'));
    expect(array_column($resultados, 'resultado'))->toBe([
        ResultadoDespesa::REPROVADA,
        ResultadoDespesa::REPROVADA,
        ResultadoDespesa::REPROVADA,
        ResultadoDespesa::APROVADA,
        ResultadoDespesa::APROVADA,
        ResultadoDespesa::APROVADA,
        ResultadoDespesa::APROVADA,
    ]);
    expect(array_column($resultados, 'motivos'))->toBe([
        [CodigoMotivoReprovacao::COMPROVANTE_DUPLICADO],
        [CodigoMotivoReprovacao::COMPROVANTE_DUPLICADO],
        [CodigoMotivoReprovacao::COMPROVANTE_DUPLICADO],
        [],
        [],
        [],
        [],
    ]);
});

test('acumula os três motivos aplicáveis em um único resultado individual', function () {
    $solicitacao = criarSolicitacaoParaAnalise();
    $despesa = Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create([
        'valor_centavos' => 50001,
        'data_despesa' => '2026-12-20',
        'numero_comprovante' => 'A01',
    ]);
    $outraDespesa = Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create([
        'valor_centavos' => 8000,
        'data_despesa' => '2026-12-19',
        'numero_comprovante' => 'A01',
    ]);

    $resultados = app(ProcessamentoReembolsoService::class)->analisar(
        new AnalisarSolicitacaoDTO($solicitacao->id, '2026-12-19'),
    );

    expect($resultados)->toHaveCount(2);
    expect($resultados[0]->despesaId)->toBe($despesa->id);
    expect($resultados[0]->valorCentavos)->toBe(50001);
    expect($resultados[0]->resultado)->toBe(ResultadoDespesa::REPROVADA);
    expect(array_map(fn (CodigoMotivoReprovacao $motivo): string => $motivo->value, $resultados[0]->motivos))
        ->toBe(['valor_acima_limite', 'data_futura', 'comprovante_duplicado']);
    expect(array_map(fn (CodigoMotivoReprovacao $motivo): string => $motivo->mensagem(), $resultados[0]->motivos))
        ->toBe([
            'Valor superior ao limite de R$ 500,00.',
            'Data da despesa posterior à data do processamento.',
            'Número do comprovante repetido nesta solicitação.',
        ]);
    expect($resultados[1]->despesaId)->toBe($outraDespesa->id);
    expect($resultados[1]->resultado)->toBe(ResultadoDespesa::REPROVADA);
    expect($resultados[1]->motivos)->toBe([CodigoMotivoReprovacao::COMPROVANTE_DUPLICADO]);

    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'situacao' => SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO->value,
        'concluida_em' => null,
    ]);
    expect($solicitacao->despesas()->whereNull('resultado')->count())->toBe(2);
    $this->assertDatabaseMissing('motivos_reprovacao', ['despesa_id' => $despesa->id]);
    $this->assertDatabaseMissing('motivos_reprovacao', ['despesa_id' => $outraDespesa->id]);
});

test('impede analisar uma solicitação sem despesas', function () {
    $solicitacao = criarSolicitacaoParaAnalise();

    expect(fn () => app(ProcessamentoReembolsoService::class)->analisar(
        new AnalisarSolicitacaoDTO($solicitacao->id, '2026-12-19'),
    ))->toThrow(UnexpectedValueException::class, 'A solicitação não possui despesas para análise.');
});

test('trata os dados incompletos para análise como falha técnica', function (array $alteracoes) {
    $solicitacao = criarSolicitacaoParaAnalise();
    Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create(array_replace([
        'valor_centavos' => 1000,
        'data_despesa' => '2026-12-19',
        'numero_comprovante' => 'A01',
    ], $alteracoes));

    expect(fn () => app(ProcessamentoReembolsoService::class)->analisar(
        new AnalisarSolicitacaoDTO($solicitacao->id, '2026-12-19'),
    ))->toThrow(UnexpectedValueException::class, 'A solicitação contém uma despesa incompleta para análise.');
})->with([
    'valor ausente' => [['valor_centavos' => null]],
    'data ausente' => [['data_despesa' => null]],
    'comprovante ausente' => [['numero_comprovante' => null]],
    'comprovante em branco' => [['numero_comprovante' => ' ']],
]);
