import { describe, expect, it, vi } from 'vitest';
import type {
    IsCurrentOrParentUrlFn,
    IsCurrentUrlFn,
} from '@/hooks/use-current-url';

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ url: '/' }),
}));

import { isNavItemActive } from '@/hooks/use-current-url';

describe('isNavItemActive', () => {
    it('usa correspondência exata para o Painel/dashboard', () => {
        const isCurrentUrl = vi.fn<IsCurrentUrlFn>(() => false);
        const isCurrentOrParentUrl = vi.fn<IsCurrentOrParentUrlFn>(() => true);

        expect(
            isNavItemActive('/dashboard', isCurrentUrl, isCurrentOrParentUrl),
        ).toBe(false);
        expect(isCurrentUrl).toHaveBeenCalledWith('/dashboard');
        expect(isCurrentOrParentUrl).not.toHaveBeenCalled();

        isCurrentUrl.mockReturnValue(true);

        expect(
            isNavItemActive('/dashboard', isCurrentUrl, isCurrentOrParentUrl),
        ).toBe(true);
    });

    it('usa correspondência por pai apenas para rotas de Solicitações/reembolsos', () => {
        const isCurrentUrl = vi.fn<IsCurrentUrlFn>(() => false);
        const isCurrentOrParentUrl = vi.fn<IsCurrentOrParentUrlFn>(() => true);

        expect(
            isNavItemActive(
                '/reimbursement-requests',
                isCurrentUrl,
                isCurrentOrParentUrl,
            ),
        ).toBe(true);
        expect(
            isNavItemActive(
                '/reimbursement-requests/create',
                isCurrentUrl,
                isCurrentOrParentUrl,
            ),
        ).toBe(true);
        expect(isCurrentUrl).not.toHaveBeenCalled();
        expect(isCurrentOrParentUrl).toHaveBeenCalledTimes(2);
    });
});
