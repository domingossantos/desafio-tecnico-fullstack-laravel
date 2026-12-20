export default function Heading({
    title,
    description,
    variant = 'default',
}: {
    title: string;
    description?: string;
    variant?: 'default' | 'small';
}) {
    return (
        <header className={variant === 'small' ? '' : 'mb-6 space-y-1'}>
            <h2
                className={
                    variant === 'small'
                        ? 'text-base leading-snug font-semibold tracking-[-0.015em]'
                        : 'text-xl leading-tight font-semibold tracking-[-0.02em] md:text-2xl'
                }
            >
                {title}
            </h2>
            {description && (
                <p className="mt-1 max-w-[560px] text-sm leading-normal text-muted-foreground">
                    {description}
                </p>
            )}
        </header>
    );
}
