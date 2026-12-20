import { BrandMark } from '@/components/brand-mark';
import type { BrandMarkSize, BrandMarkTone } from '@/components/brand-mark';
import { cn } from '@/lib/utils';

type Props = {
    size?: BrandMarkSize;
    tone?: BrandMarkTone;
    className?: string;
};

export default function AppLogo({
    size = 'md',
    tone = 'mint',
    className,
}: Props) {
    return (
        <span
            className={cn(
                'flex min-w-0 items-center gap-2.5 text-current group-data-[collapsible=icon]:gap-0',
                className,
            )}
        >
            <BrandMark
                size={size}
                tone={tone}
                label="Reembolsos"
                className="group-data-[collapsible=icon]:size-8!"
            />
            <span
                className="grid min-w-0 flex-1 text-left text-sm group-data-[collapsible=icon]:hidden"
                aria-hidden="true"
            >
                <span className="truncate text-[17px] leading-tight font-semibold tracking-[-0.025em]">
                    Reembolsos
                </span>
            </span>
        </span>
    );
}
