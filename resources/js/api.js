/**
 * Cliente das rotas JSON do back-end (list, create, update, delete...).
 * Sempre pede JSON, envia o CSRF e devolve os erros de validação (422) em `error.errors`.
 */
export async function api(method, url, body) {
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
        },
        body: body === undefined ? undefined : JSON.stringify(body),
    });

    // sessão expirada: volta para o login
    if (response.status === 401 || response.status === 419) {
        window.location.href = '/login';
        throw new ApiError(response.status, 'Sessão expirada.', {});
    }

    let data = null;
    if (response.status !== 204) {
        try {
            data = await response.json();
        } catch {
            data = null;
        }
    }

    if (!response.ok) {
        throw new ApiError(response.status, data?.message ?? 'Não foi possível concluir a operação.', data?.errors ?? {});
    }

    return data;
}

export class ApiError extends Error {
    constructor(status, message, errors) {
        super(message);
        this.status = status;
        this.errors = errors; // { campo: ['mensagem', ...] }
    }
}

/** Monta a query string ignorando valores vazios (suporta arrays: created_at[]=...). */
export function query(params) {
    const search = new URLSearchParams();
    Object.entries(params).forEach(([key, value]) => {
        if (value === null || value === undefined || value === '') return;
        if (Array.isArray(value)) {
            value.forEach((item) => search.append(`${key}[]`, item));
        } else {
            search.append(key, value);
        }
    });
    const text = search.toString();

    return text ? `?${text}` : '';
}

// ---------------------------------------------------------------- formatação

const BRL = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });

export function money(value) {
    return BRL.format(Number(value ?? 0));
}

/** "150.50" | "150,50" | 150.5 -> 15050 (centavos inteiros; evita erro de ponto flutuante). */
export function toCents(value) {
    const text = String(value ?? '').trim().replace(',', '.');
    if (!/^\d+(\.\d{1,2})?$/.test(text)) return 0;
    const [reais, centavos = ''] = text.split('.');

    return Number(reais) * 100 + Number(centavos.padEnd(2, '0'));
}

export function fromCents(cents) {
    return (cents / 100).toFixed(2);
}

export function date(value) {
    if (!value) return '—';
    const text = String(value).slice(0, 10); // evita deslocamento de fuso
    const [year, month, day] = text.split('-');

    return `${day}/${month}/${year}`;
}

export function dateTime(value) {
    if (!value) return '—';

    return new Date(value).toLocaleString('pt-BR');
}

export function protocol(id) {
    return String(id).padStart(6, '0');
}

export const STATUS = {
    draft: 'Rascunho',
    pending: 'Aguardando processamento',
    processing: 'Processando',
    processed: 'Processada',
    failed: 'Falha',
};

export const EXPENSE_STATUS = { pending: 'Pendente', approved: 'Aprovada', rejected: 'Reprovada' };

export const REASONS = {
    amount_exceeded: 'Valor superior a R$ 500,00',
    future_date: 'Data posterior à data do processamento',
    duplicate_receipt: 'Número de comprovante repetido na solicitação',
};

export const ACTIVE_STATUSES = ['pending', 'processing'];

/** Primeira mensagem de erro de um campo (ou null). */
export function firstError(errors, field) {
    return errors?.[field]?.[0] ?? null;
}
