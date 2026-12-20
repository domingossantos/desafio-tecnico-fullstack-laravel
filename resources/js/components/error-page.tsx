import { Link } from '@inertiajs/react';
import { Clock, Info, Lock, Search, TriangleAlert } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { BrandMark } from '@/components/brand-mark';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

export type ErrorPageCode = 403 | 404 | 419 | 500 | 503;

export type ErrorAction = {
    label: string;
    icon?: LucideIcon;
} & ({ href: string; onClick?: never } | { href?: never; onClick: () => void });

type Props = {
    code: ErrorPageCode;
    title: string;
    description: string;
    icon?: LucideIcon;
    tone?: 'primary' | 'warning' | 'danger';
    primaryAction?: ErrorAction;
    secondaryAction?: ErrorAction;
    footnote?: string;
};

const defaultIcons: Record<ErrorPageCode, LucideIcon> = {
    403: Lock,
    404: Search,
    419: Clock,
    500: TriangleAlert,
    503: Clock,
};

const defaultTones: Record<ErrorPageCode, 'primary' | 'warning' | 'danger'> = {
    403: 'warning',
    404: 'primary',
    419: 'warning',
    500: 'danger',
    503: 'danger',
};

const toneStyles: Record<'primary' | 'warning' | 'danger', string> = {
    primary:
        'border-success-border bg-primary-soft text-primary-soft-foreground',
    warning:
        'border-warning-border bg-warning-soft text-warning-soft-foreground',
    danger: 'border-destructive-border bg-destructive-soft text-destructive-soft-foreground',
};

function ActionButton({
    action,
    variant,
}: {
    action: ErrorAction;
    variant: 'default' | 'outline';
}) {
    const Icon = action.icon;
    const content = (
        <>
            {Icon && <Icon aria-hidden="true" />}
            {action.label}
        </>
    );
    const className = 'w-full sm:w-auto';

    if (action.href) {
        return (
            <Button asChild variant={variant} className={className}>
                <Link href={action.href}>{content}</Link>
            </Button>
        );
    }

    return (
        <Button
            type="button"
            variant={variant}
            className={className}
            onClick={action.onClick}
        >
            {content}
        </Button>
    );
}

export function ErrorPage({
    code,
    title,
    description,
    icon,
    tone,
    primaryAction,
    secondaryAction,
    footnote,
}: Props) {
    const Icon = icon ?? defaultIcons[code];
    const resolvedTone = tone ?? defaultTones[code];

    return (
        <div
            data-slot="error-page"
            className="flex min-h-svh flex-col bg-background px-5 py-5 text-foreground sm:px-8 sm:py-6"
        >
            <a
                href="#main-content"
                className="sr-only rounded-lg bg-card px-3 py-2 text-sm font-medium text-foreground shadow-pop focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:ring-[3px] focus:ring-ring/50 focus:outline-none"
            >
                Pular para o conteúdo principal
            </a>
            <header className="flex items-center justify-between gap-3">
                <span className="inline-flex items-center gap-2 text-sm font-semibold tracking-[-0.02em]">
                    <BrandMark size="sm" tone="default" />
                    Reembolsos
                </span>
                <span className="rounded-full border border-border bg-card px-2.5 py-1 text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase tabular-nums">
                    Erro {code}
                </span>
            </header>

            <main
                id="main-content"
                tabIndex={-1}
                className="mx-auto flex w-full max-w-[380px] flex-1 flex-col items-center justify-center py-10 text-center"
            >
                <span
                    className={cn(
                        'mb-4 inline-flex size-[92px] items-center justify-center rounded-[26px] border',
                        toneStyles[resolvedTone],
                    )}
                    aria-hidden="true"
                >
                    <Icon className="size-10" strokeWidth={1.6} />
                </span>

                <div className="mb-2 text-[60px] leading-none font-semibold tracking-[-0.045em] text-primary tabular-nums">
                    {code}
                </div>

                <h1 className="text-[21px] leading-[1.2] font-semibold tracking-[-0.022em] text-foreground">
                    {title}
                </h1>

                <p className="mt-2 text-[13px] leading-[1.55] text-muted-foreground">
                    {description}
                </p>

                {(primaryAction || secondaryAction) && (
                    <div className="mt-5 flex w-full flex-wrap items-center justify-center gap-2 max-sm:flex-col">
                        {primaryAction && (
                            <ActionButton
                                action={primaryAction}
                                variant="default"
                            />
                        )}
                        {secondaryAction && (
                            <ActionButton
                                action={secondaryAction}
                                variant="outline"
                            />
                        )}
                    </div>
                )}
            </main>

            <footer className="flex items-center justify-center gap-1.5 text-center text-[11px] text-muted-foreground">
                <Info className="size-3 shrink-0" aria-hidden="true" />
                <span>{footnote ?? 'Reembolsos'}</span>
            </footer>
        </div>
    );
}

export default ErrorPage;
