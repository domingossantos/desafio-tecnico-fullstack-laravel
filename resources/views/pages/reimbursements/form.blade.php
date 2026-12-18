<?php

use App\Actions\SaveDraft;
use App\Actions\SubmitRequest;
use App\Casts\MoneyCast;
use App\Enums\ExpenseCategory;
use App\Models\Expense;
use App\Models\ReimbursementRequest;
use App\Rules\Cpf;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/*
 * Formulário da solicitação em 3 etapas:
 * 1. dados do solicitante; 2. despesas; 3. revisão.
 * Cada "Avançar" valida a etapa no servidor e salva o rascunho.
 */
new #[Title('Solicitação de reembolso')] class extends Component {
    public ?ReimbursementRequest $reimbursementRequest = null;

    #[Url(as: 'etapa')]
    public int $step = 1;

    public string $requester_name = '';
    public string $cpf = '';
    public string $email = '';
    public string $department = '';
    public string $justification = '';

    /**
     * Linhas editáveis de despesas. "key" identifica a linha na tela;
     * "id" é preenchido quando a despesa já está salva.
     *
     * @var list<array{key: string, id: int|null, category: string, description: string, spent_on: string, amount: string, receipt_number: string, notes: string}>
     */
    public array $expenses = [];

    public function mount(?ReimbursementRequest $reimbursementRequest = null): void
    {
        if ($reimbursementRequest?->exists) {
            $this->authorize('update', $reimbursementRequest);

            $this->reimbursementRequest = $reimbursementRequest;
            $this->fillFromRequest($reimbursementRequest);
        } else {
            $this->reimbursementRequest = null;
            $this->requester_name = auth()->user()->name;
            $this->email = auth()->user()->email;
        }

        $this->step = $this->allowedStep($this->step);
    }

    public function next(SaveDraft $saveDraft): void
    {
        if ($this->reimbursementRequest) {
            $this->authorize('update', $this->reimbursementRequest);
        }

        if ($this->step === 1) {
            $attributes = $this->validate($this->requesterRules());
            $isNew = $this->reimbursementRequest === null;

            $this->reimbursementRequest = $saveDraft->handle(auth()->user(), $this->reimbursementRequest, $attributes);

            if ($isNew) {
                // A partir daqui o rascunho tem endereço próprio e pode ser retomado.
                $this->redirectRoute('reimbursements.edit', ['reimbursementRequest' => $this->reimbursementRequest, 'etapa' => 2], navigate: true);

                return;
            }

            $this->step = $this->allowedStep(2);

            return;
        }

        if ($this->step === 2) {
            $validated = $this->validate($this->expenseRules());

            $this->reimbursementRequest = $saveDraft->handle(
                auth()->user(),
                $this->reimbursementRequest,
                expenses: array_map(
                    fn (array $row, int $index) => [...$row, 'id' => $this->expenses[$index]['id']],
                    $validated['expenses'],
                    array_keys($validated['expenses']),
                ),
            );

            // Recarrega do banco para as despesas novas ganharem id.
            $this->fillFromRequest($this->reimbursementRequest);
            unset($this->savedExpenses);
            $this->step = 3;
        }
    }

    public function submit(SubmitRequest $submitRequest): void
    {
        $this->authorize('submit', $this->reimbursementRequest);

        if (! $submitRequest->handle($this->reimbursementRequest)) {
            $this->addError('submit', 'Não foi possível enviar: a solicitação já foi enviada ou não tem despesas.');

            return;
        }

        session()->flash('status', "Solicitação enviada. Protocolo {$this->reimbursementRequest->protocol}.");

        $this->redirectRoute('reimbursements.show', $this->reimbursementRequest, navigate: true);
    }

    public function back(): void
    {
        $this->resetValidation();
        $this->step = max(1, $this->step - 1);
    }

    public function addExpense(): void
    {
        $this->expenses[] = $this->blankExpense();
    }

    public function removeExpense(string $key): void
    {
        $this->expenses = array_values(array_filter(
            $this->expenses,
            fn (array $row) => $row['key'] !== $key,
        ));

        $this->resetValidation();
    }

    /**
     * Despesas como estão salvas no rascunho (usadas na revisão).
     *
     * @return Collection<int, Expense>
     */
    #[Computed]
    public function savedExpenses(): Collection
    {
        return $this->reimbursementRequest?->expenses()->orderBy('id')->get() ?? collect();
    }

    /**
     * @return array<string, mixed>
     */
    protected function requesterRules(): array
    {
        return [
            'requester_name' => ['required', 'string', 'max:255'],
            'cpf' => ['required', 'string', new Cpf],
            'email' => ['required', 'email', 'max:255'],
            'department' => ['required', 'string', 'max:100'],
            'justification' => ['required', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function expenseRules(): array
    {
        return [
            'expenses' => ['required', 'array', 'min:1', 'max:50'],
            'expenses.*.category' => ['required', Rule::enum(ExpenseCategory::class)],
            'expenses.*.description' => ['required', 'string', 'max:255'],
            'expenses.*.spent_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            'expenses.*.amount' => ['required', 'string', 'max:20', function (string $attribute, mixed $value, Closure $fail) {
                try {
                    $cents = MoneyCast::parse($value);
                } catch (InvalidArgumentException) {
                    $fail('O campo :attribute deve estar no formato 1.234,56.');

                    return;
                }

                if ($cents <= 0) {
                    $fail('O campo :attribute deve ser maior que zero.');
                }
            }],
            'expenses.*.receipt_number' => ['required', 'string', 'max:100'],
            'expenses.*.notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'expenses.required' => 'Adicione pelo menos uma despesa.',
            'expenses.min' => 'Adicione pelo menos uma despesa.',
            'expenses.max' => 'Uma solicitação pode ter no máximo :max despesas.',
            'expenses.*.spent_on.after_or_equal' => 'Informe uma data válida.',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'requester_name' => 'nome',
            'cpf' => 'CPF',
            'email' => 'e-mail',
            'department' => 'departamento',
            'justification' => 'justificativa',
            'expenses.*.category' => 'categoria',
            'expenses.*.description' => 'descrição',
            'expenses.*.spent_on' => 'data',
            'expenses.*.amount' => 'valor',
            'expenses.*.receipt_number' => 'comprovante',
            'expenses.*.notes' => 'observações',
        ];
    }

    private function fillFromRequest(ReimbursementRequest $request): void
    {
        $this->requester_name = $request->requester_name;
        $this->cpf = Cpf::format($request->cpf);
        $this->email = $request->email;
        $this->department = $request->department;
        $this->justification = $request->justification;

        $this->expenses = $request->expenses()->orderBy('id')->get()
            ->map(fn (Expense $expense) => [
                'key' => 'expense-'.$expense->id,
                'id' => $expense->id,
                'category' => $expense->category->value,
                'description' => $expense->description,
                'spent_on' => $expense->spent_on->format('Y-m-d'),
                'amount' => $expense->amount,
                'receipt_number' => $expense->receipt_number,
                'notes' => $expense->notes ?? '',
            ])
            ->all();
    }

    /**
     * Sem rascunho salvo só existe a etapa 1; a revisão exige despesas salvas.
     */
    private function allowedStep(int $step): int
    {
        if ($this->reimbursementRequest === null) {
            return 1;
        }

        $step = min(max($step, 1), 3);

        if ($step === 3 && $this->expenses === []) {
            $step = 2;
        }

        if ($step === 2 && $this->expenses === []) {
            $this->expenses[] = $this->blankExpense();
        }

        return $step;
    }

    /**
     * @return array{key: string, id: null, category: string, description: string, spent_on: string, amount: string, receipt_number: string, notes: string}
     */
    private function blankExpense(): array
    {
        return [
            'key' => 'new-'.Str::random(8),
            'id' => null,
            'category' => '',
            'description' => '',
            'spent_on' => '',
            'amount' => '',
            'receipt_number' => '',
            'notes' => '',
        ];
    }
}; ?>

<section class="mx-auto w-full max-w-4xl space-y-6">
    <div>
        <flux:heading size="xl" level="1">
            {{ $reimbursementRequest ? 'Rascunho de solicitação' : 'Nova solicitação de reembolso' }}
        </flux:heading>
        <flux:subheading>Preencha as etapas abaixo. O rascunho é salvo a cada "Avançar".</flux:subheading>
    </div>

    {{-- Indicador das etapas --}}
    <ol class="grid grid-cols-3 gap-2 text-sm" data-test="wizard-steps">
        @foreach ([1 => 'Solicitante', 2 => 'Despesas', 3 => 'Revisão'] as $number => $label)
            <li @class([
                'rounded-lg border px-3 py-2',
                'border-zinc-800 bg-zinc-800 text-white dark:border-white dark:bg-white dark:text-zinc-900' => $step === $number,
                'border-zinc-200 text-zinc-500 dark:border-zinc-700 dark:text-zinc-400' => $step !== $number,
            ]) @if ($step === $number) aria-current="step" @endif>
                <span class="font-medium">{{ $number }}.</span> {{ $label }}
            </li>
        @endforeach
    </ol>

    @if ($step === 1)
        <form wire:submit="next" class="space-y-6" data-test="step-requester">
            <div class="grid gap-6 md:grid-cols-2">
                <flux:input wire:model="requester_name" label="Nome completo" required />
                <flux:input wire:model="cpf" label="CPF" mask="999.999.999-99" placeholder="000.000.000-00" required />
                <flux:input wire:model="email" label="E-mail" type="email" required />
                <flux:input wire:model="department" label="Departamento" placeholder="Ex.: Financeiro" required />
            </div>

            <flux:textarea wire:model="justification" label="Justificativa" rows="3" required />

            <div class="flex justify-between">
                <flux:button :href="route('dashboard')" variant="ghost" wire:navigate>Cancelar</flux:button>
                <flux:button type="submit" variant="primary" data-test="next-button">Avançar</flux:button>
            </div>
        </form>
    @endif

    @if ($step === 2)
        <form
            wire:submit="next"
            class="space-y-6"
            data-test="step-expenses"
            x-data="{
                cents(value) {
                    const text = String(value ?? '').replace(/R\$|\s/g, '');
                    const match = text.match(/^(\d{1,3}(?:\.\d{3})+|\d+)(?:,(\d{1,2}))?$/);

                    return match ? parseInt(match[1].replace(/\./g, '') + (match[2] ?? '').padEnd(2, '0'), 10) : 0;
                },
                get total() {
                    const cents = this.$wire.expenses.reduce((sum, expense) => sum + this.cents(expense.amount), 0);
                    const reais = Math.floor(cents / 100).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');

                    return 'R$ ' + reais + ',' + String(cents % 100).padStart(2, '0');
                },
            }"
        >
            <flux:error name="expenses" />

            @foreach ($expenses as $index => $expense)
                <div wire:key="{{ $expense['key'] }}" class="space-y-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" data-test="expense-row">
                    <div class="flex items-center justify-between">
                        <flux:heading>Despesa {{ $index + 1 }}</flux:heading>
                        <flux:button
                            size="sm"
                            variant="ghost"
                            icon="trash"
                            wire:click="removeExpense('{{ $expense['key'] }}')"
                            data-test="remove-expense-button"
                        >
                            Remover
                        </flux:button>
                    </div>

                    <div class="grid gap-4 md:grid-cols-2">
                        <flux:select wire:model="expenses.{{ $index }}.category" label="Categoria" placeholder="Selecione...">
                            @foreach (ExpenseCategory::cases() as $category)
                                <flux:select.option value="{{ $category->value }}">{{ $category->label() }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:input wire:model="expenses.{{ $index }}.description" label="Descrição" />
                        <flux:input wire:model="expenses.{{ $index }}.spent_on" label="Data" type="date" />
                        <flux:input wire:model="expenses.{{ $index }}.amount" label="Valor (R$)" placeholder="0,00" inputmode="decimal" />
                        <flux:input wire:model="expenses.{{ $index }}.receipt_number" label="Nº do comprovante" />
                        <flux:input wire:model="expenses.{{ $index }}.notes" label="Observações (opcional)" />
                    </div>
                </div>
            @endforeach

            <div class="flex flex-wrap items-center justify-between gap-4">
                <flux:button wire:click="addExpense" icon="plus" data-test="add-expense-button">Adicionar despesa</flux:button>

                <flux:text class="text-base">
                    Total: <strong x-text="total" data-test="expenses-total">R$ 0,00</strong>
                </flux:text>
            </div>

            <div class="flex justify-between">
                <flux:button wire:click="back" variant="ghost">Voltar</flux:button>
                <flux:button type="submit" variant="primary" data-test="next-button">Avançar</flux:button>
            </div>
        </form>
    @endif

    @if ($step === 3)
        <div class="space-y-6" data-test="step-review">
            <flux:callout icon="check-circle" variant="success" heading="Rascunho salvo">
                Confira os dados abaixo. Você pode voltar e alterar o que precisar antes de enviar.
            </flux:callout>

            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:heading class="mb-4">Solicitante</flux:heading>
                <dl class="grid gap-4 text-sm md:grid-cols-2">
                    <div><dt class="text-zinc-500">Nome</dt><dd>{{ $requester_name }}</dd></div>
                    <div><dt class="text-zinc-500">CPF</dt><dd>{{ $cpf }}</dd></div>
                    <div><dt class="text-zinc-500">E-mail</dt><dd>{{ $email }}</dd></div>
                    <div><dt class="text-zinc-500">Departamento</dt><dd>{{ $department }}</dd></div>
                    <div class="md:col-span-2"><dt class="text-zinc-500">Justificativa</dt><dd class="whitespace-pre-line">{{ $justification }}</dd></div>
                </dl>
            </div>

            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:heading class="mb-4">Despesas</flux:heading>

                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>Categoria</flux:table.column>
                        <flux:table.column>Descrição</flux:table.column>
                        <flux:table.column>Data</flux:table.column>
                        <flux:table.column>Comprovante</flux:table.column>
                        <flux:table.column align="end">Valor</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($this->savedExpenses as $expense)
                            <flux:table.row :key="$expense->id">
                                <flux:table.cell>{{ $expense->category->label() }}</flux:table.cell>
                                <flux:table.cell>
                                    {{ $expense->description }}
                                    @if ($expense->notes)
                                        <flux:text size="sm">{{ $expense->notes }}</flux:text>
                                    @endif
                                </flux:table.cell>
                                <flux:table.cell>{{ $expense->spent_on->format('d/m/Y') }}</flux:table.cell>
                                <flux:table.cell>{{ $expense->receipt_number }}</flux:table.cell>
                                <flux:table.cell align="end">R$ {{ $expense->amount }}</flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>

                <div class="mt-4 text-end" data-test="review-total">
                    Total solicitado: <strong>R$ {{ $reimbursementRequest->total_requested }}</strong>
                </div>
            </div>

            <flux:error name="submit" />

            <div class="flex flex-wrap justify-between gap-2">
                <flux:button wire:click="back" variant="ghost">Voltar</flux:button>
                <div class="flex gap-2">
                    <flux:button :href="route('dashboard')" wire:navigate>Continuar depois</flux:button>
                    <flux:button
                        wire:click="submit"
                        wire:confirm="Depois de enviada, a solicitação não poderá mais ser alterada. Enviar agora?"
                        variant="primary"
                        icon="paper-airplane"
                        data-test="submit-button"
                    >
                        Enviar solicitação
                    </flux:button>
                </div>
            </div>
        </div>
    @endif
</section>
