import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { ExpenseVerdictBadge, StatusBadge } from '@/components/status-badge';
import type { ExpenseVerdict, RequestStatus } from '@/components/status-badge';

describe('StatusBadge', () => {
    it.each([
        ['draft', 'Rascunho'],
        ['pending', 'Aguardando processamento'],
        ['processing', 'Processando'],
        ['processed', 'Processada'],
        ['failed', 'Falha'],
    ] as const)(
        'mapeia o status RF05 %s para o label pt-BR %s',
        (status, label) => {
            render(<StatusBadge status={status} />);

            const badge = screen.getByText(label);
            const dot = badge.querySelector('span[aria-hidden="true"]');

            expect(badge).toHaveAttribute('data-slot', 'status-badge');
            expect(badge).toHaveAttribute('data-status', status);
            expect(badge).toHaveTextContent(label);
            expect(dot).toBeInTheDocument();
            expect(dot).toHaveAttribute('aria-hidden', 'true');
        },
    );

    it('anima apenas o indicador de processamento respeitando reduced motion', () => {
        const { rerender } = render(<StatusBadge status="processing" />);

        const processingDot = screen
            .getByText('Processando')
            .querySelector('span[aria-hidden="true"]');

        expect(processingDot).toHaveClass('motion-safe:animate-pulse');

        rerender(<StatusBadge status="processed" />);

        const processedDot = screen
            .getByText('Processada')
            .querySelector('span[aria-hidden="true"]');

        expect(processedDot).not.toHaveClass('motion-safe:animate-pulse');
    });

    it('permite sobrescrever o label mantendo o texto acessível', () => {
        render(<StatusBadge status="failed" label="Erro ao processar" />);

        const badge = screen.getByText('Erro ao processar');

        expect(badge).toHaveAttribute('data-status', 'failed');
        expect(
            badge.querySelector('span[aria-hidden="true"]'),
        ).toBeInTheDocument();
    });

    it('usa fallback draft sem quebrar para status inesperado em runtime', () => {
        render(<StatusBadge status={'unexpected' as RequestStatus} />);

        const badge = screen.getByText('Rascunho');

        expect(badge).toHaveAttribute('data-status', 'unexpected');
        expect(badge).toHaveClass('bg-muted');
        expect(
            badge.querySelector('span[aria-hidden="true"]'),
        ).toBeInTheDocument();
    });
});

describe('ExpenseVerdictBadge', () => {
    it.each([
        ['approved', 'Aprovada'],
        ['rejected', 'Reprovada'],
    ] as const)(
        'mapeia o resultado %s para o label pt-BR %s',
        (result, label) => {
            render(<ExpenseVerdictBadge result={result} />);

            const badge = screen.getByText(label);
            const icon = badge.querySelector('svg');

            expect(badge).toHaveAttribute('data-slot', 'expense-verdict-badge');
            expect(badge).toHaveAttribute('data-result', result);
            expect(badge).toHaveTextContent(label);
            expect(icon).toHaveAttribute('aria-hidden', 'true');
        },
    );

    it('aceita label customizado', () => {
        render(
            <ExpenseVerdictBadge result="rejected" label="Acima do limite" />,
        );

        expect(screen.getByText('Acima do limite')).toHaveAttribute(
            'data-result',
            'rejected',
        );
    });

    it('usa fallback rejected sem quebrar para resultado inesperado em runtime', () => {
        render(<ExpenseVerdictBadge result={'unexpected' as ExpenseVerdict} />);

        const badge = screen.getByText('Reprovada');

        expect(badge).toHaveAttribute('data-result', 'unexpected');
        expect(badge).toHaveClass('bg-destructive-soft');
        expect(badge.querySelector('svg')).toHaveAttribute(
            'aria-hidden',
            'true',
        );
    });

    it('tipa todos os status possíveis do RF05', () => {
        const statuses: RequestStatus[] = [
            'draft',
            'pending',
            'processing',
            'processed',
            'failed',
        ];

        expect(statuses).toHaveLength(5);
    });
});
