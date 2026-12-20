import { LoaderCircle } from 'lucide-react';

import { cn } from '@/lib/utils';

function Spinner({ className, ...props }: React.ComponentProps<'svg'>) {
    return (
        <LoaderCircle
            role="status"
            aria-label="Carregando"
            className={cn(
                'size-4 shrink-0 animate-spin motion-reduce:animate-none',
                className,
            )}
            {...props}
        />
    );
}

export { Spinner };
