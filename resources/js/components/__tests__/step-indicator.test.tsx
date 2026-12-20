import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { StepIndicator } from '@/components/step-indicator';

const steps = [
    { label: 'Despesas', description: 'Itens do reembolso' },
    { label: 'Revisão', description: 'Confira os dados' },
    { label: 'Envio', description: 'Confirmação' },
];

describe('StepIndicator', () => {
    it('renderiza a variante horizontal com estados concluído, atual e futuro', () => {
        render(<StepIndicator steps={steps} current={2} />);

        const nav = screen.getByRole('navigation', { name: 'Etapas' });

        expect(nav).toHaveAttribute('data-slot', 'step-indicator');
        expect(nav).toHaveAttribute('data-variant', 'horizontal');
        expect(screen.getByRole('list')).toHaveAttribute('role', 'list');

        const items = screen.getAllByRole('listitem');

        expect(items).toHaveLength(3);

        expect(items[0]).not.toHaveAttribute('aria-current');
        expect(items[0]).toHaveTextContent('Despesas');
        expect(items[0]).toHaveTextContent('Itens do reembolso');
        expect(items[0]).toHaveTextContent('(concluída)');
        expect(items[0].querySelector('svg')).toBeInTheDocument();

        expect(items[1]).toHaveAttribute('aria-current', 'step');
        expect(items[1]).toHaveTextContent('Revisão');
        expect(items[1]).toHaveTextContent('Confira os dados');
        expect(items[1]).toHaveTextContent('(atual)');
        expect(items[1].querySelector('svg')).not.toBeInTheDocument();

        expect(items[2]).not.toHaveAttribute('aria-current');
        expect(items[2]).toHaveTextContent('Envio');
        expect(items[2]).toHaveTextContent('Confirmação');
        expect(items[2]).not.toHaveTextContent('(concluída)');
        expect(items[2]).not.toHaveTextContent('(atual)');
    });

    it('limita o passo atual ao primeiro e ao último quando fora do intervalo', () => {
        const { rerender } = render(
            <StepIndicator steps={steps} current={0} />,
        );

        expect(screen.getAllByRole('listitem')[0]).toHaveAttribute(
            'aria-current',
            'step',
        );

        rerender(<StepIndicator steps={steps} current={99} />);

        expect(screen.getAllByRole('listitem')[2]).toHaveAttribute(
            'aria-current',
            'step',
        );
    });

    it('retorna nulo quando não há etapas', () => {
        const { container, rerender } = render(
            <StepIndicator steps={[]} current={1} />,
        );

        expect(container).toBeEmptyDOMElement();

        rerender(<StepIndicator steps={[]} current={1} variant="compact" />);

        expect(container).toBeEmptyDOMElement();
    });

    it('renderiza a variante compacta com texto de etapa atual', () => {
        render(<StepIndicator steps={steps} current={2} variant="compact" />);

        const nav = screen.getByRole('navigation', { name: 'Etapas' });

        expect(nav).toHaveAttribute('data-variant', 'compact');
        expect(screen.getByText('Etapa 2 de 3')).not.toHaveAttribute(
            'aria-current',
        );

        const current = screen.getByText('Revisão');

        expect(current).toHaveAttribute('aria-current', 'step');
        expect(screen.queryByRole('list')).not.toBeInTheDocument();
        expect(screen.getAllByText('Etapa 2 de 3')).toHaveLength(1);
    });

    it('arredonda current fracionário para o passo mais próximo', () => {
        const { rerender } = render(
            <StepIndicator steps={steps} current={1.5} />,
        );

        const items = screen.getAllByRole('listitem');

        expect(items[1]).toHaveAttribute('aria-current', 'step');
        expect(items[1]).toHaveTextContent('(atual)');
        expect(items[0]).not.toHaveAttribute('aria-current');

        rerender(
            <StepIndicator steps={steps} current={1.5} variant="compact" />,
        );

        expect(screen.getByText('Etapa 2 de 3')).toBeInTheDocument();
        expect(screen.getByText('Revisão')).toHaveAttribute(
            'aria-current',
            'step',
        );
    });

    it('trata current não finito como primeiro passo', () => {
        const { rerender } = render(
            <StepIndicator steps={steps} current={Number.NaN} />,
        );

        const items = screen.getAllByRole('listitem');

        expect(items[0]).toHaveAttribute('aria-current', 'step');
        expect(items[0]).toHaveTextContent('(atual)');
        expect(items[1]).not.toHaveAttribute('aria-current');

        rerender(
            <StepIndicator
                steps={steps}
                current={Number.NaN}
                variant="compact"
            />,
        );

        expect(screen.getByText('Etapa 1 de 3')).toBeInTheDocument();
        expect(screen.getByText('Despesas')).toHaveAttribute(
            'aria-current',
            'step',
        );
    });
});
