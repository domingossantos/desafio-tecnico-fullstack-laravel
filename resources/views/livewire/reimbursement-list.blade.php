<div @if ($polling) wire:poll.3s @endif>
    <div class="title">
        <h1>Minhas solicitações</h1>
        <a class="button" href="{{ route('reimbursements.create') }}">Nova solicitação</a>
    </div>

    <div class="card grid">
        <label>Situação
            <select wire:model.live="status">
                <option value="">Todas</option>
                @foreach (\App\Enums\ReimbursementStatus::cases() as $case)
                    <option value="{{ $case->value }}">{{ $case->label() }}</option>
                @endforeach
            </select>
        </label>
        <label>Criada de <input type="date" wire:model.live="from"></label>
        <label>Até <input type="date" wire:model.live="to"></label>
    </div>

    <p wire:loading wire:target="status,from,to">Carregando…</p>

    <div class="table card">
        <table>
            <tr><th>Protocolo</th><th>Criação</th><th>Valor total</th><th>Situação</th><th>Conclusão</th><th></th></tr>
            @forelse ($items as $item)
                <tr wire:key="r-{{ $item->id }}">
                    <td><small>{{ $item->protocol }}</small></td>
                    <td>{{ $item->created_at->timezone(config('reimbursements.timezone'))->format('d/m/Y H:i') }}</td>
                    <td>{{ \App\Support\Money::format($item->total_cents) }}</td>
                    <td><span class="badge {{ $item->status->value }}">{{ $item->status->label() }}</span></td>
                    <td>{{ $item->processed_at?->timezone(config('reimbursements.timezone'))->format('d/m/Y H:i') ?? '—' }}</td>
                    <td>
                        <a href="{{ route('reimbursements.show', $item) }}">Ver</a>
                        @if ($item->isDraft()) · <a href="{{ route('reimbursements.edit', $item) }}">Retomar</a> @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6">Nenhuma solicitação encontrada.</td></tr>
            @endforelse
        </table>
    </div>

    {{ $items->links('pagination') }}
</div>
