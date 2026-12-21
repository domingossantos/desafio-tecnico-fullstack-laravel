<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Minhas solicitações</h2>
            <a href="{{ route('pages.wizard.new') }}" wire:navigate>
                <x-primary-button type="button">Nova solicitação</x-primary-button>
            </a>
        </div>
    </x-slot>

    <div class="py-8" x-data="reimbursementsPage()">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 px-4 space-y-4">
            <div x-show="notice" x-cloak><x-alert type="success"><span x-text="notice"></span></x-alert></div>
            <div x-show="failure" x-cloak><x-alert><span x-text="failure"></span></x-alert></div>

            <form @submit.prevent="load(1)" class="bg-white shadow-sm sm:rounded-lg p-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5 items-end">
                <div>
                    <x-input-label for="status" value="Situação" />
                    <select id="status" x-model="status" class="block mt-1 w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                        <option value="">Todas</option>
                        <template x-for="(text, key) in statuses" :key="key">
                            <option :value="key" x-text="text"></option>
                        </template>
                    </select>
                </div>
                <div>
                    <x-input-label for="from" value="Criada a partir de" />
                    <x-text-input id="from" type="date" class="block mt-1 w-full" x-model="from" />
                </div>
                <div>
                    <x-input-label for="to" value="Criada até" />
                    <x-text-input id="to" type="date" class="block mt-1 w-full" x-model="to" />
                </div>
                <div class="flex gap-2 lg:col-span-2">
                    <x-primary-button type="submit">Filtrar</x-primary-button>
                    <x-secondary-button type="button" @click="clearFilters">Limpar</x-secondary-button>
                </div>
            </form>

            <div class="bg-white shadow-sm sm:rounded-lg overflow-hidden">
                <div class="px-4 py-3 border-b text-sm text-gray-500 flex justify-between items-center">
                    <span><span x-text="total"></span> solicitação(ões)</span>
                    <span class="flex items-center gap-2" x-show="loading || refreshing" x-cloak>
                        <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path></svg>
                        <span x-text="loading ? 'Carregando…' : 'Atualizando…'"></span>
                    </span>
                    <span x-show="!loading && !refreshing && hasActive" x-cloak class="text-blue-700">Acompanhando o processamento automaticamente</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-4 py-3">Protocolo</th>
                                <th class="px-4 py-3">Criada em</th>
                                <th class="px-4 py-3 text-right">Valor total</th>
                                <th class="px-4 py-3">Situação</th>
                                <th class="px-4 py-3">Concluída em</th>
                                <th class="px-4 py-3 text-right">Ações</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <template x-for="item in items" :key="item.id">
                                <tr>
                                    <td class="px-4 py-3 font-mono" x-text="'#' + protocol(item.id)"></td>
                                    <td class="px-4 py-3 whitespace-nowrap" x-text="dateTime(item.created_at)"></td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap" x-text="money(item.total_requested)"></td>
                                    <td class="px-4 py-3"><x-status-badge status="item.status" /></td>
                                    <td class="px-4 py-3 whitespace-nowrap" x-text="dateTime(item.processed_at)"></td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap space-x-2">
                                        <a :href="item.status === 'draft' ? `/app/reimbursements/${item.id}/wizard` : `/app/reimbursements/${item.id}`"
                                           class="text-indigo-600 hover:text-indigo-800 font-medium"
                                           x-text="item.status === 'draft' ? 'Continuar' : 'Detalhes'"></a>
                                        <button type="button" x-show="item.status === 'failed'" @click="reprocess(item)" class="text-amber-700 hover:text-amber-900 font-medium">Reprocessar</button>
                                        <button type="button" x-show="item.status === 'draft'" @click="removeDraft(item)" class="text-red-600 hover:text-red-800 font-medium">Excluir</button>
                                    </td>
                                </tr>
                            </template>
                            <tr x-show="!loading && items.length === 0" x-cloak>
                                <td colspan="6" class="px-4 py-8 text-center text-gray-500">Nenhuma solicitação encontrada.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="px-4 py-3 border-t flex items-center justify-between" x-show="lastPage > 1" x-cloak>
                    <x-secondary-button type="button" x-bind:disabled="page <= 1" @click="load(page - 1)">Anterior</x-secondary-button>
                    <span class="text-sm text-gray-600">Página <span x-text="page"></span> de <span x-text="lastPage"></span></span>
                    <x-secondary-button type="button" x-bind:disabled="page >= lastPage" @click="load(page + 1)">Próxima</x-secondary-button>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
