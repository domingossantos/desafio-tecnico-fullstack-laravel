import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    CircleAlert,
    CircleCheck,
    CircleX,
    Clock,
    History,
    Info,
    Pencil,
    ReceiptText,
    RefreshCw,
    UserRound,
    Wallet,
} from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { FlashMessage } from '@/components/flash-message';
import { MoneyText } from '@/components/money-text';
import { PageHeader } from '@/components/page-header';
import { PollingIndicator } from '@/components/polling-indicator';
import { SectionCard } from '@/components/section-card';
import { StatCard } from '@/components/stat-card';
import { ExpenseVerdictBadge, StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { useConditionalPolling } from '@/hooks/use-conditional-polling';
import AppLayout from '@/layouts/app-layout';
import {
    formatCpfInput,
    formatDateBr,
    formatDateTimeBr,
} from '@/lib/reimbursement';
import { cn } from '@/lib/utils';
import {
    edit as editRoute,
    index as indexRoute,
    retry as retryRoute,
    show as showRoute,
} from '@/routes/reimbursement-requests';
import type { BreadcrumbItem } from '@/types';
import type {
    AttemptStatusValue,
    ReimbursementRequestDetail,
} from '@/types/reimbursement';

type Props = {
    request: ReimbursementRequestDetail;
};

const attemptBadgeVariant: Record<
    AttemptStatusValue,
    'info' | 'success' | 'destructive'
> = {
    running: 'info',
    succeeded: 'success',
    failed: 'destructive',
};

export default function ReimbursementRequestShow({ request }: Props) {
    const [confirmRetryOpen, setConfirmRetryOpen] = useState(false);
    const [retrying, setRetrying] = useState(false);
    const [retryError, setRetryError] = useState<string | null>(null);

    const hasPending =
        request.status === 'pending' || request.status === 'processing';
    const { isPolling, lastUpdatedAt } = useConditionalPolling(hasPending, {
        only: ['request', 'flash'],
        intervalMs: 5000,
    });

    const handleRetry = () => {
        if (retrying) {
            return;
        }

        setRetryError(null);
        setConfirmRetryOpen(false);
        setRetrying(true);

        router.post(
            retryRoute.url(request.uuid),
            {},
            {
                preserveScroll: true,
                onSuccess: () => setRetryError(null),
                onFinish: () => setRetrying(false),
                onError: (errors) => {
                    setRetryError(
                        errors.status ??
                            errors.message ??
                            'Não foi possível reprocessar a solicitação.',
                    );
                },
            },
        );
    };

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: 'Solicitações',
            href: indexRoute(),
        },
        {
            title: request.protocol ?? 'Detalhes da solicitação',
            href: showRoute(request.uuid),
        },
    ];

    const title = request.protocol ?? 'Solicitação sem protocolo';
    const totalExpenses = request.expenses.length;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Solicitação ${request.protocol ?? 'rascunho'}`} />

            <PageHeader
                eyebrow="Detalhes da solicitação"
                title={title}
                back={{
                    href: indexRoute.url(),
                    label: 'Voltar para solicitações',
                }}
                meta={
                    <>
                        <StatusBadge
                            status={request.status}
                            label={request.status_label}
                        />
                        <span>
                            Criada em {formatDateTimeBr(request.created_at)}
                        </span>
                        {request.processed_at && (
                            <span>
                                Concluída em{' '}
                                {formatDateTimeBr(request.processed_at)}
                            </span>
                        )}
                    </>
                }
                actions={
                    <>
                        <PollingIndicator
                            active={isPolling}
                            updatedLabel={
                                lastUpdatedAt ? 'Atualizado agora' : undefined
                            }
                        />
                        <Button
                            asChild
                            variant="outline"
                            className="max-sm:w-full"
                        >
                            <Link href={indexRoute.url()}>
                                <ArrowLeft aria-hidden="true" />
                                Voltar
                            </Link>
                        </Button>
                        {request.can.update && (
                            <Button asChild className="max-sm:w-full">
                                <Link href={editRoute.url(request.uuid)}>
                                    <Pencil aria-hidden="true" />
                                    Editar rascunho
                                </Link>
                            </Button>
                        )}
                        {request.can.retry && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setConfirmRetryOpen(true)}
                                disabled={retrying}
                                aria-busy={retrying}
                                aria-label={`Reprocessar solicitação ${request.protocol ?? ''}`.trim()}
                                data-test="retry-request-button"
                                className="max-sm:w-full"
                            >
                                {retrying ? (
                                    <Spinner />
                                ) : (
                                    <RefreshCw aria-hidden="true" />
                                )}
                                {retrying ? 'Reprocessando...' : 'Reprocessar'}
                            </Button>
                        )}
                    </>
                }
            />

            <FlashMessage />

            {retryError && (
                <div className="mb-5">
                    <Alert variant="destructive" role="alert">
                        <CircleAlert aria-hidden="true" />
                        <AlertTitle>Não foi possível reprocessar</AlertTitle>
                        <AlertDescription>{retryError}</AlertDescription>
                    </Alert>
                </div>
            )}

            <div className="space-y-5">
                {hasPending && (
                    <Alert variant="info" role="status">
                        <Info aria-hidden="true" />
                        <AlertTitle>Processamento em andamento</AlertTitle>
                        <AlertDescription>
                            A situação é atualizada automaticamente enquanto a
                            análise está em andamento. Você pode continuar
                            usando a aplicação.
                        </AlertDescription>
                    </Alert>
                )}

                {request.status === 'failed' && (
                    <Alert variant="destructive" role="alert">
                        <CircleAlert aria-hidden="true" />
                        <AlertTitle>Falha técnica no processamento</AlertTitle>
                        <AlertDescription>
                            A análise não pôde ser concluída por um erro
                            técnico. Reprovações de despesas são resultados de
                            negócio e não geram esta situação. Use a ação
                            Reprocessar para enfileirar uma nova tentativa.
                        </AlertDescription>
                    </Alert>
                )}

                {request.status === 'draft' && (
                    <Alert variant="warning" role="note">
                        <Info aria-hidden="true" />
                        <AlertTitle>Rascunho ainda não enviado</AlertTitle>
                        <AlertDescription>
                            Conclua as três etapas no formulário e confirme o
                            envio para que a análise seja iniciada.
                        </AlertDescription>
                    </Alert>
                )}

                <section
                    aria-label="Totais da solicitação"
                    className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4"
                >
                    <StatCard
                        label="Total solicitado"
                        value={
                            <MoneyText
                                valueCents={request.total_requested_cents}
                                size="xl"
                            />
                        }
                        hint={`${totalExpenses} ${totalExpenses === 1 ? 'despesa' : 'despesas'}`}
                        icon={Wallet}
                        tone="neutral"
                    />
                    <StatCard
                        label="Total aprovado"
                        value={
                            <MoneyText
                                valueCents={request.total_approved_cents}
                                size="xl"
                                tone="success"
                            />
                        }
                        hint={
                            request.status === 'processed'
                                ? `${request.approved_count} ${request.approved_count === 1 ? 'aprovada' : 'aprovadas'}`
                                : 'Aguardando análise'
                        }
                        icon={CircleCheck}
                        tone="success"
                        valueTone="success"
                    />
                    <StatCard
                        label="Total reprovado"
                        value={
                            <MoneyText
                                valueCents={request.total_rejected_cents}
                                size="xl"
                                tone="destructive"
                            />
                        }
                        hint={
                            request.status === 'processed'
                                ? `${request.rejected_count} ${request.rejected_count === 1 ? 'reprovada' : 'reprovadas'}`
                                : 'Aguardando análise'
                        }
                        icon={CircleX}
                        tone="destructive"
                        valueTone="destructive"
                    />
                    <StatCard
                        label="Despesas"
                        value={totalExpenses}
                        hint={
                            request.status === 'processed'
                                ? `${request.approved_count} aprovadas · ${request.rejected_count} reprovadas`
                                : 'Resultado após o processamento'
                        }
                        icon={ReceiptText}
                        tone="info"
                    />
                </section>

                <div className="grid gap-5 lg:grid-cols-[minmax(0,1fr)_336px] lg:items-start">
                    <div className="min-w-0 space-y-5">
                        <SectionCard
                            title="Despesas"
                            description="Itens informados e resultado individual da análise."
                            icon={ReceiptText}
                            contentClassName="px-5 py-5 md:px-[22px]"
                            footer={
                                totalExpenses > 0 ? (
                                    <>
                                        <span>Total das despesas</span>
                                        <MoneyText
                                            valueCents={
                                                request.total_requested_cents
                                            }
                                            size="lg"
                                        />
                                    </>
                                ) : null
                            }
                        >
                            {request.expenses.length === 0 ? (
                                <EmptyState
                                    icon={ReceiptText}
                                    title="Nenhuma despesa cadastrada"
                                    description="Esta solicitação ainda não possui despesas informadas."
                                    headingLevel="h3"
                                />
                            ) : (
                                <ul className="space-y-3">
                                    {request.expenses.map((expense) => {
                                        const rejected =
                                            expense.result === 'rejected';

                                        return (
                                            <li
                                                key={expense.uuid}
                                                className={cn(
                                                    'rounded-xl border p-4',
                                                    rejected
                                                        ? 'border-destructive-border bg-destructive-soft/50'
                                                        : 'border-border bg-background/40',
                                                )}
                                            >
                                                <div className="flex flex-wrap items-start justify-between gap-3">
                                                    <div className="min-w-0 flex-1">
                                                        <div className="flex flex-wrap items-center gap-2">
                                                            <h3 className="text-[14px] font-semibold break-words text-foreground">
                                                                {
                                                                    expense.description
                                                                }
                                                            </h3>
                                                            <Badge variant="outline">
                                                                {
                                                                    expense.category_label
                                                                }
                                                            </Badge>
                                                        </div>
                                                        <p className="mt-1.5 text-[12.5px] text-muted-foreground">
                                                            Data:{' '}
                                                            <span className="font-medium text-foreground tabular-nums">
                                                                {formatDateBr(
                                                                    expense.spent_on,
                                                                )}
                                                            </span>{' '}
                                                            · Comprovante:{' '}
                                                            <span className="font-medium break-all text-foreground">
                                                                {
                                                                    expense.receipt_number
                                                                }
                                                            </span>
                                                        </p>
                                                        {expense.notes && (
                                                            <p className="mt-1.5 text-[12.5px] break-words text-muted-foreground">
                                                                Observações:{' '}
                                                                {expense.notes}
                                                            </p>
                                                        )}
                                                    </div>

                                                    <div className="flex shrink-0 flex-col items-end gap-2 max-sm:w-full max-sm:flex-row max-sm:items-center max-sm:justify-between">
                                                        <MoneyText
                                                            valueCents={
                                                                expense.amount_cents
                                                            }
                                                            size="lg"
                                                        />
                                                        {expense.result ? (
                                                            <ExpenseVerdictBadge
                                                                result={
                                                                    expense.result
                                                                }
                                                                label={
                                                                    expense.result_label ??
                                                                    undefined
                                                                }
                                                            />
                                                        ) : (
                                                            <Badge variant="outline">
                                                                Aguardando
                                                                análise
                                                            </Badge>
                                                        )}
                                                    </div>
                                                </div>

                                                {expense.rejection_reasons
                                                    .length > 0 && (
                                                    <div className="mt-3 rounded-lg border border-destructive-border bg-card p-3">
                                                        <p className="text-[12px] font-semibold text-destructive-soft-foreground">
                                                            Motivos da
                                                            reprovação
                                                        </p>
                                                        <ul className="mt-1 list-inside list-disc space-y-0.5 text-[12.5px] leading-[1.45] text-destructive-soft-foreground">
                                                            {expense.rejection_reasons.map(
                                                                (reason) => (
                                                                    <li
                                                                        key={
                                                                            reason.value
                                                                        }
                                                                    >
                                                                        {
                                                                            reason.label
                                                                        }
                                                                    </li>
                                                                ),
                                                            )}
                                                        </ul>
                                                    </div>
                                                )}
                                            </li>
                                        );
                                    })}
                                </ul>
                            )}
                        </SectionCard>
                    </div>

                    <aside className="space-y-5">
                        <SectionCard
                            title="Solicitante"
                            icon={UserRound}
                            contentClassName="px-5 py-5 md:px-[22px]"
                        >
                            <dl className="space-y-3 text-[13px]">
                                <div>
                                    <dt className="text-muted-foreground">
                                        Nome do solicitante
                                    </dt>
                                    <dd className="mt-0.5 font-medium break-words text-foreground">
                                        {request.requester_name}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-muted-foreground">
                                        CPF
                                    </dt>
                                    <dd className="mt-0.5 font-medium text-foreground tabular-nums">
                                        {formatCpfInput(request.cpf)}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-muted-foreground">
                                        E-mail
                                    </dt>
                                    <dd className="mt-0.5 font-medium break-all text-foreground">
                                        {request.email}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-muted-foreground">
                                        Departamento
                                    </dt>
                                    <dd className="mt-0.5 font-medium break-words text-foreground">
                                        {request.department}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-muted-foreground">
                                        Justificativa
                                    </dt>
                                    <dd className="mt-0.5 font-medium break-words whitespace-pre-wrap text-foreground">
                                        {request.justification}
                                    </dd>
                                </div>
                            </dl>
                        </SectionCard>

                        <SectionCard
                            title="Processamento"
                            description="Datas e histórico de tentativas."
                            icon={History}
                            contentClassName="px-5 py-5 md:px-[22px]"
                        >
                            <dl className="space-y-2.5 text-[13px]">
                                <div className="flex items-center justify-between gap-3">
                                    <dt className="text-muted-foreground">
                                        Criada em
                                    </dt>
                                    <dd className="text-right font-medium text-foreground tabular-nums">
                                        {formatDateTimeBr(request.created_at)}
                                    </dd>
                                </div>
                                <div className="flex items-center justify-between gap-3">
                                    <dt className="text-muted-foreground">
                                        Enviada em
                                    </dt>
                                    <dd className="text-right font-medium text-foreground tabular-nums">
                                        {formatDateTimeBr(request.submitted_at)}
                                    </dd>
                                </div>
                                <div className="flex items-center justify-between gap-3">
                                    <dt className="text-muted-foreground">
                                        Concluída em
                                    </dt>
                                    <dd className="text-right font-medium text-foreground tabular-nums">
                                        {formatDateTimeBr(request.processed_at)}
                                    </dd>
                                </div>
                            </dl>

                            <div className="mt-5 border-t border-border pt-4">
                                <h3 className="text-[13px] font-semibold text-foreground">
                                    Histórico de tentativas
                                </h3>

                                {request.processingAttempts.length === 0 ? (
                                    <p className="mt-2 text-[12.5px] text-muted-foreground">
                                        Nenhuma tentativa registrada até o
                                        momento.
                                    </p>
                                ) : (
                                    <ol className="mt-3 space-y-3">
                                        {request.processingAttempts.map(
                                            (attempt) => (
                                                <li
                                                    key={attempt.uuid}
                                                    className="rounded-lg border border-border bg-background/40 p-3"
                                                >
                                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                                        <span className="inline-flex items-center gap-1.5 text-[12.5px] font-semibold text-foreground">
                                                            <Clock
                                                                className="size-3.5 text-muted-foreground"
                                                                aria-hidden="true"
                                                            />
                                                            Tentativa{' '}
                                                            {attempt.attempt}
                                                        </span>
                                                        <Badge
                                                            variant={
                                                                attemptBadgeVariant[
                                                                    attempt
                                                                        .status
                                                                ]
                                                            }
                                                        >
                                                            {
                                                                attempt.status_label
                                                            }
                                                        </Badge>
                                                    </div>
                                                    <dl className="mt-2 space-y-1 text-[12px] text-muted-foreground">
                                                        <div className="flex flex-wrap justify-between gap-1">
                                                            <dt>Iniciada em</dt>
                                                            <dd className="font-medium text-foreground tabular-nums">
                                                                {formatDateTimeBr(
                                                                    attempt.started_at,
                                                                )}
                                                            </dd>
                                                        </div>
                                                        <div className="flex flex-wrap justify-between gap-1">
                                                            <dt>
                                                                Concluída em
                                                            </dt>
                                                            <dd className="font-medium text-foreground tabular-nums">
                                                                {formatDateTimeBr(
                                                                    attempt.finished_at,
                                                                )}
                                                            </dd>
                                                        </div>
                                                    </dl>
                                                    {attempt.error && (
                                                        <div className="mt-2 rounded-md border border-destructive-border bg-destructive-soft p-2.5">
                                                            <p className="text-[10.5px] font-semibold tracking-[0.08em] text-destructive-soft-foreground uppercase">
                                                                Erro técnico
                                                            </p>
                                                            <p className="mt-1 font-mono text-[11.5px] leading-[1.45] break-words whitespace-pre-wrap text-destructive-soft-foreground">
                                                                {attempt.error}
                                                            </p>
                                                        </div>
                                                    )}
                                                </li>
                                            ),
                                        )}
                                    </ol>
                                )}
                            </div>
                        </SectionCard>
                    </aside>
                </div>
            </div>

            <Dialog open={confirmRetryOpen} onOpenChange={setConfirmRetryOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Reprocessar solicitação?</DialogTitle>
                        <DialogDescription>
                            Uma nova tentativa de processamento será
                            enfileirada. O histórico de tentativas anterior será
                            preservado e o resultado aparecerá nesta página.
                        </DialogDescription>
                    </DialogHeader>

                    <DialogFooter className="gap-2">
                        <Button
                            type="button"
                            variant="secondary"
                            onClick={() => setConfirmRetryOpen(false)}
                            disabled={retrying}
                        >
                            Cancelar
                        </Button>
                        <Button
                            type="button"
                            onClick={handleRetry}
                            disabled={retrying}
                            aria-busy={retrying}
                            data-test="confirm-retry-button"
                        >
                            {retrying ? (
                                <Spinner />
                            ) : (
                                <RefreshCw aria-hidden="true" />
                            )}
                            {retrying
                                ? 'Reprocessando...'
                                : 'Reprocessar agora'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
