import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

describe('primitivas visuais', () => {
    it('Button aplica variante, dispara clique e respeita disabled', async () => {
        const user = userEvent.setup();
        const onClick = vi.fn();
        const { rerender } = render(<Button onClick={onClick}>Salvar</Button>);

        const button = screen.getByRole('button', { name: 'Salvar' });

        expect(button).toHaveAttribute('data-slot', 'button');
        expect(button).toHaveClass('bg-primary');

        await user.click(button);

        expect(onClick).toHaveBeenCalledTimes(1);

        rerender(
            <Button variant="destructive" disabled onClick={onClick}>
                Excluir
            </Button>,
        );

        const destructive = screen.getByRole('button', { name: 'Excluir' });

        expect(destructive).toHaveClass('bg-destructive');
        expect(destructive).toBeDisabled();

        await user.click(destructive);

        expect(onClick).toHaveBeenCalledTimes(1);
    });

    it('Input associa label e expõe estados de validação e disabled', async () => {
        const user = userEvent.setup();
        const { rerender } = render(
            <>
                <Label htmlFor="amount">Valor</Label>
                <Input id="amount" aria-invalid="true" />
            </>,
        );

        const input = screen.getByLabelText('Valor');

        await user.type(input, '123,45');

        expect(input).toHaveValue('123,45');
        expect(input).toHaveAttribute('aria-invalid', 'true');
        expect(input).toHaveClass('aria-invalid:border-destructive');

        rerender(
            <>
                <Label htmlFor="amount">Valor</Label>
                <Input id="amount" disabled />
            </>,
        );

        expect(screen.getByLabelText('Valor')).toBeDisabled();
    });

    it('Alert usa role alert por padrão e aceita role status explícito', () => {
        const { rerender } = render(
            <Alert variant="success" role="status">
                <AlertTitle>Reembolso processado</AlertTitle>
                <AlertDescription>Os valores foram aprovados.</AlertDescription>
            </Alert>,
        );

        const statusAlert = screen.getByRole('status');

        expect(statusAlert).toHaveClass('bg-success-soft');
        expect(screen.getByText('Reembolso processado')).toBeInTheDocument();
        expect(
            screen.getByText('Os valores foram aprovados.'),
        ).toBeInTheDocument();

        rerender(
            <Alert variant="success">
                <AlertTitle>Sucesso padrão</AlertTitle>
            </Alert>,
        );

        expect(screen.getByRole('alert')).toHaveClass('bg-success-soft');

        rerender(
            <Alert variant="destructive">
                <AlertTitle>Erro</AlertTitle>
                <AlertDescription>Não foi possível concluir.</AlertDescription>
            </Alert>,
        );

        expect(screen.getByRole('alert')).toHaveClass('bg-destructive-soft');

        rerender(
            <Alert>
                <AlertTitle>Aviso padrão</AlertTitle>
            </Alert>,
        );

        expect(screen.getByRole('alert')).toHaveClass('bg-card');
        expect(screen.queryByRole('status')).not.toBeInTheDocument();
    });
});
