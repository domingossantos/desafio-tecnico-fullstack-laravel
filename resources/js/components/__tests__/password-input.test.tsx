import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import PasswordInput from '@/components/password-input';

describe('PasswordInput', () => {
    it('alterna a visibilidade com nome acessível estável e aria-pressed', async () => {
        const user = userEvent.setup();

        render(<PasswordInput aria-label="Senha" />);

        const input = screen.getByLabelText('Senha');
        const toggle = screen.getByRole('button', { name: 'Mostrar senha' });

        expect(input).toHaveAttribute('type', 'password');
        expect(toggle).toHaveAttribute('aria-pressed', 'false');

        await user.click(toggle);

        expect(input).toHaveAttribute('type', 'text');
        expect(toggle).toHaveAttribute('aria-pressed', 'true');
        expect(toggle).toHaveAccessibleName('Mostrar senha');

        await user.click(toggle);

        expect(input).toHaveAttribute('type', 'password');
        expect(toggle).toHaveAttribute('aria-pressed', 'false');
    });
});
