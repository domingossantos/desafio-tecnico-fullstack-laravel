import { cn } from '@/lib/utils';

export type RequestStatus =
    | 'draft'
    | 'pending'
    | 'processing'
    | 'processed'
    | 'failed';

// Uma cor por situação, com contraste nos dois temas.
const styles: Record<RequestStatus, { badge: string; dot: string }> = {
    draft: {
        badge: 'bg-zinc-100 text-zinc-700 ring-zinc-500/20 dark:bg-zinc-500/15 dark:text-zinc-300 dark:ring-zinc-400/20',
        dot: 'bg-zinc-400',
    },
    pending: {
        badge: 'bg-amber-50 text-amber-800 ring-amber-600/20 dark:bg-amber-400/10 dark:text-amber-300 dark:ring-amber-400/20',
        dot: 'bg-amber-500',
    },
    processing: {
        badge: 'bg-sky-50 text-sky-800 ring-sky-600/20 dark:bg-sky-400/10 dark:text-sky-300 dark:ring-sky-400/20',
        dot: 'bg-sky-500 animate-pulse',
    },
    processed: {
        badge: 'bg-emerald-50 text-emerald-800 ring-emerald-600/20 dark:bg-emerald-400/10 dark:text-emerald-300 dark:ring-emerald-400/20',
        dot: 'bg-emerald-500',
    },
    failed: {
        badge: 'bg-red-50 text-red-800 ring-red-600/20 dark:bg-red-400/10 dark:text-red-300 dark:ring-red-400/20',
        dot: 'bg-red-500',
    },
};

export function StatusBadge({
    status,
    label,
    className,
}: {
    status: RequestStatus;
    label: string;
    className?: string;
}) {
    const style = styles[status];

    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium whitespace-nowrap ring-1 ring-inset',
                style.badge,
                className,
            )}
        >
            <span className={cn('size-1.5 rounded-full', style.dot)} />
            {label}
        </span>
    );
}
