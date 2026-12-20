import type { HTMLAttributes, SVGAttributes } from 'react';
import { cn } from '@/lib/utils';

export type BrandMarkSize = 'sm' | 'md' | 'lg';
export type BrandMarkTone = 'default' | 'mint' | 'inverse';

const sizeStyles: Record<BrandMarkSize, string> = {
    sm: 'size-7 rounded-sm [&>svg]:size-4',
    md: 'size-9 rounded-md [&>svg]:size-[21px]',
    lg: 'size-12 rounded-lg [&>svg]:size-7',
};

const toneStyles: Record<BrandMarkTone, string> = {
    default: 'bg-primary text-primary-foreground',
    mint: 'bg-sidebar-primary text-sidebar-primary-foreground',
    inverse: 'bg-primary-foreground text-primary',
};

type ReceiptCheckIconProps = Omit<
    SVGAttributes<SVGSVGElement>,
    'aria-hidden' | 'focusable' | 'viewBox' | 'fill' | 'stroke' | 'xmlns'
> & {
    strokeWidth?: number;
};

export function ReceiptCheckIcon({
    className,
    strokeWidth = 1.8,
    ...props
}: ReceiptCheckIconProps) {
    return (
        <svg
            {...props}
            xmlns="http://www.w3.org/2000/svg"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth={strokeWidth}
            strokeLinecap="round"
            strokeLinejoin="round"
            className={cn('shrink-0', className)}
            aria-hidden="true"
            focusable="false"
        >
            <path d="M7 3.5h10A1.5 1.5 0 0 1 18.5 5v16l-3.25-1.9L12 21l-3.25-1.9L5.5 21V5A1.5 1.5 0 0 1 7 3.5Z" />
            <path d="M9 8.2h6" />
            <path d="M9 11.4h3.6" />
            <path d="m9.2 15.4 1.7 1.7 3.2-3.4" />
        </svg>
    );
}

type BrandMarkProps = Omit<
    HTMLAttributes<HTMLSpanElement>,
    'children' | 'aria-label' | 'aria-hidden'
> & {
    size?: BrandMarkSize;
    tone?: BrandMarkTone;
    label?: string;
};

export function BrandMark({
    size = 'md',
    tone = 'default',
    label,
    className,
    ...props
}: BrandMarkProps) {
    return (
        <span
            {...props}
            data-slot="brand-mark"
            data-size={size}
            data-tone={tone}
            className={cn(
                'inline-flex shrink-0 items-center justify-center [&>svg]:stroke-[1.8]',
                sizeStyles[size],
                toneStyles[tone],
                className,
            )}
            role={label ? 'img' : undefined}
            aria-label={label}
            aria-hidden={label ? undefined : true}
        >
            <ReceiptCheckIcon />
        </span>
    );
}

export default BrandMark;
