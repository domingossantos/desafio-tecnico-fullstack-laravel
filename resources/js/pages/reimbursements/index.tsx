import { Head, Link, router, usePoll } from '@inertiajs/react';
import {
    CalendarRange,
    ChevronLeft,
    ChevronRight,
    FilePlus2,
    Inbox,
    RefreshCw,
    X,
} from 'lucide-react';
import { useEffect } from 'react';
import { StatusBadge, type RequestStatus } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { create, index } from '@/routes/reimbursements';
import type { BreadcrumbItem } from '@/types';

type ListedRequest = {
    id: number;
    protocol: string | null;
    createdAt: string;
    department: string;
    status: RequestStatus;
    statusLabel: string;
    processedAt: string | null;
    totalRequested: string;
    totalApproved: string | null;
    showUrl: string;
};

type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

type Filters = { status: string; de: string; ate: string };

type Props = {
    requests: Paginated<ListedRequest>;
    filters: Filters;
    statuses: { value: RequestStatus; label: string }[];
    shouldPoll: boolean;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Minhas solicitações', href: index() },
];

export default function ReimbursementIndex({
    requests,
    filters,
    statuses,
    shouldPoll,
}: Props) {
    const hasFilters = Boolean(filters.status || filters.de || filters.ate);

    // Enquanto houver solicitação na fila, recarrega só a lista a cada 5 segundos.
    const { start, stop } = usePoll(
        5000,
        { only: ['requests', 'shouldPoll'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (shouldPoll) {
            start();
        } else {
            stop();
        }
    }, [shouldPoll, start, stop]);

    // Trocar um filtro volta para a primeira página.
    const applyFilters = (changes: Partial<Filters>) => {
        const next = { ...filters, ...changes };
        const query = Object.fromEntries(
            Object.entries(next).filter(([, value]) => value !== ''),
        );

        router.get(index().url, query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Minhas solicitações" />

            <div className="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div className="space-y-1">
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Minhas solicitações
                        </h1>
                        <p className="text-muted-foreground">
                            Acompanhe a situação e o resultado dos seus pedidos
                            de reembolso.
                        </p>
                    </div>
                    <Button asChild className="w-full sm:w-auto">
                        <Link href={create()}>
                            <FilePlus2 />
                            Nova solicitação
                        </Link>
                    </Button>
                </div>

                <div className="space-y-4 rounded-xl border bg-card p-4 shadow-xs">
                    <div
                        className="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 [scrollbar-width:none] sm:mx-0 sm:flex-wrap sm:overflow-visible sm:px-0 sm:pb-0 [&::-webkit-scrollbar]:hidden"
                        role="group"
                        aria-label="Filtrar por situação"
                    >
                        {[{ value: '', label: 'Todas' }, ...statuses].map(
                            (option) => {
                                const active = filters.status === option.value;

                                return (
                                    <button
                                        key={option.value || 'all'}
                                        type="button"
                                        aria-pressed={active}
                                        onClick={() =>
                                            applyFilters({
                                                status: option.value,
                                            })
                                        }
                                        className={cn(
                                            'shrink-0 rounded-full border px-3.5 py-1.5 text-sm font-medium whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                            active
                                                ? 'border-primary bg-primary text-primary-foreground'
                                                : 'bg-background text-muted-foreground hover:border-primary/40 hover:text-foreground',
                                        )}
                                    >
                                        {option.label}
                                    </button>
                                );
                            },
                        )}
                    </div>

                    <div className="grid grid-cols-2 items-end gap-3 sm:flex sm:flex-wrap">
                        <CalendarRange className="mb-2.5 hidden size-5 text-muted-foreground sm:block" />
                        <div className="grid min-w-0 gap-1.5">
                            <Label htmlFor="filter-from">Criadas de</Label>
                            <Input
                                id="filter-from"
                                type="date"
                                value={filters.de}
                                max={filters.ate || undefined}
                                onChange={(event) =>
                                    applyFilters({ de: event.target.value })
                                }
                                className="w-full min-w-0 sm:w-44 dark:[color-scheme:dark]"
                            />
                        </div>
                        <div className="grid min-w-0 gap-1.5">
                            <Label htmlFor="filter-to">Até</Label>
                            <Input
                                id="filter-to"
                                type="date"
                                value={filters.ate}
                                min={filters.de || undefined}
                                onChange={(event) =>
                                    applyFilters({ ate: event.target.value })
                                }
                                className="w-full min-w-0 sm:w-44 dark:[color-scheme:dark]"
                            />
                        </div>
                        {hasFilters && (
                            <Button
                                variant="ghost"
                                className="col-span-2 sm:col-span-1"
                                onClick={() =>
                                    applyFilters({
                                        status: '',
                                        de: '',
                                        ate: '',
                                    })
                                }
                            >
                                <X />
                                Limpar filtros
                            </Button>
                        )}
                        {shouldPoll && (
                            <span className="col-span-2 flex items-center gap-2 text-sm text-muted-foreground sm:ml-auto">
                                <RefreshCw className="size-4 animate-spin [animation-duration:3s]" />
                                Atualizando automaticamente
                            </span>
                        )}
                    </div>
                </div>

                {requests.data.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 rounded-xl border border-dashed px-6 py-16 text-center">
                        <div className="flex size-12 items-center justify-center rounded-full bg-muted">
                            <Inbox className="size-6 text-muted-foreground" />
                        </div>
                        <p className="font-medium">
                            {hasFilters
                                ? 'Nenhuma solicitação encontrada com esses filtros.'
                                : 'Você ainda não tem solicitações.'}
                        </p>
                        <p className="text-sm text-muted-foreground">
                            {hasFilters
                                ? 'Tente outra situação ou outro período.'
                                : 'Cadastre suas despesas e envie para análise.'}
                        </p>
                    </div>
                ) : (
                    <div className="overflow-hidden rounded-xl border bg-card shadow-xs">
                        {/* Telas grandes: tabela */}
                        <table className="hidden w-full text-sm md:table">
                            <thead className="border-b bg-muted/50 text-left text-xs tracking-wide text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-4 py-3 font-medium">
                                        Protocolo
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Criada em
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Departamento
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Situação
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Concluída em
                                    </th>
                                    <th className="px-4 py-3 text-right font-medium">
                                        Solicitado
                                    </th>
                                    <th className="px-4 py-3 text-right font-medium">
                                        Aprovado
                                    </th>
                                    <th className="px-4 py-3">
                                        <span className="sr-only">Ações</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {requests.data.map((request) => (
                                    <tr
                                        key={request.id}
                                        className="transition-colors hover:bg-muted/40"
                                    >
                                        <td className="px-4 py-3.5 font-medium">
                                            {request.protocol ?? (
                                                <span className="text-muted-foreground">
                                                    Sem protocolo
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-4 py-3.5 text-muted-foreground">
                                            {request.createdAt}
                                        </td>
                                        <td className="px-4 py-3.5">
                                            {request.department}
                                        </td>
                                        <td className="px-4 py-3.5">
                                            <StatusBadge
                                                status={request.status}
                                                label={request.statusLabel}
                                            />
                                        </td>
                                        <td className="px-4 py-3.5 text-muted-foreground">
                                            {request.processedAt ?? '—'}
                                        </td>
                                        <td className="px-4 py-3.5 text-right font-medium tabular-nums">
                                            R$ {request.totalRequested}
                                        </td>
                                        <td className="px-4 py-3.5 text-right tabular-nums">
                                            {request.totalApproved ? (
                                                <span className="font-medium text-emerald-700 dark:text-emerald-400">
                                                    R$ {request.totalApproved}
                                                </span>
                                            ) : (
                                                <span className="text-muted-foreground">
                                                    —
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-4 py-3.5 text-right">
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                asChild
                                            >
                                                <Link href={request.showUrl}>
                                                    Ver detalhes
                                                    <ChevronRight />
                                                </Link>
                                            </Button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>

                        {/* Celular: cartões */}
                        <ul className="divide-y md:hidden">
                            {requests.data.map((request) => (
                                <li key={request.id}>
                                    <Link
                                        href={request.showUrl}
                                        className="flex flex-col gap-2 p-4 transition-colors hover:bg-muted/40"
                                    >
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="font-medium">
                                                {request.protocol ??
                                                    'Sem protocolo'}
                                            </span>
                                            <StatusBadge
                                                status={request.status}
                                                label={request.statusLabel}
                                            />
                                        </div>
                                        <div className="text-sm text-muted-foreground">
                                            {request.department} · criada em{' '}
                                            {request.createdAt}
                                        </div>
                                        <div className="flex items-center justify-between text-sm">
                                            <span className="font-medium tabular-nums">
                                                R$ {request.totalRequested}
                                            </span>
                                            {request.totalApproved && (
                                                <span className="text-emerald-700 tabular-nums dark:text-emerald-400">
                                                    aprovado R${' '}
                                                    {request.totalApproved}
                                                </span>
                                            )}
                                        </div>
                                    </Link>
                                </li>
                            ))}
                        </ul>

                        <div className="flex flex-wrap items-center justify-between gap-3 border-t px-4 py-3 text-sm text-muted-foreground">
                            <span>
                                Mostrando {requests.from} a {requests.to} de{' '}
                                {requests.total}{' '}
                                {requests.total === 1
                                    ? 'solicitação'
                                    : 'solicitações'}
                            </span>
                            {requests.last_page > 1 && (
                                <div className="flex items-center gap-2">
                                    <PageLink
                                        href={requests.prev_page_url}
                                        label="Anterior"
                                        icon="prev"
                                    />
                                    <span className="px-1 tabular-nums">
                                        {requests.current_page} de{' '}
                                        {requests.last_page}
                                    </span>
                                    <PageLink
                                        href={requests.next_page_url}
                                        label="Próxima"
                                        icon="next"
                                    />
                                </div>
                            )}
                        </div>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}

function PageLink({
    href,
    label,
    icon,
}: {
    href: string | null;
    label: string;
    icon: 'prev' | 'next';
}) {
    const content = (
        <>
            {icon === 'prev' && <ChevronLeft />}
            {label}
            {icon === 'next' && <ChevronRight />}
        </>
    );

    if (!href) {
        return (
            <Button variant="outline" size="sm" disabled>
                {content}
            </Button>
        );
    }

    return (
        <Button variant="outline" size="sm" asChild>
            <Link href={href} preserveScroll preserveState>
                {content}
            </Link>
        </Button>
    );
}
