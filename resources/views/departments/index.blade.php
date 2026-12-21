<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Departamentos</h2>
    </x-slot>

    <div class="py-8" x-data="departmentsPage()">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8 space-y-4 px-4">
            <div x-show="message" x-cloak><x-alert type="success"><span x-text="message"></span></x-alert></div>
            <div x-show="failure" x-cloak><x-alert><span x-text="failure"></span></x-alert></div>

            <form @submit.prevent="save" class="bg-white shadow-sm sm:rounded-lg p-4 sm:p-6 space-y-3" novalidate>
                <h3 class="font-medium text-gray-900" x-text="editingId ? 'Editar departamento' : 'Novo departamento'"></h3>
                <div class="flex flex-col sm:flex-row gap-3 sm:items-start">
                    <div class="flex-1">
                        <x-input-label for="name" value="Nome" />
                        <x-text-input id="name" type="text" class="block mt-1 w-full" x-model="name" maxlength="255" />
                        <p class="mt-2 text-sm text-red-600" x-show="error('name')" x-text="error('name')"></p>
                    </div>
                    <div class="flex gap-2 sm:mt-6">
                        <x-primary-button type="submit" x-bind:disabled="saving">
                            <span x-text="saving ? 'Salvando…' : (editingId ? 'Atualizar' : 'Adicionar')"></span>
                        </x-primary-button>
                        <x-secondary-button type="button" x-show="editingId" x-cloak @click="cancel">Cancelar</x-secondary-button>
                    </div>
                </div>
            </form>

            <div class="bg-white shadow-sm sm:rounded-lg overflow-hidden">
                <div class="px-4 py-3 border-b text-sm text-gray-500 flex justify-between">
                    <span><span x-text="total"></span> departamento(s)</span>
                    <span x-show="loading" x-cloak>Carregando…</span>
                </div>
                <ul class="divide-y">
                    <template x-for="item in items" :key="item.id">
                        <li class="flex items-center justify-between gap-3 px-4 py-3">
                            <span class="text-gray-900 break-words min-w-0" x-text="item.name"></span>
                            <span class="flex gap-2 shrink-0">
                                <x-secondary-button type="button" @click="edit(item)">Editar</x-secondary-button>
                                <x-danger-button type="button" @click="remove(item)">Excluir</x-danger-button>
                            </span>
                        </li>
                    </template>
                    <li class="px-4 py-6 text-center text-gray-500" x-show="!loading && items.length === 0" x-cloak>
                        Nenhum departamento cadastrado.
                    </li>
                </ul>
                <div class="px-4 py-3 border-t flex items-center justify-between" x-show="lastPage > 1" x-cloak>
                    <x-secondary-button type="button" x-bind:disabled="page <= 1" @click="load(page - 1)">Anterior</x-secondary-button>
                    <span class="text-sm text-gray-600">Página <span x-text="page"></span> de <span x-text="lastPage"></span></span>
                    <x-secondary-button type="button" x-bind:disabled="page >= lastPage" @click="load(page + 1)">Próxima</x-secondary-button>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
