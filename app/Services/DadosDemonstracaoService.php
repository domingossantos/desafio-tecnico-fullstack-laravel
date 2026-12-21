<?php

namespace App\Services;

use App\DTOs\GerarDadosDemonstracaoDTO;
use App\DTOs\ProcessarSolicitacaoDTO;
use App\Enums\EtapaSolicitacao;
use App\Enums\SituacaoSolicitacao;
use App\Enums\SituacaoTentativa;
use App\Repositories\CategoriaDespesaRepository;
use App\Repositories\DadosDemonstracaoRepository;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Uid\Ulid;

class DadosDemonstracaoService
{
    public function __construct(
        private readonly ProcessamentoReembolsoService $processamentoService,
        private readonly DadosDemonstracaoRepository $dadosRepository,
        private readonly CategoriaDespesaRepository $categoriaRepository,
    ) {}

    public function gerar(GerarDadosDemonstracaoDTO $dados): int
    {
        return DB::transaction(function () use ($dados): int {
            $this->dadosRepository->bloquearUsuario($dados->usuarioId);
            $protocolos = array_fill_keys($this->dadosRepository->protocolosDoUsuario($dados->usuarioId), true);
            $this->categoriaRepository->garantirCategoriasIniciais();
            $categorias = $this->categoriaRepository->listarIdsParaReferencia();
            $numero = 0;
            $criados = 0;

            $grupos = [
                [SituacaoSolicitacao::RASCUNHO, EtapaSolicitacao::IDENTIFICACAO, 'identificacao', 10],
                [SituacaoSolicitacao::RASCUNHO, EtapaSolicitacao::DESPESAS, 'incompletas', 10],
                [SituacaoSolicitacao::RASCUNHO, EtapaSolicitacao::REVISAO, 'aprovadas', 10],
                [SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO, EtapaSolicitacao::REVISAO, 'mistas', 20],
                [SituacaoSolicitacao::PROCESSANDO, EtapaSolicitacao::REVISAO, 'mistas', 10],
                [SituacaoSolicitacao::FALHA, EtapaSolicitacao::REVISAO, 'mistas', 20],
                [SituacaoSolicitacao::PROCESSADA, EtapaSolicitacao::REVISAO, 'aprovadas', 20],
                [SituacaoSolicitacao::PROCESSADA, EtapaSolicitacao::REVISAO, 'reprovadas', 20],
                [SituacaoSolicitacao::PROCESSADA, EtapaSolicitacao::REVISAO, 'mistas', 29],
                [SituacaoSolicitacao::PROCESSADA, EtapaSolicitacao::REVISAO, 'exemplo', 1],
            ];

            foreach ($grupos as [$situacao, $etapa, $perfil, $quantidade]) {
                for ($indice = 0; $indice < $quantidade; $indice++) {
                    $numero++;
                    $protocolo = $this->protocolo($dados->usuarioId, $numero);
                    $protocoloAnterior = sprintf('01h0000000d3m0%012d', $numero);

                    if (isset($protocolos[$protocolo]) || isset($protocolos[$protocoloAnterior])) {
                        continue;
                    }

                    $this->criarSolicitacao($dados->usuarioId, $categorias, $protocolo, $numero, $situacao, $etapa, $perfil);
                    $criados++;
                }
            }

            return $criados;
        });
    }

    private function protocolo(int $usuarioId, int $numero): string
    {
        // A carga utiliza um timestamp fixo e uma parte aleatória determinística por usuário e posição.
        $identificador = hash('sha256', "demonstracao:{$usuarioId}:{$numero}", true);

        return strtolower((string) Ulid::fromBinary(hex2bin('018000000000').substr($identificador, 0, 10)));
    }

    /** @param list<int> $categorias */
    private function criarSolicitacao(
        int $usuarioId,
        array $categorias,
        string $protocolo,
        int $numero,
        SituacaoSolicitacao $situacao,
        EtapaSolicitacao $etapa,
        string $perfil,
    ): void {
        $agora = now();
        $criacao = $agora->subDays(($numero * 37) % 120 + 1)
            ->setTime(fake()->numberBetween(8, 17), fake()->numberBetween(0, 59));
        $envio = match ($situacao) {
            SituacaoSolicitacao::RASCUNHO => null,
            SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO, SituacaoSolicitacao::PROCESSANDO => $agora->subMinutes(2),
            default => $criacao->addHour(),
        };
        $ciclo = match (true) {
            $situacao === SituacaoSolicitacao::RASCUNHO => 0,
            $situacao === SituacaoSolicitacao::PROCESSADA && $numero % 5 === 0 => 2,
            default => 1,
        };

        $identificacaoIncompleta = $perfil === 'identificacao';
        $identificacao = $identificacaoIncompleta && $numero % 2 === 0
            ? ['nome_solicitante' => fake('pt_BR')->name()]
            : [];

        $solicitacaoId = $this->dadosRepository->criarSolicitacao($usuarioId, [
            ...$identificacao,
            'protocolo' => $protocolo,
            'situacao' => $situacao === SituacaoSolicitacao::PROCESSADA
                ? SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO
                : $situacao,
            'etapa_atual' => $etapa,
            'ciclo_processamento' => $ciclo,
            'enviada_em' => $envio,
            'created_at' => $criacao,
            'updated_at' => $envio ?? $criacao,
        ], $identificacaoIncompleta);

        $total = $this->criarDespesas($solicitacaoId, $categorias, $perfil, $criacao, $envio ?? $criacao);
        $this->dadosRepository->atualizarSolicitacao($solicitacaoId, [
            'total_solicitado_centavos' => $total,
            'updated_at' => $envio ?? $criacao,
        ]);

        if ($situacao === SituacaoSolicitacao::PROCESSADA) {
            if ($ciclo === 2) {
                $this->criarTentativasComFalha($solicitacaoId, 1, $envio, ProcessamentoReembolsoService::LIMITE_TENTATIVAS);
            } elseif ($numero % 3 === 0) {
                $this->criarTentativasComFalha($solicitacaoId, 1, $envio, 1);
            }

            Date::withTestNow($envio->addMinutes(3), fn () => $this->processamentoService->processar(
                new ProcessarSolicitacaoDTO($solicitacaoId, $ciclo),
            ));
        } elseif ($situacao === SituacaoSolicitacao::FALHA) {
            $this->criarTentativasComFalha($solicitacaoId, $ciclo, $envio, ProcessamentoReembolsoService::LIMITE_TENTATIVAS);
            $this->dadosRepository->atualizarSolicitacao($solicitacaoId, ['updated_at' => $envio->addMinute()]);
        } elseif ($situacao === SituacaoSolicitacao::PROCESSANDO) {
            $inicio = $envio->addSeconds(10);
            $this->dadosRepository->criarTentativa($solicitacaoId, [
                'ciclo' => $ciclo,
                'data_referencia' => $inicio->toDateString(),
                'iniciada_em' => $inicio,
                'created_at' => $inicio,
                'updated_at' => $inicio,
            ]);
            $this->dadosRepository->atualizarSolicitacao($solicitacaoId, ['updated_at' => $inicio]);
        } elseif ($situacao === SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO && $numero % 2 === 0) {
            $this->criarTentativasComFalha($solicitacaoId, $ciclo, $envio, 1);
            $this->dadosRepository->atualizarSolicitacao($solicitacaoId, ['updated_at' => $envio->addSeconds(3)]);
        }
    }

    /** @param list<int> $categorias */
    private function criarDespesas(int $solicitacaoId, array $categorias, string $perfil, CarbonInterface $criacao, CarbonInterface $referencia): int
    {
        $futura = $referencia->copy()->addDay()->toDateString();
        $itens = match ($perfil) {
            'identificacao' => [],
            'incompletas' => [[], ['categoria_id' => null, 'valor_centavos' => null, 'numero_comprovante' => null]],
            'aprovadas' => [['valor_centavos' => 50000], ...array_fill(0, fake()->numberBetween(0, 4), [])],
            'reprovadas' => [
                ['valor_centavos' => fake()->numberBetween(50001, 90000)],
                ['valor_centavos' => 60000, 'numero_comprovante' => '0002'],
                ['valor_centavos' => 75000, 'numero_comprovante' => '0002', 'data_despesa' => $futura],
            ],
            'mistas' => [
                [],
                ['valor_centavos' => 50001],
                ['data_despesa' => $futura],
                ['numero_comprovante' => '0004'],
                ['numero_comprovante' => '0004'],
            ],
            'exemplo' => array_map(fn (int $valor): array => ['valor_centavos' => $valor], [15000, 30000, 70000, 20000]),
        };
        $total = 0;

        foreach ($itens as $indice => $atributos) {
            $total += $this->dadosRepository->criarDespesa($solicitacaoId, [
                'categoria_id' => fake()->randomElement($categorias),
                'data_despesa' => $referencia->copy()->subDays(fake()->numberBetween(0, 30))->toDateString(),
                'numero_comprovante' => sprintf('%04d', $indice + 1),
                'created_at' => $criacao,
                'updated_at' => $referencia,
                ...$atributos,
            ]);
        }

        return $total;
    }

    private function criarTentativasComFalha(int $solicitacaoId, int $ciclo, CarbonInterface $inicio, int $quantidade): void
    {
        for ($numero = 1; $numero <= $quantidade; $numero++) {
            $fim = $inicio->copy()->addSeconds(3);
            $this->dadosRepository->criarTentativa($solicitacaoId, [
                'ciclo' => $ciclo,
                'numero_tentativa' => $numero,
                'situacao' => SituacaoTentativa::FALHA,
                'data_referencia' => $inicio->toDateString(),
                'iniciada_em' => $inicio,
                'finalizada_em' => $fim,
                'erro' => 'Falha técnica simulada para demonstração.',
                'created_at' => $inicio,
                'updated_at' => $fim,
            ]);
            $inicio = $fim->addSeconds($numero === 1 ? 10 : 30);
        }
    }
}
