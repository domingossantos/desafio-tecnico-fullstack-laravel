import { describe, expect, it } from 'vitest';
import {
    ACTION_ERROR_FALLBACK,
    brDateToIso,
    buildExpensePayload,
    calculateTotalCents,
    formatCpfInput,
    formatCurrencyInput,
    formatDateBr,
    formatDateInput,
    formatDateTimeBr,
    getExpenseErrorKeys,
    hasErrorsInValidationScope,
    isExpenseRowEmpty,
    isoToBrDate,
    isValidCpf,
    isValidIsoDate,
    normalizeWizardStep,
    parseBrlToCents,
    resolveActionError,
    validateExpenseRow,
    validateIdentification,
    withWizardStep,
} from '@/lib/reimbursement';
import type { ExpenseFormRow } from '@/lib/reimbursement';

const baseRow: ExpenseFormRow = {
    key: 'row-1',
    category: 'food',
    description: 'Almoço',
    spent_on: '10/12/2026',
    amount: '150,00',
    receipt_number: 'REC-001',
    notes: '',
};

describe('parseBrlToCents', () => {
    it.each([
        ['150,00', 15000],
        ['1.234,56', 123456],
        ['1234', 123400],
        ['150,5', 15050],
        ['R$ 1.234,56', 123456],
        ['r$0,01', 1],
        ['0,00', 0],
    ])('converte %s em %i centavos sem float', (input, expected) => {
        expect(parseBrlToCents(input)).toBe(expected);
    });

    it.each([
        '',
        '   ',
        'abc',
        '1,234.56',
        '10.999',
        '150,123',
        '-10,00',
        '999999999999999999999',
    ])('rejeita o formato não positivo ou inválido %s', (input) => {
        expect(parseBrlToCents(input)).toBeNull();
    });

    it('converte valores acima do teto da regra Money para centavos inteiros', () => {
        expect(parseBrlToCents('1.000.000.000,00')).toBe(100_000_000_000);
        expect(parseBrlToCents('1.000.000.000,01')).toBe(100_000_000_001);
        expect(parseBrlToCents('99999999999999999999')).toBeNull();
    });
});

describe('etapa do wizard na query string', () => {
    it.each([
        [1, 1],
        [2, 2],
        [3, 3],
        [0, 1],
        [4, 1],
        ['2', 2],
        ['abc', 1],
        [undefined, 1],
        [null, 1],
        [2.5, 1],
    ])('normaliza %s para a etapa %i', (input, expected) => {
        expect(normalizeWizardStep(input)).toBe(expected);
    });

    it('atualiza step preservando demais parâmetros e hash', () => {
        expect(withWizardStep('/reimbursement-requests/abc/edit', 2)).toBe(
            '/reimbursement-requests/abc/edit?step=2',
        );
        expect(
            withWizardStep(
                '/reimbursement-requests/abc/edit?origem=lista&step=1#revisao',
                3,
            ),
        ).toBe('/reimbursement-requests/abc/edit?origem=lista&step=3#revisao');
        expect(
            withWizardStep(
                'http://reembolsos.test/reimbursement-requests/abc/edit?step=2',
                9,
            ),
        ).toBe('http://reembolsos.test/reimbursement-requests/abc/edit?step=1');
    });
});

describe('máscaras de entrada', () => {
    it.each([
        ['', ''],
        ['1', '0,01'],
        ['12', '0,12'],
        ['123', '1,23'],
        ['12345', '123,45'],
        ['123456', '1.234,56'],
        ['R$ 1.234,56', '1.234,56'],
        ['000', '0,00'],
    ])('formata moeda digitada %s como %s', (input, expected) => {
        expect(formatCurrencyInput(input)).toBe(expected);
    });

    it.each([
        ['', ''],
        ['1', '1'],
        ['12', '12'],
        ['123', '12/3'],
        ['3112', '31/12'],
        ['31122026', '31/12/2026'],
        ['311220269999', '31/12/2026'],
    ])('formata data digitada %s como %s', (input, expected) => {
        expect(formatDateInput(input)).toBe(expected);
    });

    it('converte data mascarada em ISO e ISO em data mascarada', () => {
        expect(brDateToIso('10/12/2026')).toBe('2026-12-10');
        expect(brDateToIso('29/02/2024')).toBe('2024-02-29');
        expect(brDateToIso('31/02/2026')).toBeNull();
        expect(brDateToIso('2026-12-10')).toBeNull();
        expect(brDateToIso('1/2/2026')).toBeNull();
        expect(isoToBrDate('2026-12-10')).toBe('10/12/2026');
        expect(isoToBrDate('2026-02-31')).toBe('');
        expect(isoToBrDate(null)).toBe('');
    });
});

describe('CPF e identificação', () => {
    it('formata CPF com máscara progressiva', () => {
        expect(formatCpfInput('52998224725')).toBe('529.982.247-25');
        expect(formatCpfInput('52998')).toBe('529.98');
        expect(formatCpfInput('52998224725999')).toBe('529.982.247-25');
    });

    it.each(['52998224725', '529.982.247-25'])(
        'valida CPF numericamente válido %s',
        (cpf) => {
            expect(isValidCpf(cpf)).toBe(true);
        },
    );

    it.each(['111.111.111-11', '529.982.247-24', '123', ''])(
        'rejeita CPF inválido %s',
        (cpf) => {
            expect(isValidCpf(cpf)).toBe(false);
        },
    );

    it('valida identificação obrigatória com mensagens pt-BR', () => {
        const errors = validateIdentification({
            requester_name: '',
            cpf: '111.111.111-11',
            email: 'invalido',
            department: '',
            justification: '',
        });

        expect(errors).toEqual({
            requester_name: 'O campo nome do solicitante é obrigatório.',
            cpf: 'O campo CPF não é um CPF válido.',
            email: 'O campo e-mail deve ser um endereço de e-mail válido.',
            department: 'O campo departamento é obrigatório.',
            justification: 'O campo justificativa é obrigatório.',
        });
    });

    it('rejeita CPF sem máscara exigindo o formato 000.000.000-00', () => {
        const errors = validateIdentification({
            requester_name: 'Maria Souza',
            cpf: '52998224725',
            email: 'maria@example.com',
            department: 'Financeiro',
            justification: 'Viagem a trabalho.',
        });

        expect(errors.cpf).toBe(
            'O campo CPF deve estar no formato 000.000.000-00.',
        );
    });

    it('aceita identificação válida', () => {
        expect(
            validateIdentification({
                requester_name: 'Maria Souza',
                cpf: '529.982.247-25',
                email: 'maria@example.com',
                department: 'Financeiro',
                justification: 'Viagem a trabalho.',
            }),
        ).toEqual({});
    });
});

describe('despesas do wizard', () => {
    it('identifica linhas totalmente vazias', () => {
        expect(
            isExpenseRowEmpty({
                category: '',
                description: '',
                spent_on: '',
                amount: '',
                receipt_number: '',
                notes: '',
            }),
        ).toBe(true);
        expect(isExpenseRowEmpty(baseRow)).toBe(false);
    });

    it('valida despesa completa e retorna centavos inteiros', () => {
        expect(validateExpenseRow(baseRow)).toEqual({
            errors: {},
            amountCents: 15000,
        });
    });

    it('rejeita campos obrigatórios ausentes e valor inválido', () => {
        const result = validateExpenseRow({
            category: '',
            description: '',
            spent_on: '',
            amount: '0,00',
            receipt_number: '',
            notes: '',
        });

        expect(result.amountCents).toBeNull();
        expect(result.errors).toEqual({
            category: 'O campo categoria é obrigatório.',
            description: 'O campo descrição é obrigatório.',
            spent_on: 'O campo data da despesa é obrigatório.',
            amount: 'O campo valor deve ser maior que zero.',
            receipt_number: 'O campo número do comprovante é obrigatório.',
        });
    });

    it.each(['1234', '150,5', '150', '1,234.56', '10.999'])(
        'rejeita valor sem a máscara canônica %s',
        (amount) => {
            const result = validateExpenseRow({ ...baseRow, amount });

            expect(result.errors.amount).toBe(
                'O campo valor deve estar no formato 1.234,56.',
            );
            expect(result.amountCents).toBeNull();
        },
    );

    it.each([
        [
            '2026-12-10',
            'O campo data da despesa deve estar no formato dd/mm/aaaa.',
        ],
        ['31/02/2026', 'O campo data da despesa deve ser uma data válida.'],
        ['29/02/2025', 'O campo data da despesa deve ser uma data válida.'],
    ])('rejeita data inválida %s com mensagem pt-BR', (spentOn, message) => {
        const result = validateExpenseRow({
            ...baseRow,
            spent_on: spentOn,
        });

        expect(result.errors.spent_on).toBe(message);
    });

    it('soma somente despesas válidas em centavos inteiros', () => {
        const rows: ExpenseFormRow[] = [
            baseRow,
            {
                ...baseRow,
                key: 'row-2',
                amount: '50,50',
                receipt_number: 'REC-002',
            },
            {
                ...baseRow,
                key: 'row-3',
                amount: 'invalido',
                receipt_number: 'REC-003',
            },
            {
                key: 'row-4',
                category: '',
                description: '',
                spent_on: '',
                amount: '',
                receipt_number: '',
                notes: '',
            },
        ];

        expect(calculateTotalCents(rows)).toBe(15000 + 5050);
    });

    it('monta payload removendo chaves locais e linhas vazias', () => {
        const rows: ExpenseFormRow[] = [
            baseRow,
            {
                key: 'vazio',
                category: '',
                description: '',
                spent_on: '',
                amount: '',
                receipt_number: '',
                notes: '',
            },
        ];

        expect(buildExpensePayload(rows)).toEqual([
            {
                category: 'food',
                description: 'Almoço',
                spent_on: '2026-12-10',
                amount: '150,00',
                receipt_number: 'REC-001',
                notes: '',
            },
        ]);
    });
});

describe('escopo de validação e erros de despesas', () => {
    it('não bloqueia identificação válida por erro de despesa de outro escopo', () => {
        const errors = {
            'expenses.row-1.amount': 'O campo valor é obrigatório.',
        };

        expect(hasErrorsInValidationScope(errors, 'identification')).toBe(
            false,
        );
        expect(hasErrorsInValidationScope(errors, 'expenses')).toBe(true);
        expect(hasErrorsInValidationScope(errors, 'all')).toBe(true);
    });

    it('não bloqueia despesas válidas por erro de identificação de outro escopo', () => {
        const errors = {
            cpf: 'O campo CPF não é um CPF válido.',
        };

        expect(hasErrorsInValidationScope(errors, 'identification')).toBe(true);
        expect(hasErrorsInValidationScope(errors, 'expenses')).toBe(false);
        expect(hasErrorsInValidationScope(errors, 'all')).toBe(true);
        expect(hasErrorsInValidationScope({}, 'all')).toBe(false);
    });

    it('lista apenas chaves de erro de despesas para limpeza/remap', () => {
        expect(
            getExpenseErrorKeys({
                cpf: 'erro de identificação',
                expenses: 'erro geral de despesas',
                'expenses.0.amount': 'valor inválido',
                'expenses.1.notes': 'observação longa',
                outro: 'mantido',
            }),
        ).toEqual(['expenses', 'expenses.0.amount', 'expenses.1.notes']);
    });
});

describe('validação real de datas e erros de ação', () => {
    it.each(['2026-12-10', '2024-02-29', '2000-02-29'])(
        'aceita data existente %s',
        (value) => {
            expect(isValidIsoDate(value)).toBe(true);
        },
    );

    it.each([
        '2026-02-31',
        '2025-02-29',
        '1900-02-29',
        '2026-13-01',
        '2026-00-10',
        '2026-04-31',
        '10/12/2026',
        '',
    ])('rejeita data inexistente ou formato inválido %s', (value) => {
        expect(isValidIsoDate(value)).toBe(false);
    });

    it('validateExpenseRow exige data mascarada e existente', () => {
        const isoResult = validateExpenseRow({
            ...baseRow,
            spent_on: '2026-12-10',
        });
        const impossibleResult = validateExpenseRow({
            ...baseRow,
            spent_on: '31/02/2026',
        });

        expect(isoResult.errors.spent_on).toBe(
            'O campo data da despesa deve estar no formato dd/mm/aaaa.',
        );
        expect(impossibleResult.errors.spent_on).toBe(
            'O campo data da despesa deve ser uma data válida.',
        );
    });

    it('resolveActionError prioriza status/message e usa fallback', () => {
        expect(resolveActionError({})).toBeNull();
        expect(resolveActionError({ status: 'Já enviada.' })).toBe(
            'Já enviada.',
        );
        expect(resolveActionError({ message: 'Falha geral.' })).toBe(
            'Falha geral.',
        );
        expect(
            resolveActionError({ 'expenses.0.amount': 'Erro de campo.' }),
        ).toBe(ACTION_ERROR_FALLBACK);
    });
});

describe('formatação de datas', () => {
    it('formata datas Y-m-d sem deslocamento de fuso', () => {
        expect(formatDateBr('2026-12-05')).toBe('05/12/2026');
        expect(formatDateBr('2024-02-29')).toBe('29/02/2024');
        expect(formatDateBr('2026-02-31')).toBe('—');
        expect(formatDateBr(null)).toBe('—');
        expect(formatDateBr('05/12/2026')).toBe('—');
    });

    it('formata timestamps ISO no fuso America/Sao_Paulo', () => {
        expect(formatDateTimeBr('2026-12-01T12:00:00Z')).toContain(
            '01/12/2026',
        );
        expect(formatDateTimeBr('2026-12-01T12:00:00Z')).toContain('09:00');
        expect(formatDateTimeBr(null)).toBe('—');
        expect(formatDateTimeBr('invalido')).toBe('—');
    });
});
