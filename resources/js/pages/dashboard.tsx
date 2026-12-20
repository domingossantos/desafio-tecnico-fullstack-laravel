import { Head, Link } from '@inertiajs/react';
import {
    CalendarDays,
    CircleAlert,
    CircleCheck,
    CircleX,
    Clock,
    FileText,
    Plus,
    ReceiptText,
    Wallet,
} from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { MoneyText } from '@/components/money-text';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { StatCard } from '@/components/stat-card';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDateTimeBr } from '@/lib/reimbursement';
import { dashboard } from '@/routes';
import {
    create as createRoute,
    index as indexRoute,
    show as showRoute,
} from '@/routes/reimbursement-requests';
import type { BreadcrumbItem } from '@/types';
import type { DashboardPageProps } from '@/types/reimbursement';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Painel',
        href: dashboard(),
    },
];

export default function Dashboard({ overview }: DashboardPageProps) {
    const { counts, totals, recentRequests } = overview;
    const hasRequests = counts.total > 0;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Painel" />
            <PageHeader
                title="Painel"
                eyebrow="Reembolsos"
                description="Acompanhe o andamento e os resultados das suas solicitações de reembolso."
                actions={
                    <>
                        <Button
                            asChild
                            variant="outline"
                            className="max-sm:w-full"
                        >
                            <Link href={indexRoute.url()}>
                                <ReceiptText aria-hidden="true" />
                                Ver solicitações
                            </Link>
                        </Button>
                        <Button asChild className="max-sm:w-full">
                            <Link href={createRoute.url()}>
                                <Plus aria-hidden="true" />
                                Nova solicitação
                            </Link>
                        </Button>
                    </>
                }
            />

            {!hasRequests ? (
                <SectionCard contentClassName="py-4">
                    <EmptyState
                        icon={ReceiptText}
                        title="Nenhuma solicitação por aqui ainda"
                        description="Crie sua primeira solicitação de reembolso para acompanhar o andamento e os resultados neste painel."
                        action={
                            <Button asChild>
                                <Link href={createRoute.url()}>
                                    <Plus aria-hidden="true" />
                                    Nova solicitação
                                </Link>
                            </Button>
                        }
                    />
                </SectionCard>
            ) : (
                <div className="space-y-5">
                    <section
                        aria-label="Resumo das solicitações"
                        className="grid gap-4 sm:grid-cols-2 xl:grid-cols-5"
                    >
                        <StatCard
                            label="Total de solicitações"
                            value={counts.total}
                            hint="Todas as suas solicitações"
                            icon={FileText}
                            tone="primary"
                        />
                        <StatCard
                            label="Rascunhos"
                            value={counts.draft}
                            hint="Ainda não enviadas"
                            icon={ReceiptText}
                            tone="neutral"
                        />
                        <StatCard
                            label="Em andamento"
                            value={counts.in_progress}
                            hint="Aguardando ou processando"
                            icon={Clock}
                            tone="info"
                        />
                        <StatCard
                            label="Processadas"
                            value={counts.processed}
                            hint="Análise concluída"
                            icon={CircleCheck}
                            tone="success"
                            valueTone="success"
                        />
                        <StatCard
                            label="Falhas"
                            value={counts.failed}
                            hint="Erro técnico no processamento"
                            icon={CircleAlert}
                            tone="destructive"
                            valueTone={
                                counts.failed > 0 ? 'destructive' : 'default'
                            }
                        />
                    </section>

                    <section
                        aria-label="Totais financeiros"
                        className="grid gap-4 md:grid-cols-3"
                    >
                        <StatCard
                            label="Total solicitado"
                            value={
                                <MoneyText
                                    valueCents={totals.requested_cents}
                                    size="xl"
                                />
                            }
                            hint="Soma de todas as solicitações"
                            icon={Wallet}
                            tone="primary"
                        />
                        <StatCard
                            label="Total aprovado"
                            value={
                                <MoneyText
                                    valueCents={totals.approved_cents}
                                    size="xl"
                                    tone="success"
                                />
                            }
                            hint="Despesas aprovadas na análise"
                            icon={CircleCheck}
                            tone="success"
                        />
                        <StatCard
                            label="Total reprovado"
                            value={
                                <MoneyText
                                    valueCents={totals.rejected_cents}
                                    size="xl"
                                    tone="destructive"
                                />
                            }
                            hint="Despesas reprovadas na análise"
                            icon={CircleX}
                            tone="destructive"
                        />
                    </section>

                    <SectionCard
                        title="Últimas solicitações"
                        description="As 5 solicitações mais recentes."
                        icon={ReceiptText}
                        action={
                            <Button asChild variant="outline" size="sm">
                                <Link href={indexRoute.url()}>Ver todas</Link>
                            </Button>
                        }
                        contentClassName="px-0 py-0 md:px-0"
                    >
                        <div className="hidden md:block">
                            <table className="w-full border-collapse text-left">
                                <caption className="sr-only">
                                    Últimas solicitações de reembolso do usuário
                                    autenticado
                                </caption>
                                <thead>
                                    <tr className="border-y border-border bg-background text-[10.5px] tracking-[0.08em] text-muted-foreground uppercase">
                                        <th
                                            scope="col"
                                            className="px-5 py-2.5 font-semibold md:px-[22px]"
                                        >
                                            Protocolo
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-3 py-2.5 font-semibold"
                                        >
                                            Criada em
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-3 py-2.5 text-right font-semibold"
                                        >
                                            Total
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-3 py-2.5 font-semibold"
                                        >
                                            Situação
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-5 py-2.5 text-right font-semibold md:px-[22px]"
                                        >
                                            <span className="sr-only">
                                                Ações
                                            </span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {recentRequests.map((item) => (
                                        <tr
                                            key={item.uuid}
                                            className="border-b border-border last:border-b-0 hover:bg-background/60"
                                        >
                                            <th
                                                scope="row"
                                                className="px-5 py-3.5 align-middle font-semibold whitespace-nowrap md:px-[22px]"
                                            >
                                                {item.protocol ? (
                                                    <span className="text-[13px] text-foreground tabular-nums">
                                                        {item.protocol}
                                                    </span>
                                                ) : (
                                                    <span className="text-[13px] text-muted-foreground">
                                                        Sem protocolo
                                                    </span>
                                                )}
                                            </th>
                                            <td className="px-3 py-3.5 align-middle text-[13px] whitespace-nowrap text-muted-foreground tabular-nums">
                                                <span className="inline-flex items-center gap-1.5">
                                                    <CalendarDays
                                                        className="size-3.5"
                                                        aria-hidden="true"
                                                    />
                                                    {formatDateTimeBr(
                                                        item.created_at,
                                                    )}
                                                </span>
                                            </td>
                                            <td className="px-3 py-3.5 text-right align-middle">
                                                <MoneyText
                                                    valueCents={
                                                        item.total_requested_cents
                                                    }
                                                />
                                            </td>
                                            <td className="px-3 py-3.5 align-middle">
                                                <StatusBadge
                                                    status={item.status}
                                                    label={item.status_label}
                                                />
                                            </td>
                                            <td className="px-5 py-3.5 text-right align-middle md:px-[22px]">
                                                <Button
                                                    asChild
                                                    variant="ghost"
                                                    size="sm"
                                                >
                                                    <Link
                                                        href={showRoute.url(
                                                            item.uuid,
                                                        )}
                                                        aria-label={`Ver detalhes de ${item.protocol ?? 'solicitação sem protocolo'}`}
                                                    >
                                                        Ver detalhes
                                                    </Link>
                                                </Button>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <ul className="space-y-3 px-4 py-4 md:hidden">
                            {recentRequests.map((item) => (
                                <li
                                    key={item.uuid}
                                    className="rounded-xl border border-border bg-card p-4"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <div className="min-w-0">
                                            <p className="text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase">
                                                Protocolo
                                            </p>
                                            <p className="text-[14px] font-semibold text-foreground tabular-nums">
                                                {item.protocol ??
                                                    'Sem protocolo'}
                                            </p>
                                        </div>
                                        <StatusBadge
                                            status={item.status}
                                            label={item.status_label}
                                        />
                                    </div>

                                    <dl className="mt-3 grid grid-cols-2 gap-3 text-[13px]">
                                        <div>
                                            <dt className="text-muted-foreground">
                                                Criada em
                                            </dt>
                                            <dd className="font-medium text-foreground tabular-nums">
                                                {formatDateTimeBr(
                                                    item.created_at,
                                                )}
                                            </dd>
                                        </div>
                                        <div className="text-right">
                                            <dt className="text-muted-foreground">
                                                Total
                                            </dt>
                                            <dd>
                                                <MoneyText
                                                    valueCents={
                                                        item.total_requested_cents
                                                    }
                                                />
                                            </dd>
                                        </div>
                                    </dl>

                                    <Button
                                        asChild
                                        variant="outline"
                                        className="mt-4 w-full"
                                    >
                                        <Link
                                            href={showRoute.url(item.uuid)}
                                            aria-label={`Ver detalhes de ${item.protocol ?? 'solicitação sem protocolo'}`}
                                        >
                                            Ver detalhes
                                        </Link>
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    </SectionCard>
                </div>
            )}
        </AppLayout>
    );
}
