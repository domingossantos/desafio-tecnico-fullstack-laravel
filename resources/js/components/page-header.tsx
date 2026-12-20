import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

type Props = {
    eyebrow?: ReactNode;
    title: ReactNode;
    description?: ReactNode;
    actions?: ReactNode;
    back?: { href: string; label: string };
    meta?: ReactNode;
    className?: string;
};

export function PageHeader({
    eyebrow,
    title,
    description,
    actions,
    back,
    meta,
    className,
}: Props) {
    return (
        <header className={cn('mb-6', className)}>
            {back && (
                <Link
                    href={back.href}
                    className="mb-3 inline-flex items-center gap-1.5 rounded-sm text-[13px] font-medium text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                >
                    <ArrowLeft className="size-4" aria-hidden="true" />
                    {back.label}
                </Link>
            )}

            <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between sm:gap-6">
                <div className="min-w-0">
                    {eyebrow && (
                        <div className="text-[11px] leading-[1.4] font-semibold tracking-[0.10em] text-primary uppercase">
                            {eyebrow}
                        </div>
                    )}

                    <h1 className="text-[24px] leading-[1.14] font-semibold tracking-[-0.028em] text-foreground md:text-[28px]">
                        {title}
                    </h1>

                    {description && (
                        <p className="mt-1.5 max-w-[580px] text-sm leading-[1.5] text-muted-foreground">
                            {description}
                        </p>
                    )}

                    {meta && (
                        <div className="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-[12.5px] text-muted-foreground">
                            {meta}
                        </div>
                    )}
                </div>

                {actions && (
                    <div className="flex shrink-0 flex-wrap items-center gap-2.5 max-sm:w-full max-sm:flex-col">
                        {actions}
                    </div>
                )}
            </div>
        </header>
    );
}

export default PageHeader;
