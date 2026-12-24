<?php

namespace App\Livewire;

use App\Actions\SaveDraft;
use App\Actions\SubmitReimbursement;
use App\Models\Reimbursement;
use App\Support\Money;
use App\Validation\ReimbursementRules;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ReimbursementWizard extends Component
{
    #[Locked]
    public ?int $reimbursementId = null;

    #[Locked]
    public int $step = 1;

    public array $form = [
        'requester_name' => '', 'cpf' => '', 'email' => '', 'department' => '', 'justification' => '',
    ];

    public array $expenses = [];

    public function mount(?Reimbursement $reimbursement = null): void
    {
        if ($reimbursement?->exists) {
            Gate::authorize('view', $reimbursement);

            if (! $reimbursement->isDraft()) {
                $this->redirectRoute('reimbursements.show', $reimbursement);

                return;
            }

            $this->reimbursementId = $reimbursement->id;
            $this->step = $reimbursement->current_step;

            foreach (array_keys($this->form) as $field) {
                $this->form[$field] = (string) $reimbursement->{$field};
            }

            $this->expenses = $reimbursement->expenses->map(fn ($e) => [
                'key' => (string) str()->uuid(),
                'category' => (string) $e->category,
                'description' => (string) $e->description,
                'expense_date' => (string) $e->expense_date?->format('Y-m-d'),
                'amount' => Money::toInput($e->amount_cents),
                'receipt_number' => (string) $e->receipt_number,
                'notes' => (string) $e->notes,
            ])->all();
        } else {
            $this->form['requester_name'] = auth()->user()->name;
            $this->form['email'] = auth()->user()->email;
        }

        if ($this->expenses === []) {
            $this->addExpense();
        }
    }

    public function addExpense(): void
    {
        if (count($this->expenses) >= 50) {
            return;
        }

        $this->expenses[] = [
            'key' => (string) str()->uuid(),
            'category' => '', 'description' => '', 'expense_date' => '',
            'amount' => '', 'receipt_number' => '', 'notes' => '',
        ];
    }

    public function removeExpense(int $index): void
    {
        unset($this->expenses[$index]);
        $this->expenses = array_values($this->expenses);
    }

    public function totalCents(): int
    {
        return array_sum(array_map(fn ($e) => Money::toCents($e['amount'] ?? null) ?? 0, $this->expenses));
    }

    public function next(SaveDraft $save): void
    {
        $this->check($this->step === 1
            ? ReimbursementRules::identification()
            : ReimbursementRules::expenses());

        $this->step = min($this->step + 1, 3);
        $this->persist($save);
    }

    public function back(SaveDraft $save): void
    {
        $this->check($this->draftRules());
        $this->step = max($this->step - 1, 1);
        $this->persist($save);
    }

    public function saveDraft(SaveDraft $save): void
    {
        $this->check($this->draftRules());
        $this->persist($save);
        session()->flash('status', 'Rascunho salvo.');
    }

    public function submit(SaveDraft $save, SubmitReimbursement $submit): void
    {
        if ($this->step !== 3) {
            return;
        }

        $current = $this->reimbursementId ? Reimbursement::findOrFail($this->reimbursementId) : null;

        if ($current) {
            Gate::authorize('view', $current);

            if (! $current->isDraft()) {
                $this->redirectRoute('reimbursements.show', $current);

                return;
            }
        }

        $this->check(ReimbursementRules::identification() + ReimbursementRules::expenses());

        $reimbursement = $this->persist($save);
        $submit->handle($reimbursement);

        session()->flash('status', 'Solicitação enviada para processamento.');
        $this->redirectRoute('reimbursements.show', $reimbursement);
    }

    public function render()
    {
        return view('livewire.reimbursement-wizard')->title('Solicitação de reembolso');
    }

    private function draftRules(): array
    {
        return ReimbursementRules::identification(false) + ReimbursementRules::expenses(false);
    }

    private function check(array $rules): void
    {
        $this->validate($rules, ReimbursementRules::messages(), ReimbursementRules::attributes());
    }

    private function persist(SaveDraft $save): Reimbursement
    {
        $reimbursement = $save->handle(
            auth()->user(), $this->reimbursementId, $this->form, $this->expenses, $this->step,
        );

        $this->reimbursementId = $reimbursement->id;

        return $reimbursement;
    }
}
