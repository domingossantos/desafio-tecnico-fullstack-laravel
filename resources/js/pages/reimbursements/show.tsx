import { Head, Link, router, usePage, usePoll } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    Ban,
    CalendarClock,
    Check,
    CheckCircle2,
    CircleDollarSign,
    Clock,
    Loader2,
    PencilLine,
    RotateCw,
    Send,
    X,
    XCircle,
} from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import InputError from '@/components/input-error';
import { StatusBadge, type RequestStatus } from '@/components/status-badge';
import { Alert, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { edit, index, retry, show } from '@/routes/reimbursements';
import type { BreadcrumbItem } from '@/types';

type Details = {
    id: number;
    protocol: string | null;
    status: RequestStatus;
    statusLabel: string;
    createdAt: string;
    submittedAt: string | null;
    processedAt: string | null;
    requesterName: string;
    cpf: string;
    email: string;
    department: string;
    justification: string;
    expensesCount: number;
    totalRequested: string;
    totalApproved: string | null;
    totalRejected: string | null;
    approvedCount: number;
    rejectedCount: number;
};

type ExpenseItem = {
    id: number;
    category: string;
    description: string;
    notes: string | null;
    spentOn: string;
    receiptNumber: string;
    amount: string;
    result: 'approved' | 'rejected' | null;
    resultLabel: string | null;
    rejectionReasons: string[];
};

type Attempt = {
    id: number;
    attempt: number;
    status: 'running' | 'succeeded' | 'failed';
    statusLabel: string;
    startedAt: string;
    finishedAt: string | null;
    error: string | null;
};

type Props = {
    request: Details;
    expenses: ExpenseItem[];
    attempts: Attempt[];
    can: { update: boolean; retry: boolean };
    shouldPoll: boolean;
};

function plural(count: number, singular: string, pluralForm: string) {
    return `${count} ${count === 1 ? singular : pluralForm}`;
}

export default function ReimbursementShow({
    request,
    expenses,
    attempts,
    can,
    shouldPoll,
}: Props) {
    const { flash, errors } = usePage().props;
    // A mensagem chega uma vez só; guardada aqui, não some na atualização automática.
    const [status] = useState(flash.status);
    const [retrying, setRetrying] = useState(false);

    const title = request.protocol
        ? `Solicitação ${request.protocol}`
        : 'Rascunho de solicitação';

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Minhas solicitações', href: index() },
        { title: request.protocol ?? 'Rascunho', href: show(request.id) },
    ];

    // Enquanto a solicitação está na fila, recarrega os dados a cada 3 segundos.
    const { start, stop } = usePoll(3000, {}, { autoStart: false });

    useEffect(() => {
        if (shouldPoll) {
            start();
        } else {
            stop();
        }
    }, [shouldPoll, start, stop]);

    const retryRequest = () =>
        router.post(
            retry.url(request.id),
            {},
            {
                preserveScroll: true,
                onStart: () => setRetrying(true),
                onFinish: () => setRetrying(false),
            },
        );

    const isProcessed = request.status === 'processed';

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />

            <div className="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 md:p-6">
                <Link
                    href={index()}
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-muted-foreground transition-colors hover:text-foreground"
                >
                    <ArrowLeft className="size-4" />
                    Minhas solicitações
                </Link>

                {/* Cabeçalho */}
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="space-y-2">
                        <div className="flex flex-wrap items-center gap-3">
                            <h1 className="text-2xl font-semibold tracking-tight">
                                {title}
                            </h1>
                            <StatusBadge
                                status={request.status}
                                label={request.statusLabel}
                            />
                        </div>
                        <div className="flex flex-wrap gap-x-5 gap-y-1 text-sm text-muted-foreground">
                            <Meta icon={<CalendarClock />}>
                                Criada em {request.createdAt}
                            </Meta>
                            {request.submittedAt && (
                                <Meta icon={<Send />}>
                                    Enviada em {request.submittedAt}
                                </Meta>
                            )}
                            {request.processedAt && (
                                <Meta icon={<CheckCircle2 />}>
                                    Processada em {request.processedAt}
                                </Meta>
                            )}
                        </div>
                    </div>

                    <div className="flex gap-2">
                        {can.update && (
                            <Button asChild>
                                <Link
                                    href={edit(request.id)}
                                    data-test="edit-button"
                                >
                                    <PencilLine />
                                    Continuar edição
                                </Link>
                            </Button>
                        )}
                        {can.retry && (
                            <Button
                                onClick={retryRequest}
                                disabled={retrying}
                                data-test="retry-button"
                            >
                                {retrying ? <Spinner /> : <RotateCw />}
                                Reprocessar
                            </Button>
                        )}
                    </div>
                </div>

                {status && (
                    <Alert data-test="status-message">
                        <CheckCircle2 className="text-emerald-600 dark:text-emerald-400" />
                        <AlertTitle>{status}</AlertTitle>
                    </Alert>
                )}

                <InputError message={errors.retry} />

                <StatusNotice status={request.status} />

                {/* Totais */}
                <div className="grid gap-4 md:grid-cols-3" data-test="totals">
                    <TotalCard
                        label="Total solicitado"
                        value={`R$ ${request.totalRequested}`}
                        detail={plural(
                            request.expensesCount,
                            'despesa',
                            'despesas',
                        )}
                        icon={<CircleDollarSign />}
                        tone="primary"
                    />
                    <TotalCard
                        label="Total aprovado"
                        value={
                            isProcessed ? `R$ ${request.totalApproved}` : '—'
                        }
                        detail={
                            isProcessed
                                ? plural(
                                      request.approvedCount,
                                      'despesa aprovada',
                                      'despesas aprovadas',
                                  )
                                : 'Disponível após o processamento'
                        }
                        icon={<Check />}
                        tone={isProcessed ? 'success' : 'muted'}
                    />
                    <TotalCard
                        label="Total reprovado"
                        value={
                            isProcessed ? `R$ ${request.totalRejected}` : '—'
                        }
                        detail={
                            isProcessed
                                ? plural(
                                      request.rejectedCount,
                                      'despesa reprovada',
                                      'despesas reprovadas',
                                  )
                                : 'Disponível após o processamento'
                        }
                        icon={<X />}
                        tone={isProcessed ? 'danger' : 'muted'}
                    />
                </div>

                {/* Despesas */}
                <Section
                    title="Despesas"
                    description={
                        isProcessed
                            ? 'Resultado da análise de cada despesa.'
                            : 'O resultado aparece aqui depois do processamento.'
                    }
                    flush
                >
                    <table className="hidden w-full text-sm md:table">
                        <thead className="border-b bg-muted/50 text-left text-xs tracking-wide text-muted-foreground uppercase">
                            <tr>
                                <th className="px-5 py-3 font-medium">
                                    Categoria
                                </th>
                                <th className="px-5 py-3 font-medium">
                                    Descrição
                                </th>
                                <th className="px-5 py-3 font-medium">Data</th>
                                <th className="px-5 py-3 font-medium">
                                    Comprovante
                                </th>
                                <th className="px-5 py-3 text-right font-medium">
                                    Valor
                                </th>
                                <th className="px-5 py-3 font-medium">
                                    Resultado
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {expenses.map((expense) => (
                                <tr
                                    key={expense.id}
                                    data-test="expense-row"
                                    className={cn(
                                        'align-top',
                                        expense.result === 'rejected' &&
                                            'bg-red-50/40 dark:bg-red-500/[0.04]',
                                    )}
                                >
                                    <td className="px-5 py-4">
                                        {expense.category}
                                    </td>
                                    <td className="px-5 py-4">
                                        <div className="font-medium">
                                            {expense.description}
                                        </div>
                                        {expense.notes && (
                                            <div className="mt-0.5 text-xs text-muted-foreground">
                                                {expense.notes}
                                            </div>
                                        )}
                                    </td>
                                    <td className="px-5 py-4 text-muted-foreground tabular-nums">
                                        {expense.spentOn}
                                    </td>
                                    <td className="px-5 py-4 font-mono text-xs">
                                        {expense.receiptNumber}
                                    </td>
                                    <td className="px-5 py-4 text-right font-medium tabular-nums">
                                        R$ {expense.amount}
                                    </td>
                                    <td className="px-5 py-4">
                                        <ExpenseResult expense={expense} />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>

                    {/* Celular: cartões */}
                    <ul className="divide-y md:hidden">
                        {expenses.map((expense) => (
                            <li
                                key={expense.id}
                                className="flex flex-col gap-2 p-4"
                            >
                                <div className="flex items-start justify-between gap-3">
                                    <div>
                                        <div className="font-medium">
                                            {expense.description}
                                        </div>
                                        <div className="text-sm text-muted-foreground">
                                            {expense.category} ·{' '}
                                            {expense.spentOn}
                                        </div>
                                    </div>
                                    <span className="font-medium whitespace-nowrap tabular-nums">
                                        R$ {expense.amount}
                                    </span>
                                </div>
                                <div className="text-xs text-muted-foreground">
                                    Comprovante{' '}
                                    <span className="font-mono">
                                        {expense.receiptNumber}
                                    </span>
                                </div>
                                {expense.notes && (
                                    <div className="text-xs text-muted-foreground">
                                        {expense.notes}
                                    </div>
                                )}
                                <ExpenseResult expense={expense} />
                            </li>
                        ))}
                    </ul>
                </Section>

                {/* Solicitante */}
                <Section title="Solicitante">
                    <dl className="grid gap-5 sm:grid-cols-2">
                        <Detail label="Nome" value={request.requesterName} />
                        <Detail label="CPF" value={request.cpf} />
                        <Detail label="E-mail" value={request.email} />
                        <Detail
                            label="Departamento"
                            value={request.department}
                        />
                        <Detail
                            label="Justificativa"
                            value={request.justification}
                            className="sm:col-span-2"
                        />
                    </dl>
                </Section>

                {/* Tentativas de processamento */}
                {attempts.length > 0 && (
                    <Section
                        title="Tentativas de processamento"
                        description="Cada vez que a fila tentou analisar esta solicitação."
                    >
                        <ol className="space-y-4" data-test="attempts">
                            {attempts.map((attempt) => (
                                <AttemptItem
                                    key={attempt.id}
                                    attempt={attempt}
                                />
                            ))}
                        </ol>
                    </Section>
                )}
            </div>
        </AppLayout>
    );
}

function Meta({ icon, children }: { icon: ReactNode; children: ReactNode }) {
    return (
        <span className="inline-flex items-center gap-1.5 [&>svg]:size-3.5">
            {icon}
            {children}
        </span>
    );
}

/**
 * Aviso conforme a situação: na fila, falha técnica (que não é reprovação) ou
 * rascunho ainda não enviado.
 */
function StatusNotice({ status }: { status: RequestStatus }) {
    if (status === 'pending' || status === 'processing') {
        return (
            <Notice
                tone="info"
                icon={<Loader2 className="animate-spin" />}
                title="Em processamento"
                data-test="polling"
            >
                Sua solicitação está na fila. Esta página se atualiza sozinha.
            </Notice>
        );
    }

    if (status === 'failed') {
        return (
            <Notice
                tone="danger"
                icon={<AlertTriangle />}
                title="Não foi possível processar"
            >
                Houve um erro técnico ao processar a solicitação (não é uma
                reprovação). Você pode reprocessá-la.
            </Notice>
        );
    }

    if (status === 'draft') {
        return (
            <Notice
                tone="muted"
                icon={<Clock />}
                title="Rascunho ainda não enviado"
            >
                Revise os dados e envie para análise quando estiver pronto.
            </Notice>
        );
    }

    return null;
}

const noticeTones = {
    info: 'border-sky-200 bg-sky-50 text-sky-900 dark:border-sky-400/20 dark:bg-sky-400/10 dark:text-sky-200',
    danger: 'border-red-200 bg-red-50 text-red-900 dark:border-red-400/20 dark:bg-red-400/10 dark:text-red-200',
    muted: 'bg-muted/50',
};

function Notice({
    tone,
    icon,
    title,
    children,
    ...props
}: {
    tone: keyof typeof noticeTones;
    icon: ReactNode;
    title: string;
    children: ReactNode;
    'data-test'?: string;
}) {
    return (
        <div
            className={cn(
                'flex gap-3 rounded-xl border p-4 text-sm',
                noticeTones[tone],
            )}
            {...props}
        >
            <span className="mt-0.5 shrink-0 [&>svg]:size-4">{icon}</span>
            <div>
                <p className="font-medium">{title}</p>
                <p className="mt-0.5 opacity-80">{children}</p>
            </div>
        </div>
    );
}

const totalTones = {
    primary: { icon: 'bg-primary/10 text-primary', value: '' },
    success: {
        icon: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
        value: 'text-emerald-700 dark:text-emerald-400',
    },
    danger: {
        icon: 'bg-red-500/10 text-red-600 dark:text-red-400',
        value: 'text-red-700 dark:text-red-400',
    },
    muted: { icon: 'bg-muted text-muted-foreground', value: '' },
};

function TotalCard({
    label,
    value,
    detail,
    icon,
    tone,
}: {
    label: string;
    value: string;
    detail: string;
    icon: ReactNode;
    tone: keyof typeof totalTones;
}) {
    return (
        <div className="flex items-start justify-between gap-4 rounded-xl border bg-card p-5 shadow-xs">
            <div className="min-w-0">
                <p className="text-sm text-muted-foreground">{label}</p>
                <p
                    className={cn(
                        'mt-1 text-2xl font-semibold tracking-tight tabular-nums',
                        totalTones[tone].value,
                    )}
                >
                    {value}
                </p>
                <p className="mt-1 text-xs text-muted-foreground">{detail}</p>
            </div>
            <span
                className={cn(
                    'flex size-10 shrink-0 items-center justify-center rounded-lg [&>svg]:size-5',
                    totalTones[tone].icon,
                )}
            >
                {icon}
            </span>
        </div>
    );
}

function ExpenseResult({ expense }: { expense: ExpenseItem }) {
    if (!expense.result) {
        return <span className="text-muted-foreground">—</span>;
    }

    const approved = expense.result === 'approved';

    return (
        <div className="space-y-1.5">
            <span
                className={cn(
                    'inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset',
                    approved
                        ? 'bg-emerald-50 text-emerald-800 ring-emerald-600/20 dark:bg-emerald-400/10 dark:text-emerald-300 dark:ring-emerald-400/20'
                        : 'bg-red-50 text-red-800 ring-red-600/20 dark:bg-red-400/10 dark:text-red-300 dark:ring-red-400/20',
                )}
            >
                {approved ? (
                    <Check className="size-3" />
                ) : (
                    <Ban className="size-3" />
                )}
                {expense.resultLabel}
            </span>
            {expense.rejectionReasons.length > 0 && (
                <ul
                    className="space-y-0.5 text-xs text-red-700 dark:text-red-400"
                    data-test="rejection-reasons"
                >
                    {expense.rejectionReasons.map((reason) => (
                        <li key={reason} className="flex gap-1.5">
                            <span className="mt-1.5 size-1 shrink-0 rounded-full bg-current" />
                            {reason}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

const attemptIcons = {
    running: {
        icon: <Loader2 className="animate-spin" />,
        style: 'bg-sky-500/10 text-sky-600 dark:text-sky-400',
    },
    succeeded: {
        icon: <Check />,
        style: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
    },
    failed: {
        icon: <XCircle />,
        style: 'bg-red-500/10 text-red-600 dark:text-red-400',
    },
};

function AttemptItem({ attempt }: { attempt: Attempt }) {
    const look = attemptIcons[attempt.status];

    return (
        <li className="flex gap-3">
            <span
                className={cn(
                    'flex size-8 shrink-0 items-center justify-center rounded-full [&>svg]:size-4',
                    look.style,
                )}
            >
                {look.icon}
            </span>
            <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-baseline gap-x-2">
                    <span className="font-medium">
                        Tentativa {attempt.attempt}
                    </span>
                    <span className="text-sm text-muted-foreground">
                        {attempt.statusLabel}
                    </span>
                </div>
                <p className="text-xs text-muted-foreground tabular-nums">
                    {attempt.startedAt}
                    {attempt.finishedAt && ` → ${attempt.finishedAt}`}
                </p>
                {attempt.error && (
                    <p className="mt-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2 font-mono text-xs break-words text-red-800 dark:border-red-400/20 dark:bg-red-400/10 dark:text-red-300">
                        {attempt.error}
                    </p>
                )}
            </div>
        </li>
    );
}

function Section({
    title,
    description,
    flush = false,
    children,
}: {
    title: string;
    description?: string;
    flush?: boolean;
    children: ReactNode;
}) {
    return (
        <section className="overflow-hidden rounded-xl border bg-card shadow-xs">
            <div className="border-b px-5 py-4">
                <h2 className="font-semibold">{title}</h2>
                {description && (
                    <p className="text-sm text-muted-foreground">
                        {description}
                    </p>
                )}
            </div>
            <div className={cn(!flush && 'p-5')}>{children}</div>
        </section>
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
