import '@testing-library/jest-dom/vitest';
import { cleanup } from '@testing-library/react';
import { afterEach, vi } from 'vitest';
import { THEME_LISTENER_CLEANUP_KEY } from '@/hooks/use-appearance';

type ChangeListener = (event: MediaQueryListEvent) => void;

const SYSTEM_DARK_QUERY = '(prefers-color-scheme: dark)';

let defaultMatchMediaMatches = false;
const matchMediaState = new Map<string, boolean>();
const matchMediaListeners = new Map<string, Set<ChangeListener>>();

const getMatches = (query: string): boolean =>
    matchMediaState.get(query) ??
    (query === SYSTEM_DARK_QUERY ? defaultMatchMediaMatches : false);

const listenersFor = (query: string): Set<ChangeListener> => {
    let listeners = matchMediaListeners.get(query);

    if (!listeners) {
        listeners = new Set<ChangeListener>();
        matchMediaListeners.set(query, listeners);
    }

    return listeners;
};

export function mockMatchMedia(matches = false): void {
    defaultMatchMediaMatches = matches;
    matchMediaState.clear();
    matchMediaListeners.clear();

    Object.defineProperty(window, 'matchMedia', {
        configurable: true,
        writable: true,
        value: vi.fn((query: string) => ({
            get matches() {
                return getMatches(query);
            },
            media: query,
            onchange: null,
            addListener: vi.fn((listener: ChangeListener) => {
                listenersFor(query).add(listener);
            }),
            removeListener: vi.fn((listener: ChangeListener) => {
                listenersFor(query).delete(listener);
            }),
            addEventListener: vi.fn(
                (type: string, listener: EventListener | null) => {
                    if (type === 'change' && typeof listener === 'function') {
                        listenersFor(query).add(
                            listener as unknown as ChangeListener,
                        );
                    }
                },
            ),
            removeEventListener: vi.fn(
                (type: string, listener: EventListener | null) => {
                    if (type === 'change' && typeof listener === 'function') {
                        listenersFor(query).delete(
                            listener as unknown as ChangeListener,
                        );
                    }
                },
            ),
            dispatchEvent: vi.fn(),
        })),
    });
}

export function setSystemPrefersDark(matches: boolean): void {
    matchMediaState.set(SYSTEM_DARK_QUERY, matches);

    const event = {
        matches,
        media: SYSTEM_DARK_QUERY,
    } as MediaQueryListEvent;

    listenersFor(SYSTEM_DARK_QUERY).forEach((listener) => listener(event));
}

export function clearCookies(): void {
    document.cookie.split(';').forEach((cookie) => {
        const name = cookie.split('=')[0]?.trim();

        if (name) {
            document.cookie = `${name}=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/`;
        }
    });
}

export function resetThemeState(): void {
    const themeWindow = window as Window & {
        [THEME_LISTENER_CLEANUP_KEY]?: () => void;
    };

    themeWindow[THEME_LISTENER_CLEANUP_KEY]?.();
    window.localStorage.clear();
    clearCookies();
    document.documentElement.classList.remove('dark', 'light');
    document.documentElement.removeAttribute('style');
    mockMatchMedia(false);
}

class ResizeObserverMock implements ResizeObserver {
    observe(): void {}
    unobserve(): void {}
    disconnect(): void {}
}

class IntersectionObserverMock implements IntersectionObserver {
    readonly root = null;
    readonly rootMargin = '';
    readonly thresholds = [];

    observe(): void {}
    unobserve(): void {}
    disconnect(): void {}
    takeRecords(): IntersectionObserverEntry[] {
        return [];
    }
}

if (typeof globalThis.ResizeObserver === 'undefined') {
    globalThis.ResizeObserver = ResizeObserverMock;
}

if (typeof globalThis.IntersectionObserver === 'undefined') {
    globalThis.IntersectionObserver = IntersectionObserverMock;
}

if (typeof Element.prototype.scrollIntoView !== 'function') {
    Element.prototype.scrollIntoView = vi.fn();
}

mockMatchMedia(false);

afterEach(() => {
    cleanup();
    resetThemeState();
});
