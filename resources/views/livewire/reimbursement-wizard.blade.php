<div>
    <h1>Solicitação de reembolso</h1>

    <ol class="steps">
        @foreach (['Identificação', 'Despesas', 'Revisão'] as $i => $name)
            <li @class(['active' => $step === $i + 1])>{{ $i + 1 }}. {{ $name }}</li>
        @endforeach
    </ol>

    @if (session('status')) <p class="success">{{ session('status') }}</p> @endif
    @if ($errors->any()) <p class="error" role="alert">Corrija os campos destacados.</p> @endif

    <form wire:submit="{{ $step === 3 ? 'submit' : 'next' }}" class="card">
        @if ($step === 1)
            @foreach (['requester_name' => 'Nome do solicitante', 'cpf' => 'CPF', 'email' => 'E-mail', 'department' => 'Departamento'] as $field => $label)
                <label wire:key="field-{{ $field }}">{{ $label }}
                    <input wire:model="form.{{ $field }}">
                </label>
                @error("form.$field") <p class="error">{{ $message }}</p> @enderror
            @endforeach
            <label>Justificativa <textarea wire:model="form.justification" rows="4"></textarea></label>
            @error('form.justification') <p class="error">{{ $message }}</p> @enderror
        @endif

        @if ($step === 2)
            @error('expenses') <p class="error">{{ $message }}</p> @enderror

            @foreach ($expenses as $i => $expense)
                <fieldset wire:key="expense-{{ $expense['key'] }}">
                    <legend>Despesa {{ $i + 1 }}</legend>
                    <div class="grid">
                        <div>
                            <label>Categoria
                                <select wire:model="expenses.{{ $i }}.category">
                                    <option value="">Selecione</option>
                                    @foreach (\App\Models\Expense::CATEGORIES as $category)
                                        <option>{{ $category }}</option>
                                    @endforeach
                                </select>
                            </label>
                            @error("expenses.$i.category") <p class="error">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label>Descrição <input wire:model="expenses.{{ $i }}.description"></label>
                            @error("expenses.$i.description") <p class="error">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label>Data <input type="date" wire:model="expenses.{{ $i }}.expense_date"></label>
                            @error("expenses.$i.expense_date") <p class="error">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label>Valor (R$) <input inputmode="decimal" placeholder="0,00" wire:model.live.debounce.400ms="expenses.{{ $i }}.amount"></label>
                            @error("expenses.$i.amount") <p class="error">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label>Número do comprovante <input wire:model="expenses.{{ $i }}.receipt_number"></label>
                            @error("expenses.$i.receipt_number") <p class="error">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label>Observações <input wire:model="expenses.{{ $i }}.notes"></label>
                            @error("expenses.$i.notes") <p class="error">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <button type="button" class="danger" wire:click="removeExpense({{ $i }})">Remover</button>
                </fieldset>
            @endforeach

            <button type="button" class="secondary" wire:click="addExpense">Adicionar despesa</button>
            <p class="total">Total: {{ \App\Support\Money::format($this->totalCents()) }}</p>
        @endif

        @if ($step === 3)
            <dl>
                <dt>Nome</dt><dd>{{ $form['requester_name'] }}</dd>
                <dt>CPF</dt><dd>{{ $form['cpf'] }}</dd>
                <dt>E-mail</dt><dd>{{ $form['email'] }}</dd>
                <dt>Departamento</dt><dd>{{ $form['department'] }}</dd>
                <dt>Justificativa</dt><dd>{{ $form['justification'] }}</dd>
            </dl>
            <div class="table">
                <table>
                    <tr><th>Categoria</th><th>Descrição</th><th>Data</th><th>Comprovante</th><th>Observações</th><th>Valor</th></tr>
                    @foreach ($expenses as $expense)
                        <tr>
                            <td>{{ $expense['category'] }}</td>
                            <td>{{ $expense['description'] }}</td>
                            <td>{{ $expense['expense_date'] ? \Illuminate\Support\Carbon::parse($expense['expense_date'])->format('d/m/Y') : '—' }}</td>
                            <td>{{ $expense['receipt_number'] }}</td>
                            <td>{{ $expense['notes'] ?: '—' }}</td>
                            <td>{{ \App\Support\Money::format(\App\Support\Money::toCents($expense['amount'])) }}</td>
                        </tr>
                    @endforeach
                </table>
            </div>
            <p class="total">Total solicitado: {{ \App\Support\Money::format($this->totalCents()) }}</p>
        @endif

        <div class="actions">
            @if ($step > 1) <button type="button" class="secondary" wire:click="back" wire:loading.attr="disabled">Voltar</button> @endif
            <button type="button" class="secondary" wire:click="saveDraft" wire:loading.attr="disabled">Salvar rascunho</button>
            <button type="submit" wire:loading.attr="disabled" @if ($step === 3) wire:confirm="Enviar a solicitação? Ela não poderá mais ser alterada." @endif>
                {{ $step === 3 ? 'Confirmar e enviar' : 'Avançar' }}
            </button>
            <span wire:loading>Aguarde…</span>
        </div>
    </form>
</div>
