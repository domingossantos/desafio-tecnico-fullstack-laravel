import type {
    ReimbursementExpenseFormData,
    SelectOption,
} from '@/types/reimbursement';

const BR_DATE_PATTERN = /^\d{4}-\d{2}-\d{2}$/;
const BR_DATE_MASK_PATTERN = /^\d{2}\/\d{2}\/\d{4}$/;
const CPF_MASK_PATTERN = /^\d{3}\.\d{3}\.\d{3}-\d{2}$/;
const CURRENCY_MASK_PATTERN = /^\d{1,3}(?:\.\d{3})*,\d{2}$/;
const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

export type ExpenseFormRow = ReimbursementExpenseFormData & {
    key: string;
};

export type IdentificationFormData = {
    requester_name: string;
    cpf: string;
    email: string;
    department: string;
    justification: string;
};

export type IdentificationErrors = Partial<
    Record<keyof IdentificationFormData, string>
>;

export const IDENTIFICATION_FIELDS = [
    'requester_name',
    'cpf',
    'email',
    'department',
    'justification',
] as const satisfies readonly (keyof IdentificationFormData)[];

export type ValidationScope = 'identification' | 'expenses' | 'all';

export function isExpenseErrorKey(key: string): boolean {
    return key === 'expenses' || key.startsWith('expenses.');
}

export function hasErrorsInValidationScope(
    errors: Record<string, string | undefined>,
    scope: ValidationScope,
): boolean {
    if (scope === 'all') {
        return Object.values(errors).some((message) => Boolean(message));
    }

    if (scope === 'identification') {
        return IDENTIFICATION_FIELDS.some((field) => Boolean(errors[field]));
    }

    return Object.keys(errors).some(
        (key) => Boolean(errors[key]) && isExpenseErrorKey(key),
    );
}

export function getExpenseErrorKeys(errors: Record<string, unknown>): string[] {
    return Object.keys(errors).filter(isExpenseErrorKey);
}

export const ACTION_ERROR_FALLBACK =
    'Não foi possível concluir a ação. Verifique os campos destacados e tente novamente.';

export const WIZARD_STEP_COUNT = 3;

export function normalizeWizardStep(value: unknown): number {
    const numeric = typeof value === 'number' ? value : Number(value);

    if (
        !Number.isInteger(numeric) ||
        numeric < 1 ||
        numeric > WIZARD_STEP_COUNT
    ) {
        return 1;
    }

    return numeric;
}

/**
 * Atualiza o parâmetro `step` (1 a 3) preservando os demais parâmetros e o hash.
 */
export function withWizardStep(url: string, step: number): string {
    const hashIndex = url.indexOf('#');
    const hash = hashIndex >= 0 ? url.slice(hashIndex) : '';
    const withoutHash = hashIndex >= 0 ? url.slice(0, hashIndex) : url;
    const queryIndex = withoutHash.indexOf('?');
    const base =
        queryIndex >= 0 ? withoutHash.slice(0, queryIndex) : withoutHash;
    const query = queryIndex >= 0 ? withoutHash.slice(queryIndex + 1) : '';
    const params = new URLSearchParams(query);

    params.set('step', String(normalizeWizardStep(step)));

    return `${base}?${params.toString()}${hash}`;
}

export function resolveActionError(
    errors: Record<string, string | undefined>,
): string | null {
    const hasErrors = Object.keys(errors).some((key) => Boolean(errors[key]));

    if (!hasErrors) {
        return null;
    }

    return errors.status || errors.message || ACTION_ERROR_FALLBACK;
}

export function isValidIsoDate(value: string): boolean {
    if (!BR_DATE_PATTERN.test(value)) {
        return false;
    }

    const [year, month, day] = value.split('-').map(Number);
    const date = new Date(Date.UTC(year, month - 1, day));

    return (
        date.getUTCFullYear() === year &&
        date.getUTCMonth() === month - 1 &&
        date.getUTCDate() === day
    );
}

export type ExpenseErrors = Partial<
    Record<keyof ReimbursementExpenseFormData, string>
>;

export type ExpenseValidationResult = {
    errors: ExpenseErrors;
    amountCents: number | null;
};

/**
 * Converte um texto monetário brasileiro positivo em centavos inteiros,
 * reutilizando a mesma semântica da regra Money do backend (sem float).
 */
export function parseBrlToCents(value: string): number | null {
    const normalized = value
        .trim()
        .replace(/^R\$\s*/i, '')
        .trim();

    if (
        normalized === '' ||
        (normalized.includes('.') && !normalized.includes(',')) ||
        !/^(?:\d{1,3}(?:\.\d{3})+|\d+)(?:,\d{1,2})?$/.test(normalized)
    ) {
        return null;
    }

    const [reais, decimals = ''] = normalized.split(',');
    const reaisDigits = reais.replace(/\./g, '').replace(/^0+/, '') || '0';
    const centsDigits =
        (reaisDigits + decimals.padEnd(2, '0')).replace(/^0+/, '') || '0';
    const cents = Number(centsDigits);

    if (!Number.isSafeInteger(cents)) {
        return null;
    }

    return cents;
}

export function formatCurrencyInput(value: string): string {
    const digits = value.replace(/\D/g, '');

    if (digits === '') {
        return '';
    }

    const padded = digits.padStart(3, '0');
    const reais = padded
        .slice(0, -2)
        .replace(/^0+(?=\d)/, '')
        .replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    const decimals = padded.slice(-2);

    return `${reais || '0'},${decimals}`;
}

export function formatDateInput(value: string): string {
    const digits = value.replace(/\D/g, '').slice(0, 8);

    if (digits.length <= 2) {
        return digits;
    }

    if (digits.length <= 4) {
        return `${digits.slice(0, 2)}/${digits.slice(2)}`;
    }

    return `${digits.slice(0, 2)}/${digits.slice(2, 4)}/${digits.slice(4)}`;
}

export function brDateToIso(value: string): string | null {
    if (!BR_DATE_MASK_PATTERN.test(value)) {
        return null;
    }

    const [day, month, year] = value.split('/');

    if (!isValidIsoDate(`${year}-${month}-${day}`)) {
        return null;
    }

    return `${year}-${month}-${day}`;
}

export function isoToBrDate(value: string | null | undefined): string {
    if (!value || !isValidIsoDate(value)) {
        return '';
    }

    const [year, month, day] = value.split('-');

    return `${day}/${month}/${year}`;
}

export function formatCpfInput(value: string): string {
    const digits = value.replace(/\D/g, '').slice(0, 11);

    if (digits.length <= 3) {
        return digits;
    }

    if (digits.length <= 6) {
        return `${digits.slice(0, 3)}.${digits.slice(3)}`;
    }

    if (digits.length <= 9) {
        return `${digits.slice(0, 3)}.${digits.slice(3, 6)}.${digits.slice(6)}`;
    }

    return `${digits.slice(0, 3)}.${digits.slice(3, 6)}.${digits.slice(6, 9)}-${digits.slice(9)}`;
}

export function isValidCpf(value: string): boolean {
    const digits = value.replace(/\D/g, '');

    if (digits.length !== 11 || /^(\d)\1{10}$/.test(digits)) {
        return false;
    }

    const calculateDigit = (length: number): number => {
        let sum = 0;

        for (let index = 0; index < length; index += 1) {
            sum += Number(digits[index]) * (length + 1 - index);
        }

        const remainder = (sum * 10) % 11;

        return remainder === 10 ? 0 : remainder;
    };

    return (
        calculateDigit(9) === Number(digits[9]) &&
        calculateDigit(10) === Number(digits[10])
    );
}

export function isValidEmail(value: string): boolean {
    return EMAIL_PATTERN.test(value.trim());
}

export function validateIdentification(
    data: IdentificationFormData,
): IdentificationErrors {
    const errors: IdentificationErrors = {};

    if (data.requester_name.trim() === '') {
        errors.requester_name = 'O campo nome do solicitante é obrigatório.';
    } else if (data.requester_name.length > 255) {
        errors.requester_name =
            'O campo nome do solicitante não pode ter mais de 255 caracteres.';
    }

    if (data.cpf.trim() === '') {
        errors.cpf = 'O campo CPF é obrigatório.';
    } else if (!CPF_MASK_PATTERN.test(data.cpf)) {
        errors.cpf = 'O campo CPF deve estar no formato 000.000.000-00.';
    } else if (!isValidCpf(data.cpf)) {
        errors.cpf = 'O campo CPF não é um CPF válido.';
    }

    if (data.email.trim() === '') {
        errors.email = 'O campo e-mail é obrigatório.';
    } else if (!isValidEmail(data.email)) {
        errors.email = 'O campo e-mail deve ser um endereço de e-mail válido.';
    } else if (data.email.length > 255) {
        errors.email = 'O campo e-mail não pode ter mais de 255 caracteres.';
    }

    if (data.department.trim() === '') {
        errors.department = 'O campo departamento é obrigatório.';
    } else if (data.department.length > 255) {
        errors.department =
            'O campo departamento não pode ter mais de 255 caracteres.';
    }

    if (data.justification.trim() === '') {
        errors.justification = 'O campo justificativa é obrigatório.';
    } else if (data.justification.length > 2000) {
        errors.justification =
            'O campo justificativa não pode ter mais de 2000 caracteres.';
    }

    return errors;
}

export function isExpenseRowEmpty(row: ReimbursementExpenseFormData): boolean {
    return (
        row.category.trim() === '' &&
        row.description.trim() === '' &&
        row.spent_on.trim() === '' &&
        row.amount.trim() === '' &&
        row.receipt_number.trim() === '' &&
        row.notes.trim() === ''
    );
}

export function validateExpenseRow(
    row: ReimbursementExpenseFormData,
): ExpenseValidationResult {
    const errors: ExpenseErrors = {};
    let amountCents: number | null = null;

    if (row.category.trim() === '') {
        errors.category = 'O campo categoria é obrigatório.';
    }

    if (row.description.trim() === '') {
        errors.description = 'O campo descrição é obrigatório.';
    } else if (row.description.length > 255) {
        errors.description =
            'O campo descrição não pode ter mais de 255 caracteres.';
    }

    if (row.spent_on.trim() === '') {
        errors.spent_on = 'O campo data da despesa é obrigatório.';
    } else if (!BR_DATE_MASK_PATTERN.test(row.spent_on)) {
        errors.spent_on =
            'O campo data da despesa deve estar no formato dd/mm/aaaa.';
    } else if (brDateToIso(row.spent_on) === null) {
        errors.spent_on = 'O campo data da despesa deve ser uma data válida.';
    }

    if (row.amount.trim() === '') {
        errors.amount = 'O campo valor é obrigatório.';
    } else if (!CURRENCY_MASK_PATTERN.test(row.amount)) {
        errors.amount = 'O campo valor deve estar no formato 1.234,56.';
    } else {
        const parsed = parseBrlToCents(row.amount);

        if (parsed === null) {
            errors.amount = 'O campo valor deve estar no formato 1.234,56.';
        } else if (parsed <= 0) {
            errors.amount = 'O campo valor deve ser maior que zero.';
        } else {
            amountCents = parsed;
        }
    }

    if (row.receipt_number.trim() === '') {
        errors.receipt_number = 'O campo número do comprovante é obrigatório.';
    } else if (row.receipt_number.length > 255) {
        errors.receipt_number =
            'O campo número do comprovante não pode ter mais de 255 caracteres.';
    }

    if (row.notes.length > 1000) {
        errors.notes =
            'O campo observações não pode ter mais de 1000 caracteres.';
    }

    return { errors, amountCents };
}

export function calculateTotalCents(
    rows: ReimbursementExpenseFormData[],
): number {
    return rows.reduce((total, row) => {
        if (isExpenseRowEmpty(row)) {
            return total;
        }

        const { amountCents } = validateExpenseRow(row);

        return amountCents === null ? total : total + amountCents;
    }, 0);
}

export function buildExpensePayload(
    rows: ExpenseFormRow[],
): ReimbursementExpenseFormData[] {
    return rows
        .filter((row) => !isExpenseRowEmpty(row))
        .map((row) => ({
            category: row.category,
            description: row.description,
            spent_on: brDateToIso(row.spent_on) ?? '',
            amount: row.amount,
            receipt_number: row.receipt_number,
            notes: row.notes,
        }));
}

export function formatDateBr(value: string | null | undefined): string {
    if (!value || !isValidIsoDate(value)) {
        return '—';
    }

    const [year, month, day] = value.split('-');

    return `${day}/${month}/${year}`;
}

const dateTimeFormatter = new Intl.DateTimeFormat('pt-BR', {
    timeZone: 'America/Sao_Paulo',
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
});

export function formatDateTimeBr(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    const parsed = new Date(value);

    if (Number.isNaN(parsed.getTime())) {
        return '—';
    }

    return dateTimeFormatter.format(parsed).replace(',', '');
}

export function labelForOption(
    options: SelectOption[],
    value: string | null | undefined,
): string {
    if (!value) {
        return '—';
    }

    return options.find((option) => option.value === value)?.label ?? value;
}
