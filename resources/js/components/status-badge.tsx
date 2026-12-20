import { CircleCheck, CircleX } from 'lucide-react';
import type { HTMLAttributes } from 'react';
import { cn } from '@/lib/utils';

export type RequestStatus =
    'draft' | 'pending' | 'processing' | 'processed' | 'failed';

type StatusConfig = {
    label: string;
    container: string;
    dot: string;
    pulse?: boolean;
};

const statusConfig: Record<RequestStatus, StatusConfig> = {
    draft: {
        label: 'Rascunho',
        container: 'border-border bg-muted text-muted-foreground',
        dot: 'bg-[var(--dot-draft)]',
    },
    pending: {
        label: 'Aguardando processamento',
        container:
            'border-warning-border bg-warning-soft text-warning-soft-foreground',
        dot: 'bg-warning',
    },
    processing: {
        label: 'Processando',
        container: 'border-info-border bg-info-soft text-info-soft-foreground',
        dot: 'bg-info',
        pulse: true,
    },
    processed: {
        label: 'Processada',
        container:
            'border-success-border bg-success-soft text-success-soft-foreground',
        dot: 'bg-success',
    },
    failed: {
        label: 'Falha',
        container:
            'border-destructive-border bg-destructive-soft text-destructive-soft-foreground',
        dot: 'bg-destructive',
    },
};

type StatusBadgeProps = Omit<HTMLAttributes<HTMLSpanElement>, 'children'> & {
    status: RequestStatus;
    label?: string;
    className?: string;
};

export function StatusBadge({
    status,
    label,
    className,
    ...props
}: StatusBadgeProps) {
    const config = statusConfig[status] ?? statusConfig.draft;

    return (
        <span
            data-slot="status-badge"
            data-status={status}
            className={cn(
                'inline-flex h-[26px] items-center gap-1.5 rounded-full border px-2.5 text-xs leading-none font-semibold whitespace-nowrap',
                config.container,
                className,
            )}
            {...props}
        >
            <span
                className={cn(
                    'size-1.5 shrink-0 rounded-full',
                    config.dot,
                    config.pulse && 'motion-safe:animate-pulse',
                )}
                aria-hidden="true"
            />
            {label ?? config.label}
        </span>
    );
}

export type ExpenseVerdict = 'approved' | 'rejected';

const verdictConfig: Record<
    ExpenseVerdict,
    { label: string; container: string; icon: typeof CircleCheck }
> = {
    approved: {
        label: 'Aprovada',
        container:
            'border-success-border bg-success-soft text-success-soft-foreground',
        icon: CircleCheck,
    },
    rejected: {
        label: 'Reprovada',
        container:
            'border-destructive-border bg-destructive-soft text-destructive-soft-foreground',
        icon: CircleX,
    },
};

type ExpenseVerdictBadgeProps = Omit<
    HTMLAttributes<HTMLSpanElement>,
    'children'
> & {
    result: ExpenseVerdict;
    label?: string;
    className?: string;
};

export function ExpenseVerdictBadge({
    result,
    label,
    className,
    ...props
}: ExpenseVerdictBadgeProps) {
    const config = verdictConfig[result] ?? verdictConfig.rejected;
    const Icon = config.icon;

    return (
        <span
            data-slot="expense-verdict-badge"
            data-result={result}
            className={cn(
                'inline-flex h-6 items-center gap-1 rounded-full border px-2 text-[11.5px] leading-none font-semibold whitespace-nowrap',
                config.container,
                className,
            )}
            {...props}
        >
            <Icon className="size-[13px] shrink-0" aria-hidden="true" />
            {label ?? config.label}
        </span>
    );
}

export default StatusBadge;
