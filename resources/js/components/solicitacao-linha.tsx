import { Link } from '@inertiajs/react';
import { Eye, PencilLine } from 'lucide-react';
import { formatadorData } from '@/lib/formato-data';
import { situacoes } from '@/lib/situacoes';
import { formatarValorEmReais } from '@/lib/valores-monetarios';
import type { SolicitacaoResumo } from '@/types';
import BotaoReprocessarSolicitacao from './botao-reprocessar-solicitacao';
import { Badge } from './ui/badge';
import { Button } from './ui/button';
import { Checkbox } from './ui/checkbox';

export default function SolicitacaoLinha({
    solicitacao,
    selecionada,
    selecaoDesabilitada,
    aoSelecionar,
}: {
    solicitacao: SolicitacaoResumo;
    selecionada: boolean;
    selecaoDesabilitada: boolean;
    aoSelecionar: (selecionada: boolean) => void;
}) {
    const situacao = situacoes[solicitacao.situacao];
    const rascunho = solicitacao.situacao === 'rascunho';
    const IconeAcao = rascunho ? PencilLine : Eye;
    const rotuloAcao = rascunho ? 'Continuar' : 'Ver detalhes';

    return (
        <tr className="transition-colors hover:bg-muted/40">
            <td className="px-4 py-4">
                <Checkbox
                    aria-label={`Selecionar solicitação ${solicitacao.protocolo}`}
                    checked={selecionada}
                    disabled={
                        selecaoDesabilitada || solicitacao.situacao !== 'falha'
                    }
                    onCheckedChange={(marcada) =>
                        aoSelecionar(marcada === true)
                    }
                    className="cursor-pointer"
                />
            </td>
            <td className="px-5 py-4 font-mono text-xs font-medium">
                {solicitacao.protocolo}
            </td>
            <td className="px-5 py-4 font-medium">
                {solicitacao.nome_solicitante || '—'}
            </td>
            <td className="px-4 py-4 whitespace-nowrap text-muted-foreground">
                {formatadorData.format(new Date(solicitacao.created_at))}
            </td>
            <td className="px-4 py-4 text-right font-medium whitespace-nowrap tabular-nums">
                {formatarValorEmReais(solicitacao.total_solicitado_centavos)}
            </td>
            <td className="px-4 py-4 text-right font-medium whitespace-nowrap tabular-nums">
                {typeof solicitacao.total_aprovado_centavos === 'number'
                    ? formatarValorEmReais(solicitacao.total_aprovado_centavos)
                    : '—'}
            </td>
            <td className="px-4 py-4">
                <Badge variant="outline" className={situacao.classe}>
                    <span
                        aria-hidden="true"
                        className="size-1.5 rounded-full bg-current"
                    />
                    {situacao.rotulo}
                </Badge>
            </td>
            <td className="px-4 py-4 whitespace-nowrap text-muted-foreground">
                {solicitacao.concluida_em
                    ? formatadorData.format(new Date(solicitacao.concluida_em))
                    : '—'}
            </td>
            <td className="px-5 py-4 text-right">
                <div className="flex items-center justify-end gap-1">
                    {solicitacao.url ? (
                        <Button variant="ghost" size="sm" asChild>
                            <Link href={solicitacao.url}>
                                <IconeAcao />
                                {rotuloAcao}
                            </Link>
                        </Button>
                    ) : (
                        <Button variant="ghost" size="sm" disabled>
                            <IconeAcao />
                            {rotuloAcao}
                        </Button>
                    )}
                    {solicitacao.situacao === 'falha' && (
                        <BotaoReprocessarSolicitacao
                            protocolo={solicitacao.protocolo}
                            cicloProcessamento={solicitacao.ciclo_processamento}
                        />
                    )}
                </div>
            </td>
        </tr>
    );
}
