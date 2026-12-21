import { cn } from '@/lib/utils';

export default function CampoInformacao({
    titulo,
    valor,
    className,
}: {
    titulo: string;
    valor: string | null;
    className?: string;
}) {
    return (
        <div className={cn('min-w-0 space-y-1', className)}>
            <dt className="text-sm text-muted-foreground">{titulo}</dt>
            <dd className="text-sm leading-relaxed font-medium break-words whitespace-pre-wrap">
                {valor || '—'}
            </dd>
        </div>
    );
}
