<?php

namespace App\Livewire;

use App\Actions\ReprocessReimbursement;
use App\Models\Reimbursement;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ReimbursementDetail extends Component
{
    #[Locked]
    public int $reimbursementId;

    public function mount(Reimbursement $reimbursement): void
    {
        Gate::authorize('view', $reimbursement);
        $this->reimbursementId = $reimbursement->id;
    }

    public function reprocess(ReprocessReimbursement $action): void
    {
        $reimbursement = Reimbursement::findOrFail($this->reimbursementId);
        Gate::authorize('reprocess', $reimbursement);

        if ($action->handle($reimbursement)) {
            session()->flash('status', 'Solicitação reenviada para processamento.');
        }
    }

    public function render()
    {
        $reimbursement = Reimbursement::with(['expenses', 'attempts'])->findOrFail($this->reimbursementId);
        Gate::authorize('view', $reimbursement);

        return view('livewire.reimbursement-detail', ['r' => $reimbursement])->title('Detalhes da solicitação');
    }
}
