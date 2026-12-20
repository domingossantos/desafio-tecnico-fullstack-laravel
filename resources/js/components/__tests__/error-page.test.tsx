import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { ErrorPage } from '@/components/error-page';

describe('ErrorPage', () => {
    it.each([403, 404, 419, 500, 503] as const)(
        'renderiza o código %i com marca, título e descrição',
        (code) => {
            const { container } = render(
                <ErrorPage
                    code={code}
                    title={`Título ${code}`}
                    description={`Descrição do erro ${code}`}
                />,
            );

            expect(screen.getByText(`Erro ${code}`)).toBeInTheDocument();
            expect(screen.getByText(String(code))).toBeInTheDocument();
            expect(
                screen.getByRole('heading', {
                    level: 1,
                    name: `Título ${code}`,
                }),
            ).toBeInTheDocument();
            expect(
                screen.getByText(`Descrição do erro ${code}`),
            ).toBeInTheDocument();
            expect(screen.getAllByText('Reembolsos').length).toBeGreaterThan(0);

            const brandMark = container.querySelector(
                '[data-slot="brand-mark"]',
            );

            expect(brandMark).toHaveAttribute('aria-hidden', 'true');
        },
    );

    it('dispara ação por callback e renderiza ação com link e rodapé customizado', async () => {
        const user = userEvent.setup();
        const onRetry = vi.fn();

        render(
            <ErrorPage
                code={500}
                title="Erro inesperado"
                description="Tente novamente em instantes"
                footnote="Se persistir, contate o suporte."
                primaryAction={{
                    label: 'Tentar novamente',
                    onClick: onRetry,
                }}
                secondaryAction={{
                    label: 'Voltar ao início',
                    href: '/dashboard',
                }}
            />,
        );

        await user.click(
            screen.getByRole('button', { name: 'Tentar novamente' }),
        );

        expect(onRetry).toHaveBeenCalledTimes(1);

        const link = screen.getByRole('link', { name: 'Voltar ao início' });

        expect(link).toHaveAttribute('href', '/dashboard');
        expect(
            screen.getByText('Se persistir, contate o suporte.'),
        ).toBeInTheDocument();
    });

    it('inclui skip link para o conteúdo principal', () => {
        const { container } = render(
            <ErrorPage
                code={404}
                title="Página não encontrada"
                description="O endereço acessado não existe"
            />,
        );

        const skipLink = screen.getByRole('link', {
            name: 'Pular para o conteúdo principal',
        });

        expect(skipLink).toHaveAttribute('href', '#main-content');
        expect(skipLink).toBe(container.querySelector('a'));

        const main = container.querySelector('main');

        expect(main).toHaveAttribute('id', 'main-content');
        expect(main).toHaveAttribute('tabindex', '-1');
    });

    it('renderiza ação primária como link quando recebe href', () => {
        render(
            <ErrorPage
                code={404}
                title="Página não encontrada"
                description="O endereço acessado não existe"
                primaryAction={{
                    label: 'Ir para o início',
                    href: '/dashboard',
                }}
            />,
        );

        expect(
            screen.getByRole('link', { name: 'Ir para o início' }),
        ).toHaveAttribute('href', '/dashboard');
    });
});
