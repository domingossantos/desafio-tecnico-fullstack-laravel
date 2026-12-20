import { CircleAlert } from 'lucide-react';
import type { HTMLAttributes } from 'react';
import { cn } from '@/lib/utils';

export default function InputError({
    message,
    className = '',
    ...props
}: Omit<HTMLAttributes<HTMLParagraphElement>, 'children'> & {
    message?: string;
}) {
    return message ? (
        <p
            data-slot="input-error"
            {...props}
            className={cn(
                'flex items-start gap-1.5 text-xs leading-[1.4] font-medium text-destructive-soft-foreground',
                className,
            )}
        >
            <CircleAlert
                className="mt-px size-3.5 shrink-0"
                aria-hidden="true"
            />
            <span>{message}</span>
        </p>
    ) : null;
}
