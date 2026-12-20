import { act, renderHook } from '@testing-library/react';
import { renderToString } from 'react-dom/server';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import {
    mockMatchMedia,
    resetThemeState,
    setSystemPrefersDark,
} from '@/test/setup';

describe('useAppearance', () => {
    beforeEach(() => {
        resetThemeState();
        vi.resetModules();
    });

    it('sem preferência salva inicia em dark mesmo com o sistema em light', async () => {
        mockMatchMedia(false);

        const { initializeTheme, useAppearance } =
            await import('@/hooks/use-appearance');

        initializeTheme();

        expect(document.documentElement).toHaveClass('dark');
        expect(document.documentElement.style.colorScheme).toBe('dark');
        expect(window.localStorage.getItem('appearance')).toBe('dark');
        expect(document.cookie).toContain('appearance=dark');

        const { result } = renderHook(() => useAppearance());

        expect(result.current.appearance).toBe('dark');
        expect(result.current.resolvedAppearance).toBe('dark');
    });

    it('respeita a preferência salva em cookie light mesmo com o sistema em dark', async () => {
        document.cookie = 'appearance=light;path=/';
        mockMatchMedia(true);

        const { initializeTheme, useAppearance } =
            await import('@/hooks/use-appearance');

        initializeTheme();

        expect(document.documentElement).not.toHaveClass('dark');
        expect(document.documentElement.style.colorScheme).toBe('light');
        expect(window.localStorage.getItem('appearance')).toBe('light');
        expect(document.cookie).toContain('appearance=light');

        const { result } = renderHook(() => useAppearance());

        expect(result.current.appearance).toBe('light');
        expect(result.current.resolvedAppearance).toBe('light');
    });

    it('usa localStorage como fallback quando não há cookie', async () => {
        window.localStorage.setItem('appearance', 'light');
        mockMatchMedia(false);

        const { initializeTheme, useAppearance } =
            await import('@/hooks/use-appearance');

        initializeTheme();

        expect(document.documentElement).not.toHaveClass('dark');
        expect(document.documentElement.style.colorScheme).toBe('light');
        expect(document.cookie).toContain('appearance=light');
        expect(window.localStorage.getItem('appearance')).toBe('light');

        const { result } = renderHook(() => useAppearance());

        expect(result.current.appearance).toBe('light');
        expect(result.current.resolvedAppearance).toBe('light');
    });

    it('mockMatchMedia true aplica apenas prefers-color-scheme dark', () => {
        mockMatchMedia(true);

        expect(window.matchMedia('(prefers-color-scheme: dark)').matches).toBe(
            true,
        );
        expect(window.matchMedia('(max-width: 767px)').matches).toBe(false);
    });

    it('usa o cookie appearance como fonte quando não há localStorage', async () => {
        document.cookie = 'appearance=light;path=/';
        mockMatchMedia(true);

        const { initializeTheme, useAppearance } =
            await import('@/hooks/use-appearance');

        initializeTheme();

        expect(window.localStorage.getItem('appearance')).toBe('light');
        expect(document.documentElement).not.toHaveClass('dark');
        expect(document.documentElement.style.colorScheme).toBe('light');

        const { result } = renderHook(() => useAppearance());

        expect(result.current.appearance).toBe('light');
        expect(result.current.resolvedAppearance).toBe('light');
    });

    it('prioriza o cookie do servidor quando localStorage diverge', async () => {
        window.localStorage.setItem('appearance', 'light');
        document.cookie = 'appearance=dark;path=/';

        const { initializeTheme, useAppearance } =
            await import('@/hooks/use-appearance');

        initializeTheme();

        expect(document.documentElement).toHaveClass('dark');
        expect(document.cookie).toContain('appearance=dark');

        const { result } = renderHook(() => useAppearance());

        expect(result.current.appearance).toBe('dark');
        expect(result.current.resolvedAppearance).toBe('dark');
    });

    it('ignora cookie malformado sem lançar erro e usa o fallback dark', async () => {
        document.cookie = 'appearance=%;path=/';

        const { initializeTheme, useAppearance } =
            await import('@/hooks/use-appearance');

        expect(() => initializeTheme()).not.toThrow();
        expect(document.documentElement).toHaveClass('dark');
        expect(document.documentElement.style.colorScheme).toBe('dark');

        const { result } = renderHook(() => useAppearance());

        expect(result.current.appearance).toBe('dark');
        expect(result.current.resolvedAppearance).toBe('dark');
    });

    it('reage à mudança de prefers-color-scheme quando o tema é system', async () => {
        mockMatchMedia(false);

        const { initializeTheme, useAppearance } =
            await import('@/hooks/use-appearance');

        initializeTheme();

        const { result } = renderHook(() => useAppearance());

        act(() => {
            result.current.updateAppearance('system');
        });

        expect(result.current.resolvedAppearance).toBe('light');
        expect(document.documentElement).not.toHaveClass('dark');
        expect(window.matchMedia('(max-width: 767px)').matches).toBe(false);

        act(() => {
            setSystemPrefersDark(true);
        });

        expect(result.current.resolvedAppearance).toBe('dark');
        expect(document.documentElement).toHaveClass('dark');
        expect(document.documentElement.style.colorScheme).toBe('dark');
        expect(window.matchMedia('(max-width: 767px)').matches).toBe(false);

        act(() => {
            setSystemPrefersDark(false);
        });

        expect(result.current.resolvedAppearance).toBe('light');
        expect(document.documentElement).not.toHaveClass('dark');
        expect(window.matchMedia('(max-width: 767px)').matches).toBe(false);
    });

    it('updateAppearance alterna os temas, persiste e dispara re-render', async () => {
        mockMatchMedia(true);

        const { initializeTheme, useAppearance } =
            await import('@/hooks/use-appearance');

        initializeTheme();

        const { result } = renderHook(() => useAppearance());

        expect(result.current.appearance).toBe('dark');

        act(() => {
            result.current.updateAppearance('light');
        });

        expect(result.current.appearance).toBe('light');
        expect(result.current.resolvedAppearance).toBe('light');
        expect(document.documentElement).not.toHaveClass('dark');
        expect(document.documentElement.style.colorScheme).toBe('light');
        expect(window.localStorage.getItem('appearance')).toBe('light');
        expect(document.cookie).toContain('appearance=light');

        act(() => {
            result.current.updateAppearance('system');
        });

        expect(result.current.appearance).toBe('system');
        expect(result.current.resolvedAppearance).toBe('dark');
        expect(document.documentElement).toHaveClass('dark');
        expect(document.documentElement.style.colorScheme).toBe('dark');
        expect(window.localStorage.getItem('appearance')).toBe('system');
        expect(document.cookie).toContain('appearance=system');

        act(() => {
            result.current.updateAppearance('dark');
        });

        expect(result.current.appearance).toBe('dark');
        expect(result.current.resolvedAppearance).toBe('dark');
        expect(document.documentElement).toHaveClass('dark');
        expect(document.documentElement.style.colorScheme).toBe('dark');
        expect(window.localStorage.getItem('appearance')).toBe('dark');
        expect(document.cookie).toContain('appearance=dark');
    });

    it('system resolve para light quando o sistema prefere light', async () => {
        mockMatchMedia(false);

        const { initializeTheme, useAppearance } =
            await import('@/hooks/use-appearance');

        initializeTheme();

        const { result } = renderHook(() => useAppearance());

        act(() => {
            result.current.updateAppearance('system');
        });

        expect(result.current.appearance).toBe('system');
        expect(result.current.resolvedAppearance).toBe('light');
        expect(document.documentElement).not.toHaveClass('dark');
        expect(document.documentElement.style.colorScheme).toBe('light');
        expect(window.localStorage.getItem('appearance')).toBe('system');
    });

    it('sincroniza o meta color-scheme ao inicializar e alternar o tema', async () => {
        const meta = document.createElement('meta');
        meta.name = 'color-scheme';
        meta.content = 'dark';
        document.head.appendChild(meta);

        try {
            mockMatchMedia(false);
            document.cookie = 'appearance=light;path=/';

            const { initializeTheme, useAppearance } =
                await import('@/hooks/use-appearance');

            initializeTheme();
            expect(meta.content).toBe('light');

            const { result } = renderHook(() => useAppearance());

            act(() => {
                result.current.updateAppearance('system');
            });
            expect(meta.content).toBe('light dark');

            act(() => {
                result.current.updateAppearance('dark');
            });
            expect(meta.content).toBe('dark');

            act(() => {
                result.current.updateAppearance('light');
            });
            expect(meta.content).toBe('light');
        } finally {
            meta.remove();
        }
    });

    it('snapshot SSR é determinístico e independente de matchMedia', async () => {
        mockMatchMedia(false);

        const { setServerAppearance, useAppearance } =
            await import('@/hooks/use-appearance');

        function AppearanceProbe() {
            const { appearance, resolvedAppearance } = useAppearance();

            return <span>{`${appearance}:${resolvedAppearance}`}</span>;
        }

        setServerAppearance('system');
        expect(renderToString(<AppearanceProbe />)).toContain('system:dark');

        setServerAppearance('light');
        expect(renderToString(<AppearanceProbe />)).toContain('light:light');

        setServerAppearance('invalid');
        expect(renderToString(<AppearanceProbe />)).toContain('dark:dark');
    });
});
