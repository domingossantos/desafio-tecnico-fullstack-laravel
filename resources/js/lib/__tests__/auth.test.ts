import { describe, expect, it } from 'vitest';
import { validateLogin } from '@/lib/auth';

describe('validateLogin', () => {
    it('exige e-mail e senha com mensagens pt-BR', () => {
        expect(validateLogin({ email: '', password: '' })).toEqual({
            email: 'O campo e-mail é obrigatório.',
            password: 'O campo senha é obrigatório.',
        });

        expect(validateLogin({ email: '   ', password: '' })).toEqual({
            email: 'O campo e-mail é obrigatório.',
            password: 'O campo senha é obrigatório.',
        });
    });

    it('valida formato do e-mail mantendo a senha obrigatória', () => {
        expect(
            validateLogin({ email: 'email-invalido', password: '' }),
        ).toEqual({
            email: 'O campo e-mail deve ser um endereço de e-mail válido.',
            password: 'O campo senha é obrigatório.',
        });
    });

    it('aceita credenciais preenchidas para envio ao servidor', () => {
        expect(
            validateLogin({
                email: 'demo@example.com',
                password: 'password',
            }),
        ).toEqual({});
    });
});
