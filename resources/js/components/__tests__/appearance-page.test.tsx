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
                name: 'Appearance settings',
            }),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('heading', {
                level: 2,
                name: 'Appearance settings',
            }),
        ).toBeInTheDocument();
        expect(
            screen.getByText("Update your account's appearance settings"),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('group', { name: 'Appearance' }),
        ).toBeInTheDocument();

        const dark = screen.getByRole('button', { name: 'Dark' });

        expect(dark).toHaveAttribute('aria-pressed', 'true');

        await user.click(screen.getByRole('button', { name: 'Light' }));

        expect(screen.getByRole('button', { name: 'Light' })).toHaveAttribute(
            'aria-pressed',
            'true',
        );
        expect(document.documentElement).not.toHaveClass('dark');
        expect(window.localStorage.getItem('appearance')).toBe('light');
    });
});
