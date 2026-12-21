export const limiteValorCentavos = 999_999_999_999;

export const formatadorMoeda = new Intl.NumberFormat('pt-BR', {
    style: 'currency',
    currency: 'BRL',
});

const formatadorDecimal = new Intl.NumberFormat('pt-BR', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

export function converterValorParaCentavos(valor: string): number | null {
    const texto = valor.trim().replace(/^R\$\s*/, '');
    const formatoBrasileiro = /^(?:\d+|\d{1,3}(?:\.\d{3})+)(?:,\d{0,2})?$/;
    const formatoDecimal = /^\d+\.\d{0,2}$/;

    if (!formatoBrasileiro.test(texto) && !formatoDecimal.test(texto)) {
        return null;
    }

    const normalizado = formatoBrasileiro.test(texto)
        ? texto.replace(/\./g, '').replace(',', '.')
        : texto;
    const [reais, fracao = ''] = normalizado.split('.');
    const centavos = Number(reais) * 100 + Number(fracao.padEnd(2, '0'));

    return Number.isSafeInteger(centavos) &&
        centavos > 0 &&
        centavos <= limiteValorCentavos
        ? centavos
        : null;
}

export function formatarValorEmReais(centavos: number): string {
    return formatadorMoeda.format(centavos / 100);
}

export function formatarValorDecimal(centavos: number): string {
    return formatadorDecimal.format(centavos / 100);
}
