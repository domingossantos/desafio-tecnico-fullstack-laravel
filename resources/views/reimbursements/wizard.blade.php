<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Nova solicitação de reembolso</h2>
    </x-slot>

    <div class="py-8" x-data="wizardPage(@js(['id' => $reimbursementId, 'user' => $applicant]))">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8 px-4 space-y-4">

            {{-- Indicador de etapas --}}
            <ol class="flex items-center gap-2 text-sm" aria-label="Etapas">
                <template x-for="(label, index) in ['Identificação', 'Despesas', 'Revisão']" :key="index">
                    <li class="flex-1">
                        <button type="button" @click="goTo(index + 1)" :disabled="index + 1 >= step"
                                class="w-full rounded-md border px-3 py-2 text-left transition"
                                :class="{
                                    'border-indigo-600 bg-indigo-50 text-indigo-800 font-semibold': step === index + 1,
                                    'border-green-300 bg-green-50 text-green-800 hover:bg-green-100': step > index + 1,
                                    'border-gray-200 bg-white text-gray-400': step < index + 1,
                                }">
                            <span class="block text-xs" x-text="'Etapa ' + (index + 1)"></span>
                            <span x-text="label"></span>
                        </button>
                    </li>
                </template>
            </ol>

            <div x-show="failure" x-cloak><x-alert><span x-text="failure"></span></x-alert></div>

            <div x-show="loading" class="bg-white shadow-sm sm:rounded-lg p-6 text-gray-500">Carregando…</div>

            <div x-show="!loading" x-cloak class="bg-white shadow-sm sm:rounded-lg p-4 sm:p-6">

                {{-- ETAPA 1: identificação --}}
                <section x-show="step === 1" class="space-y-4">
                    <h3 class="font-medium text-gray-900">Identificação</h3>
                    <p class="text-sm text-gray-500">Nome, CPF e e-mail vêm do seu cadastro.</p>

                    <div class="grid gap-4 sm:grid-cols-3">
                        <div>
                            <x-input-label value="Nome do solicitante" />
                            <p class="mt-1 rounded-md bg-gray-50 border border-gray-200 px-3 py-2 text-gray-700 break-words" x-text="user.name"></p>
                        </div>
                        <div>
                            <x-input-label value="CPF" />
                            <p class="mt-1 rounded-md bg-gray-50 border border-gray-200 px-3 py-2 text-gray-700" x-text="user.cpf"></p>
                        </div>
                        <div>
                            <x-input-label value="E-mail" />
                            <p class="mt-1 rounded-md bg-gray-50 border border-gray-200 px-3 py-2 text-gray-700 break-words" x-text="user.email"></p>
                        </div>
                    </div>

                    <div>
                        <x-input-label for="department" value="Departamento *" />
                        <select id="department" x-model="department_id" class="block mt-1 w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                            <option value="">Selecione…</option>
                            <template x-for="item in departments" :key="item.id">
                                <option :value="item.id" x-text="item.name"></option>
                            </template>
                        </select>
                        <p class="mt-2 text-sm text-red-600" x-show="error('department_id')" x-text="error('department_id')"></p>
                    </div>

                    <div>
                        <x-input-label for="justification" value="Justificativa *" />
                        <textarea id="justification" rows="4" x-model="justification" class="block mt-1 w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm"></textarea>
                        <p class="mt-2 text-sm text-red-600" x-show="error('justification')" x-text="error('justification')"></p>
                    </div>
                </section>

                {{-- ETAPA 2: despesas --}}
                <section x-show="step === 2" x-cloak class="space-y-4">
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="font-medium text-gray-900">Despesas</h3>
                        <x-primary-button type="button" x-show="!showForm" @click="newExpense">Adicionar despesa</x-primary-button>
                    </div>

                    <p class="text-xs text-gray-500">
                        Valores acima de R$ 500,00, datas futuras e comprovantes repetidos não impedem o envio:
                        essas despesas são reprovadas na análise.
                    </p>

                    <p class="text-sm text-red-600" x-show="expensesError" x-text="expensesError"></p>

                    {{-- formulário de despesa (adicionar/editar) --}}
                    <form x-show="showForm" x-cloak @submit.prevent="saveExpense" novalidate class="rounded-md border border-indigo-200 bg-indigo-50/40 p-4 space-y-3">
                        <h4 class="font-medium text-gray-800" x-text="form.id ? 'Editar despesa' : 'Nova despesa'"></h4>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <x-input-label for="category" value="Categoria *" />
                                <select id="category" x-model="form.category" class="block mt-1 w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                                    <option value="">Selecione...</option>
                                    @foreach (\App\Enums\CategoryExpenses::cases() as $category)
                                        <option value="{{ $category->value }}">{{ $category->value }}</option>
                                    @endforeach
                                </select>
                                <p class="mt-1 text-sm text-red-600" x-show="error('category')" x-text="error('category')"></p>
                            </div>
                            <div>
                                <x-input-label for="receipt" value="Número do comprovante *" />
                                <x-text-input id="receipt" type="text" class="block mt-1 w-full" x-model="form.receipt_number" maxlength="100" />
                                <p class="mt-1 text-sm text-red-600" x-show="error('receipt_number')" x-text="error('receipt_number')"></p>
                            </div>
                            <div class="sm:col-span-2">
                                <x-input-label for="description" value="Descrição *" />
                                <x-text-input id="description" type="text" class="block mt-1 w-full" x-model="form.description" maxlength="255" />
                                <p class="mt-1 text-sm text-red-600" x-show="error('description')" x-text="error('description')"></p>
                            </div>
                            <div>
                                <x-input-label for="expense_date" value="Data da despesa *" />
                                <x-text-input id="expense_date" type="date" class="block mt-1 w-full" x-model="form.expense_date" />
                                <p class="mt-1 text-sm text-red-600" x-show="error('expense_date')" x-text="error('expense_date')"></p>
                            </div>
                            <div>
                                <x-input-label for="amount" value="Valor (R$) *" />
                                <x-text-input id="amount" type="text" inputmode="decimal" placeholder="0,00" class="block mt-1 w-full" x-model="form.amount" />
                                <p class="mt-1 text-sm text-red-600" x-show="error('amount')" x-text="error('amount')"></p>
                            </div>
                            <div class="sm:col-span-2">
                                <x-input-label for="notes" value="Observações" />
                                <textarea id="notes" rows="2" x-model="form.notes" maxlength="1000" class="block mt-1 w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm"></textarea>
                                <p class="mt-1 text-sm text-red-600" x-show="error('notes')" x-text="error('notes')"></p>
                            </div>
                        </div>
                        <div class="flex gap-2">
                            <x-primary-button type="submit" x-bind:disabled="saving"><span x-text="saving ? 'Salvando…' : 'Salvar despesa'"></span></x-primary-button>
                            <x-secondary-button type="button" @click="cancelExpense">Cancelar</x-secondary-button>
                        </div>
                    </form>

                    {{-- lista de despesas --}}
                    <div class="overflow-x-auto" x-show="expenses.length > 0">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                                <tr>
                                    <th class="px-3 py-2">Categoria</th>
                                    <th class="px-3 py-2">Descrição</th>
                                    <th class="px-3 py-2">Data</th>
                                    <th class="px-3 py-2">Comprovante</th>
                                    <th class="px-3 py-2 text-right">Valor</th>
                                    <th class="px-3 py-2 text-right">Ações</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <template x-for="expense in expenses" :key="expense.id">
                                    <tr>
                                        <td class="px-3 py-2" x-text="expense.category"></td>
                                        <td class="px-3 py-2 break-words max-w-xs" x-text="expense.description"></td>
                                        <td class="px-3 py-2 whitespace-nowrap" x-text="date(expense.expense_date)"></td>
                                        <td class="px-3 py-2" x-text="expense.receipt_number"></td>
                                        <td class="px-3 py-2 text-right whitespace-nowrap" x-text="money(expense.amount)"></td>
                                        <td class="px-3 py-2 text-right whitespace-nowrap space-x-2">
                                            <button type="button" class="text-indigo-600 hover:text-indigo-800 font-medium" @click="editExpense(expense)">Editar</button>
                                            <button type="button" class="text-red-600 hover:text-red-800 font-medium" @click="removeExpense(expense)">Remover</button>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                    <p class="text-center text-gray-500 py-4" x-show="expenses.length === 0 && !showForm">Nenhuma despesa adicionada.</p>

                    <div class="flex items-center justify-between border-t pt-3">
                        <span class="text-sm text-gray-600"><span x-text="expenses.length"></span> despesa(s)</span>
                        <span class="text-lg font-semibold text-gray-900">Total: <span x-text="money(total)"></span></span>
                    </div>
                </section>

                {{-- ETAPA 3: revisão --}}
                <section x-show="step === 3" x-cloak class="space-y-5">
                    <h3 class="font-medium text-gray-900">Revisão e confirmação</h3>

                    <dl class="grid gap-3 sm:grid-cols-2 text-sm">
                        <div><dt class="text-gray-500">Solicitante</dt><dd class="text-gray-900" x-text="user.name"></dd></div>
                        <div><dt class="text-gray-500">CPF</dt><dd class="text-gray-900" x-text="user.cpf"></dd></div>
                        <div><dt class="text-gray-500">E-mail</dt><dd class="text-gray-900 break-words" x-text="user.email"></dd></div>
                        <div><dt class="text-gray-500">Departamento</dt><dd class="text-gray-900" x-text="departmentName"></dd></div>
                        <div class="sm:col-span-2"><dt class="text-gray-500">Justificativa</dt><dd class="text-gray-900 whitespace-pre-line break-words" x-text="justification"></dd></div>
                    </dl>

                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                                <tr>
                                    <th class="px-3 py-2">Categoria</th>
                                    <th class="px-3 py-2">Descrição</th>
                                    <th class="px-3 py-2">Data</th>
                                    <th class="px-3 py-2">Comprovante</th>
                                    <th class="px-3 py-2 text-right">Valor</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <template x-for="expense in expenses" :key="expense.id">
                                    <tr>
                                        <td class="px-3 py-2" x-text="expense.category"></td>
                                        <td class="px-3 py-2 break-words max-w-xs" x-text="expense.description"></td>
                                        <td class="px-3 py-2 whitespace-nowrap" x-text="date(expense.expense_date)"></td>
                                        <td class="px-3 py-2" x-text="expense.receipt_number"></td>
                                        <td class="px-3 py-2 text-right whitespace-nowrap" x-text="money(expense.amount)"></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                    <div class="flex items-center justify-between border-t pt-3">
                        <span class="text-sm text-gray-600"><span x-text="expenses.length"></span> despesa(s)</span>
                        <span class="text-lg font-semibold text-gray-900">Total solicitado: <span x-text="money(total)"></span></span>
                    </div>

                    <p class="text-sm text-gray-500">Depois de enviada, a solicitação não poderá mais ser alterada. O processamento acontece em segundo plano e você pode acompanhar o resultado na tela de detalhes.</p>
                </section>

                {{-- navegação --}}
                <div class="mt-6 flex flex-wrap items-center justify-between gap-2 border-t pt-4">
                    <div class="flex gap-2">
                        <x-secondary-button type="button" x-show="step > 1" @click="goTo(step - 1)" x-bind:disabled="saving || submitting">Voltar</x-secondary-button>
                        <x-secondary-button type="button" x-show="step < 3" @click="saveAndExit" x-bind:disabled="saving">Salvar rascunho e sair</x-secondary-button>
                    </div>
                    <div>
                        <x-primary-button type="button" x-show="step < 3" @click="next" x-bind:disabled="saving || showForm">
                            <span x-text="saving ? 'Validando…' : 'Próxima etapa'"></span>
                        </x-primary-button>
                        <x-primary-button type="button" x-show="step === 3" x-cloak @click="submit" x-bind:disabled="submitting">
                            <span x-text="submitting ? 'Enviando…' : 'Confirmar e enviar'"></span>
                        </x-primary-button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
