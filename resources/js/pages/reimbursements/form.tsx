import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    Check,
    Info,
    Pencil,
    Plus,
    Receipt,
    Send,
    Trash2,
} from 'lucide-react';
import { useState, type ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { formatCents, maskCpf, maskMoney, parseCents } from '@/lib/masks';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import {
    create,
    edit,
    index,
    store,
    submit,
    update,
} from '@/routes/reimbursements';
import { update as updateExpenses } from '@/routes/reimbursements/expenses';
import type { BreadcrumbItem } from '@/types';

type Step = 1 | 2 | 3;

type Requester = {
    requester_name: string;
    cpf: string;
    email: string;
    department: string;
    justification: string;
};

type SavedExpense = {
    id: number;
    category: string;
    description: string;
    spent_on: string;
    amount: string;
    receipt_number: string;
    notes: string;
};

/** Linha editável: "key" identifica a linha na tela; "id" existe se já está salva. */
type ExpenseRow = Omit<SavedExpense, 'id'> & { key: string; id: number | null };

type FormData = Requester & { expenses: ExpenseRow[] };

type Props = {
    draft: { id: number; updatedAt: string; totalRequested: string } | null;
    step: Step;
    requester: Requester;
    expenses: SavedExpense[];
    categories: { value: string; label: string }[];
};

const STEPS: { number: Step; title: string; description: string }[] = [
    { number: 1, title: 'Solicitante', description: 'Seus dados' },
    { number: 2, title: 'Despesas', description: 'O que foi gasto' },
    { number: 3, title: 'Revisão', description: 'Confira e envie' },
];

let rowCounter = 0;

function blankRow(): ExpenseRow {
    rowCounter += 1;

    return {
        key: `nova-${rowCounter}`,
        id: null,
        category: '',
        description: '',
        spent_on: '',
        amount: '',
        receipt_number: '',
        notes: '',
    };
}

function toRows(expenses: SavedExpense[]): ExpenseRow[] {
    return expenses.map((expense) => ({
        ...expense,
        key: `despesa-${expense.id}`,
    }));
}

/** "2026-03-05" → "05/03/2026" */
function formatDate(value: string): string {
    const [year, month, day] = value.split('-');

    return year && month && day ? `${day}/${month}/${year}` : value;
}

export default function ReimbursementForm({
    draft,
    step: initialStep,
    requester,
    expenses,
    categories,
}: Props) {
    const [step, setStep] = useState<Step>(initialStep);
    const [confirmOpen, setConfirmOpen] = useState(false);

    const form = useForm<FormData>({
        ...requester,
        expenses:
            expenses.length === 0 && initialStep === 2
                ? [blankRow()]
                : toRows(expenses),
    });
    const submitForm = useForm({});

    const totalCents = form.data.expenses.reduce(
        (sum, row) => sum + parseCents(row.amount),
        0,
    );
    const categoryLabel = (value: string) =>
        categories.find((category) => category.value === value)?.label ?? '—';

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Minhas solicitações', href: index() },
        {
            title: draft ? 'Rascunho' : 'Nova solicitação',
            href: draft ? edit(draft.id) : create(),
        },
    ];

    // Troca de etapa sem ir ao servidor (os dados continuam na tela). A URL
    // acompanha, para um F5 reabrir na mesma etapa.
    const goTo = (target: Step, draftId = draft?.id) => {
        form.clearErrors();
        setStep(target);
        window.scrollTo({ top: 0, behavior: 'smooth' });

        if (draftId) {
            router.replace({
                url: edit.url(draftId, { query: { etapa: target } }),
                preserveState: true,
                preserveScroll: true,
            });
        }
    };

    // Etapa 1: cria o rascunho (primeira vez) ou atualiza o existente.
    const saveRequester = () => {
        form.transform((data) => ({
            requester_name: data.requester_name,
            cpf: data.cpf,
            email: data.email,
            department: data.department,
            justification: data.justification,
        }));

        const options = {
            preserveState: true,
            preserveScroll: true,
            onSuccess: () => {
                if (form.data.expenses.length === 0) {
                    form.setData('expenses', [blankRow()]);
                }

                setStep(2);
                window.scrollTo({ top: 0, behavior: 'smooth' });
            },
        };

        if (draft) {
            form.put(update.url(draft.id), options);
        } else {
            form.post(store.url(), options);
        }
    };

    // Etapa 2: grava a lista completa; as despesas novas voltam com id.
    const saveExpenses = () => {
        if (!draft) {
            return;
        }

        form.transform((data) => ({
            expenses: data.expenses.map((row) => ({
                id: row.id,
                category: row.category,
                description: row.description,
                spent_on: row.spent_on,
                amount: row.amount,
                receipt_number: row.receipt_number,
                notes: row.notes,
            })),
        }));

        form.put(updateExpenses.url(draft.id), {
            preserveState: true,
            preserveScroll: true,
            onSuccess: (page) => {
                form.setData(
                    'expenses',
                    toRows((page.props as unknown as Props).expenses),
                );
                setStep(3);
                window.scrollTo({ top: 0, behavior: 'smooth' });
            },
        });
    };

    const sendRequest = () => {
        if (draft) {
            submitForm.post(submit.url(draft.id), {
                preserveScroll: true,
                onFinish: () => setConfirmOpen(false),
            });
        }
    };

    const updateRow = (key: string, changes: Partial<ExpenseRow>) => {
        form.setData(
            'expenses',
            form.data.expenses.map((row) =>
                row.key === key ? { ...row, ...changes } : row,
            ),
        );
    };

    const removeRow = (key: string) => {
        form.setData(
            'expenses',
            form.data.expenses.filter((row) => row.key !== key),
        );
        form.clearErrors();
    };

    const errors = form.errors as Record<string, string | undefined>;
    const submitError = (submitForm.errors as Record<string, string>).submit;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head
                title={draft ? 'Rascunho de solicitação' : 'Nova solicitação'}
            />

            <div className="mx-auto flex w-full max-w-4xl flex-col gap-6 p-4 pb-44 md:p-6 md:pb-32">
                <div className="space-y-1">
                    <h1 className="text-2xl font-semibold tracking-tight">
                        {draft
                            ? 'Rascunho de solicitação'
                            : 'Nova solicitação de reembolso'}
                    </h1>
                    <p className="text-muted-foreground">
                        {draft
                            ? `Salvo em ${draft.updatedAt}. Continue de onde parou.`
                            : 'Preencha as etapas abaixo. O rascunho é salvo a cada "Avançar".'}
                    </p>
                </div>

                <Stepper
                    current={step}
                    onSelect={(target) => target < step && goTo(target)}
                />

                {step === 1 && (
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            saveRequester();
                        }}
                        className="space-y-6"
                        noValidate
                    >
                        <Section
                            title="Dados do solicitante"
                            description="Quem está pedindo o reembolso e por quê."
                        >
                            <div className="grid gap-5 sm:grid-cols-2">
                                <Field
                                    label="Nome completo"
                                    htmlFor="requester_name"
                                    error={errors.requester_name}
                                >
                                    <Input
                                        id="requester_name"
                                        value={form.data.requester_name}
                                        onChange={(event) =>
                                            form.setData(
                                                'requester_name',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={!!errors.requester_name}
                                        autoComplete="name"
                                    />
                                </Field>
                                <Field
                                    label="CPF"
                                    htmlFor="cpf"
                                    error={errors.cpf}
                                >
                                    <Input
                                        id="cpf"
                                        value={form.data.cpf}
                                        onChange={(event) =>
                                            form.setData(
                                                'cpf',
                                                maskCpf(event.target.value),
                                            )
                                        }
                                        aria-invalid={!!errors.cpf}
                                        inputMode="numeric"
                                        placeholder="000.000.000-00"
                                    />
                                </Field>
                                <Field
                                    label="E-mail"
                                    htmlFor="email"
                                    error={errors.email}
                                >
                                    <Input
                                        id="email"
                                        type="email"
                                        value={form.data.email}
                                        onChange={(event) =>
                                            form.setData(
                                                'email',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={!!errors.email}
                                        autoComplete="email"
                                    />
                                </Field>
                                <Field
                                    label="Departamento"
                                    htmlFor="department"
                                    error={errors.department}
                                >
                                    <Input
                                        id="department"
                                        value={form.data.department}
                                        onChange={(event) =>
                                            form.setData(
                                                'department',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={!!errors.department}
                                        placeholder="Ex.: Financeiro"
                                    />
                                </Field>
                                <Field
                                    label="Justificativa"
                                    htmlFor="justification"
                                    error={errors.justification}
                                    className="sm:col-span-2"
                                >
                                    <Textarea
                                        id="justification"
                                        value={form.data.justification}
                                        onChange={(event) =>
                                            form.setData(
                                                'justification',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={!!errors.justification}
                                        rows={4}
                                        placeholder="Ex.: Visita ao cliente em São Paulo para a reunião de renovação do contrato."
                                    />
                                </Field>
                            </div>
                        </Section>

                        <Actions>
                            <Button variant="ghost" asChild>
                                <Link href={draft ? dashboard() : index()}>
                                    {draft ? 'Voltar ao início' : 'Cancelar'}
                                </Link>
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing && <Spinner />}
                                Avançar
                                <ArrowRight />
                            </Button>
                        </Actions>
                    </form>
                )}

                {step === 2 && (
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            saveExpenses();
                        }}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="flex flex-wrap items-end justify-between gap-2">
                            <div>
                                <h2 className="text-lg font-semibold">
                                    Despesas
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    Adicione cada gasto com o número do
                                    comprovante (nota fiscal ou recibo).
                                </p>
                            </div>
                        </div>

                        {errors.expenses && (
                            <p className="rounded-lg border border-destructive/40 bg-destructive/5 px-4 py-3 text-sm text-destructive">
                                {errors.expenses}
                            </p>
                        )}

                        {form.data.expenses.map((row, position) => {
                            const error = (field: string) =>
                                errors[`expenses.${position}.${field}`];

                            return (
                                <div
                                    key={row.key}
                                    className="rounded-xl border bg-card shadow-xs"
                                    data-test="expense-row"
                                >
                                    <div className="flex items-center justify-between border-b px-4 py-3">
                                        <div className="flex items-center gap-2 font-medium">
                                            <span className="flex size-6 items-center justify-center rounded-full bg-primary/10 text-xs font-semibold text-primary">
                                                {position + 1}
                                            </span>
                                            Despesa {position + 1}
                                        </div>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => removeRow(row.key)}
                                            className="text-muted-foreground hover:text-destructive"
                                        >
                                            <Trash2 />
                                            Remover
                                        </Button>
                                    </div>

                                    <div className="grid gap-4 p-4 sm:grid-cols-6">
                                        <Field
                                            label="Categoria"
                                            error={error('category')}
                                            className="sm:col-span-2"
                                        >
                                            <Select
                                                value={row.category}
                                                onValueChange={(value) =>
                                                    updateRow(row.key, {
                                                        category: value,
                                                    })
                                                }
                                            >
                                                <SelectTrigger
                                                    className="w-full"
                                                    aria-invalid={
                                                        !!error('category')
                                                    }
                                                >
                                                    <SelectValue placeholder="Selecione" />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {categories.map(
                                                        (category) => (
                                                            <SelectItem
                                                                key={
                                                                    category.value
                                                                }
                                                                value={
                                                                    category.value
                                                                }
                                                            >
                                                                {category.label}
                                                            </SelectItem>
                                                        ),
                                                    )}
                                                </SelectContent>
                                            </Select>
                                        </Field>
                                        <Field
                                            label="Data"
                                            htmlFor={`${row.key}-date`}
                                            error={error('spent_on')}
                                            className="sm:col-span-2"
                                        >
                                            <Input
                                                id={`${row.key}-date`}
                                                type="date"
                                                value={row.spent_on}
                                                onChange={(event) =>
                                                    updateRow(row.key, {
                                                        spent_on:
                                                            event.target.value,
                                                    })
                                                }
                                                aria-invalid={
                                                    !!error('spent_on')
                                                }
                                                className="dark:[color-scheme:dark]"
                                            />
                                        </Field>
                                        <Field
                                            label="Valor"
                                            htmlFor={`${row.key}-amount`}
                                            error={error('amount')}
                                            className="sm:col-span-2"
                                        >
                                            <div className="relative">
                                                <span className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm text-muted-foreground">
                                                    R$
                                                </span>
                                                <Input
                                                    id={`${row.key}-amount`}
                                                    value={row.amount}
                                                    onChange={(event) =>
                                                        updateRow(row.key, {
                                                            amount: maskMoney(
                                                                event.target
                                                                    .value,
                                                            ),
                                                        })
                                                    }
                                                    aria-invalid={
                                                        !!error('amount')
                                                    }
                                                    inputMode="numeric"
                                                    placeholder="0,00"
                                                    className="pl-9 text-right tabular-nums"
                                                />
                                            </div>
                                        </Field>
                                        <Field
                                            label="Descrição"
                                            htmlFor={`${row.key}-description`}
                                            error={error('description')}
                                            className="sm:col-span-4"
                                        >
                                            <Input
                                                id={`${row.key}-description`}
                                                value={row.description}
                                                onChange={(event) =>
                                                    updateRow(row.key, {
                                                        description:
                                                            event.target.value,
                                                    })
                                                }
                                                aria-invalid={
                                                    !!error('description')
                                                }
                                                placeholder="Ex.: Táxi do aeroporto até o cliente"
                                            />
                                        </Field>
                                        <Field
                                            label="Nº do comprovante"
                                            htmlFor={`${row.key}-receipt`}
                                            error={error('receipt_number')}
                                            className="sm:col-span-2"
                                        >
                                            <Input
                                                id={`${row.key}-receipt`}
                                                value={row.receipt_number}
                                                onChange={(event) =>
                                                    updateRow(row.key, {
                                                        receipt_number:
                                                            event.target.value,
                                                    })
                                                }
                                                aria-invalid={
                                                    !!error('receipt_number')
                                                }
                                                placeholder="Ex.: NF-12345"
                                            />
                                        </Field>
                                        <Field
                                            label="Observações (opcional)"
                                            htmlFor={`${row.key}-notes`}
                                            error={error('notes')}
                                            className="sm:col-span-6"
                                        >
                                            <Input
                                                id={`${row.key}-notes`}
                                                value={row.notes}
                                                onChange={(event) =>
                                                    updateRow(row.key, {
                                                        notes: event.target
                                                            .value,
                                                    })
                                                }
                                                aria-invalid={!!error('notes')}
                                            />
                                        </Field>
                                    </div>
                                </div>
                            );
                        })}

                        <button
                            type="button"
                            onClick={() =>
                                form.setData('expenses', [
                                    ...form.data.expenses,
                                    blankRow(),
                                ])
                            }
                            className="flex w-full items-center justify-center gap-2 rounded-xl border-2 border-dashed px-4 py-5 text-sm font-medium text-muted-foreground transition-colors hover:border-primary/50 hover:bg-primary/5 hover:text-primary"
                        >
                            <Plus className="size-4" />
                            Adicionar despesa
                        </button>

                        {/* Total ao vivo, sempre visível enquanto se preenche. */}
                        <div className="fixed inset-x-0 bottom-0 z-20 rounded-t-2xl border-t bg-card/95 pb-[env(safe-area-inset-bottom)] shadow-[0_-8px_24px_-12px_rgb(0_0_0/0.25)] backdrop-blur md:inset-x-auto md:right-4 md:bottom-4 md:min-w-[26rem] md:rounded-xl md:border md:pb-0 md:shadow-lg">
                            <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 px-4 py-3">
                                <div>
                                    <p className="text-xs tracking-wide text-muted-foreground uppercase">
                                        Total solicitado ·{' '}
                                        {form.data.expenses.length}{' '}
                                        {form.data.expenses.length === 1
                                            ? 'despesa'
                                            : 'despesas'}
                                    </p>
                                    <p
                                        className="text-2xl font-semibold tabular-nums"
                                        data-test="live-total"
                                    >
                                        R$ {formatCents(totalCents)}
                                    </p>
                                </div>
                                <div className="flex w-full gap-2 sm:w-auto [&>button]:flex-1 sm:[&>button]:flex-none">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => goTo(1)}
                                    >
                                        <ArrowLeft />
                                        Voltar
                                    </Button>
                                    <Button
                                        type="submit"
                                        disabled={form.processing}
                                    >
                                        {form.processing && <Spinner />}
                                        Avançar
                                        <ArrowRight />
                                    </Button>
                                </div>
                            </div>
                        </div>
                    </form>
                )}

                {step === 3 && (
                    <div className="space-y-6">
                        <div className="flex items-start gap-3 rounded-xl border border-primary/30 bg-primary/5 px-4 py-3 text-sm">
                            <Info className="mt-0.5 size-4 shrink-0 text-primary" />
                            <p>
                                Confira os dados antes de enviar. Depois do
                                envio a solicitação{' '}
                                <strong>não pode mais ser alterada</strong> e a
                                análise acontece automaticamente, em segundo
                                plano.
                            </p>
                        </div>

                        <Section
                            title="Solicitante"
                            action={
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => goTo(1)}
                                >
                                    <Pencil />
                                    Editar
                                </Button>
                            }
                        >
                            <dl className="grid gap-x-6 gap-y-4 sm:grid-cols-2">
                                <Detail
                                    label="Nome"
                                    value={form.data.requester_name}
                                />
                                <Detail label="CPF" value={form.data.cpf} />
                                <Detail
                                    label="E-mail"
                                    value={form.data.email}
                                />
                                <Detail
                                    label="Departamento"
                                    value={form.data.department}
                                />
                                <Detail
                                    label="Justificativa"
                                    value={form.data.justification}
                                    className="sm:col-span-2"
                                />
                            </dl>
                        </Section>

                        <Section
                            title={`Despesas (${form.data.expenses.length})`}
                            action={
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => goTo(2)}
                                >
                                    <Pencil />
                                    Editar
                                </Button>
                            }
                            flush
                        >
                            <ul className="divide-y">
                                {form.data.expenses.map((row) => (
                                    <li
                                        key={row.key}
                                        className="flex flex-wrap items-start gap-x-4 gap-y-1 px-5 py-4"
                                    >
                                        <Receipt className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                                        <div className="min-w-0 flex-1">
                                            <p className="font-medium">
                                                {row.description}
                                            </p>
                                            <p className="text-sm text-muted-foreground">
                                                {categoryLabel(row.category)} ·{' '}
                                                {formatDate(row.spent_on)} ·
                                                comprovante {row.receipt_number}
                                            </p>
                                            {row.notes && (
                                                <p className="mt-1 text-sm text-muted-foreground italic">
                                                    {row.notes}
                                                </p>
                                            )}
                                        </div>
                                        <p className="font-medium tabular-nums">
                                            R$ {row.amount}
                                        </p>
                                    </li>
                                ))}
                            </ul>
                            <div className="flex items-center justify-between border-t bg-muted/40 px-5 py-4">
                                <span className="font-medium">
                                    Total solicitado
                                </span>
                                <span
                                    className="text-xl font-semibold tabular-nums"
                                    data-test="review-total"
                                >
                                    R$ {formatCents(totalCents)}
                                </span>
                            </div>
                        </Section>

                        {submitError && (
                            <p className="rounded-lg border border-destructive/40 bg-destructive/5 px-4 py-3 text-sm text-destructive">
                                {submitError}
                            </p>
                        )}

                        <Actions>
                            <Button variant="outline" onClick={() => goTo(2)}>
                                <ArrowLeft />
                                Voltar
                            </Button>
                            <div className="flex flex-col-reverse gap-2 sm:flex-row">
                                <Button variant="ghost" asChild>
                                    <Link href={dashboard()}>
                                        Continuar depois
                                    </Link>
                                </Button>
                                <Button onClick={() => setConfirmOpen(true)}>
                                    <Send />
                                    Enviar solicitação
                                </Button>
                            </div>
                        </Actions>

                        <Dialog
                            open={confirmOpen}
                            onOpenChange={setConfirmOpen}
                        >
                            <DialogContent>
                                <DialogHeader>
                                    <DialogTitle>
                                        Enviar solicitação?
                                    </DialogTitle>
                                    <DialogDescription>
                                        {form.data.expenses.length}{' '}
                                        {form.data.expenses.length === 1
                                            ? 'despesa'
                                            : 'despesas'}{' '}
                                        no total de R$ {formatCents(totalCents)}
                                        . Depois de enviada, a solicitação não
                                        pode mais ser alterada.
                                    </DialogDescription>
                                </DialogHeader>
                                <DialogFooter>
                                    <DialogClose asChild>
                                        <Button
                                            variant="outline"
                                            disabled={submitForm.processing}
                                        >
                                            Revisar de novo
                                        </Button>
                                    </DialogClose>
                                    <Button
                                        onClick={sendRequest}
                                        disabled={submitForm.processing}
                                        data-test="confirm-submit"
                                    >
                                        {submitForm.processing ? (
                                            <Spinner />
                                        ) : (
                                            <Send />
                                        )}
                                        Enviar agora
                                    </Button>
                                </DialogFooter>
                            </DialogContent>
                        </Dialog>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}

function Stepper({
    current,
    onSelect,
}: {
    current: Step;
    onSelect: (step: Step) => void;
}) {
    const active = STEPS[current - 1];

    return (
        <>
            {/* Celular: nome da etapa atual e uma barra de progresso em 3 partes. */}
            <div className="rounded-xl border bg-card p-4 shadow-xs sm:hidden">
                <div className="flex items-baseline justify-between gap-3">
                    <p className="font-semibold">
                        {active.number}. {active.title}
                    </p>
                    <p className="text-xs text-muted-foreground">
                        Etapa {current} de {STEPS.length}
                    </p>
                </div>
                <p className="text-sm text-muted-foreground">
                    {active.description}
                </p>
                <div className="mt-3 grid grid-cols-3 gap-1.5">
                    {STEPS.map((item) => {
                        const done = item.number < current;

                        return (
                            <button
                                key={item.number}
                                type="button"
                                onClick={() => onSelect(item.number)}
                                disabled={!done}
                                aria-label={`Etapa ${item.number}: ${item.title}`}
                                aria-current={
                                    item.number === current ? 'step' : undefined
                                }
                                className="py-1.5 disabled:cursor-default"
                            >
                                <span
                                    className={cn(
                                        'block h-1.5 rounded-full transition-colors',
                                        done && 'bg-emerald-500',
                                        item.number === current && 'bg-primary',
                                        item.number > current && 'bg-muted',
                                    )}
                                />
                            </button>
                        );
                    })}
                </div>
            </div>

            <StepperCards current={current} onSelect={onSelect} />
        </>
    );
}

function StepperCards({
    current,
    onSelect,
}: {
    current: Step;
    onSelect: (step: Step) => void;
}) {
    return (
        <ol className="hidden grid-cols-3 gap-2 sm:grid" aria-label="Etapas">
            {STEPS.map((item) => {
                const done = item.number < current;
                const active = item.number === current;

                return (
                    <li key={item.number}>
                        <button
                            type="button"
                            onClick={() => onSelect(item.number)}
                            disabled={!done}
                            aria-current={active ? 'step' : undefined}
                            className={cn(
                                'flex w-full items-center gap-3 rounded-xl border p-3 text-left transition-colors',
                                active &&
                                    'border-primary bg-primary/5 ring-1 ring-primary',
                                done && 'cursor-pointer hover:bg-muted/60',
                                !active && !done && 'opacity-60',
                            )}
                        >
                            <span
                                className={cn(
                                    'flex size-8 shrink-0 items-center justify-center rounded-full text-sm font-semibold',
                                    active &&
                                        'bg-primary text-primary-foreground',
                                    done && 'bg-emerald-500 text-white',
                                    !active &&
                                        !done &&
                                        'bg-muted text-muted-foreground',
                                )}
                            >
                                {done ? (
                                    <Check className="size-4" />
                                ) : (
                                    item.number
                                )}
                            </span>
                            <span className="min-w-0">
                                <span className="block truncate text-sm font-medium">
                                    {item.title}
                                </span>
                                <span className="hidden truncate text-xs text-muted-foreground sm:block">
                                    {item.description}
                                </span>
                            </span>
                        </button>
                    </li>
                );
            })}
        </ol>
    );
}

function Section({
    title,
    description,
    action,
    flush = false,
    children,
}: {
    title: string;
    description?: string;
    action?: ReactNode;
    flush?: boolean;
    children: ReactNode;
}) {
    return (
        <section className="overflow-hidden rounded-xl border bg-card shadow-xs">
            <div className="flex items-start justify-between gap-4 border-b px-5 py-4">
                <div>
                    <h2 className="font-semibold">{title}</h2>
                    {description && (
                        <p className="text-sm text-muted-foreground">
                            {description}
                        </p>
                    )}
                </div>
                {action}
            </div>
            <div className={cn(!flush && 'p-5')}>{children}</div>
        </section>
    );
}

function Field({
    label,
    htmlFor,
    error,
    className,
    children,
}: {
    label: string;
    htmlFor?: string;
    error?: string;
    className?: string;
    children: ReactNode;
}) {
    return (
        <div className={cn('grid content-start gap-2', className)}>
            <Label htmlFor={htmlFor}>{label}</Label>
            {children}
            <InputError message={error} />
        </div>
    );
}

function Detail({
    label,
    value,
    className,
}: {
    label: string;
    value: string;
    className?: string;
}) {
    return (
        <div className={className}>
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="mt-0.5 font-medium break-words whitespace-pre-line">
                {value}
            </dd>
        </div>
    );
}

function Actions({ children }: { children: ReactNode }) {
    return (
        <div className="flex flex-col-reverse gap-2 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between sm:gap-3 max-sm:[&_a]:w-full max-sm:[&_button]:w-full">
            {children}
        </div>
    );
}
