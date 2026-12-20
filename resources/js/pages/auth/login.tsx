import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useRef, useState } from 'react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import AuthLayout from '@/layouts/auth-layout';
import { validateLogin } from '@/lib/auth';
import type { LoginFieldErrors } from '@/lib/auth';
import { register } from '@/routes';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

type Props = {
    status?: string;
    canResetPassword: boolean;
    canRegister: boolean;
};

type LoginFormData = {
    email: string;
    password: string;
    remember: boolean;
};

export default function Login({
    status,
    canResetPassword,
    canRegister,
}: Props) {
    const emailRef = useRef<HTMLInputElement>(null);
    const passwordRef = useRef<HTMLInputElement>(null);
    const [clientErrors, setClientErrors] = useState<LoginFieldErrors>({});

    const { data, setData, post, processing, errors, clearErrors, reset } =
        useForm<LoginFormData>({
            email: '',
            password: '',
            remember: false,
        });

    const emailError = clientErrors.email ?? errors.email;
    const passwordError = clientErrors.password ?? errors.password;

    const clearFieldError = (field: keyof LoginFieldErrors) => {
        setClientErrors((previous) => {
            if (!(field in previous)) {
                return previous;
            }

            const next = { ...previous };
            delete next[field];

            return next;
        });
        clearErrors(field);
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (processing) {
            return;
        }

        const nextErrors = validateLogin({
            email: data.email,
            password: data.password,
        });

        setClientErrors(nextErrors);

        if (nextErrors.email || nextErrors.password) {
            clearErrors('email', 'password');

            if (nextErrors.email) {
                emailRef.current?.focus();
            } else {
                passwordRef.current?.focus();
            }

            return;
        }

        post(store.url(), {
            onSuccess: () => reset('password'),
        });
    };

    return (
        <AuthLayout
            title="Entrar na sua conta"
            description="Digite seu e-mail e senha abaixo para entrar"
        >
            <Head title="Entrar" />

            <form
                onSubmit={handleSubmit}
                noValidate
                className="flex flex-col gap-6"
            >
                <div className="grid gap-6">
                    <div className="grid gap-2">
                        <Label htmlFor="email">Endereço de e-mail</Label>
                        <Input
                            ref={emailRef}
                            id="email"
                            type="email"
                            name="email"
                            value={data.email}
                            onChange={(event) => {
                                setData('email', event.target.value);
                                clearFieldError('email');
                            }}
                            required
                            autoFocus
                            autoComplete="email"
                            placeholder="email@example.com"
                            aria-invalid={emailError ? true : undefined}
                            aria-describedby={
                                emailError ? 'login-email-error' : undefined
                            }
                        />
                        <InputError
                            id="login-email-error"
                            message={emailError}
                        />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="password">Senha</Label>
                        <PasswordInput
                            ref={passwordRef}
                            id="password"
                            name="password"
                            value={data.password}
                            onChange={(event) => {
                                setData('password', event.target.value);
                                clearFieldError('password');
                            }}
                            required
                            autoComplete="current-password"
                            placeholder="Senha"
                            aria-invalid={passwordError ? true : undefined}
                            aria-describedby={
                                passwordError
                                    ? 'login-password-error'
                                    : undefined
                            }
                        />
                        <InputError
                            id="login-password-error"
                            message={passwordError}
                        />
                        {canResetPassword && (
                            <TextLink
                                href={request()}
                                className="justify-self-end text-sm"
                            >
                                Esqueceu a senha?
                            </TextLink>
                        )}
                    </div>

                    <div className="flex items-center space-x-3">
                        <Checkbox
                            id="remember"
                            name="remember"
                            checked={data.remember}
                            onCheckedChange={(checked) =>
                                setData('remember', checked === true)
                            }
                        />
                        <Label htmlFor="remember">Lembrar de mim</Label>
                    </div>

                    <Button
                        type="submit"
                        className="mt-4 h-11 w-full"
                        disabled={processing}
                        aria-busy={processing}
                        data-test="login-button"
                    >
                        {processing && <Spinner />}
                        Entrar
                    </Button>
                </div>

                {canRegister && (
                    <div className="text-center text-sm text-muted-foreground">
                        Não tem uma conta?{' '}
                        <TextLink href={register()}>Cadastre-se</TextLink>
                    </div>
                )}
            </form>

            {status && (
                <div className="mb-4 text-center text-sm font-medium text-success-soft-foreground">
                    {status}
                </div>
            )}
        </AuthLayout>
    );
}
