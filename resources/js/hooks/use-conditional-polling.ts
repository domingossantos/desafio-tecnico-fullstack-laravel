import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

type Options = {
    only?: string[];
    intervalMs?: number;
};

export type ConditionalPollingState = {
    isPolling: boolean;
    lastUpdatedAt: Date | null;
};

export function useConditionalPolling(
    active: boolean,
    { only, intervalMs = 5000 }: Options = {},
): ConditionalPollingState {
    const [isVisible, setIsVisible] = useState<boolean>(() => {
        if (typeof document === 'undefined') {
            return true;
        }

        return !document.hidden;
    });
    const [lastUpdatedAt, setLastUpdatedAt] = useState<Date | null>(null);
    const inFlight = useRef(false);
    const pollingRef = useRef(false);
    const onlyKey = only?.join(',') ?? '';
    const hasOnly = only !== undefined;

    useEffect(() => {
        pollingRef.current = active && isVisible;

        return () => {
            pollingRef.current = false;
        };
    }, [active, isVisible]);

    useEffect(() => {
        if (typeof document === 'undefined') {
            return;
        }

        const handleVisibilityChange = () => {
            setIsVisible(!document.hidden);
        };

        handleVisibilityChange();
        document.addEventListener('visibilitychange', handleVisibilityChange);

        return () => {
            document.removeEventListener(
                'visibilitychange',
                handleVisibilityChange,
            );
        };
    }, []);

    useEffect(() => {
        if (!active || !isVisible) {
            return;
        }

        const intervalId = window.setInterval(() => {
            if (document.hidden || inFlight.current) {
                return;
            }

            let onlyValues: string[] | undefined;

            if (hasOnly) {
                onlyValues = onlyKey === '' ? [] : onlyKey.split(',');
            }

            const finishReload = () => {
                inFlight.current = false;
            };

            inFlight.current = true;

            router.reload({
                only: onlyValues,
                onSuccess: () => {
                    if (pollingRef.current && !document.hidden) {
                        setLastUpdatedAt(new Date());
                    }
                },
                onFinish: finishReload,
                onError: finishReload,
                onCancel: finishReload,
            });
        }, intervalMs);

        return () => {
            window.clearInterval(intervalId);
            setLastUpdatedAt(null);
        };
    }, [active, isVisible, intervalMs, onlyKey, hasOnly]);

    return {
        isPolling: active && isVisible,
        lastUpdatedAt,
    };
}

export default useConditionalPolling;
