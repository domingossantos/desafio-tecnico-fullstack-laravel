import { api, query, ApiError, money, toCents, fromCents, date, protocol } from '../api';

const emptyExpense = () => ({
    id: null,
    category: '',
    description: '',
    expense_date: '',
    amount: '',
    receipt_number: '',
    notes: '',
});

/**
 * Wizard de 3 etapas (RF02).
 *  - O rascunho vive no banco: criado na etapa 1, despesas salvas uma a uma na etapa 2.
 *  - Ao avançar, o servidor valida a etapa (POST /reimbursements/{id}/steps/{n}).
 *  - Ao sair e voltar, o rascunho é retomado (GET) de onde parou.
 *  - O envio é bloqueado enquanto a requisição está em andamento (sem envio duplo).
 */
export default ({ id = null, user }) => ({
    user,
    id,
    step: 1,
    departments: [],
    department_id: '',
    justification: '',
    expenses: [],
    form: emptyExpense(),
    showForm: false,
    errors: {},
    failure: '',
    loading: true,
    saving: false,
    submitting: false,

    async init() {
        try {
            this.departments = await api('GET', '/departments');
            if (this.id) await this.resume();
        } catch (error) {
            this.failure = error.message;
        } finally {
            this.loading = false;
        }
    },

    /** Retoma o rascunho salvo e posiciona na primeira etapa incompleta. */
    async resume() {
        const request = await api('GET', `/reimbursements/${this.id}`);
        if (request.status !== 'draft') {
            window.location.href = `/app/reimbursements/${this.id}`;

            return;
        }
        this.department_id = request.department_id ?? '';
        this.justification = request.justification ?? '';
        this.expenses = await api('GET', `/expenses${query({ reimbursement_request_id: this.id })}`);

        if (!this.department_id || !this.justification) this.step = 1;
        else if (this.expenses.length === 0) this.step = 2;
        else this.step = 3;
    },

    // ------------------------------------------------------------ navegação

    get departmentName() {
        return this.departments.find((item) => String(item.id) === String(this.department_id))?.name ?? '—';
    },

    get totalCents() {
        return this.expenses.reduce((sum, expense) => sum + toCents(expense.amount), 0);
    },

    get total() {
        return fromCents(this.totalCents);
    },

    goTo(step) {
        // só volta (ou avança até onde já foi validado); validar de novo ao avançar pelo botão
        if (step < this.step) {
            this.errors = {};
            this.failure = '';
            this.step = step;
        }
    },

    async next() {
        this.errors = {};
        this.failure = '';
        this.saving = true;
        try {
            if (this.step === 1) await this.saveIdentification();
            await this.validateStep(this.step);
            this.step += 1;
        } catch (error) {
            this.handle(error);
        } finally {
            this.saving = false;
        }
    },

    async saveAndExit() {
        this.errors = {};
        this.failure = '';
        this.saving = true;
        try {
            if (this.step === 1 || !this.id) await this.saveIdentification();
            window.location.href = '/app/reimbursements';
        } catch (error) {
            this.handle(error);
            this.saving = false;
        }
    },

    async validateStep(step) {
        await api('POST', `/reimbursements/${this.id}/steps/${step}`);
    },

    // ------------------------------------------------------------ etapa 1

    async saveIdentification() {
        const body = {
            department_id: this.department_id === '' ? null : Number(this.department_id),
            justification: this.justification === '' ? null : this.justification,
        };

        if (this.id) {
            await api('PUT', `/reimbursements/${this.id}`, body);
        } else {
            const created = await api('POST', '/reimbursements', body);
            this.id = created.id;
            // a URL passa a apontar para o rascunho: recarregar a página retoma de onde parou
            window.history.replaceState({}, '', `/app/reimbursements/${this.id}/wizard`);
        }
    },

    // ------------------------------------------------------------ etapa 2

    newExpense() {
        this.form = emptyExpense();
        this.errors = {};
        this.failure = '';
        this.showForm = true;
    },

    editExpense(expense) {
        this.form = {
            ...emptyExpense(),
            ...expense,
            expense_date: String(expense.expense_date).slice(0, 10),
            notes: expense.notes ?? '',
        };
        this.errors = {};
        this.failure = '';
        this.showForm = true;
    },

    cancelExpense() {
        this.showForm = false;
        this.errors = {};
    },

    async saveExpense() {
        this.errors = {};
        this.failure = '';
        this.saving = true;
        try {
            const body = {
                category: this.form.category,
                description: this.form.description,
                expense_date: this.form.expense_date,
                amount: String(this.form.amount).replace(',', '.'),
                receipt_number: this.form.receipt_number,
                notes: this.form.notes === '' ? null : this.form.notes,
            };

            if (this.form.id) {
                const updated = await api('PUT', `/expenses/${this.form.id}`, body);
                this.expenses = this.expenses.map((item) => (item.id === updated.id ? updated : item));
            } else {
                const created = await api('POST', '/expenses', { reimbursement_request_id: this.id, ...body });
                this.expenses.push(created);
            }
            this.showForm = false;
        } catch (error) {
            this.handle(error);
        } finally {
            this.saving = false;
        }
    },

    async removeExpense(expense) {
        if (!window.confirm('Remover esta despesa?')) return;
        this.failure = '';
        try {
            await api('DELETE', `/expenses/${expense.id}`);
            this.expenses = this.expenses.filter((item) => item.id !== expense.id);
        } catch (error) {
            this.handle(error);
        }
    },

    // ------------------------------------------------------------ etapa 3

    async submit() {
        if (this.submitting) return; // bloqueia clique duplo
        this.submitting = true;
        this.errors = {};
        this.failure = '';
        try {
            await api('POST', `/reimbursements/${this.id}/submit`);
            window.location.href = `/app/reimbursements/${this.id}`; // acompanha o processamento
        } catch (error) {
            this.handle(error);
            if (error.status === 409) {
                window.location.href = `/app/reimbursements/${this.id}`; // já enviada
                return;
            }
            this.submitting = false;
        }
    },

    // ------------------------------------------------------------ erros

    handle(error) {
        if (error instanceof ApiError && error.status === 422) {
            this.errors = error.errors;
            // erro de uma etapa anterior (ex.: ao enviar): leva o usuário até ele
            if (this.step === 3) {
                if (this.errors.department_id || this.errors.justification) this.step = 1;
                else if (Object.keys(this.errors).some((key) => key.startsWith('expenses'))) this.step = 2;
            }
            this.failure = 'Corrija os campos destacados.';
        } else if (error instanceof ApiError && error.status === 409) {
            this.failure = error.message;
        } else {
            this.failure = error.message;
        }
    },

    error(field) {
        return this.errors?.[field]?.[0] ?? null;
    },

    /** Mensagens do envio que não pertencem a um campo (ex.: "pelo menos uma despesa"). */
    get expensesError() {
        return this.error('expenses') ?? Object.entries(this.errors).find(([key]) => key.startsWith('expenses.'))?.[1]?.[0] ?? null;
    },

    money,
    date,
    protocol,
});
