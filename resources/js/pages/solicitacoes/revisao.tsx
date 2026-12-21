import { Head, Link, router, useForm } from '@inertiajs/react';
import { format, parseISO } from 'date-fns';
import { ArrowLeft, PencilLine, Save, Send } from 'lucide-react';
import { useState } from 'react';
import CampoInformacao from '@/components/campo-informacao';
import IndicadorEtapasSolicitacao from '@/components/indicador-etapas-solicitacao';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import AppLayout from '@/layouts/app-layout';
import { formatarCpf } from '@/lib/cpf';
import { formatarValorEmReais } from '@/lib/valores-monetarios';
import { dashboard } from '@/routes';
import {
    confirmar,
    despesas,
    identificacao,
    revisao,
} from '@/routes/solicitacoes';
import type {
    BreadcrumbItem,
    DespesaPersistida,
    IdentificacaoSolicitante,
} from '@/types';

type Props = {
    protocolo: string;
    identificacao: IdentificacaoSolicitante;
    despesas: DespesaPersistida[];
    totalCentavos: number;
};

export default function Revisao({
    protocolo,
    identificacao: dadosIdentificacao,
    despesas: despesasSalvas,
    totalCentavos,
}: Props) {
    const [confirmacaoAberta, setConfirmacaoAberta] = useState(false);
    const formulario = useForm<Record<string, string>>({});

    function confirmarSolicitacao() {
        formulario.post(confirmar.url(protocolo), {
            preserveScroll: true,
            onSuccess: () => setConfirmacaoAberta(false),
        });
    }

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Minhas solicitações', href: dashboard() },
        { title: 'Revisão', href: revisao(protocolo) },
    ];

    const quantidadeDespesas =
        despesasSalvas.length === 1
            ? '1 despesa'
            : `${despesasSalvas.length} despesas`;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Revisão da solicitação" />
            <div className="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-6 p-4 sm:p-6 lg:p-8">
                <header className="space-y-1">
                    <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">
                        Nova solicitação de reembolso
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Protocolo{' '}
                        <span className="font-mono text-xs">{protocolo}</span>
                    </p>
                    <p className="text-sm text-muted-foreground">
                        Confira os dados e os valores da sua solicitação.
                    </p>
                </header>

                <IndicadorEtapasSolicitacao
                    etapaAtual={3}
                    acoes={{
                        1: () => router.get(identificacao.url(protocolo)),
                        2: () => router.get(despesas.url(protocolo)),
                    }}
                />

                <Card>
                    <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3 border-b pb-4">
                        <CardTitle>
                            <h2 className="text-lg">
                                Identificação do solicitante
                            </h2>
                        </CardTitle>
                        <Button asChild variant="outline" size="sm">
                            <Link href={identificacao(protocolo)}>
                                <PencilLine />
                                Editar identificação
                            </Link>
                        </Button>
                    </CardHeader>
                    <CardContent>
                        <dl className="grid gap-x-6 gap-y-5 sm:grid-cols-2">
                            <CampoInformacao
                                titulo="Nome do solicitante"
                                valor={dadosIdentificacao.nome_solicitante}
                            />
                            <CampoInformacao
                                titulo="CPF"
                                valor={
                                    dadosIdentificacao.cpf
                                        ? formatarCpf(dadosIdentificacao.cpf)
                                        : null
                                }
                            />
                            <CampoInformacao
                                titulo="E-mail"
                                valor={dadosIdentificacao.email}
                            />
                            <CampoInformacao
                                titulo="Departamento"
                                valor={dadosIdentificacao.departamento}
                            />
                            <CampoInformacao
                                titulo="Justificativa"
                                valor={dadosIdentificacao.justificativa}
                                className="border-t pt-4 sm:col-span-2"
                            />
                        </dl>
                    </CardContent>
                </Card>

                <Card className="gap-0 py-0">
                    <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3 border-b px-4 py-5 sm:px-6">
                        <div className="space-y-1.5">
                            <CardTitle>
                                <h2 className="text-lg">
                                    Despesas da solicitação
                                </h2>
                            </CardTitle>
                            <CardDescription>
                                {quantidadeDespesas}
                            </CardDescription>
                        </div>
                        <Button asChild variant="outline" size="sm">
                            <Link href={despesas(protocolo)}>
                                <PencilLine />
                                Editar despesas
                            </Link>
                        </Button>
                    </CardHeader>
                    {despesasSalvas.length > 0 ? (
                        <ol className="divide-y">
                            {despesasSalvas.map((despesa, indice) => (
                                <li
                                    key={despesa.id}
                                    className="flex flex-col gap-4 p-4 sm:p-6"
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-3">
                                        <h3 className="text-base font-semibold">
                                            Despesa {indice + 1}
                                        </h3>
                                        <p className="text-base font-semibold tabular-nums">
                                            <span className="sr-only">
                                                Valor da despesa:{' '}
                                            </span>
                                            {despesa.valor_centavos === null
                                                ? '—'
                                                : formatarValorEmReais(
                                                      despesa.valor_centavos,
                                                  )}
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
                                </li>
                            ))}
                        </ol>
                    ) : (
                        <CardContent className="p-6 text-sm text-muted-foreground">
                            Nenhuma despesa cadastrada.
                        </CardContent>
                    )}
                </Card>

                <Card className="gap-4 p-4 sm:p-6">
                    <div className="flex flex-wrap items-center justify-between gap-4">
                        <div className="space-y-1">
                            <h2 className="text-sm font-medium text-muted-foreground">
                                Valor total solicitado
                            </h2>
                            <p className="text-3xl font-semibold tracking-tight tabular-nums">
                                {formatarValorEmReais(totalCentavos)}
                            </p>
                        </div>
                        <p className="text-sm text-muted-foreground">
                            {quantidadeDespesas}
                        </p>
                    </div>
                    <div className="flex flex-col gap-3 border-t pt-4">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <Button variant="outline" asChild>
                                <Link href={despesas(protocolo)}>
                                    <ArrowLeft />
                                    Voltar
                                </Link>
                            </Button>
                            <div className="flex flex-wrap gap-2">
                                <Button variant="outline" asChild>
                                    <Link href={dashboard()}>
                                        <Save />
                                        Salvar rascunho e sair
                                    </Link>
                                </Button>
                                <Dialog
                                    open={confirmacaoAberta}
                                    onOpenChange={(aberto) => {
                                        if (!formulario.processing) {
                                            formulario.clearErrors();
                                            setConfirmacaoAberta(aberto);
                                        }
                                    }}
                                >
                                    <DialogTrigger asChild>
                                        <Button type="button">
                                            <Send />
                                            Confirmar solicitação
                                        </Button>
                                    </DialogTrigger>
                                    <DialogContent className="[&>button]:cursor-pointer">
                                        <DialogHeader>
                                            <DialogTitle>
                                                Confirmar envio da solicitação?
                                            </DialogTitle>
                                            <DialogDescription>
                                                Após confirmar, os dados não
                                                poderão mais ser alterados. A
                                                solicitação será encaminhada
                                                para análise em segundo plano.
                                            </DialogDescription>
                                        </DialogHeader>
                                        <div className="rounded-md border bg-muted/30 p-3">
                                            <p className="text-sm text-muted-foreground">
                                                Valor total solicitado
                                            </p>
                                            <p className="text-lg font-semibold tabular-nums">
                                                {formatarValorEmReais(
                                                    totalCentavos,
                                                )}
                                            </p>
                                        </div>
                                        {formulario.hasErrors && (
                                            <ul
                                                role="alert"
                                                className="space-y-1 text-sm text-destructive"
                                            >
                                                {Object.entries(
                                                    formulario.errors,
                                                ).map(([campo, mensagem]) => (
                                                    <li key={campo}>
                                                        {mensagem}
                                                    </li>
                                                ))}
                                            </ul>
                                        )}
                                        <DialogFooter>
                                            <DialogClose asChild>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    disabled={
                                                        formulario.processing
                                                    }
                                                >
                                                    Cancelar
                                                </Button>
                                            </DialogClose>
                                            <Button
                                                type="button"
                                                onClick={confirmarSolicitacao}
                                                disabled={formulario.processing}
                                            >
                                                {formulario.processing
                                                    ? 'Enviando...'
                                                    : 'Confirmar envio'}
                                            </Button>
                                        </DialogFooter>
                                    </DialogContent>
                                </Dialog>
                            </div>
                        </div>
                    </div>
                </Card>
            </div>
        </AppLayout>
    );
}
