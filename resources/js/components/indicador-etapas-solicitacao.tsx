import { cn } from '@/lib/utils';

const etapas = [
    { numero: 1, nome: 'Identificação' },
    { numero: 2, nome: 'Despesas' },
    { numero: 3, nome: 'Revisão' },
] as const;

type Etapa = (typeof etapas)[number]['numero'];

type Props = {
    etapaAtual: Etapa;
    acoes?: Partial<Record<Etapa, () => void>>;
};

export default function IndicadorEtapasSolicitacao({
    etapaAtual,
    acoes = {},
}: Props) {
    return (
        <nav aria-label="Etapas da solicitação">
            <ol className="grid gap-2 sm:grid-cols-3 sm:gap-4">
                {etapas.map(({ numero, nome }) => {
                    const atual = numero === etapaAtual;
                    const acao = atual ? undefined : acoes[numero];
                    const classe = cn(
                        'flex h-full w-full items-center gap-3 rounded-xl border p-3 text-left sm:flex-col sm:items-start sm:p-4 lg:flex-row lg:items-center',
                        atual
                            ? 'border-primary bg-card text-foreground'
                            : 'bg-muted/40 text-muted-foreground',
                        acao &&
                            'cursor-pointer text-foreground transition-colors hover:border-primary/60 hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                    );
                    const conteudo = (
                        <>
                            <span
                                className={cn(
                                    'flex size-9 shrink-0 items-center justify-center rounded-full text-sm font-semibold',
                                    atual
                                        ? 'bg-primary text-primary-foreground'
                                        : 'border bg-background',
                                )}
                            >
                                {numero}
                            </span>
                            <span className="flex min-w-0 flex-col">
                                <span className="text-xs text-muted-foreground">
                                    Etapa {numero}
                                </span>
                                <span className="text-sm font-medium">
                                    {nome}
                                </span>
                            </span>
                        </>
                    );

                    return (
                        <li
                            key={numero}
                            className="min-w-0"
                            aria-current={atual ? 'step' : undefined}
                        >
                            {acao ? (
                                <button
                                    type="button"
                                    onClick={acao}
                                    className={classe}
                                    aria-label={`Ir para a etapa ${nome}`}
                                >
                                    {conteudo}
                                </button>
                            ) : (
                                <div className={classe}>{conteudo}</div>
                            )}
                        </li>
                    );
                })}
            </ol>
        </nav>
    );
}
