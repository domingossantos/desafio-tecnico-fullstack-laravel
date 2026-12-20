import { cva, type VariantProps } from 'class-variance-authority';
import * as React from 'react';

import { cn } from '@/lib/utils';

const alertVariants = cva(
    'relative grid w-full grid-cols-[0_1fr] items-start gap-y-0.5 rounded-xl border px-3.5 py-3 text-[13px] leading-[1.45] has-[>svg]:grid-cols-[calc(var(--spacing)*4.5)_1fr] has-[>svg]:gap-x-2.5 [&>svg]:size-[18px] [&>svg]:translate-y-px [&>svg]:text-current',
    {
        variants: {
            variant: {
                default: 'border-border bg-card text-foreground',
                info: 'border-info-border bg-info-soft text-info-soft-foreground',
                warning:
                    'border-warning-border bg-warning-soft text-warning-soft-foreground',
                success:
                    'border-success-border bg-success-soft text-success-soft-foreground',
                destructive:
                    'border-destructive-border bg-destructive-soft text-destructive-soft-foreground',
            },
        },
        defaultVariants: {
            variant: 'default',
        },
    },
);

function Alert({
    className,
    role = 'alert',
    variant,
    ...props
}: React.ComponentProps<'div'> & VariantProps<typeof alertVariants>) {
    return (
        <div
            data-slot="alert"
            role={role}
            className={cn(alertVariants({ variant }), className)}
            {...props}
        />
    );
}

function AlertTitle({ className, ...props }: React.ComponentProps<'div'>) {
    return (
        <div
            data-slot="alert-title"
            className={cn(
                'col-start-2 min-h-4 text-[13px] leading-[1.4] font-semibold tracking-[-0.005em]',
                className,
            )}
            {...props}
        />
    );
}

function AlertDescription({
    className,
    ...props
}: React.ComponentProps<'div'>) {
    return (
        <div
            data-slot="alert-description"
            className={cn(
                'col-start-2 grid justify-items-start gap-1 text-[13px] text-current [&_p]:leading-relaxed',
                className,
            )}
            {...props}
        />
    );
}

export { Alert, AlertTitle, AlertDescription };
