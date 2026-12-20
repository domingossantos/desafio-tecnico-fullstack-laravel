import { BrandMark } from '@/components/brand-mark';
import type { BrandMarkSize, BrandMarkTone } from '@/components/brand-mark';

type Props = {
    className?: string;
    size?: BrandMarkSize;
    tone?: BrandMarkTone;
    label?: string;
};

export default function AppLogoIcon({
    className,
    size = 'md',
    tone = 'default',
    label,
}: Props) {
    return (
        <BrandMark
            size={size}
            tone={tone}
            label={label}
            className={className}
        />
    );
}
