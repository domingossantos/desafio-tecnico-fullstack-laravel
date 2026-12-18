<x-layouts::app :title="__('Dashboard')">
    <div class="mx-auto w-full max-w-4xl space-y-6">
        @if (session('status'))
            <flux:callout icon="check-circle" variant="success" :heading="session('status')" data-test="status-message" />
        @endif

        <div class="flex flex-wrap items-center justify-between gap-4">
            <flux:heading size="xl" level="1">Meus rascunhos</flux:heading>
            <div class="flex gap-2">
                <flux:button :href="route('reimbursements.index')" icon="queue-list" wire:navigate>
                    Todas as solicitações
                </flux:button>
                <flux:button :href="route('reimbursements.create')" variant="primary" icon="plus" wire:navigate>
                    Nova solicitação
                </flux:button>
            </div>
        </div>

        @forelse ($drafts as $draft)
            <div class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" data-test="draft-item">
                <div>
                    <flux:heading>{{ \Illuminate\Support\Str::limit($draft->justification, 80) }}</flux:heading>
                    <flux:text size="sm">
                        {{ $draft->department }} · R$ {{ $draft->total_requested }} ·
                        atualizado em {{ $draft->updated_at->format('d/m/Y H:i') }}
                    </flux:text>
                </div>
                <flux:button :href="route('reimbursements.edit', $draft)" size="sm" wire:navigate>Continuar</flux:button>
            </div>
        @empty
            <flux:text>Você não tem rascunhos. Comece uma nova solicitação.</flux:text>
        @endforelse
    </div>
</x-layouts::app>
