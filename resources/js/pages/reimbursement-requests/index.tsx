import { Head, Link, router } from '@inertiajs/react';
import {
    CalendarDays,
    ChevronLeft,
    ChevronRight,
    FileText,
    Filter,
    Plus,
    ReceiptText,
    RotateCcw,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { EmptyState } from '@/components/empty-state';
import { FlashMessage } from '@/components/flash-message';
import { MoneyText } from '@/components/money-text';
import { PageHeader } from '@/components/page-header';
import { PollingIndicator } from '@/components/polling-indicator';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useConditionalPolling } from '@/hooks/use-conditional-polling';
import AppLayout from '@/layouts/app-layout';
import { formatDateTimeBr } from '@/lib/reimbursement';
import {
    index as indexRoute,
    create as createRoute,
    show as showRoute,
} from '@/routes/reimbursement-requests';
import type { BreadcrumbItem } from '@/types';
import type {
    Paginated,
    ReimbursementFilters,
    ReimbursementRequestSummary,
    SelectOption,
} from '@/types/reimbursement';

type Props = {
    requests: Paginated<ReimbursementRequestSummary>;
    filters: ReimbursementFilters;
    statusOptions: SelectOption[];
};

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Solicitações',
        href: indexRoute(),
    },
];

function statusLabel(
    options: SelectOption[],
    value: string | null,
): string | null {
    if (!value) {
        return null;
    }

    return options.find((option) => option.value === value)?.label ?? value;
}

export default function ReimbursementRequestsIndex({
    requests,
    filters,
    statusOptions,
}: Props) {
    const [status, setStatus] = useState(filters.status ?? 'all');
    const [from, setFrom] = useState(filters.from ?? '');
    const [to, setTo] = useState(filters.to ?? '');

    const hasPending = requests.data.some(
        (item) => item.status === 'pending' || item.status === 'processing',
    );
    const { isPolling, lastUpdatedAt } = useConditionalPolling(hasPending, {
        only: ['requests', 'flash'],
        intervalMs: 5000,
    });

    const hasActiveFilters = Boolean(
        filters.status || filters.from || filters.to,
    );

    const applyFilters = (event?: FormEvent<HTMLFormElement>) => {
        event?.preventDefault();

        const query: Record<string, string> = {};

        if (status && status !== 'all') {
            query.status = status;
        }

        if (from) {
            query.from = from;
        }

        if (to) {
            query.to = to;
        }

        router.get(indexRoute.url(), query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const clearFilters = () => {
        setStatus('all');
        setFrom('');
        setTo('');
        router.get(
            indexRoute.url(),
            {},
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    };

    const pageLinks = requests.links.filter((link) => /^\d+$/.test(link.label));

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Solicitações" />

            <PageHeader
                eyebrow="Reembolsos"
                title="Solicitações de reembolso"
                description="Consulte o andamento e o resultado das suas solicitações."
                actions={
                    <Button asChild size="lg">
                        <Link href={createRoute.url()}>
                            <Plus aria-hidden="true" />
                            Nova solicitação
                        </Link>
                    </Button>
                }
            />

            <FlashMessage />

            <div className="space-y-5">
                <SectionCard
                    title="Filtros"
                    description="Filtre por situação e período de criação."
                    icon={Filter}
                >
                    <search aria-label="Filtros de solicitações">
                        <form
                            onSubmit={applyFilters}
                            className="grid gap-4 md:grid-cols-[minmax(0,220px)_repeat(2,minmax(0,180px))_auto] md:items-end"
                        >
                            <div className="grid gap-1.5">
                                <Label htmlFor="filter-status">Situação</Label>
                                <Select
                                    value={status}
                                    onValueChange={setStatus}
                                >
                                    <SelectTrigger
                                        id="filter-status"
                                        className="w-full"
                                    >
                                        <SelectValue placeholder="Todas as situações" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            Todas as situações
                                        </SelectItem>
                                        {statusOptions.map((option) => (
                                            <SelectItem
                                                key={option.value}
                                                value={option.value}
                                            >
                                                {option.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="filter-from">
                                    Criadas a partir de
                                </Label>
                                <Input
                                    id="filter-from"
                                    type="date"
                                    name="from"
                                    value={from}
                                    onChange={(event) =>
                                        setFrom(event.target.value)
                                    }
                                />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="filter-to">Criadas até</Label>
                                <Input
                                    id="filter-to"
                                    type="date"
                                    name="to"
                                    value={to}
                                    onChange={(event) =>
                                        setTo(event.target.value)
                                    }
                                />
                            </div>

                            <div className="flex flex-wrap items-center gap-2 max-sm:flex-col max-sm:items-stretch">
                                <Button type="submit" className="sm:min-w-28">
                                    <Filter aria-hidden="true" />
                                    Filtrar
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={clearFilters}
                                    disabled={
                                        !hasActiveFilters &&
                                        status === 'all' &&
                                        !from &&
                                        !to
                                    }
                                >
                                    <RotateCcw aria-hidden="true" />
                                    Limpar filtros
                                </Button>
                            </div>
                        </form>
                    </search>
                </SectionCard>

                <SectionCard
                    title="Minhas solicitações"
                    description={
                        requests.total === 1
                            ? '1 solicitação encontrada'
                            : `${requests.total} solicitações encontradas`
                    }
                    icon={ReceiptText}
                    action={
                        <PollingIndicator
                            active={isPolling}
                            updatedLabel={
                                lastUpdatedAt ? 'Atualizado agora' : undefined
                            }
                        />
                    }
                    contentClassName="px-0 py-0 md:px-0"
                    footer={
                        requests.total > 0 ? (
                            <>
                                <span>
                                    Mostrando {requests.from ?? 0} a{' '}
                                    {requests.to ?? 0} de {requests.total}
                                </span>
                                {requests.last_page > 1 && (
                                    <nav
                                        aria-label="Paginação"
                                        className="flex items-center gap-1.5"
                                    >
                                        {requests.prev_page_url ? (
                                            <Button
                                                asChild
                                                variant="outline"
                                                size="icon"
                                                className="size-9 max-sm:size-11"
                                            >
                                                <Link
                                                    href={
                                                        requests.prev_page_url
                                                    }
                                                    preserveState
                                                    preserveScroll
                                                    aria-label="Página anterior"
                                                >
                                                    <ChevronLeft aria-hidden="true" />
                                                </Link>
                                            </Button>
                                        ) : (
                                            <span
                                                aria-hidden="true"
                                                className="inline-flex size-9 items-center justify-center rounded-md border border-border text-muted-foreground opacity-50 max-sm:size-11"
                                            >
                                                <ChevronLeft />
                                            </span>
                                        )}

                                        {pageLinks.map((link) =>
                                            link.url ? (
                                                <Link
                                                    key={link.label}
                                                    href={link.url}
                                                    preserveState
                                                    preserveScroll
                                                    aria-current={
                                                        link.active
                                                            ? 'page'
                                                            : undefined
                                                    }
                                                    aria-label={`Página ${link.label}`}
                                                    className={
                                                        link.active
                                                            ? 'inline-flex size-9 items-center justify-center rounded-md bg-primary text-sm font-semibold text-primary-foreground tabular-nums max-sm:size-11'
                                                            : 'inline-flex size-9 items-center justify-center rounded-md border border-border bg-card text-sm font-medium text-foreground tabular-nums hover:bg-muted max-sm:size-11'
                                                    }
                                                >
                                                    {link.label}
                                                </Link>
                                            ) : (
                                                <span
                                                    key={link.label}
                                                    className="inline-flex size-9 items-center justify-center text-sm text-muted-foreground max-sm:size-11"
                                                >
                                                    {link.label}
                                                </span>
                                            ),
                                        )}

                                        {requests.next_page_url ? (
                                            <Button
                                                asChild
                                                variant="outline"
                                                size="icon"
                                                className="size-9 max-sm:size-11"
                                            >
                                                <Link
                                                    href={
                                                        requests.next_page_url
                                                    }
                                                    preserveState
                                                    preserveScroll
                                                    aria-label="Próxima página"
                                                >
                                                    <ChevronRight aria-hidden="true" />
                                                </Link>
                                            </Button>
                                        ) : (
                                            <span
                                                aria-hidden="true"
                                                className="inline-flex size-9 items-center justify-center rounded-md border border-border text-muted-foreground opacity-50 max-sm:size-11"
                                            >
                                                <ChevronRight />
                                            </span>
                                        )}
                                    </nav>
                                )}
                            </>
                        ) : null
                    }
                >
                    {requests.data.length === 0 ? (
                        <div className="px-5 md:px-[22px]">
                            <EmptyState
                                icon={FileText}
                                title={
                                    hasActiveFilters
                                        ? 'Nenhuma solicitação encontrada'
                                        : 'Nenhuma solicitação cadastrada'
                                }
                                description={
                                    hasActiveFilters
                                        ? 'Tente ajustar a situação ou o período informado.'
                                        : 'Crie sua primeira solicitação de reembolso para começar.'
                                }
                                action={
                                    <Button asChild>
                                        <Link href={createRoute.url()}>
                                            <Plus aria-hidden="true" />
                                            Nova solicitação
                                        </Link>
                                    </Button>
                                }
                                secondaryAction={
                                    hasActiveFilters ? (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={clearFilters}
                                        >
                                            Limpar filtros
                                        </Button>
                                    ) : undefined
                                }
                            />
                        </div>
                    ) : (
                        <>
                            <div className="hidden md:block">
                                <table className="w-full border-collapse text-left">
                                    <caption className="sr-only">
                                        Solicitações de reembolso do usuário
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
                                                className="px-3 py-2.5 font-semibold"
                                            >
                                                Conclusão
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
                                        {requests.data.map((item) => (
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
                                                        label={
                                                            item.status_label
                                                        }
                                                    />
                                                </td>
                                                <td className="px-3 py-3.5 align-middle text-[13px] whitespace-nowrap text-muted-foreground tabular-nums">
                                                    {formatDateTimeBr(
                                                        item.processed_at,
                                                    )}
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
                                {requests.data.map((item) => (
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
                                            <div className="col-span-2">
                                                <dt className="text-muted-foreground">
                                                    Conclusão
                                                </dt>
                                                <dd className="font-medium text-foreground tabular-nums">
                                                    {formatDateTimeBr(
                                                        item.processed_at,
                                                    )}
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
                        </>
                    )}
                </SectionCard>

                {hasActiveFilters &&
                    statusLabel(statusOptions, filters.status) && (
                        <p className="sr-only" aria-live="polite">
                            Filtro de situação ativo:{' '}
                            {statusLabel(statusOptions, filters.status)}.
                        </p>
                    )}
            </div>
        </AppLayout>
    );
}
