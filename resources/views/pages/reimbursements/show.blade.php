<?php

use App\Actions\RetryRequest;
use App\Enums\ExpenseResult;
use App\Enums\RequestStatus;
use App\Models\Expense;
use App\Models\ProcessingAttempt;
use App\Models\ReimbursementRequest;
use App\Rules\Cpf;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Detalhes da solicitação')] class extends Component {
    public ReimbursementRequest $reimbursementRequest;

    public function mount(ReimbursementRequest $reimbursementRequest): void
    {
        $this->authorize('view', $reimbursementRequest);

        $this->reimbursementRequest = $reimbursementRequest;
    }

    public function retry(RetryRequest $retryRequest): void
    {
        $this->authorize('retry', $this->reimbursementRequest);

        if (! $retryRequest->handle($this->reimbursementRequest)) {
            $this->addError('retry', 'Esta solicitação já voltou para a fila.');

            return;
        }

        session()->flash('status', 'Solicitação enviada para reprocessamento.');

        $this->redirectRoute('reimbursements.show', $this->reimbursementRequest, navigate: true);
    }

    /**
     * @return Collection<int, Expense>
     */
    #[Computed]
    public function expenses(): Collection
    {
        return $this->reimbursementRequest->expenses()->orderBy('id')->get();
    }

    /**
     * @return Collection<int, ProcessingAttempt>
     */
    #[Computed]
    public function attempts(): Collection
    {
        return $this->reimbursementRequest->processingAttempts()->orderBy('attempt')->get();
    }

    /**
     * Atualiza a tela sozinha só enquanto a solicitação está na fila.
     */
    #[Computed]
    public function shouldPoll(): bool
    {
        return in_array($this->reimbursementRequest->status, [RequestStatus::Pending, RequestStatus::Processing], true);
    }

    #[Computed]
    public function isProcessed(): bool
    {
        return $this->reimbursementRequest->status === RequestStatus::Processed;
    }
}; ?>

@php($request = $reimbursementRequest)

<section class="mx-auto w-full max-w-5xl space-y-6">
    @if ($this->shouldPoll)
        {{-- Enquanto a solicitação está na fila, recarrega a cada 3 segundos. --}}
        <div wire:poll.3s data-test="polling"></div>
    @endif

    <div>
        <flux:link :href="route('reimbursements.index')" wire:navigate class="text-sm">&larr; Minhas solicitações</flux:link>
    </div>

    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="space-y-1">
            <flux:heading size="xl" level="1">
                {{ $request->protocol ? "Solicitação {$request->protocol}" : 'Rascunho de solicitação' }}
            </flux:heading>
            <div class="flex items-center gap-2">
                <x-status-badge :status="$request->status" data-test="status-badge" />
                <flux:text size="sm">
                    Criada em {{ $request->created_at->format('d/m/Y H:i') }}
                    @if ($request->submitted_at) · enviada em {{ $request->submitted_at->format('d/m/Y H:i') }} @endif
                    @if ($request->processed_at) · processada em {{ $request->processed_at->format('d/m/Y H:i') }} @endif
                </flux:text>
            </div>
        </div>

        <div class="flex gap-2">
            @can('update', $request)
                <flux:button :href="route('reimbursements.edit', $request)" variant="primary" icon="pencil-square" wire:navigate>
                    Continuar edição
                </flux:button>
            @endcan
            @can('retry', $request)
                <flux:button wire:click="retry" variant="primary" icon="arrow-path" data-test="retry-button">
                    Reprocessar
                </flux:button>
            @endcan
        </div>
    </div>

    @if (session('status'))
        <flux:callout icon="check-circle" variant="success" :heading="session('status')" />
    @endif

    <flux:error name="retry" />

    @if ($this->shouldPoll)
        <flux:callout icon="clock" heading="Em processamento">
            Sua solicitação está na fila. Esta página se atualiza sozinha.
        </flux:callout>
    @elseif ($request->status === RequestStatus::Failed)
        <flux:callout icon="exclamation-triangle" variant="danger" heading="Não foi possível processar">
            Houve um erro técnico ao processar a solicitação (não é uma reprovação). Você pode reprocessá-la.
        </flux:callout>
    @endif

    {{-- Totais --}}
    <div class="grid gap-4 md:grid-cols-3" data-test="totals">
        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:text size="sm">Total solicitado</flux:text>
            <flux:heading size="lg">R$ {{ $request->total_requested }}</flux:heading>
            <flux:text size="sm">{{ $this->expenses->count() }} {{ $this->expenses->count() === 1 ? 'despesa' : 'despesas' }}</flux:text>
        </div>
        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:text size="sm">Total aprovado</flux:text>
            @if ($this->isProcessed)
                <flux:heading size="lg" class="text-green-600 dark:text-green-400">R$ {{ $request->total_approved }}</flux:heading>
                <flux:text size="sm">{{ $request->approved_count }} {{ $request->approved_count === 1 ? 'despesa aprovada' : 'despesas aprovadas' }}</flux:text>
            @else
                <flux:heading size="lg">—</flux:heading>
            @endif
        </div>
        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:text size="sm">Total reprovado</flux:text>
            @if ($this->isProcessed)
                <flux:heading size="lg" class="text-red-600 dark:text-red-400">R$ {{ $request->total_rejected }}</flux:heading>
                <flux:text size="sm">{{ $request->rejected_count }} {{ $request->rejected_count === 1 ? 'despesa reprovada' : 'despesas reprovadas' }}</flux:text>
            @else
                <flux:heading size="lg">—</flux:heading>
            @endif
        </div>
    </div>

    {{-- Despesas --}}
    <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
        <flux:heading class="mb-4">Despesas</flux:heading>

        <flux:table>
            <flux:table.columns>
                <flux:table.column>Categoria</flux:table.column>
                <flux:table.column>Descrição</flux:table.column>
                <flux:table.column>Data</flux:table.column>
                <flux:table.column>Comprovante</flux:table.column>
                <flux:table.column align="end">Valor</flux:table.column>
                <flux:table.column>Resultado</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->expenses as $expense)
                    <flux:table.row :key="$expense->id" data-test="expense-row">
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
                        <flux:table.cell>
                            @if ($expense->result)
                                <flux:badge size="sm" :color="$expense->result === ExpenseResult::Approved ? 'green' : 'red'">
                                    {{ $expense->result->label() }}
                                </flux:badge>
                                @if ($expense->rejection_reasons?->isNotEmpty())
                                    <ul class="mt-1 list-disc ps-4 text-xs text-red-600 dark:text-red-400" data-test="rejection-reasons">
                                        @foreach ($expense->rejection_reasons as $reason)
                                            <li>{{ $reason->label() }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                            @else
                                <flux:text size="sm">—</flux:text>
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    </div>

    {{-- Solicitante --}}
    <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
        <flux:heading class="mb-4">Solicitante</flux:heading>
        <dl class="grid gap-4 text-sm md:grid-cols-2">
            <div><dt class="text-zinc-500">Nome</dt><dd>{{ $request->requester_name }}</dd></div>
            <div><dt class="text-zinc-500">CPF</dt><dd>{{ Cpf::format($request->cpf) }}</dd></div>
            <div><dt class="text-zinc-500">E-mail</dt><dd>{{ $request->email }}</dd></div>
            <div><dt class="text-zinc-500">Departamento</dt><dd>{{ $request->department }}</dd></div>
            <div class="md:col-span-2"><dt class="text-zinc-500">Justificativa</dt><dd class="whitespace-pre-line">{{ $request->justification }}</dd></div>
        </dl>
    </div>

    {{-- Tentativas de processamento --}}
    @if ($this->attempts->isNotEmpty())
        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" data-test="attempts">
            <flux:heading class="mb-4">Tentativas de processamento</flux:heading>

            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Tentativa</flux:table.column>
                    <flux:table.column>Status</flux:table.column>
                    <flux:table.column>Início</flux:table.column>
                    <flux:table.column>Fim</flux:table.column>
                    <flux:table.column>Erro</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->attempts as $attempt)
                        <flux:table.row :key="$attempt->id">
                            <flux:table.cell>{{ $attempt->attempt }}</flux:table.cell>
                            <flux:table.cell>{{ $attempt->status->label() }}</flux:table.cell>
                            <flux:table.cell>{{ $attempt->started_at->format('d/m/Y H:i:s') }}</flux:table.cell>
                            <flux:table.cell>{{ $attempt->finished_at?->format('d/m/Y H:i:s') ?? '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $attempt->error ?? '—' }}</flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </div>
    @endif
</section>
