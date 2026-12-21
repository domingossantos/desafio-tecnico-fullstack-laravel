import { api, query, ACTIVE_STATUSES, STATUS, EXPENSE_STATUS, REASONS, money, date, dateTime, protocol } from '../api';

/** Detalhes (RF06/RF07): resultado da análise, motivos de reprovação, tentativas e reprocessamento. */
export default ({ id }) => ({
    id,
    request: null,
    expenses: [],
    department: '',
    loading: true,
    failure: '',
    notice: '',
    reprocessing: false,
    timer: null,

    async init() {
        await this.load();
        this.loading = false;
        this.timer = setInterval(() => this.poll(), 3000);
    },

    destroy() {
        clearInterval(this.timer);
    },

    get active() {
        return this.request && ACTIVE_STATUSES.includes(this.request.status);
    },

    get lastError() {
        const failed = (this.request?.attempts ?? []).filter((attempt) => attempt.status === 'failed');

        return failed.length ? failed[failed.length - 1].error_message : null;
    },

    async load() {
        try {
            this.request = await api('GET', `/reimbursements/${this.id}`);
            this.expenses = await api('GET', `/expenses${query({ reimbursement_request_id: this.id })}`);
            if (this.request.department_id && !this.department) {
                this.department = (await api('GET', `/departments/${this.request.department_id}`)).name;
            }
        } catch (error) {
            this.failure = error.message;
        }
    },

    /** Reconsulta enquanto a solicitação está em fila ou em processamento. */
    async poll() {
        if (document.hidden || !this.active) return;
        await this.load();
    },

    async reprocess() {
        this.reprocessing = true;
        this.failure = '';
        try {
            await api('POST', `/reimbursements/${this.id}/reprocess`);
            this.notice = 'Solicitação enviada para reprocessamento.';
            await this.load();
        } catch (error) {
            this.failure = error.message;
        } finally {
            this.reprocessing = false;
        }
    },

    reasons(expense) {
        return (expense.rejection_reasons ?? []).map((code) => REASONS[code] ?? code);
    },

    label: (status) => STATUS[status] ?? status,
    expenseLabel: (status) => EXPENSE_STATUS[status] ?? status,
    attemptLabel: (status) => ({ started: 'Em execução', succeeded: 'Sucesso', failed: 'Falha' }[status] ?? status),
    money,
    date,
    dateTime,
    protocol,
});
