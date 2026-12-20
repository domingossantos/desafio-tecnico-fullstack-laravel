import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { MoneyText } from '@/components/money-text';

const normalizeSpaces = (value: string | null | undefined): string =>
    (value ?? '').replace(/\u00a0/g, ' ');

describe('MoneyText', () => {
    it.each([
        [0, 'R$ 0,00'],
        [1999, 'R$ 19,99'],
        [50000, 'R$ 500,00'],
        [50001, 'R$ 500,01'],
        [123456, 'R$ 1.234,56'],
        [-1999, '-R$ 19,99'],
    ] as const)(
        'formata %i centavos inteiros como %s em pt-BR BRL',
        (valueCents, expected) => {
            const { container } = render(<MoneyText valueCents={valueCents} />);

            const element = container.querySelector('[data-slot="money-text"]');

            expect(normalizeSpaces(element?.textContent)).toBe(expected);
            expect(element).toHaveClass('tabular-nums', 'whitespace-nowrap');
        },
    );

    it('renderiza centavos fracionários como travessão', () => {
        const { container } = render(<MoneyText valueCents={19.99} />);

        const element = container.querySelector('[data-slot="money-text"]');

        expect(normalizeSpaces(element?.textContent)).toBe('—');
    });

    it.each([
        [Number.NaN, '—'],
        [Number.POSITIVE_INFINITY, '—'],
        [Number.NEGATIVE_INFINITY, '—'],
    ])(
        'renderiza %s como travessão em vez de valor inválido',
        (value, expected) => {
            const { container } = render(<MoneyText valueCents={value} />);

            const element = container.querySelector('[data-slot="money-text"]');

            expect(normalizeSpaces(element?.textContent)).toBe(expected);
        },
    );

    it('aplica tamanho, tom, elemento customizado e className', () => {
        const { container } = render(
            <MoneyText
                valueCents={-500}
                size="display"
                tone="destructive"
                as="div"
                className="custom-money"
            />,
        );

        const element = container.querySelector('[data-slot="money-text"]');

        expect(element?.tagName).toBe('DIV');
        expect(normalizeSpaces(element?.textContent)).toBe('-R$ 5,00');
        expect(element).toHaveClass(
            'text-[32px]',
            'text-destructive-soft-foreground',
            'custom-money',
            'tabular-nums',
            'whitespace-nowrap',
        );
    });

    it('usa span como elemento padrão com tom neutro', () => {
        render(<MoneyText valueCents={1000} />);

        const element = screen.getByText(/R\$\s*10,00/);

        expect(element.tagName).toBe('SPAN');
        expect(element).toHaveClass('text-foreground');
    });
});
