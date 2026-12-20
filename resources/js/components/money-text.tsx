import type { ElementType } from 'react';
import { cn } from '@/lib/utils';

export type MoneyTextSize = 'sm' | 'md' | 'lg' | 'xl' | 'display';
export type MoneyTextTone = 'default' | 'success' | 'destructive' | 'muted';

const brlFormatter = new Intl.NumberFormat('pt-BR', {
    style: 'currency',
    currency: 'BRL',
});

const sizeStyles: Record<MoneyTextSize, string> = {
    sm: 'text-[12.5px] tracking-[-0.005em] font-semibold',
    md: 'text-[13.5px] tracking-[-0.01em] font-semibold',
    lg: 'text-[14px] tracking-[-0.01em] font-semibold',
    xl: 'text-[25px] leading-[1.12] tracking-[-0.028em] font-semibold',
    display:
        'text-[32px] leading-[1.08] tracking-[-0.032em] font-semibold md:text-[36px]',
};

const toneStyles: Record<MoneyTextTone, string> = {
    default: 'text-foreground',
    success: 'text-success-soft-foreground',
    destructive: 'text-destructive-soft-foreground',
    muted: 'text-muted-foreground',
};

type Props = {
    valueCents: number;
    size?: MoneyTextSize;
    tone?: MoneyTextTone;
    className?: string;
    as?: ElementType;
};

export function MoneyText({
    valueCents,
    size = 'md',
    tone = 'default',
    className,
    as: Component = 'span',
}: Props) {
    const formatted = Number.isInteger(valueCents)
        ? brlFormatter.format(valueCents / 100)
        : '—';

    return (
        <Component
            data-slot="money-text"
            className={cn(
                'whitespace-nowrap tabular-nums',
                sizeStyles[size],
                toneStyles[tone],
                className,
            )}
        >
            {formatted}
        </Component>
    );
}

export default MoneyText;
