import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { resetThemeState } from '@/test/setup';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
}));

vi.mock('@/layouts/app-layout', () => ({
    default: ({ children }: { children: ReactNode }) => children,
}));

vi.mock('@/layouts/settings/layout', () => ({
    default: ({ children }: { children: ReactNode }) => children,
}));

describe('página de configurações de aparência', () => {
    beforeEach(() => {
        resetThemeState();
        vi.resetModules();
    });

    it('renderiza o SectionCard com AppearanceTabs e troca o tema', async () => {
        const user = userEvent.setup();
        const { initializeTheme } = await import('@/hooks/use-appearance');
        const { default: Appearance } =
            await import('@/pages/settings/appearance');

        initializeTheme();

        render(<Appearance />);

        expect(
            screen.getByRole('heading', {
                level: 1,
                name: 'Configurações de aparência',
            }),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('heading', {
                level: 2,
                name: 'Configurações de aparência',
            }),
        ).toBeInTheDocument();
        expect(
            screen.getByText(
                'Atualize as configurações de aparência da sua conta',
            ),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('group', { name: 'Aparência' }),
        ).toBeInTheDocument();

        const dark = screen.getByRole('button', { name: 'Escuro' });

        expect(dark).toHaveAttribute('aria-pressed', 'true');

        await user.click(screen.getByRole('button', { name: 'Claro' }));

        expect(screen.getByRole('button', { name: 'Claro' })).toHaveAttribute(
            'aria-pressed',
            'true',
        );
        expect(document.documentElement).not.toHaveClass('dark');
        expect(window.localStorage.getItem('appearance')).toBe('light');
    });
});
