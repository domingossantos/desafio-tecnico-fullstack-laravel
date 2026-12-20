const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

export type LoginCredentials = {
    email: string;
    password: string;
};

export type LoginFieldErrors = Partial<Record<keyof LoginCredentials, string>>;

export function validateLogin(credentials: LoginCredentials): LoginFieldErrors {
    const errors: LoginFieldErrors = {};
    const email = credentials.email.trim();

    if (email === '') {
        errors.email = 'O campo e-mail é obrigatório.';
    } else if (!EMAIL_PATTERN.test(email)) {
        errors.email = 'O campo e-mail deve ser um endereço de e-mail válido.';
    }

    if (credentials.password === '') {
        errors.password = 'O campo senha é obrigatório.';
    }

    return errors;
}
