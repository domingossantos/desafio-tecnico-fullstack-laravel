import { api, query, ApiError } from '../api';

/** Tela de departamentos: lista paginada + criar, editar e excluir. */
export default () => ({
    items: [],
    page: 1,
    lastPage: 1,
    total: 0,
    loading: false,
    saving: false,
    editingId: null,
    name: '',
    errors: {},
    message: '',
    failure: '',

    async init() {
        await this.load();
    },

    async load(page = this.page) {
        this.loading = true;
        this.failure = '';
        try {
            const result = await api('GET', `/departments${query({ perPage: 8, page })}`);
            this.items = result.data;
            this.page = result.current_page;
            this.lastPage = result.last_page;
            this.total = result.total;
        } catch (error) {
            this.failure = error.message;
        } finally {
            this.loading = false;
        }
    },

    edit(item) {
        this.editingId = item.id;
        this.name = item.name;
        this.errors = {};
        this.message = '';
    },

    cancel() {
        this.editingId = null;
        this.name = '';
        this.errors = {};
    },

    async save() {
        this.saving = true;
        this.errors = {};
        this.message = '';
        this.failure = '';
        const wasEditing = this.editingId !== null;
        try {
            if (wasEditing) {
                await api('PUT', `/departments/${this.editingId}`, { name: this.name });
                this.message = 'Departamento atualizado.';
            } else {
                await api('POST', '/departments', { name: this.name });
                this.message = 'Departamento criado.';
            }
            this.cancel();
            await this.load(wasEditing ? this.page : 1);
        } catch (error) {
            if (error instanceof ApiError && error.status === 422) {
                this.errors = error.errors;
            } else {
                this.failure = error.message;
            }
        } finally {
            this.saving = false;
        }
    },

    async remove(item) {
        if (!window.confirm(`Excluir o departamento "${item.name}"?`)) return;
        this.message = '';
        this.failure = '';
        try {
            await api('DELETE', `/departments/${item.id}`);
            this.message = 'Departamento excluído.';
            await this.load(this.items.length === 1 && this.page > 1 ? this.page - 1 : this.page);
        } catch (error) {
            this.failure = error.message; // ex.: 409 "em uso por solicitações"
        }
    },

    error(field) {
        return this.errors?.[field]?.[0] ?? null;
    },
});
