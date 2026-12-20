import { useSyncExternalStore } from 'react';

export type ResolvedAppearance = 'light' | 'dark';
export type Appearance = ResolvedAppearance | 'system';

export type UseAppearanceReturn = {
    readonly appearance: Appearance;
    readonly resolvedAppearance: ResolvedAppearance;
    readonly updateAppearance: (mode: Appearance) => void;
};

const APPEARANCE_STORAGE_KEY = 'appearance';
const DEFAULT_APPEARANCE: Appearance = 'dark';
const APPEARANCE_VALUES: Appearance[] = ['light', 'dark', 'system'];

const listeners = new Set<() => void>();
let currentAppearance: Appearance = DEFAULT_APPEARANCE;

const prefersDark = (): boolean => {
    if (typeof window === 'undefined') {
        return true;
    }

    return window.matchMedia('(prefers-color-scheme: dark)').matches;
};

const parseAppearance = (value: unknown): Appearance | null => {
    if (
        typeof value === 'string' &&
        APPEARANCE_VALUES.includes(value as Appearance)
    ) {
        return value as Appearance;
    }

    return null;
};

const readCookie = (name: string): string | null => {
    if (typeof document === 'undefined') {
        return null;
    }

    const cookie = document.cookie
        .split('; ')
        .find((item) => item.startsWith(`${name}=`));

    if (!cookie) {
        return null;
    }

    try {
        return decodeURIComponent(cookie.slice(name.length + 1));
    } catch {
        return null;
    }
};

const setCookie = (name: string, value: string, days = 365): void => {
    if (typeof document === 'undefined') {
        return;
    }

    const maxAge = days * 24 * 60 * 60;
    document.cookie = `${name}=${value};path=/;max-age=${maxAge};SameSite=Lax`;
};

const readLocalStorage = (): string | null => {
    if (typeof window === 'undefined') {
        return null;
    }

    try {
        return window.localStorage.getItem(APPEARANCE_STORAGE_KEY);
    } catch {
        return null;
    }
};

const writeLocalStorage = (value: Appearance): void => {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        window.localStorage.setItem(APPEARANCE_STORAGE_KEY, value);
    } catch {
        // Storage can be unavailable in private browsing or locked-down contexts.
    }
};

const getStoredAppearance = (): Appearance => {
    if (typeof window === 'undefined') {
        return DEFAULT_APPEARANCE;
    }

    // O cookie é a fonte de verdade compartilhada com o servidor; localStorage
    // atua como fallback quando o cookie está ausente/inválido e para
    // sincronização entre abas via evento storage.
    return (
        parseAppearance(readCookie(APPEARANCE_STORAGE_KEY)) ??
        parseAppearance(readLocalStorage()) ??
        DEFAULT_APPEARANCE
    );
};

const isDarkMode = (appearance: Appearance): boolean => {
    return appearance === 'dark' || (appearance === 'system' && prefersDark());
};

const applyTheme = (appearance: Appearance): void => {
    if (typeof document === 'undefined') {
        return;
    }

    const isDark = isDarkMode(appearance);

    document.documentElement.classList.toggle('dark', isDark);
    document.documentElement.style.colorScheme = isDark ? 'dark' : 'light';

    const meta = document.querySelector<HTMLMetaElement>(
        'meta[name="color-scheme"]',
    );

    if (meta) {
        meta.content =
            appearance === 'light'
                ? 'light'
                : appearance === 'dark'
                  ? 'dark'
                  : 'light dark';
    }
};

type AppearanceSnapshot = {
    readonly appearance: Appearance;
    readonly resolvedAppearance: ResolvedAppearance;
};

const createSnapshot = (appearance: Appearance): AppearanceSnapshot => ({
    appearance,
    resolvedAppearance: isDarkMode(appearance) ? 'dark' : 'light',
});

const createServerSnapshot = (appearance: Appearance): AppearanceSnapshot => ({
    appearance,
    // O SSR não conhece a preferência do SO: `system` resolve como `dark`
    // para hidratação determinística; o cliente aplica o valor real depois.
    resolvedAppearance: appearance === 'light' ? 'light' : 'dark',
});

let serverSnapshot: AppearanceSnapshot =
    createServerSnapshot(DEFAULT_APPEARANCE);

let currentSnapshot: AppearanceSnapshot = createSnapshot(currentAppearance);

export function setServerAppearance(value: unknown): void {
    // Snapshot SSR determinístico, independente de window/matchMedia.
    serverSnapshot = createServerSnapshot(
        parseAppearance(value) ?? DEFAULT_APPEARANCE,
    );
}

const subscribe = (callback: () => void) => {
    listeners.add(callback);

    return () => listeners.delete(callback);
};

const notify = (): void => listeners.forEach((listener) => listener());

const mediaQuery = (): MediaQueryList | null => {
    if (typeof window === 'undefined') {
        return null;
    }

    return window.matchMedia('(prefers-color-scheme: dark)');
};

const handleSystemThemeChange = (): void => {
    if (currentAppearance !== 'system') {
        return;
    }

    applyTheme(currentAppearance);
    currentSnapshot = createSnapshot(currentAppearance);
    notify();
};

const handleStorageChange = (event: StorageEvent): void => {
    if (event.key !== APPEARANCE_STORAGE_KEY) {
        return;
    }

    const next = parseAppearance(event.newValue) ?? DEFAULT_APPEARANCE;

    currentAppearance = next;
    applyTheme(next);
    setCookie(APPEARANCE_STORAGE_KEY, next);
    currentSnapshot = createSnapshot(next);
    notify();
};

export const THEME_LISTENER_CLEANUP_KEY = '__reembolsosThemeListenerCleanup';

type WindowWithThemeCleanup = Window & {
    __reembolsosThemeListenerCleanup?: () => void;
};

export function initializeTheme(): void {
    if (typeof window === 'undefined') {
        return;
    }

    const themeWindow = window as WindowWithThemeCleanup;

    themeWindow[THEME_LISTENER_CLEANUP_KEY]?.();

    const initial = getStoredAppearance();

    currentAppearance = initial;
    writeLocalStorage(initial);
    setCookie(APPEARANCE_STORAGE_KEY, initial);
    applyTheme(initial);
    currentSnapshot = createSnapshot(initial);
    notify();

    const query = mediaQuery();

    query?.addEventListener('change', handleSystemThemeChange);
    window.addEventListener('storage', handleStorageChange);

    themeWindow[THEME_LISTENER_CLEANUP_KEY] = () => {
        query?.removeEventListener('change', handleSystemThemeChange);
        window.removeEventListener('storage', handleStorageChange);
        delete themeWindow[THEME_LISTENER_CLEANUP_KEY];
    };
}

export function useAppearance(): UseAppearanceReturn {
    const { appearance, resolvedAppearance } = useSyncExternalStore(
        subscribe,
        () => currentSnapshot,
        () => serverSnapshot,
    );

    const updateAppearance = (mode: Appearance): void => {
        currentAppearance = mode;

        // Store in localStorage for client-side persistence...
        writeLocalStorage(mode);

        // Store in cookie for SSR...
        setCookie(APPEARANCE_STORAGE_KEY, mode);

        applyTheme(mode);
        currentSnapshot = createSnapshot(mode);
        notify();
    };

    return { appearance, resolvedAppearance, updateAppearance } as const;
}
