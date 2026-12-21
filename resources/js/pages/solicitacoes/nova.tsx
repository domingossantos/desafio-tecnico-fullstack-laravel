import { Head, router, useForm } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Save } from 'lucide-react';
import type { ChangeEvent } from 'react';
import { useState } from 'react';
import IndicadorEtapasSolicitacao from '@/components/indicador-etapas-solicitacao';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatarCpf } from '@/lib/cpf';
import { dashboard } from '@/routes';
import {
    identificacao as rotaIdentificacao,
    nova,
    salvarIdentificacao,
} from '@/routes/solicitacoes';
import type { BreadcrumbItem, IdentificacaoSolicitante } from '@/types';

type Props = {
    protocolo: string;
    editando?: boolean;
    revisaoDisponivel?: boolean;
    identificacao: IdentificacaoSolicitante;
};

type AcaoIdentificacao = 'avancar' | 'salvar' | 'revisar';

export default function NovaSolicitacao({
    protocolo,
    identificacao,
    editando = false,
    revisaoDisponivel = false,
}: Props) {
    const [protocoloEdicao] = useState(protocolo);
    const form = useForm({
        nome_solicitante: identificacao.nome_solicitante ?? '',
        cpf: identificacao.cpf ?? '',
        email: identificacao.email ?? '',
        departamento: identificacao.departamento ?? '',
        justificativa: identificacao.justificativa ?? '',
        acao: 'avancar' as AcaoIdentificacao,
    });
    const { data, errors, processing, setData } = form;
    const podeAvancar =
        !processing &&
        data.cpf.length === 11 &&
        [
            data.nome_solicitante,
            data.email,
            data.departamento,
            data.justificativa,
        ].every((valor) => valor.trim() !== '');
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Minhas solicitações', href: dashboard() },
        {
            title: 'Identificação',
            href: editando ? rotaIdentificacao(protocoloEdicao) : nova(),
        },
    ];

    function salvar(acao: AcaoIdentificacao) {
        if (processing) return;

        setData('acao', acao);
        form.submit(salvarIdentificacao(protocoloEdicao), {
            preserveScroll: true,
        });
    }

    function sair() {
        if (form.isDirty) {
            salvar('salvar');
        } else {
            router.get(dashboard.url());
        }
    }

    function alterarCpf(evento: ChangeEvent<HTMLInputElement>) {
        const campo = evento.currentTarget;
        const cpfFormatado = formatarCpf(campo.value);
        setData('cpf', cpfFormatado.replace(/\D/g, ''));

        if (campo.value === cpfFormatado) return;

        let posicao = formatarCpf(
            campo.value.slice(0, campo.selectionStart ?? campo.value.length),
        ).length;

        if (
            evento.nativeEvent instanceof InputEvent &&
            evento.nativeEvent.inputType === 'deleteContentForward' &&
            /[.-]/.test(cpfFormatado[posicao] ?? '')
        ) {
            posicao++;
        }

        campo.value = cpfFormatado;
        campo.setSelectionRange(posicao, posicao);
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Nova solicitação" />

            <div className="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-6 p-4 sm:p-6 lg:p-8">
                <header className="space-y-1">
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        className="mb-2 -ml-2"
                        disabled={processing}
                        onClick={sair}
                    >
                        <ArrowLeft />
                        Minhas solicitações
                    </Button>
                    <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">
                        Nova solicitação de reembolso
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Preencha os dados para solicitar o reembolso de suas
                        despesas.
                    </p>
                </header>

                <IndicadorEtapasSolicitacao
                    etapaAtual={1}
                    acoes={{
                        2: podeAvancar ? () => salvar('avancar') : undefined,
                        3:
                            podeAvancar && revisaoDisponivel
                                ? () => salvar('revisar')
                                : undefined,
                    }}
                />

                <form
                    noValidate
                    aria-busy={processing}
                    onSubmit={(evento) => {
                        evento.preventDefault();
                        salvar('avancar');
                    }}
                >
                    <Card>
                        <CardHeader>
                            <CardTitle>
                                <h2 className="text-lg">Identificação</h2>
                            </CardTitle>
                            <CardDescription>
                                Informe os dados do solicitante e o motivo do
                                reembolso. Todos os campos são obrigatórios para
                                avançar.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div className="grid gap-5 sm:grid-cols-2">
                                <div className="grid gap-2 sm:col-span-2">
                                    <Label htmlFor="nome_solicitante">
                                        Nome do solicitante *
                                    </Label>
                                    <Input
                                        id="nome_solicitante"
                                        disabled={processing}
                                        name="nome_solicitante"
                                        value={data.nome_solicitante}
                                        onChange={(evento) =>
                                            setData(
                                                'nome_solicitante',
                                                evento.target.value,
                                            )
                                        }
                                        aria-invalid={!!errors.nome_solicitante}
                                        aria-describedby={
                                            errors.nome_solicitante
                                                ? 'erro-nome-solicitante'
                                                : undefined
                                        }
                                        autoComplete="name"
                                        maxLength={255}
                                        required
                                    />
                                    <InputError
                                        id="erro-nome-solicitante"
                                        message={errors.nome_solicitante}
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="cpf">CPF *</Label>
                                    <Input
                                        id="cpf"
                                        disabled={processing}
                                        inputMode="numeric"
                                        placeholder="000.000.000-00"
                                        value={formatarCpf(data.cpf)}
                                        aria-invalid={!!errors.cpf}
                                        aria-describedby={
                                            errors.cpf ? 'erro-cpf' : undefined
                                        }
                                        onChange={alterarCpf}
                                        required
                                    />
                                    <InputError
                                        id="erro-cpf"
                                        message={errors.cpf}
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="email">E-mail *</Label>
                                    <Input
                                        id="email"
                                        disabled={processing}
                                        name="email"
                                        type="email"
                                        value={data.email}
                                        onChange={(evento) =>
                                            setData(
                                                'email',
                                                evento.target.value,
                                            )
                                        }
                                        aria-invalid={!!errors.email}
                                        aria-describedby={
                                            errors.email
                                                ? 'erro-email'
                                                : undefined
                                        }
                                        autoComplete="email"
                                        maxLength={255}
                                        required
                                    />
                                    <InputError
                                        id="erro-email"
                                        message={errors.email}
                                    />
                                </div>
                                <div className="grid gap-2 sm:col-span-2">
                                    <Label htmlFor="departamento">
                                        Departamento *
                                    </Label>
                                    <Input
                                        id="departamento"
                                        disabled={processing}
                                        name="departamento"
                                        placeholder="Ex.: Financeiro"
                                        value={data.departamento}
                                        onChange={(evento) =>
                                            setData(
                                                'departamento',
                                                evento.target.value,
                                            )
                                        }
                                        aria-invalid={!!errors.departamento}
                                        aria-describedby={
                                            errors.departamento
                                                ? 'erro-departamento'
                                                : undefined
                                        }
                                        maxLength={255}
                                        required
                                    />
                                    <InputError
                                        id="erro-departamento"
                                        message={errors.departamento}
                                    />
                                </div>
                                <div className="grid gap-2 sm:col-span-2">
                                    <Label htmlFor="justificativa">
                                        Justificativa *
                                    </Label>
                                    <textarea
                                        id="justificativa"
                                        disabled={processing}
                                        name="justificativa"
                                        rows={5}
                                        value={data.justificativa}
                                        onChange={(evento) =>
                                            setData(
                                                'justificativa',
                                                evento.target.value,
                                            )
                                        }
                                        aria-invalid={!!errors.justificativa}
                                        aria-describedby={
                                            errors.justificativa
                                                ? 'erro-justificativa'
                                                : undefined
                                        }
                                        required
                                        placeholder="Descreva o motivo da solicitação de reembolso."
                                        className="w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive aria-invalid:ring-destructive/20 md:text-sm"
                                    />
                                    <InputError
                                        id="erro-justificativa"
                                        message={errors.justificativa}
                                    />
                                </div>
                            </div>
                        </CardContent>
                        <div className="flex flex-col gap-4 border-t px-6 pt-5">
                            <p className="text-sm text-muted-foreground">
                                Você pode salvar o rascunho mesmo com campos
                                ainda não preenchidos.
                            </p>
                            <InputError message={errors.acao} role="alert" />
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={processing}
                                    onClick={sair}
                                >
                                    <ArrowLeft />
                                    Voltar
                                </Button>
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={processing}
                                        onClick={() => salvar('salvar')}
                                    >
                                        <Save />
                                        {processing && data.acao === 'salvar'
                                            ? 'Salvando...'
                                            : 'Salvar rascunho e sair'}
                                    </Button>
                                    <Button type="submit" disabled={processing}>
                                        {processing && data.acao === 'avancar'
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
