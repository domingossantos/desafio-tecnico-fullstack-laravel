import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import AppLogo from '@/components/app-logo';
import AppLogoIcon from '@/components/app-logo-icon';
import BrandMark, { ReceiptCheckIcon } from '@/components/brand-mark';

describe('BrandMark', () => {
    it('renderiza a marca decorativa com SVG aria-hidden por padrão', () => {
        const { container } = render(<BrandMark />);

        const mark = container.querySelector('[data-slot="brand-mark"]');
        const svg = container.querySelector('svg');

        expect(mark).toHaveAttribute('data-size', 'md');
        expect(mark).toHaveAttribute('data-tone', 'default');
        expect(mark).toHaveAttribute('aria-hidden', 'true');
        expect(svg).toHaveAttribute('aria-hidden', 'true');
        expect(svg).toHaveAttribute('focusable', 'false');
        expect(svg?.querySelectorAll('path')).toHaveLength(4);
    });

    it.each([
        ['sm', 'mint', 'size-7', 'bg-sidebar-primary'],
        ['md', 'default', 'size-9', 'bg-primary'],
        ['lg', 'inverse', 'size-12', 'bg-primary-foreground'],
    ] as const)(
        'expõe o tamanho %s e o tom %s',
        (size, tone, sizeClass, toneClass) => {
            render(<BrandMark size={size} tone={tone} label="Marca" />);

            const mark = screen.getByRole('img', { name: 'Marca' });

            expect(mark).toHaveAttribute('data-size', size);
            expect(mark).toHaveAttribute('data-tone', tone);
            expect(mark).not.toHaveAttribute('aria-hidden');
            expect(mark).toHaveClass(sizeClass, toneClass);

            if (tone === 'inverse') {
                expect(mark).toHaveClass('text-primary');
            }
        },
    );

    it('aceita rótulo acessível e className adicionais', () => {
        render(
            <BrandMark label="Reembolsos" size="lg" className="custom-mark" />,
        );

        const mark = screen.getByRole('img', { name: 'Reembolsos' });

        expect(mark).toHaveAttribute('role', 'img');
        expect(mark).toHaveClass('custom-mark');
    });
});

describe('ReceiptCheckIcon', () => {
    it('renderiza um SVG decorativo com espessura configurável', () => {
        const { container } = render(
            <ReceiptCheckIcon className="text-primary" strokeWidth={2.2} />,
        );

        const svg = container.querySelector('svg');

        expect(svg).toHaveAttribute('aria-hidden', 'true');
        expect(svg).toHaveAttribute('focusable', 'false');
        expect(svg).toHaveAttribute('viewBox', '0 0 24 24');
        expect(svg).toHaveAttribute('stroke-width', '2.2');
        expect(svg).toHaveClass('text-primary');
    });
});

describe('AppLogo e AppLogoIcon', () => {
    it('exibe o wordmark "Reembolsos" com a marca em tom mint por padrão', () => {
        const { container } = render(<AppLogo />);

        const wordmark = screen.getByText('Reembolsos');

        expect(wordmark).toBeInTheDocument();
        expect(wordmark.parentElement).toHaveAttribute('aria-hidden', 'true');
        expect(wordmark.parentElement).toHaveClass(
            'group-data-[collapsible=icon]:hidden',
        );

        const mark = container.querySelector('[data-slot="brand-mark"]');

        expect(mark).toHaveAttribute('data-size', 'md');
        expect(mark).toHaveAttribute('data-tone', 'mint');
        expect(mark).toHaveAttribute('role', 'img');
        expect(mark).toHaveAttribute('aria-label', 'Reembolsos');
        expect(mark).not.toHaveAttribute('aria-hidden');
        expect(mark).toHaveClass('group-data-[collapsible=icon]:size-8!');
    });

    it('propaga tamanho e tom personalizados no AppLogo', () => {
        const { container } = render(<AppLogo size="sm" tone="default" />);

        const mark = container.querySelector('[data-slot="brand-mark"]');

        expect(mark).toHaveAttribute('data-size', 'sm');
        expect(mark).toHaveAttribute('data-tone', 'default');
        expect(screen.getByText('Reembolsos')).toBeInTheDocument();
    });

    it('renderiza o AppLogoIcon com tamanho, tom e rótulo opcional', () => {
        const { rerender } = render(<AppLogoIcon />);

        const decorativeMark = document.querySelector(
            '[data-slot="brand-mark"]',
        );

        expect(decorativeMark).toHaveAttribute('data-size', 'md');
        expect(decorativeMark).toHaveAttribute('data-tone', 'default');
        expect(decorativeMark).toHaveAttribute('aria-hidden', 'true');

        rerender(
            <AppLogoIcon
                size="lg"
                tone="inverse"
                label="Marca Reembolsos"
                className="brand-icon"
            />,
        );

        const labelledMark = screen.getByRole('img', {
            name: 'Marca Reembolsos',
        });

        expect(labelledMark).toHaveAttribute('data-size', 'lg');
        expect(labelledMark).toHaveAttribute('data-tone', 'inverse');
        expect(labelledMark).toHaveClass('brand-icon');
    });
});
