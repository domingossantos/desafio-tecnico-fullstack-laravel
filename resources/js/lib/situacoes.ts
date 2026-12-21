import type { SituacaoSolicitacao } from '@/types';

export const situacoes = {
    rascunho: {
        rotulo: 'Rascunho',
        classe: 'border-border bg-muted text-muted-foreground',
    },
    aguardando_processamento: {
        rotulo: 'Aguardando processamento',
        classe: 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900 dark:bg-amber-950/60 dark:text-amber-300',
    },
    processando: {
        rotulo: 'Processando',
        classe: 'border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-900 dark:bg-sky-950/60 dark:text-sky-300',
    },
    processada: {
        rotulo: 'Processada',
        classe: 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-300',
    },
    falha: {
        rotulo: 'Falha',
        classe: 'border-red-200 bg-red-50 text-red-800 dark:border-red-900 dark:bg-red-950/60 dark:text-red-300',
    },
} satisfies Record<SituacaoSolicitacao, { rotulo: string; classe: string }>;
