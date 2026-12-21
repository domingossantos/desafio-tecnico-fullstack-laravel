import { Head, router } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Plus, ReceiptText, Save } from 'lucide-react';
import { useRef, useState } from 'react';
import FormularioDespesa from '@/components/formulario-despesa';
import GestaoCategorias from '@/components/gestao-categorias';
import IndicadorEtapasSolicitacao from '@/components/indicador-etapas-solicitacao';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import {
    converterValorParaCentavos,
    formatarValorDecimal,
    formatarValorEmReais,
    limiteValorCentavos,
} from '@/lib/valores-monetarios';
import { dashboard } from '@/routes';
import { despesas, salvarDespesas } from '@/routes/solicitacoes';
import type {
    BreadcrumbItem,
    CategoriaDespesa,
    DespesaEmEdicao,
    DespesaPersistida,
} from '@/types';

type AcaoDespesas = 'avancar' | 'salvar' | 'voltar';

function criarDespesa(chave: number): DespesaEmEdicao {
    return {
        chave,
        id: null,
        categoria_id: null,
        descricao: '',
        data_despesa: '',
        valor: '',
        numero_comprovante: '',
        observacoes: '',
    };
}

export default function Despesas({
    protocolo,
    categorias,
    despesas: despesasSalvas = [],
}: {
    protocolo: string;
    categorias: CategoriaDespesa[];
    despesas?: DespesaPersistida[];
}) {
    const [itens, setItens] = useState<DespesaEmEdicao[]>(() =>
        despesasSalvas.length === 0
            ? [criarDespesa(1)]
            : despesasSalvas.map((item, indice) => ({
                  chave: indice + 1,
                  id: item.id,
                  categoria_id: item.categoria_id,
                  descricao: item.descricao ?? '',
                  data_despesa: item.data_despesa ?? '',
                  valor:
                      item.valor_centavos === null
                          ? ''
                          : formatarValorDecimal(item.valor_centavos),
                  numero_comprovante: item.numero_comprovante ?? '',
                  observacoes: item.observacoes ?? '',
              })),
    );
    const [erros, setErros] = useState<Record<string, string>>({});
    const [acaoEmAndamento, setAcaoEmAndamento] = useState<AcaoDespesas | null>(
        null,
    );
    const processando = acaoEmAndamento !== null;
    const proximaChave = useRef(Math.max(despesasSalvas.length, 1) + 1);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Minhas solicitações', href: dashboard() },
        { title: 'Despesas', href: despesas(protocolo) },
    ];

    const totalCentavos = itens.reduce(
        (total, item) => total + (converterValorParaCentavos(item.valor) ?? 0),
        0,
    );

    const podeAvancar =
        !processando &&
        itens.length > 0 &&
        totalCentavos <= limiteValorCentavos &&
        itens.every(
            (item) =>
                categorias.some(
                    (categoria) => categoria.id === item.categoria_id,
                ) &&
                item.descricao.trim() !== '' &&
                item.data_despesa !== '' &&
                converterValorParaCentavos(item.valor) !== null &&
                item.numero_comprovante.trim() !== '',
        );

    function adicionarDespesa() {
        const chave = proximaChave.current++;
        setItens((atuais) => [...atuais, criarDespesa(chave)]);
    }

    function alterarDespesa(
        chave: number,
        dados: Partial<Omit<DespesaEmEdicao, 'chave'>>,
    ) {
        setItens((atuais) =>
            atuais.map((item) =>
                item.chave === chave ? { ...item, ...dados } : item,
            ),
        );
        limparErroDoCampo(chave, dados);
    }

    function limparErroDoCampo(
        chave: number,
        dados: Partial<Omit<DespesaEmEdicao, 'chave'>>,
    ) {
        const indice = itens.findIndex((item) => item.chave === chave);

        setErros((atuais) => {
            const atualizados = { ...atuais };

            for (const campo of Object.keys(dados)) {
                const campoValidado =
                    campo === 'valor' ? 'valor_centavos' : campo;
                delete atualizados[`despesas.${indice}.${campoValidado}`];
            }

            delete atualizados.despesas;
            return atualizados;
        });
    }

    function limparCategoriaExcluida(categoriaId: number) {
        setItens((atuais) =>
            atuais.map((item) =>
                item.categoria_id === categoriaId
                    ? { ...item, categoria_id: null }
                    : item,
            ),
        );
    }

    function removerDespesa(chave: number) {
        setItens((atuais) => atuais.filter((item) => item.chave !== chave));
        setErros({});
    }

    function salvar(acao: AcaoDespesas) {
        if (processando) return;

        if (
            itens.some(
                (item) =>
                    item.valor !== '' &&
                    converterValorParaCentavos(item.valor) === null,
            )
        ) {
            setErros((atuais) => ({
                ...atuais,
                despesas: 'Corrija os valores inválidos antes de continuar.',
            }));
            return;
        }

        setErros({});
        setAcaoEmAndamento(acao);

        router.post(
            salvarDespesas.url(protocolo),
            {
                acao,
                despesas: itens.map((item) => ({
                    id: item.id,
                    categoria_id: item.categoria_id,
                    descricao: item.descricao,
                    data_despesa: item.data_despesa,
                    valor_centavos: converterValorParaCentavos(item.valor),
                    numero_comprovante: item.numero_comprovante,
                    observacoes: item.observacoes,
                })),
            },
            {
                preserveState: true,
                preserveScroll: true,
                onError: setErros,
                onFinish: () => setAcaoEmAndamento(null),
            },
        );
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Despesas da solicitação" />
            <div className="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-6 p-4 sm:p-6 lg:p-8">
                <header className="space-y-1">
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        className="mb-2 -ml-2"
                        disabled={processando}
                        onClick={() => salvar('salvar')}
                    >
                        <ArrowLeft />
                        Minhas solicitações
                    </Button>
                    <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">
                        Nova solicitação de reembolso
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Protocolo{' '}
                        <span className="font-mono text-xs">{protocolo}</span>
                    </p>
                </header>

                <IndicadorEtapasSolicitacao
                    etapaAtual={2}
                    acoes={{
                        1: processando ? undefined : () => salvar('voltar'),
                        3: podeAvancar ? () => salvar('avancar') : undefined,
                    }}
                />

                <form
                    noValidate
                    aria-busy={processando}
                    onSubmit={(evento) => {
                        evento.preventDefault();
                        if (evento.target === evento.currentTarget)
                            salvar('avancar');
                    }}
                    className="flex flex-col gap-6"
                >
                    <section
                        aria-labelledby="titulo-despesas"
                        className="flex flex-col gap-4"
                    >
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div className="space-y-1">
                                <h2
                                    id="titulo-despesas"
                                    className="text-lg font-semibold"
                                >
                                    Despesas da solicitação
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    Adicione os gastos que deseja reembolsar.
                                </p>
                            </div>
                            <Button
                                type="button"
                                onClick={adicionarDespesa}
                                disabled={processando}
                            >
                                <Plus />
                                Adicionar despesa
                            </Button>
                        </div>

                        <InputError
                            role="alert"
                            message={
                                erros.despesas ||
                                erros.acao ||
                                (Object.keys(erros).length > 0
                                    ? 'Revise os campos indicados antes de continuar.'
                                    : undefined)
                            }
                        />

                        {itens.map((item, indice) => (
                            <FormularioDespesa
                                key={item.chave}
                                despesa={item}
                                numero={indice + 1}
                                categorias={categorias}
                                erros={erros}
                                processando={processando}
                                aoAlterar={(dados) =>
                                    alterarDespesa(item.chave, dados)
                                }
                                aoExcluirCategoria={limparCategoriaExcluida}
                                aoRemover={() => removerDespesa(item.chave)}
                            />
                        ))}

                        {itens.length === 0 && (
                            <div className="flex flex-col items-center gap-3 rounded-xl border border-dashed p-8 text-center">
                                <ReceiptText
                                    className="size-8 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <h3 className="text-sm font-medium">
                                    Nenhuma despesa adicionada
                                </h3>
                                <div className="flex flex-wrap justify-center gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={adicionarDespesa}
                                        disabled={processando}
                                    >
                                        <Plus />
                                        Adicionar despesa
                                    </Button>
                                    <GestaoCategorias
                                        categorias={categorias}
                                        aoExcluir={limparCategoriaExcluida}
                                        desabilitado={processando}
                                    />
                                </div>
                            </div>
                        )}

                        {itens.length > 0 && (
                            <Button
                                type="button"
                                variant="outline"
                                className="border-dashed"
                                onClick={adicionarDespesa}
                                disabled={processando}
                            >
                                <Plus />
                                Adicionar outra despesa
                            </Button>
                        )}
                    </section>

                    <Card className="gap-4 p-4 sm:p-6">
                        <div className="flex flex-wrap items-center justify-between gap-4">
                            <div className="space-y-1">
                                <h2 className="text-sm font-medium text-muted-foreground">
                                    Valor total solicitado
                                </h2>
                                <p
                                    className="text-2xl font-semibold tracking-tight tabular-nums"
                                    aria-live="polite"
                                >
                                    {formatarValorEmReais(totalCentavos)}
                                </p>
                            </div>
                            <p className="text-sm text-muted-foreground">
                                {itens.length}{' '}
                                {itens.length === 1 ? 'despesa' : 'despesas'}
                            </p>
                        </div>
                        <InputError
                            message={
                                totalCentavos > limiteValorCentavos
                                    ? 'O valor total solicitado excede R$ 9.999.999.999,99.'
                                    : undefined
                            }
                        />
                        <div className="flex flex-col gap-4 border-t pt-4">
                            <p className="text-sm text-muted-foreground">
                                Salve o rascunho para continuar o preenchimento
                                mais tarde.
                            </p>
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={processando}
                                    onClick={() => salvar('voltar')}
                                >
                                    <ArrowLeft />
                                    {acaoEmAndamento === 'voltar'
                                        ? 'Salvando...'
                                        : 'Voltar'}
                                </Button>
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={processando}
                                        onClick={() => salvar('salvar')}
                                    >
                                        <Save />
                                        {acaoEmAndamento === 'salvar'
                                            ? 'Salvando...'
                                            : 'Salvar rascunho e sair'}
                                    </Button>
                                    <Button
                                        type="submit"
                                        disabled={processando}
                                    >
                                        {acaoEmAndamento === 'avancar'
                                            ? 'Salvando...'
                                            : 'Avançar'}
                                        <ArrowRight />
                                    </Button>
                                </div>
                            </div>
                        </div>
                    </Card>
                </form>
            </div>
        </AppLayout>
    );
}
