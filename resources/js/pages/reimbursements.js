import { api, query, ACTIVE_STATUSES, STATUS, money, date, dateTime, protocol } from '../api';

/** Listagem (RF06): filtros por situação e período, paginação e acompanhamento sem recarregar. */
export default () => ({
    items: [],
    page: 1,
    lastPage: 1,
    total: 0,
    status: '',
    from: '',
    to: '',
    loading: false,
    refreshing: false,
    failure: '',
    notice: '',
    timer: null,
    statuses: STATUS,

    async init() {
        await this.load();
        // polling: atualiza a cada 4s enquanto houver solicitação em andamento
        this.timer = setInterval(() => this.poll(), 4000);
    },

    destroy() {
        clearInterval(this.timer);
    },

    get hasActive() {
        return this.items.some((item) => ACTIVE_STATUSES.includes(item.status));
    },

    params(page) {
        const period = this.from || this.to
            ? [`${this.from || '1970-01-01'} 00:00:00`, `${this.to || '2999-12-31'} 23:59:59`]
            : null;

        return { perPage: 10, page, status: this.status, created_at: period };
    },

    async load(page = 1) {
        this.loading = true;
        this.failure = '';
        try {
            const result = await api('GET', `/reimbursements${query(this.params(page))}`);
            this.apply(result);
        } catch (error) {
            this.failure = error.status === 422 ? 'Filtros inválidos. Confira o período e a situação.' : error.message;
        } finally {
            this.loading = false;
        }
    },

    apply(result) {
        this.items = result.data;
        this.page = result.current_page;
        this.lastPage = result.last_page;
        this.total = result.total;
    },

    /** Atualização silenciosa (sem o indicador de carregamento da tela inteira). */
    async poll() {
        if (document.hidden || !this.hasActive || this.loading) return;
        this.refreshing = true;
        try {
            this.apply(await api('GET', `/reimbursements${query(this.params(this.page))}`));
        } catch {
            // falha de rede momentânea: tenta de novo no próximo ciclo
        } finally {
            this.refreshing = false;
        }
    },

    clearFilters() {
        this.status = '';
        this.from = '';
        this.to = '';
        this.load();
    },

    async reprocess(item) {
        this.failure = '';
        this.notice = '';
        try {
            await api('POST', `/reimbursements/${item.id}/reprocess`);
            this.notice = `Solicitação ${protocol(item.id)} enviada para reprocessamento.`;
            await this.load(this.page);
        } catch (error) {
            this.failure = error.message;
        }
    },

    async removeDraft(item) {
        if (!window.confirm(`Excluir o rascunho ${protocol(item.id)}?`)) return;
        this.failure = '';
        try {
            await api('DELETE', `/reimbursements/${item.id}`);
            await this.load(this.items.length === 1 && this.page > 1 ? this.page - 1 : this.page);
        } catch (error) {
            this.failure = error.message;
        }
    },

    label: (status) => STATUS[status] ?? status,
    money,
    date,
    dateTime,
    protocol,
});
