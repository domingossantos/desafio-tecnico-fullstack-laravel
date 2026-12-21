import { Head, Link, usePage } from '@inertiajs/react';
import { format, parseISO } from 'date-fns';
import {
    ArrowLeft,
    CheckCircle2,
    CircleAlert,
    CircleX,
    Clock,
} from 'lucide-react';
import AcompanhamentoProcessamento from '@/components/acompanhamento-processamento';
import BotaoReprocessarSolicitacao from '@/components/botao-reprocessar-solicitacao';
import CampoInformacao from '@/components/campo-informacao';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { formatarCpf } from '@/lib/cpf';
import { formatadorData } from '@/lib/formato-data';
import { situacoes } from '@/lib/situacoes';
import { formatarValorEmReais } from '@/lib/valores-monetarios';
import { dashboard } from '@/routes';
import { detalhes } from '@/routes/solicitacoes';
import type { BreadcrumbItem, SolicitacaoDetalhada } from '@/types';

function valorEmReais(centavos: number | null): string {
    return centavos === null ? '—' : formatarValorEmReais(centavos);
}

export default function DetalhesSolicitacao({
    solicitacao,
    mensagemConfirmacao,
}: {
    solicitacao: SolicitacaoDetalhada;
    mensagemConfirmacao?: string | null;
}) {
    const { errors } = usePage().props;
    const erroReprocessamento =
        errors.reprocessamento ?? errors.ciclo_processamento;
    const { protocolo, identificacao, despesas } = solicitacao;
    const situacao = situacoes[solicitacao.situacao];
    const processada = solicitacao.situacao === 'processada';
    const falha = solicitacao.situacao === 'falha';
    const aguardando = solicitacao.situacao === 'aguardando_processamento';
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Minhas solicitações', href: dashboard() },
        { title: 'Detalhes', href: detalhes(protocolo) },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Detalhes da solicitação" />
            <div className="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-6 p-4 sm:p-6 lg:p-8">
                <header className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div className="space-y-2">
                        <div className="flex flex-wrap items-center gap-3">
                            <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">
                                Detalhes da solicitação
                            </h1>
                            <Badge
                                variant="outline"
                                className={situacao.classe}
                            >
                                <span
                                    aria-hidden="true"
                                    className="size-1.5 rounded-full bg-current"
                                />
                                {situacao.rotulo}
                            </Badge>
                        </div>
                        <p className="text-sm text-muted-foreground">
                            Protocolo{' '}
                            <span className="font-mono text-xs">
                                {protocolo}
                            </span>
                        </p>
                    </div>
                    <Button asChild variant="outline">
                        <Link href={dashboard()}>
                            <ArrowLeft />
                            Voltar às solicitações
                        </Link>
                    </Button>
                </header>

                {mensagemConfirmacao && (
                    <Alert role="status">
                        <CheckCircle2 />
                        <AlertTitle>{mensagemConfirmacao}</AlertTitle>
                    </Alert>
                )}

                {erroReprocessamento && (
                    <Alert variant="destructive">
                        <CircleAlert />
                        <AlertTitle className="line-clamp-none">
                            {erroReprocessamento}
                        </AlertTitle>
                    </Alert>
                )}

                {!processada && (
                    <Alert
                        variant={falha ? 'destructive' : 'default'}
                        role={falha ? 'alert' : 'status'}
                    >
                        {falha ? <CircleAlert /> : <Clock />}
                        <AlertTitle>
                            {falha
                                ? 'Falha técnica no processamento'
                                : situacao.rotulo}
                        </AlertTitle>
                        <AlertDescription className="gap-3">
                            <p>
                                {falha
                                    ? 'Houve uma falha técnica durante a análise. Você pode iniciar um novo ciclo de processamento, mantendo os dados enviados.'
                                    : aguardando
                                      ? 'Sua solicitação está na fila e aguarda o processamento das despesas.'
                                      : 'As despesas da sua solicitação estão sendo analisadas.'}
                            </p>
                            {falha && (
                                <BotaoReprocessarSolicitacao
                                    protocolo={protocolo}
                                    cicloProcessamento={
                                        solicitacao.ciclo_processamento
                                    }
                                    retornarAosDetalhes
                                />
                            )}
                            {(aguardando ||
                                solicitacao.situacao === 'processando') && (
                                <AcompanhamentoProcessamento
                                    propriedades={['solicitacao']}
                                />
                            )}
                        </AlertDescription>
                    </Alert>
                )}

                <section
                    aria-label={
                        processada ? 'Resultado da análise' : 'Valor solicitado'
                    }
                    className={processada ? 'grid gap-4 sm:grid-cols-3' : ''}
                >
                    <Card className="gap-2">
                        <CardHeader>
                            <CardTitle className="text-sm text-muted-foreground">
                                Total solicitado
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <p className="text-2xl font-semibold tabular-nums">
                                {valorEmReais(
                                    solicitacao.total_solicitado_centavos,
                                )}
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {despesas.length}{' '}
                                {despesas.length === 1 ? 'despesa' : 'despesas'}
                            </p>
                        </CardContent>
                    </Card>
                    {processada && (
                        <>
                            <Card className="gap-2">
                                <CardHeader>
                                    <CardTitle className="flex items-center gap-2 text-sm text-muted-foreground">
                                        <CheckCircle2 className="size-4 text-emerald-600 dark:text-emerald-400" />{' '}
                                        Total aprovado
                                    </CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <p className="text-2xl font-semibold text-emerald-700 tabular-nums dark:text-emerald-300">
                                        {valorEmReais(
                                            solicitacao.total_aprovado_centavos,
                                        )}
                                    </p>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        {solicitacao.quantidade_aprovada ?? '—'}{' '}
                                        {solicitacao.quantidade_aprovada === 1
                                            ? 'despesa aprovada'
                                            : 'despesas aprovadas'}
                                    </p>
                                </CardContent>
                            </Card>
                            <Card className="gap-2">
                                <CardHeader>
                                    <CardTitle className="flex items-center gap-2 text-sm text-muted-foreground">
                                        <CircleX className="size-4 text-destructive" />{' '}
                                        Total reprovado
                                    </CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <p className="text-2xl font-semibold text-destructive tabular-nums">
                                        {valorEmReais(
                                            solicitacao.total_reprovado_centavos,
                                        )}
                                    </p>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        {solicitacao.quantidade_reprovada ??
                                            '—'}{' '}
                                        {solicitacao.quantidade_reprovada === 1
                                            ? 'despesa reprovada'
                                            : 'despesas reprovadas'}
                                    </p>
                                </CardContent>
                            </Card>
                        </>
                    )}
                </section>

                <Card>
                    <CardHeader className="border-b pb-4">
                        <CardTitle>
                            <h2 className="text-lg">Dados da solicitação</h2>
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <dl className="grid gap-x-6 gap-y-5 sm:grid-cols-3">
                            <CampoInformacao
                                titulo="Data de criação"
                                valor={formatadorData.format(
                                    new Date(solicitacao.created_at),
                                )}
                            />
                            <CampoInformacao
                                titulo="Data de envio"
                                valor={
                                    solicitacao.enviada_em
                                        ? formatadorData.format(
                                              new Date(solicitacao.enviada_em),
                                          )
                                        : null
                                }
                            />
                            <CampoInformacao
                                titulo="Data de conclusão"
                                valor={
                                    solicitacao.concluida_em
                                        ? formatadorData.format(
                                              new Date(
                                                  solicitacao.concluida_em,
                                              ),
                                          )
                                        : null
                                }
                            />
                        </dl>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="border-b pb-4">
                        <CardTitle>
                            <h2 className="text-lg">
                                Identificação do solicitante
                            </h2>
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <dl className="grid gap-x-6 gap-y-5 sm:grid-cols-2">
                            <CampoInformacao
                                titulo="Nome do solicitante"
                                valor={identificacao.nome_solicitante}
                            />
                            <CampoInformacao
                                titulo="CPF"
                                valor={
                                    identificacao.cpf
                                        ? formatarCpf(identificacao.cpf)
                                        : null
                                }
                            />
                            <CampoInformacao
                                titulo="E-mail"
                                valor={identificacao.email}
                            />
                            <CampoInformacao
                                titulo="Departamento"
                                valor={identificacao.departamento}
                            />
                            <CampoInformacao
                                titulo="Justificativa"
                                valor={identificacao.justificativa}
                                className="border-t pt-4 sm:col-span-2"
                            />
                        </dl>
                    </CardContent>
                </Card>

                <Card className="gap-0 py-0">
                    <CardHeader className="border-b px-4 py-5 sm:px-6">
                        <CardTitle>
                            <h2 className="text-lg">
                                {processada
                                    ? 'Resultado por despesa'
                                    : 'Despesas enviadas'}
                            </h2>
                        </CardTitle>
                    </CardHeader>
                    <ol className="divide-y">
                        {despesas.map((despesa, indice) => (
                            <li
                                key={despesa.id}
                                className="flex flex-col gap-4 p-4 sm:p-6"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <div className="flex flex-wrap items-center gap-3">
                                        <h3 className="font-semibold">
                                            Despesa {indice + 1}
                                        </h3>
                                        {processada &&
                                            (despesa.resultado ===
                                            'aprovada' ? (
                                                <Badge
                                                    variant="outline"
                                                    className={
                                                        situacoes.processada
                                                            .classe
                                                    }
                                                >
                                                    <CheckCircle2 /> Aprovada
                                                </Badge>
                                            ) : despesa.resultado ===
                                              'reprovada' ? (
                                                <Badge
                                                    variant="outline"
                                                    className={
                                                        situacoes.falha.classe
                                                    }
                                                >
                                                    <CircleX /> Reprovada
                                                </Badge>
                                            ) : (
                                                <Badge variant="outline">
                                                    Sem resultado
                                                </Badge>
                                            ))}
                                    </div>
                                    <p className="font-semibold tabular-nums">
                                        {valorEmReais(despesa.valor_centavos)}
                                    </p>
                                </div>
                                <dl className="grid gap-x-6 gap-y-4 sm:grid-cols-3">
                                    <CampoInformacao
                                        titulo="Descrição"
                                        valor={despesa.descricao}
                                        className="sm:col-span-3"
                                    />
                                    <CampoInformacao
                                        titulo="Categoria"
                                        valor={despesa.categoria_nome}
                                    />
                                    <CampoInformacao
                                        titulo="Data da despesa"
                                        valor={
                                            despesa.data_despesa
                                                ? format(
                                                      parseISO(
                                                          despesa.data_despesa,
                                                      ),
                                                      'dd/MM/yyyy',
                                                  )
                                                : null
                                        }
                                    />
                                    <CampoInformacao
                                        titulo="Número do comprovante"
                                        valor={despesa.numero_comprovante}
                                    />
                                    {despesa.observacoes && (
                                        <CampoInformacao
                                            titulo="Observações"
                                            valor={despesa.observacoes}
                                            className="sm:col-span-3"
                                        />
                                    )}
                                </dl>
                                {processada &&
                                    despesa.motivos_reprovacao.length > 0 && (
                                        <div className="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/60 dark:text-red-300">
                                            <h4 className="font-medium">
                                                Motivos da reprovação
                                            </h4>
                                            <ul className="mt-2 list-disc space-y-1 pl-5">
                                                {despesa.motivos_reprovacao.map(
                                                    (motivo) => (
                                                        <li key={motivo.codigo}>
                                                            {motivo.mensagem}
                                                        </li>
                                                    ),
                                                )}
                                            </ul>
                                        </div>
                                    )}
                            </li>
                        ))}
                    </ol>
                </Card>
            </div>
        </AppLayout>
    );
}
