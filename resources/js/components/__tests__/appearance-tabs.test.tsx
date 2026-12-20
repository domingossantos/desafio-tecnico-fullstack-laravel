import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { resetThemeState } from '@/test/setup';

describe('AppearanceToggleTab', () => {
    beforeEach(() => {
        resetThemeState();
        vi.resetModules();
    });

    it('mostra Claro, Escuro e Sistema com Escuro selecionado por padrão e alterna o tema', async () => {
        const user = userEvent.setup();
        const { initializeTheme } = await import('@/hooks/use-appearance');
        const { default: AppearanceToggleTab } =
            await import('@/components/appearance-tabs');

        initializeTheme();

        render(<AppearanceToggleTab />);

        expect(
            screen.getByRole('group', { name: 'Aparência' }),
        ).toBeInTheDocument();

        const light = screen.getByRole('button', { name: 'Claro' });
        const dark = screen.getByRole('button', { name: 'Escuro' });
        const system = screen.getByRole('button', { name: 'Sistema' });

        expect(dark).toHaveAttribute('aria-pressed', 'true');
        expect(light).toHaveAttribute('aria-pressed', 'false');
        expect(system).toHaveAttribute('aria-pressed', 'false');
        expect(document.documentElement).toHaveClass('dark');

        await user.click(light);

        expect(light).toHaveAttribute('aria-pressed', 'true');
        expect(dark).toHaveAttribute('aria-pressed', 'false');
        expect(document.documentElement).not.toHaveClass('dark');
        expect(document.documentElement.style.colorScheme).toBe('light');
        expect(window.localStorage.getItem('appearance')).toBe('light');
        expect(document.cookie).toContain('appearance=light');

        await user.click(system);

        expect(system).toHaveAttribute('aria-pressed', 'true');
        expect(light).toHaveAttribute('aria-pressed', 'false');
        expect(window.localStorage.getItem('appearance')).toBe('system');
        expect(document.cookie).toContain('appearance=system');

        await user.click(dark);

        expect(dark).toHaveAttribute('aria-pressed', 'true');
        expect(system).toHaveAttribute('aria-pressed', 'false');
        expect(document.documentElement).toHaveClass('dark');
        expect(document.documentElement.style.colorScheme).toBe('dark');
        expect(window.localStorage.getItem('appearance')).toBe('dark');
        expect(document.cookie).toContain('appearance=dark');
    });
});
