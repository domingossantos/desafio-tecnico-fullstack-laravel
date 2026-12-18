<?php

use App\Enums\RequestStatus;
use App\Models\ReimbursementRequest;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/*
 * Lista as solicitações do usuário logado, 10 por página. Os filtros ficam na
 * query string (?status=pending&de=2026-01-01&ate=2026-01-31&page=2), então
 * dá para recarregar ou compartilhar o endereço sem perder a busca.
 * O período considera a data de criação da solicitação.
 */
new #[Title('Minhas solicitações')] class extends Component {
    use WithPagination;

    public const PER_PAGE = 10;

    #[Url]
    public string $status = '';

    #[Url(as: 'de')]
    public string $from = '';

    #[Url(as: 'ate')]
    public string $to = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['status', 'from', 'to'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('status', 'from', 'to');
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, ReimbursementRequest>
     */
    #[Computed]
    public function requests(): LengthAwarePaginator
    {
        return auth()->user()->reimbursementRequests()
            ->when(RequestStatus::tryFrom($this->status), fn ($query, RequestStatus $status) => $query->where('status', $status))
            ->when($this->date($this->from), fn ($query, CarbonImmutable $from) => $query->where('created_at', '>=', $from->startOfDay()))
            ->when($this->date($this->to), fn ($query, CarbonImmutable $to) => $query->where('created_at', '<=', $to->endOfDay()))
            ->latest()
            ->latest('id')
            ->paginate(self::PER_PAGE);
    }

    /**
     * Atualiza a tela sozinha só enquanto alguma solicitação da página está na fila.
     */
    #[Computed]
    public function shouldPoll(): bool
    {
        return $this->requests->contains(
            fn (ReimbursementRequest $request) => in_array($request->status, [RequestStatus::Pending, RequestStatus::Processing], true),
        );
    }

    public function hasFilters(): bool
    {
        return $this->status !== '' || $this->from !== '' || $this->to !== '';
    }

    /**
     * Datas inválidas na URL (ex.: 2026-02-31) são ignoradas.
     */
    private function date(string $value): ?CarbonImmutable
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }
}; ?>

<section class="mx-auto w-full max-w-5xl space-y-6">
    @if ($this->shouldPoll)
        {{-- Enquanto houver solicitação na fila, recarrega a lista a cada 5 segundos. --}}
        <div wire:poll.5s data-test="polling"></div>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-4">
        <flux:heading size="xl" level="1">Minhas solicitações</flux:heading>
        <flux:button :href="route('reimbursements.create')" variant="primary" icon="plus" wire:navigate>
            Nova solicitação
        </flux:button>
    </div>

    <div class="grid items-end gap-4 md:grid-cols-4" data-test="filters">
        <flux:select wire:model.live="status" label="Status">
            <flux:select.option value="">Todos</flux:select.option>
            @foreach (RequestStatus::cases() as $option)
                <flux:select.option value="{{ $option->value }}">{{ $option->label() }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:input wire:model.live="from" type="date" label="Criadas de" />
        <flux:input wire:model.live="to" type="date" label="até" />
        <div>
            @if ($this->hasFilters())
                <flux:button wire:click="clearFilters" variant="ghost" icon="x-mark">Limpar filtros</flux:button>
            @endif
        </div>
    </div>

    @if ($this->requests->isEmpty())
        <flux:text data-test="empty-state">
            {{ $this->hasFilters() ? 'Nenhuma solicitação encontrada com esses filtros.' : 'Você ainda não tem solicitações.' }}
        </flux:text>
    @else
        <flux:table :paginate="$this->requests">
            <flux:table.columns>
                <flux:table.column>Protocolo</flux:table.column>
                <flux:table.column>Criada em</flux:table.column>
                <flux:table.column>Departamento</flux:table.column>
                <flux:table.column>Status</flux:table.column>
                <flux:table.column>Concluída em</flux:table.column>
                <flux:table.column align="end">Solicitado</flux:table.column>
                <flux:table.column align="end">Aprovado</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->requests as $request)
                    <flux:table.row :key="$request->id" data-test="request-row">
                        <flux:table.cell>{{ $request->protocol ?? '—' }}</flux:table.cell>
                        <flux:table.cell>{{ $request->created_at->format('d/m/Y') }}</flux:table.cell>
                        <flux:table.cell>{{ $request->department }}</flux:table.cell>
                        <flux:table.cell><x-status-badge :status="$request->status" /></flux:table.cell>
                        <flux:table.cell data-test="processed-at">{{ $request->processed_at?->format('d/m/Y H:i') ?? '—' }}</flux:table.cell>
                        <flux:table.cell align="end">R$ {{ $request->total_requested }}</flux:table.cell>
                        <flux:table.cell align="end">
                            {{ $request->status === RequestStatus::Processed ? 'R$ '.$request->total_approved : '—' }}
                        </flux:table.cell>
                        <flux:table.cell align="end">
                            <flux:button :href="route('reimbursements.show', $request)" size="sm" variant="ghost" wire:navigate>
                                Ver
                            </flux:button>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif
</section>
