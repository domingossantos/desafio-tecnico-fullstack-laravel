<?php

namespace App\Services;

use App\DTOs\ConsultarRascunhoDTO;
use App\DTOs\SalvarDespesasDTO;
use App\Enums\AcaoDespesas;
use App\Enums\EtapaSolicitacao;
use App\Repositories\CategoriaDespesaRepository;
use App\Repositories\DespesaRepository;
use App\Repositories\SolicitacaoReembolsoRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class DespesaService
{
    public function __construct(
        private readonly DespesaRepository $despesaRepository,
        private readonly SolicitacaoReembolsoRepository $solicitacaoRepository,
        private readonly CategoriaDespesaRepository $categoriaRepository,
        private readonly SolicitacaoReembolsoService $solicitacaoService,
    ) {}

    public function consultar(ConsultarRascunhoDTO $dados): array
    {
        $rascunho = $this->solicitacaoService->consultarRascunho($dados);

        return [
            ...$rascunho,
            'despesas' => $rascunho['etapa_atual'] === EtapaSolicitacao::IDENTIFICACAO
                ? []
                : $this->despesaRepository->listarDaSolicitacao($rascunho['id']),
        ];
    }

    public function salvar(SalvarDespesasDTO $dados): void
    {
        DB::transaction(function () use ($dados): void {
            $solicitacao = $this->solicitacaoRepository->buscarDoUsuario(
                $dados->usuarioId,
                $dados->protocolo,
                bloquear: true,
            );

            Gate::authorize('editar', $solicitacao);

            if ($solicitacao->etapa_atual === EtapaSolicitacao::IDENTIFICACAO) {
                if ($dados->acao === AcaoDespesas::VOLTAR) {
                    return;
                }

                throw ValidationException::withMessages([
                    'despesas' => 'Conclua a identificação antes de editar as despesas.',
                ]);
            }

            $totalCentavos = $this->validarDespesas($solicitacao->id, $dados);

            $this->despesaRepository->sincronizar($solicitacao->id, $dados->despesas);

            $etapa = match ($dados->acao) {
                AcaoDespesas::AVANCAR => EtapaSolicitacao::REVISAO,
                AcaoDespesas::SALVAR => EtapaSolicitacao::DESPESAS,
                AcaoDespesas::VOLTAR => EtapaSolicitacao::IDENTIFICACAO,
            };

            $this->solicitacaoRepository->atualizarEtapaETotal($solicitacao, $etapa, $totalCentavos);
        });
    }

    private function validarDespesas(int $solicitacaoId, SalvarDespesasDTO $dados): int
    {
        $idsDespesas = $this->despesaRepository->listarIdsDaSolicitacao($solicitacaoId);
        $idsCategorias = [];

        foreach ($dados->despesas as $despesa) {
            if ($despesa->categoriaId !== null) {
                $idsCategorias[] = $despesa->categoriaId;
            }
        }

        $categoriasExistentes = $this->categoriaRepository->buscarIdsParaReferencia(array_values(array_unique($idsCategorias)));
        $total = 0;
        $erros = [];

        foreach ($dados->despesas as $indice => $despesa) {
            if ($despesa->id !== null && ! in_array($despesa->id, $idsDespesas, true)) {
                $erros["despesas.{$indice}.id"] = 'Esta despesa não pertence à solicitação.';
            }

            if ($despesa->categoriaId !== null && ! in_array($despesa->categoriaId, $categoriasExistentes, true)) {
                $erros["despesas.{$indice}.categoria_id"] = 'A categoria selecionada não está mais disponível.';
            }

            $valor = $despesa->valorCentavos ?? 0;

            if ($valor > SolicitacaoReembolsoService::LIMITE_TOTAL_CENTAVOS - $total) {
                $erros['despesas'] = 'O valor total solicitado excede R$ 9.999.999.999,99.';
            } else {
                $total += $valor;
            }
        }

        if ($erros !== []) {
            throw ValidationException::withMessages($erros);
        }

        return $total;
    }
}
