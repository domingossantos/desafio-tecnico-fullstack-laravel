import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    CircleAlert,
    Filter,
    Plus,
    ReceiptText,
    X,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import AcompanhamentoProcessamento from '@/components/acompanhamento-processamento';
import BotaoReprocessarSolicitacoes from '@/components/botao-reprocessar-solicitacoes';
import SeletorData from '@/components/seletor-data';
import SolicitacaoLinha from '@/components/solicitacao-linha';
import { Alert, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { situacoes } from '@/lib/situacoes';
import { dashboard } from '@/routes';
import { nova } from '@/routes/solicitacoes';
import type {
    BreadcrumbItem,
    SituacaoSolicitacao,
    SolicitacaoResumo,
} from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Minhas solicitações', href: dashboard() },
];

type Filtros = {
    protocolo: string;
    nome_solicitante: string;
    situacao: SituacaoSolicitacao | 'todas';
    inicio: string;
    fim: string;
};

const filtrosIniciais: Filtros = {
    protocolo: '',
    nome_solicitante: '',
    situacao: 'todas',
    inicio: '',
    fim: '',
};
type Props = {
    solicitacoes: SolicitacaoResumo[];
    temSolicitacoesEmAndamento: boolean;
    mensagemConfirmacao?: string | null;
    filtros: Filtros;
    paginacao: {
        pagina_atual: number;
        total_paginas: number;
        total_registros: number;
        primeiro_registro: number;
        ultimo_registro: number;
    };
};

export default function MinhasSolicitacoes({
    solicitacoes: registros,
    temSolicitacoesEmAndamento,
    mensagemConfirmacao,
    filtros: filtrosAplicados,
    paginacao,
}: Props) {
    const { errors } = usePage().props;
    const erroReprocessamento =
        errors.reprocessamento ??
        errors.ciclo_processamento ??
        errors.solicitacoes ??
        Object.entries(errors).find(([campo]) =>
            campo.startsWith('solicitacoes.'),
        )?.[1];
    const erroFiltros =
        errors.protocolo ??
        errors.nome_solicitante ??
        errors.situacao ??
        errors.inicio ??
        errors.fim ??
        errors.pagina ??
        errors.limpar_filtros;
    const [filtros, setFiltros] = useState<Filtros>(filtrosAplicados);
    const [consultando, setConsultando] = useState(false);
    const [selecao, setSelecao] = useState<Record<string, number | undefined>>(
        {},
    );
    const {
        pagina_atual: paginaAtual,
        total_paginas: totalPaginas,
        total_registros: totalRegistros,
        primeiro_registro: primeiroRegistro,
        ultimo_registro: ultimoRegistro,
    } = paginacao;

    const periodoInvalido =
        !!filtros.inicio && !!filtros.fim && filtros.inicio > filtros.fim;
    const temFiltros =
        !!filtrosAplicados.protocolo ||
        !!filtrosAplicados.nome_solicitante ||
        filtrosAplicados.situacao !== 'todas' ||
        !!filtrosAplicados.inicio ||
        !!filtrosAplicados.fim;
    const acompanhando =
        temSolicitacoesEmAndamento ||
        registros.some(
            (solicitacao) =>
                solicitacao.situacao === 'aguardando_processamento' ||
                solicitacao.situacao === 'processando',
        );
    const selecionaveis = registros.filter(
        (solicitacao) => solicitacao.situacao === 'falha',
    );
    const selecionadas = selecionaveis.filter(
        (solicitacao) =>
            selecao[solicitacao.protocolo] === solicitacao.ciclo_processamento,
    );
    const todasSelecionadas =
        selecionaveis.length > 0 &&
        selecionadas.length === selecionaveis.length;

    function selecionarSolicitacao(
        solicitacao: SolicitacaoResumo,
        marcada: boolean,
    ) {
        setSelecao((atual) => ({
            ...atual,
            [solicitacao.protocolo]: marcada
                ? solicitacao.ciclo_processamento
                : undefined,
        }));
    }

    function selecionarTodas(marcadas: boolean) {
        setSelecao(
            marcadas
                ? Object.fromEntries(
                      selecionaveis.map((solicitacao) => [
                          solicitacao.protocolo,
                          solicitacao.ciclo_processamento,
                      ]),
                  )
                : {},
        );
    }

    function consultar(criterios: Filtros, pagina = 1) {
        setSelecao({});
        const query = {
            protocolo: criterios.protocolo.trim() || undefined,
            nome_solicitante: criterios.nome_solicitante.trim() || undefined,
            situacao:
                criterios.situacao === 'todas' ? undefined : criterios.situacao,
            inicio: criterios.inicio || undefined,
            fim: criterios.fim || undefined,
            pagina: pagina > 1 ? pagina : undefined,
        };
        const limpar = Object.values(query).every(
            (valor) => valor === undefined,
        );

        router.get(
            dashboard.url({
                query: {
                    ...query,
                    limpar_filtros: limpar ? true : undefined,
                },
            }),
            {},
            {
                preserveScroll: true,
                preserveState: 'errors',
                onStart: () => setConsultando(true),
                onFinish: () => setConsultando(false),
            },
        );
    }

    function aplicarFiltros(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (periodoInvalido || consultando) return;

        consultar(filtros);
    }

    function limparFiltros() {
        consultar(filtrosIniciais);
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Minhas solicitações" />

            <div className="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-6 p-4 sm:p-6 lg:p-8">
                <header className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div className="space-y-1">
                        <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">
                            Minhas solicitações
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Consulte e acompanhe seus pedidos de reembolso.
                        </p>
                    </div>
                    <Button asChild size="lg">
                        <Link href={nova()}>
                            <Plus />
                            Nova solicitação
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

                {acompanhando && (
                    <AcompanhamentoProcessamento
                        propriedades={[
                            'solicitacoes',
                            'paginacao',
                            'temSolicitacoesEmAndamento',
                        ]}
                    />
                )}

                <section
                    aria-label="Solicitações de reembolso"
                    aria-busy={consultando}
                    className="overflow-hidden rounded-xl border bg-card shadow-xs"
                >
                    <form
                        aria-label="Filtros de solicitações"
                        onSubmit={aplicarFiltros}
                        noValidate
                        className="grid gap-4 p-4 sm:grid-cols-2 sm:p-5 xl:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_minmax(0,1fr)_auto]"
                    >
                        <div className="grid min-w-0 gap-2 xl:col-span-2">
                            <Label htmlFor="protocolo">Protocolo</Label>
                            <Input
                                id="protocolo"
                                type="search"
                                value={filtros.protocolo}
                                onChange={(event) =>
                                    setFiltros({
                                        ...filtros,
                                        protocolo: event.target.value,
                                    })
                                }
                                placeholder="Informe o protocolo completo"
                                autoComplete="off"
                                spellCheck={false}
                                disabled={consultando}
                                aria-invalid={!!errors.protocolo}
                                aria-describedby={
                                    errors.protocolo
                                        ? 'erro-filtros'
                                        : undefined
                                }
                            />
                        </div>

                        <div className="grid min-w-0 gap-2 xl:col-span-2">
                            <Label htmlFor="nome-solicitante">
                                Nome do solicitante
                            </Label>
                            <Input
                                id="nome-solicitante"
                                type="search"
                                value={filtros.nome_solicitante}
                                onChange={(event) =>
                                    setFiltros({
                                        ...filtros,
                                        nome_solicitante: event.target.value,
                                    })
                                }
                                placeholder="Digite o nome ou parte dele"
                                maxLength={255}
                                autoComplete="off"
                                disabled={consultando}
                                aria-invalid={!!errors.nome_solicitante}
                                aria-describedby={
                                    errors.nome_solicitante
                                        ? 'erro-filtros'
                                        : undefined
                                }
                            />
                        </div>

                        <div className="grid min-w-0 gap-2">
                            <Label htmlFor="situacao">Situação</Label>
                            <Select
                                disabled={consultando}
                                value={filtros.situacao}
                                onValueChange={(valor) =>
                                    setFiltros({
                                        ...filtros,
                                        situacao: valor as Filtros['situacao'],
                                    })
                                }
                            >
                                <SelectTrigger id="situacao" className="w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="todas">
                                        Todas as situações
                                    </SelectItem>
                                    {Object.entries(situacoes).map(
                                        ([valor, { rotulo }]) => (
                                            <SelectItem
                                                key={valor}
                                                value={valor}
                                            >
                                                {rotulo}
                                            </SelectItem>
                                        ),
                                    )}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="grid min-w-0 gap-2">
                            <Label htmlFor="data-inicio">Data inicial</Label>
                            <SeletorData
                                disabled={consultando}
                                id="data-inicio"
                                valor={filtros.inicio}
                                maximo={filtros.fim || undefined}
                                aoAlterar={(valor) =>
                                    setFiltros({
                                        ...filtros,
                                        inicio: valor,
                                    })
                                }
                                aria-invalid={periodoInvalido}
                                aria-describedby={
                                    periodoInvalido ? 'erro-periodo' : undefined
                                }
                            />
                        </div>

                        <div className="grid min-w-0 gap-2">
                            <Label htmlFor="data-fim">Data final</Label>
                            <SeletorData
                                disabled={consultando}
                                id="data-fim"
                                valor={filtros.fim}
                                minimo={filtros.inicio || undefined}
                                aoAlterar={(valor) =>
                                    setFiltros({
                                        ...filtros,
                                        fim: valor,
                                    })
                                }
                                aria-invalid={periodoInvalido}
                                aria-describedby={
                                    periodoInvalido ? 'erro-periodo' : undefined
                                }
                            />
                        </div>

                        <div className="flex flex-wrap items-end gap-2 xl:justify-end">
                            <Button
                                type="submit"
                                disabled={periodoInvalido || consultando}
                            >
                                <Filter />
                                {consultando ? 'Consultando...' : 'Filtrar'}
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={limparFiltros}
                                disabled={consultando}
                            >
                                <X />
                                Limpar
                            </Button>
                        </div>

                        {periodoInvalido && (
                            <p
                                id="erro-periodo"
                                role="alert"
                                className="text-sm text-destructive sm:col-span-2 xl:col-span-4"
                            >
                                A data final deve ser igual ou posterior à data
                                inicial.
                            </p>
                        )}
                        {erroFiltros && (
                            <p
                                id="erro-filtros"
                                role="alert"
                                className="text-sm text-destructive sm:col-span-2 xl:col-span-4"
                            >
                                {erroFiltros}
                            </p>
                        )}
                    </form>

                    <div className="flex flex-wrap items-center justify-between gap-3 border-t px-4 py-3 sm:px-5">
                        <p
                            className="text-sm text-muted-foreground"
                            aria-live="polite"
                        >
                            {selecionadas.length} de {selecionaveis.length} em
                            falha selecionadas
                        </p>
                        <BotaoReprocessarSolicitacoes
                            solicitacoes={selecionadas}
                            desabilitado={consultando}
                            aoConcluir={() => setSelecao({})}
                        />
                    </div>

                    <div className="overflow-x-auto border-y">
                        <table className="w-full min-w-[1000px] text-left text-sm">
                            <thead className="bg-muted/50 text-xs font-medium text-muted-foreground">
                                <tr>
                                    <th scope="col" className="px-4 py-3">
                                        <Checkbox
                                            aria-label="Selecionar todas as solicitações em falha desta página"
                                            checked={
                                                todasSelecionadas
                                                    ? true
                                                    : selecionadas.length > 0
                                                      ? 'indeterminate'
                                                      : false
                                            }
                                            disabled={
                                                consultando ||
                                                selecionaveis.length === 0
                                            }
                                            onCheckedChange={(marcadas) =>
                                                selecionarTodas(
                                                    marcadas === true,
                                                )
                                            }
                                            className="cursor-pointer"
                                        />
                                    </th>
                                    <th scope="col" className="px-5 py-3">
                                        Protocolo
                                    </th>
                                    <th scope="col" className="px-5 py-3">
                                        Nome do solicitante
                                    </th>
                                    <th scope="col" className="px-4 py-3">
                                        Data de criação
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-4 py-3 text-right"
                                    >
                                        Valor solicitado
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-4 py-3 text-right"
                                    >
                                        Valor aprovado
                                    </th>
                                    <th scope="col" className="px-4 py-3">
                                        Situação
                                    </th>
                                    <th scope="col" className="px-4 py-3">
                                        Data de conclusão
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-5 py-3 text-right"
                                    >
                                        Ações
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {registros.map((solicitacao) => (
                                    <SolicitacaoLinha
                                        key={solicitacao.id}
                                        solicitacao={solicitacao}
                                        selecionada={selecionadas.includes(
                                            solicitacao,
                                        )}
                                        selecaoDesabilitada={consultando}
                                        aoSelecionar={(marcada) =>
                                            selecionarSolicitacao(
                                                solicitacao,
                                                marcada,
                                            )
                                        }
                                    />
                                ))}
                            </tbody>
                        </table>
                    </div>

                    {registros.length === 0 && (
                        <div
                            role="status"
                            className="flex min-h-72 flex-col items-center justify-center px-6 py-14 text-center"
                        >
                            <div className="mb-4 flex size-14 items-center justify-center rounded-2xl border bg-muted text-muted-foreground">
                                <ReceiptText
                                    aria-hidden="true"
                                    className="size-7"
                                />
                            </div>
                            <h2 className="text-base font-semibold">
                                {temFiltros
                                    ? 'Nenhuma solicitação encontrada'
                                    : 'Nenhuma solicitação cadastrada'}
                            </h2>
                            <p className="mt-1.5 max-w-sm text-sm leading-relaxed text-muted-foreground">
                                {temFiltros
                                    ? 'Revise os filtros informados para encontrar suas solicitações.'
                                    : 'Seus pedidos de reembolso aparecerão aqui após a criação da primeira solicitação.'}
                            </p>
                            {temFiltros && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={limparFiltros}
                                    disabled={consultando}
                                    className="mt-4"
                                >
                                    Limpar filtros
                                </Button>
                            )}
                        </div>
                    )}

                    <footer className="flex flex-col items-start justify-between gap-3 border-t p-4 sm:flex-row sm:items-center sm:px-5">
                        <p
                            className="text-sm text-muted-foreground"
                            aria-live="polite"
                        >
                            {totalRegistros === 0
                                ? '0 solicitações'
                                : `Exibindo ${primeiroRegistro}–${ultimoRegistro} de ${totalRegistros} solicitações`}
                        </p>
                        <nav
                            aria-label="Paginação"
                            className="flex items-center gap-2"
                        >
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={consultando || paginaAtual === 1}
                                onClick={() =>
                                    consultar(filtrosAplicados, paginaAtual - 1)
                                }
                                aria-label="Página anterior"
                            >
                                <ChevronLeft />
                                <span className="hidden sm:inline">
                                    Anterior
                                </span>
                            </Button>
                            <span className="px-1 text-sm whitespace-nowrap text-muted-foreground">
                                Página {paginaAtual} de {totalPaginas}
                            </span>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={
                                    consultando || paginaAtual === totalPaginas
                                }
                                onClick={() =>
                                    consultar(filtrosAplicados, paginaAtual + 1)
                                }
                                aria-label="Próxima página"
                            >
                                <span className="hidden sm:inline">
                                    Próxima
                                </span>
                                <ChevronRight />
                            </Button>
                        </nav>
                    </footer>
                </section>
            </div>
        </AppLayout>
    );
}
