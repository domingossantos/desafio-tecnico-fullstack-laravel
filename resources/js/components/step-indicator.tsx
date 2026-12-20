import { Check } from 'lucide-react';
import { cn } from '@/lib/utils';

export type Step = {
    label: string;
    description?: string;
};

type Props = {
    steps: Step[];
    current: number;
    variant?: 'horizontal' | 'compact';
    className?: string;
};

export function StepIndicator({
    steps,
    current,
    variant = 'horizontal',
    className,
}: Props) {
    if (steps.length === 0) {
        return null;
    }

    const rawCurrent = Number.isFinite(current) ? Math.round(current) : 1;
    const safeCurrent = Math.min(Math.max(rawCurrent, 1), steps.length);
    const currentStep = steps[safeCurrent - 1];

    if (variant === 'compact') {
        return (
            <nav
                aria-label="Etapas"
                data-slot="step-indicator"
                data-variant="compact"
                className={cn('flex flex-col gap-2', className)}
            >
                <div className="flex items-center gap-1.5" aria-hidden="true">
                    {steps.map((_, index) => {
                        const stepNumber = index + 1;
                        const isCurrent = stepNumber === safeCurrent;
                        let barClassName = 'bg-border';

                        if (stepNumber < safeCurrent) {
                            barClassName = 'bg-primary/50';
                        } else if (isCurrent) {
                            barClassName = 'bg-primary';
                        }

                        return (
                            <span
                                key={stepNumber}
                                className={cn(
                                    'h-1 flex-1 rounded-full',
                                    barClassName,
                                )}
                            />
                        );
                    })}
                </div>
                <strong className="text-[11px] font-semibold tracking-[0.02em] text-muted-foreground">
                    <span>
                        Etapa {safeCurrent} de {steps.length}
                    </span>
                    {currentStep && (
                        <>
                            {' · '}
                            <span aria-current="step">{currentStep.label}</span>
                        </>
                    )}
                </strong>
            </nav>
        );
    }

    return (
        <nav
            aria-label="Etapas"
            data-slot="step-indicator"
            data-variant="horizontal"
            className={className}
        >
            <ol
                role="list"
                className="grid grid-cols-1 gap-4 sm:grid-cols-3 sm:gap-0"
            >
                {steps.map((step, index) => {
                    const stepNumber = index + 1;
                    const isDone = stepNumber < safeCurrent;
                    const isCurrent = stepNumber === safeCurrent;
                    const isLast = index === steps.length - 1;

                    return (
                        <li
                            key={stepNumber}
                            className={cn(
                                'relative flex min-w-0 items-start',
                                !isLast && 'sm:pr-5',
                            )}
                            aria-current={isCurrent ? 'step' : undefined}
                        >
                            {!isLast && (
                                <span
                                    className={cn(
                                        'absolute top-4 right-3 left-[43px] hidden h-0.5 rounded-full sm:block',
                                        isDone ? 'bg-primary/40' : 'bg-border',
                                    )}
                                    aria-hidden="true"
                                />
                            )}

                            <span
                                className={cn(
                                    'relative z-10 inline-flex size-8 shrink-0 items-center justify-center rounded-full border-[1.5px] text-xs font-semibold tabular-nums',
                                    isDone &&
                                        'border-primary bg-primary-soft text-primary-soft-foreground',
                                    isCurrent &&
                                        'border-primary bg-primary text-primary-foreground ring-4 ring-primary-soft',
                                    !isDone &&
                                        !isCurrent &&
                                        'border-input bg-card text-muted-foreground',
                                )}
                                aria-hidden="true"
                            >
                                {isDone ? (
                                    <Check
                                        className="size-4"
                                        strokeWidth={2.2}
                                    />
                                ) : (
                                    stepNumber
                                )}
                            </span>

                            <div className="ml-2.5 flex min-w-0 flex-col gap-0.5 pt-px sm:ml-[11px]">
                                <span className="text-[10px] leading-[1.4] font-semibold tracking-[0.09em] text-muted-foreground uppercase">
                                    Etapa {stepNumber}
                                    {isDone && (
                                        <span className="sr-only">
                                            {' '}
                                            (concluída)
                                        </span>
                                    )}
                                    {isCurrent && (
                                        <span className="sr-only">
                                            {' '}
                                            (atual)
                                        </span>
                                    )}
                                </span>

                                <span
                                    className={cn(
                                        'text-[13px] leading-[1.35] font-semibold tracking-[-0.008em]',
                                        isCurrent || isDone
                                            ? 'text-foreground'
                                            : 'text-muted-foreground',
                                    )}
                                >
                                    {step.label}
                                </span>

                                {step.description && (
                                    <span className="mt-px text-[11.5px] leading-[1.35] text-muted-foreground">
                                        {step.description}
                                    </span>
                                )}
                            </div>
                        </li>
                    );
                })}
            </ol>
        </nav>
    );
}

export default StepIndicator;
