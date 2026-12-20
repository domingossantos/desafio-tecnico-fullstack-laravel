import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

type Props = {
    icon: LucideIcon;
    title: ReactNode;
    description?: ReactNode;
    action?: ReactNode;
    secondaryAction?: ReactNode;
    tone?: 'primary' | 'muted';
    headingLevel?: 'h2' | 'h3';
    className?: string;
};

export function EmptyState({
    icon: Icon,
    title,
    description,
    action,
    secondaryAction,
    tone = 'primary',
    headingLevel = 'h2',
    className,
}: Props) {
    const Heading = headingLevel;

    return (
        <div
            data-slot="empty-state"
            className={cn(
                'flex flex-col items-center px-2 py-8 text-center',
                className,
            )}
        >
            <span
                className={cn(
                    'mb-3 inline-flex size-12 shrink-0 items-center justify-center rounded-[14px]',
                    tone === 'primary'
                        ? 'bg-primary-soft text-primary-soft-foreground'
                        : 'bg-muted text-muted-foreground',
                )}
                aria-hidden="true"
            >
                <Icon className="size-[22px]" />
            </span>

            <Heading className="text-sm font-semibold tracking-[-0.01em] text-foreground">
                {title}
            </Heading>

            {description && (
                <p className="mt-1 max-w-[310px] text-[12.5px] leading-[1.5] text-muted-foreground">
                    {description}
                </p>
            )}

            {(action || secondaryAction) && (
                <div className="mt-4 flex flex-wrap items-center justify-center gap-2 max-sm:w-full max-sm:flex-col">
                    {action}
                    {secondaryAction}
                </div>
            )}
        </div>
    );
}

export default EmptyState;
