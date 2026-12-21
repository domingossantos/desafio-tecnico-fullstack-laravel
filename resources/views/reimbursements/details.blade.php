<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Detalhes da solicitação</h2>
            <a href="{{ route('pages.reimbursements') }}" wire:navigate class="text-sm text-indigo-600 hover:text-indigo-800">&larr; Voltar à listagem</a>
        </div>
    </x-slot>

    <div class="py-8" x-data="detailsPage(@js(['id' => $reimbursementId]))">
        <div class="max-w-5xl mx-auto sm:px-6 lg:px-8 px-4 space-y-4">
            <div x-show="notice" x-cloak><x-alert type="success"><span x-text="notice"></span></x-alert></div>
            <div x-show="failure" x-cloak><x-alert><span x-text="failure"></span></x-alert></div>
            <div x-show="loading" class="bg-white shadow-sm sm:rounded-lg p-6 text-gray-500">Carregando…</div>

            <template x-if="request">
                <div class="space-y-4">
                    {{-- cabeçalho --}}
                    <div class="bg-white shadow-sm sm:rounded-lg p-4 sm:p-6 space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <p class="text-sm text-gray-500">Protocolo</p>
                                <p class="text-2xl font-mono font-semibold" x-text="'#' + protocol(request.id)"></p>
                            </div>
                            <x-status-badge status="request.status" class="text-sm" />
                        </div>

                        <p x-show="active" class="text-sm text-blue-700" role="status">
                            Acompanhando o processamento. Esta tela atualiza sozinha, não é preciso recarregar.
                        </p>

                        <dl class="grid gap-3 sm:grid-cols-3 text-sm">
                            <div><dt class="text-gray-500">Criada em</dt><dd x-text="dateTime(request.created_at)"></dd></div>
                            <div><dt class="text-gray-500">Concluída em</dt><dd x-text="dateTime(request.processed_at)"></dd></div>
                            <div><dt class="text-gray-500">Departamento</dt><dd x-text="department || '—'"></dd></div>
                            <div class="sm:col-span-3"><dt class="text-gray-500">Justificativa</dt><dd class="whitespace-pre-line break-words" x-text="request.justification || '—'"></dd></div>
                        </dl>

                        <div x-show="request.status === 'draft'" x-cloak>
                            <a :href="`/app/reimbursements/${request.id}/wizard`" class="text-indigo-600 hover:text-indigo-800 font-medium">Continuar preenchendo o rascunho</a>
                        </div>
                    </div>

                    {{-- falha técnica --}}
                    <div x-show="request.status === 'failed'" x-cloak class="space-y-3">
                        <x-alert>
                            <p class="font-medium">Não foi possível concluir a análise após as tentativas previstas.</p>
                            <p class="mt-1" x-show="lastError">Último erro: <span class="font-mono text-xs break-all" x-text="lastError"></span></p>
                        </x-alert>
                        <x-primary-button type="button" @click="reprocess" x-bind:disabled="reprocessing">
                            <span x-text="reprocessing ? 'Enviando…' : 'Reprocessar'"></span>
                        </x-primary-button>
                    </div>

                    {{-- resultado consolidado --}}
                    <div x-show="request.status === 'processed'" x-cloak class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div class="bg-white shadow-sm sm:rounded-lg p-4"><p class="text-xs text-gray-500">Total solicitado</p><p class="text-lg font-semibold" x-text="money(request.total_requested)"></p></div>
                        <div class="bg-white shadow-sm sm:rounded-lg p-4"><p class="text-xs text-gray-500">Total aprovado</p><p class="text-lg font-semibold text-green-700" x-text="money(request.total_approved)"></p><p class="text-xs text-gray-500"><span x-text="request.approved_count"></span> despesa(s)</p></div>
                        <div class="bg-white shadow-sm sm:rounded-lg p-4"><p class="text-xs text-gray-500">Total reprovado</p><p class="text-lg font-semibold text-red-700" x-text="money(request.total_rejected)"></p><p class="text-xs text-gray-500"><span x-text="request.rejected_count"></span> despesa(s)</p></div>
                        <div class="bg-white shadow-sm sm:rounded-lg p-4"><p class="text-xs text-gray-500">Despesas analisadas</p><p class="text-lg font-semibold" x-text="expenses.length"></p></div>
                    </div>

                    {{-- despesas --}}
                    <div class="bg-white shadow-sm sm:rounded-lg overflow-hidden">
                        <h3 class="px-4 py-3 border-b font-medium text-gray-900">Despesas</h3>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200 text-sm">
                                <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                                    <tr>
                                        <th class="px-3 py-2">Categoria</th>
                                        <th class="px-3 py-2">Descrição</th>
                                        <th class="px-3 py-2">Data</th>
                                        <th class="px-3 py-2">Comprovante</th>
                                        <th class="px-3 py-2 text-right">Valor</th>
                                        <th class="px-3 py-2">Resultado</th>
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
                                            <td class="px-3 py-2">
                                                <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium"
                                                      :class="{
                                                          'bg-gray-100 text-gray-700': expense.status === 'pending',
                                                          'bg-green-100 text-green-800': expense.status === 'approved',
                                                          'bg-red-100 text-red-800': expense.status === 'rejected',
                                                      }" x-text="expenseLabel(expense.status)"></span>
                                                <ul class="mt-1 list-disc list-inside text-xs text-red-700" x-show="reasons(expense).length > 0">
                                                    <template x-for="reason in reasons(expense)" :key="reason"><li x-text="reason"></li></template>
                                                </ul>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {{-- histórico de tentativas --}}
                    <div class="bg-white shadow-sm sm:rounded-lg overflow-hidden" x-show="request.attempts && request.attempts.length > 0" x-cloak>
                        <h3 class="px-4 py-3 border-b font-medium text-gray-900">Histórico de tentativas de processamento</h3>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200 text-sm">
                                <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                                    <tr><th class="px-3 py-2">Tentativa</th><th class="px-3 py-2">Situação</th><th class="px-3 py-2">Início</th><th class="px-3 py-2">Fim</th><th class="px-3 py-2">Erro</th></tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    <template x-for="attempt in request.attempts" :key="attempt.id">
                                        <tr>
                                            <td class="px-3 py-2" x-text="attempt.attempt"></td>
                                            <td class="px-3 py-2" x-text="attemptLabel(attempt.status)"></td>
                                            <td class="px-3 py-2 whitespace-nowrap" x-text="dateTime(attempt.started_at)"></td>
                                            <td class="px-3 py-2 whitespace-nowrap" x-text="dateTime(attempt.finished_at)"></td>
                                            <td class="px-3 py-2 font-mono text-xs break-all" x-text="attempt.error_message || '—'"></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </template>
        </div>
    </div>
</x-app-layout>
