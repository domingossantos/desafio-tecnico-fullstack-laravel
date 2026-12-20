import { cn } from '@/lib/utils';

type Props = {
    active?: boolean;
    label?: string;
    updatedLabel?: string;
    className?: string;
};

export function PollingIndicator({
    active = true,
    label = 'Atualização automática',
    updatedLabel,
    className,
}: Props) {
    if (!active) {
        if (!updatedLabel) {
            return null;
        }

        return (
            <span
                data-slot="polling-indicator"
                data-active="false"
                role="status"
                aria-live="polite"
                aria-atomic="true"
                className={cn(
                    'inline-flex items-center gap-1.5 text-xs text-muted-foreground',
                    className,
                )}
            >
                {updatedLabel}
            </span>
        );
    }

    return (
        <span
            data-slot="polling-indicator"
            data-active="true"
            className={cn(
                'inline-flex items-center gap-1.5 text-xs text-muted-foreground',
                className,
            )}
        >
            <span
                className="relative inline-flex size-[7px] shrink-0 items-center justify-center"
                aria-hidden="true"
            >
                <span className="absolute size-[7px] rounded-full bg-success-soft ring-4 ring-success-soft" />
                <span className="relative size-[7px] rounded-full bg-success motion-safe:animate-pulse" />
            </span>
            <span>{label}</span>
            {updatedLabel && (
                <span
                    role="status"
                    aria-live="polite"
                    aria-atomic="true"
                    className="text-muted-foreground/85"
                >
                    {' · '}
                    {updatedLabel}
                </span>
            )}
        </span>
    );
}

export default PollingIndicator;
