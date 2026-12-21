import { router, usePage } from '@inertiajs/react';
import { useState, useSyncExternalStore } from 'react';
import { update } from '@/routes/appearance';

export type ResolvedAppearance = 'light' | 'dark';
export type Appearance = ResolvedAppearance | 'system';

export type UseAppearanceReturn = {
    readonly appearance: Appearance;
    readonly resolvedAppearance: ResolvedAppearance;
    readonly salvando: boolean;
    readonly updateAppearance: (mode: Appearance) => void;
};

const listeners = new Set<() => void>();
let currentAppearance: Appearance = 'system';

const prefersDark = (): boolean => {
    if (typeof window === 'undefined') return false;

    return window.matchMedia('(prefers-color-scheme: dark)').matches;
};

const setCookie = (name: string, value: string, days = 365): void => {
    if (typeof document === 'undefined') return;
    const maxAge = days * 24 * 60 * 60;
    document.cookie = `${name}=${value};path=/;max-age=${maxAge};SameSite=Lax`;
};

const getStoredAppearance = (): Appearance => {
    if (typeof window === 'undefined') return 'system';

    const modo = localStorage.getItem('appearance');

    return modo === 'light' || modo === 'dark' ? modo : 'system';
};

const isDarkMode = (appearance: Appearance): boolean => {
    return appearance === 'dark' || (appearance === 'system' && prefersDark());
};

const applyTheme = (appearance: Appearance): void => {
    if (typeof document === 'undefined') return;

    const isDark = isDarkMode(appearance);

    document.documentElement.classList.toggle('dark', isDark);
    document.documentElement.style.colorScheme = isDark ? 'dark' : 'light';
};

const subscribe = (callback: () => void) => {
    listeners.add(callback);

    return () => listeners.delete(callback);
};

const notify = (): void => listeners.forEach((listener) => listener());

const mediaQuery = (): MediaQueryList | null => {
    if (typeof window === 'undefined') return null;

    return window.matchMedia('(prefers-color-scheme: dark)');
};

const handleSystemThemeChange = (): void => applyTheme(currentAppearance);

export function sincronizarAparencia(aparenciaUsuario?: Appearance): void {
    currentAppearance = aparenciaUsuario ?? getStoredAppearance();
    applyTheme(currentAppearance);
    notify();
}

export function initializeTheme(aparenciaUsuario?: Appearance): void {
    if (typeof window === 'undefined') return;

    if (!localStorage.getItem('appearance')) {
        localStorage.setItem('appearance', 'system');
        setCookie('appearance', 'system');
    }

    sincronizarAparencia(aparenciaUsuario);

    // Set up system theme change listener
    mediaQuery()?.addEventListener('change', handleSystemThemeChange);
}

export function useAppearance(): UseAppearanceReturn {
    const { auth } = usePage().props;
    const [salvando, setSalvando] = useState(false);
    const appearance: Appearance = useSyncExternalStore(
        subscribe,
        () => currentAppearance,
        () => auth.user?.aparencia ?? 'system',
    );

    const resolvedAppearance: ResolvedAppearance = isDarkMode(appearance)
        ? 'dark'
        : 'light';

    const updateAppearance = (mode: Appearance): void => {
        if (salvando || mode === appearance) return;

        if (auth.user) {
            router.patch(
                update.url(),
                { aparencia: mode },
                {
                    preserveScroll: true,
                    onStart: () => setSalvando(true),
                    onFinish: () => setSalvando(false),
                    onSuccess: () => router.flushAll(),
                },
            );

            return;
        }

        localStorage.setItem('appearance', mode);
        setCookie('appearance', mode);

        sincronizarAparencia();
    };

    return {
        appearance,
        resolvedAppearance,
        salvando,
        updateAppearance,
    } as const;
}
