import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

type Props = {
    title?: ReactNode;
    description?: ReactNode;
    icon?: LucideIcon;
    action?: ReactNode;
    footer?: ReactNode;
    contentClassName?: string;
    className?: string;
    children: ReactNode;
};

export function SectionCard({
    title,
    description,
    icon: Icon,
    action,
    footer,
    contentClassName,
    className,
    children,
}: Props) {
    const hasHeader = Boolean(title || description || Icon || action);

    return (
        <div
            data-slot="section-card"
            className={cn(
                'overflow-hidden rounded-xl border border-border bg-card text-card-foreground shadow-card',
                className,
            )}
        >
            {hasHeader && (
                <div className="flex items-start justify-between gap-4 px-5 pt-5 pb-4 md:px-[22px]">
                    <div className="flex min-w-0 items-start gap-3">
                        {Icon && (
                            <span
                                className="inline-flex size-9 shrink-0 items-center justify-center rounded-[11px] bg-primary-soft text-primary-soft-foreground"
                                aria-hidden="true"
                            >
                                <Icon className="size-[18px]" />
                            </span>
                        )}

                        <div className="min-w-0">
                            {title && (
                                <h2 className="text-base leading-[1.3] font-semibold tracking-[-0.015em] text-foreground">
                                    {title}
                                </h2>
                            )}

                            {description && (
                                <p className="mt-1 text-[12.5px] leading-[1.45] text-muted-foreground">
                                    {description}
                                </p>
                            )}
                        </div>
                    </div>

                    {action && (
                        <div className="flex shrink-0 items-center gap-2">
                            {action}
                        </div>
                    )}
                </div>
            )}

            <div className={cn('px-5 py-5 md:px-[22px]', contentClassName)}>
                {children}
            </div>

            {footer && (
                <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border px-5 py-3.5 text-[12.5px] text-muted-foreground md:px-[22px]">
                    {footer}
                </div>
            )}
        </div>
    );
}

export default SectionCard;
