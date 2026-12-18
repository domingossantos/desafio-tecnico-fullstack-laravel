/**
 * Máscaras dos campos do formulário. Dinheiro é sempre tratado como inteiro de
 * centavos (nunca float), no mesmo formato que o servidor aceita: "1.234,56".
 */

/** "52998224725" → "529.982.247-25" (formata enquanto digita). */
export function maskCpf(value: string): string {
    const digits = value.replace(/\D/g, '').slice(0, 11);

    return digits
        .replace(/^(\d{3})(\d)/, '$1.$2')
        .replace(/^(\d{3})\.(\d{3})(\d)/, '$1.$2.$3')
        .replace(/\.(\d{3})(\d{1,2})$/, '.$1-$2');
}

/** Centavos → "1.234,56". */
export function formatCents(cents: number): string {
    const digits = String(Math.max(0, Math.trunc(cents))).padStart(3, '0');
    const reais = digits.slice(0, -2).replace(/\B(?=(\d{3})+(?!\d))/g, '.');

    return `${reais},${digits.slice(-2)}`;
}

/** "1.234,56" → 123456. Texto vazio ou inválido vale 0. */
export function parseCents(value: string): number {
    const digits = value.replace(/\D/g, '');

    return digits === '' ? 0 : Number.parseInt(digits, 10);
}

/**
 * Máscara de valor: os dígitos entram pelos centavos, como em caixa eletrônico
 * ("4", "45", "459", "4590" → "0,04", "0,45", "4,59", "45,90").
 */
export function maskMoney(value: string): string {
    const digits = value.replace(/\D/g, '').replace(/^0+/, '').slice(0, 13);

    return digits === '' ? '' : formatCents(Number.parseInt(digits, 10));
}
