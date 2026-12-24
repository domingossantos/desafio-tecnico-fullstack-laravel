<?php

namespace App\Livewire;

use App\Enums\ReimbursementStatus;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class ReimbursementList extends Component
{
    use WithPagination;

    #[Url]
    public string $status = '';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $items = auth()->user()->reimbursements()
            ->when(ReimbursementStatus::tryFrom($this->status), fn ($q, $s) => $q->where('status', $s))
            ->when($this->day($this->from), fn ($q, $d) => $q->where('created_at', '>=', $d->startOfDay()->utc()))
            ->when($this->day($this->to), fn ($q, $d) => $q->where('created_at', '<=', $d->endOfDay()->utc()))
            ->latest()
            ->latest('id')
            ->paginate(10);

        return view('livewire.reimbursement-list', [
            'items' => $items,
            'polling' => $items->contains(fn ($r) => $r->status->inProgress()),
        ])->title('Minhas solicitações');
    }

    private function day(string $value): ?Carbon
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return Carbon::createFromFormat('Y-m-d', $value, config('reimbursements.timezone'));
    }
}
