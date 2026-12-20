import { render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

let flashState: { status?: string | null; error?: string | null } = {};

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({
        props: {
            flash: flashState,
        },
    }),
}));

import { FlashMessage } from '@/components/flash-message';

describe('FlashMessage', () => {
    beforeEach(() => {
        flashState = {};
    });

    it('não renderiza nada sem mensagens', () => {
        const { container } = render(<FlashMessage />);

        expect(container).toBeEmptyDOMElement();
    });

    it('exibe mensagem de sucesso em região de status', () => {
        flashState = { status: 'Rascunho salvo com sucesso.' };

        render(<FlashMessage />);

        expect(screen.getByRole('status')).toHaveTextContent(
            'Rascunho salvo com sucesso.',
        );
        expect(screen.getByText('Sucesso')).toBeInTheDocument();
    });

    it('exibe mensagem de erro em região de alerta', () => {
        flashState = { error: 'Não foi possível concluir.' };

        render(<FlashMessage />);

        expect(screen.getByRole('alert')).toHaveTextContent(
            'Não foi possível concluir.',
        );
    });
});
