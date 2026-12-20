import { act, renderHook } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

type ReloadOptionsMock = {
    only?: string[];
    onSuccess?: () => void;
    onFinish?: () => void;
    onError?: () => void;
    onCancel?: () => void;
};

let deferReload = false;
let pendingReloadOptions: ReloadOptionsMock | null = null;

const reloadMock = vi.fn((options?: ReloadOptionsMock) => {
    if (deferReload) {
        pendingReloadOptions = options ?? null;

        return;
    }

    options?.onSuccess?.();
    options?.onFinish?.();
});

vi.mock('@inertiajs/react', () => ({
    router: {
        reload: (options?: ReloadOptionsMock) => reloadMock(options),
    },
}));

import { useConditionalPolling } from '@/hooks/use-conditional-polling';

function setDocumentHidden(hidden: boolean): void {
    Object.defineProperty(document, 'hidden', {
        configurable: true,
        value: hidden,
    });
}

describe('useConditionalPolling', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        reloadMock.mockClear();
        deferReload = false;
        pendingReloadOptions = null;
        setDocumentHidden(false);
    });

    afterEach(() => {
        vi.useRealTimers();
        setDocumentHidden(false);
    });

    it('não recarrega quando não há pendências e reporta isPolling falso', () => {
        const { result } = renderHook(() =>
            useConditionalPolling(false, {
                only: ['requests'],
                intervalMs: 1000,
            }),
        );

        act(() => {
            vi.advanceTimersByTime(5000);
        });

        expect(result.current.isPolling).toBe(false);
        expect(reloadMock).not.toHaveBeenCalled();
    });

    it('recarrega somente os props indicados periodicamente enquanto ativo e visível', () => {
        const { result, unmount } = renderHook(() =>
            useConditionalPolling(true, {
                only: ['request'],
                intervalMs: 1000,
            }),
        );

        expect(result.current.isPolling).toBe(true);
        expect(result.current.lastUpdatedAt).toBeNull();

        act(() => {
            vi.advanceTimersByTime(2000);
        });

        expect(reloadMock).toHaveBeenCalledTimes(2);
        expect(reloadMock).toHaveBeenLastCalledWith(
            expect.objectContaining({
                only: ['request'],
                onSuccess: expect.any(Function),
            }),
        );
        expect(result.current.lastUpdatedAt).toBeInstanceOf(Date);

        unmount();

        act(() => {
            vi.advanceTimersByTime(3000);
        });

        expect(reloadMock).toHaveBeenCalledTimes(2);
    });

    it('não reinicia o intervalo quando apenas a referência de only muda com o mesmo conteúdo', () => {
        const { rerender } = renderHook(
            ({ only }: { only: string[] }) =>
                useConditionalPolling(true, { only, intervalMs: 1000 }),
            { initialProps: { only: ['request'] } },
        );

        act(() => {
            vi.advanceTimersByTime(600);
        });

        expect(reloadMock).not.toHaveBeenCalled();

        rerender({ only: ['request'] });

        act(() => {
            vi.advanceTimersByTime(400);
        });

        expect(reloadMock).toHaveBeenCalledTimes(1);
        expect(reloadMock).toHaveBeenLastCalledWith(
            expect.objectContaining({ only: ['request'] }),
        );
    });

    it('ignora ticks durante uma visita em andamento e retoma após o onFinish', () => {
        deferReload = true;

        const { result } = renderHook(() =>
            useConditionalPolling(true, { intervalMs: 1000 }),
        );

        act(() => {
            vi.advanceTimersByTime(1000);
        });

        expect(reloadMock).toHaveBeenCalledTimes(1);
        expect(pendingReloadOptions).not.toBeNull();
        expect(result.current.lastUpdatedAt).toBeNull();

        act(() => {
            vi.advanceTimersByTime(3000);
        });

        expect(reloadMock).toHaveBeenCalledTimes(1);
        expect(result.current.lastUpdatedAt).toBeNull();

        act(() => {
            pendingReloadOptions?.onSuccess?.();
            pendingReloadOptions?.onFinish?.();
            pendingReloadOptions = null;
        });

        expect(result.current.lastUpdatedAt).toBeInstanceOf(Date);

        deferReload = false;

        act(() => {
            vi.advanceTimersByTime(1000);
        });

        expect(reloadMock).toHaveBeenCalledTimes(2);
    });

    it('não marca atualizado quando um reload em voo termina após desativar', () => {
        deferReload = true;

        const { result, rerender } = renderHook(
            ({ active }: { active: boolean }) =>
                useConditionalPolling(active, { intervalMs: 1000 }),
            { initialProps: { active: true } },
        );

        act(() => {
            vi.advanceTimersByTime(1000);
        });

        expect(reloadMock).toHaveBeenCalledTimes(1);

        rerender({ active: false });

        act(() => {
            pendingReloadOptions?.onSuccess?.();
            pendingReloadOptions?.onFinish?.();
            pendingReloadOptions = null;
        });

        expect(result.current.lastUpdatedAt).toBeNull();
        expect(result.current.isPolling).toBe(false);
    });

    it('não marca atualizado quando um reload em voo termina com a aba oculta', () => {
        deferReload = true;

        const { result } = renderHook(() =>
            useConditionalPolling(true, { intervalMs: 1000 }),
        );

        act(() => {
            vi.advanceTimersByTime(1000);
        });

        expect(reloadMock).toHaveBeenCalledTimes(1);

        setDocumentHidden(true);

        act(() => {
            document.dispatchEvent(new Event('visibilitychange'));
        });

        act(() => {
            pendingReloadOptions?.onSuccess?.();
            pendingReloadOptions?.onFinish?.();
            pendingReloadOptions = null;
        });

        expect(result.current.lastUpdatedAt).toBeNull();
        expect(result.current.isPolling).toBe(false);
    });

    it('mantém a trava inFlight ao desativar e reativar enquanto o reload não termina', () => {
        deferReload = true;

        const { rerender } = renderHook(
            ({ active }: { active: boolean }) =>
                useConditionalPolling(active, { intervalMs: 1000 }),
            { initialProps: { active: true } },
        );

        act(() => {
            vi.advanceTimersByTime(1000);
        });

        expect(reloadMock).toHaveBeenCalledTimes(1);

        rerender({ active: false });
        rerender({ active: true });

        act(() => {
            vi.advanceTimersByTime(3000);
        });

        expect(reloadMock).toHaveBeenCalledTimes(1);

        deferReload = false;

        act(() => {
            pendingReloadOptions?.onFinish?.();
            pendingReloadOptions = null;
        });

        act(() => {
            vi.advanceTimersByTime(1000);
        });

        expect(reloadMock).toHaveBeenCalledTimes(2);
    });

    it('pausa quando document.hidden é verdadeiro e retoma ao ficar visível', () => {
        const { result } = renderHook(() =>
            useConditionalPolling(true, { intervalMs: 1000 }),
        );

        setDocumentHidden(true);

        act(() => {
            document.dispatchEvent(new Event('visibilitychange'));
        });

        expect(result.current.isPolling).toBe(false);

        act(() => {
            vi.advanceTimersByTime(3000);
        });

        expect(reloadMock).not.toHaveBeenCalled();

        setDocumentHidden(false);

        act(() => {
            document.dispatchEvent(new Event('visibilitychange'));
        });

        expect(result.current.isPolling).toBe(true);

        act(() => {
            vi.advanceTimersByTime(1000);
        });

        expect(reloadMock).toHaveBeenCalledTimes(1);
    });

    it('para de recarregar quando a condição ativa deixa de ser verdadeira', () => {
        const { result, rerender } = renderHook(
            ({ active }: { active: boolean }) =>
                useConditionalPolling(active, { intervalMs: 1000 }),
            { initialProps: { active: true } },
        );

        act(() => {
            vi.advanceTimersByTime(1000);
        });

        expect(reloadMock).toHaveBeenCalledTimes(1);
        expect(result.current.lastUpdatedAt).toBeInstanceOf(Date);

        rerender({ active: false });

        expect(result.current.lastUpdatedAt).toBeNull();

        act(() => {
            vi.advanceTimersByTime(3000);
        });

        expect(reloadMock).toHaveBeenCalledTimes(1);
    });

    it('limpa lastUpdatedAt quando a aba fica oculta e ao retomar atualiza novamente', () => {
        const { result } = renderHook(() =>
            useConditionalPolling(true, { intervalMs: 1000 }),
        );

        act(() => {
            vi.advanceTimersByTime(1000);
        });

        expect(result.current.lastUpdatedAt).toBeInstanceOf(Date);

        setDocumentHidden(true);

        act(() => {
            document.dispatchEvent(new Event('visibilitychange'));
        });

        expect(result.current.isPolling).toBe(false);
        expect(result.current.lastUpdatedAt).toBeNull();

        setDocumentHidden(false);

        act(() => {
            document.dispatchEvent(new Event('visibilitychange'));
        });

        expect(result.current.isPolling).toBe(true);
        expect(result.current.lastUpdatedAt).toBeNull();

        act(() => {
            vi.advanceTimersByTime(1000);
        });

        expect(result.current.lastUpdatedAt).toBeInstanceOf(Date);
    });
});
