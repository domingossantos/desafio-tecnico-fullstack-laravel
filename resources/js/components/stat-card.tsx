import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type StatCardTone =
    'neutral' | 'primary' | 'success' | 'warning' | 'info' | 'destructive';

export type StatCardValueTone = 'default' | 'success' | 'destructive';

const toneStyles: Record<StatCardTone, string> = {
    neutral: 'bg-muted text-foreground',
    primary: 'bg-primary-soft text-primary-soft-foreground',
    success: 'bg-success-soft text-success-soft-foreground',
    warning: 'bg-warning-soft text-warning-soft-foreground',
    info: 'bg-info-soft text-info-soft-foreground',
    destructive: 'bg-destructive-soft text-destructive-soft-foreground',
};

const valueToneStyles: Record<StatCardValueTone, string> = {
    default: 'text-foreground',
    success: 'text-success-soft-foreground',
    destructive: 'text-destructive-soft-foreground',
};

type Props = {
    label: ReactNode;
    value: ReactNode;
    hint?: ReactNode;
    icon: LucideIcon;
    tone?: StatCardTone;
    valueTone?: StatCardValueTone;
    className?: string;
};

export function StatCard({
    label,
    value,
    hint,
    icon: Icon,
    tone = 'neutral',
    valueTone = 'default',
    className,
}: Props) {
    return (
        <div
            data-slot="stat-card"
            className={cn(
                'flex flex-col rounded-xl border border-border bg-card p-[18px] text-card-foreground shadow-card',
                className,
            )}
        >
            <div className="flex items-center justify-between gap-2.5">
                <span className="text-[12.5px] leading-[1.35] font-medium text-muted-foreground">
                    {label}
                </span>
                <span
                    className={cn(
                        'inline-flex size-[38px] shrink-0 items-center justify-center rounded-[11px]',
                        toneStyles[tone],
                    )}
                    aria-hidden="true"
                >
                    <Icon className="size-[19px]" />
                </span>
            </div>

            <div className="mt-3.5">
                <div
                    className={cn(
                        'text-[25px] leading-[1.12] font-semibold tracking-[-0.028em] tabular-nums',
                        valueToneStyles[valueTone],
                    )}
                >
                    {value}
                </div>

                {hint && (
                    <div className="mt-1.5 flex items-center gap-1.5 text-[11.5px] leading-[1.4] text-muted-foreground">
                        {hint}
                    </div>
                )}
            </div>
        </div>
    );
}

export default StatCard;
