<div @if ($r->status->inProgress()) wire:poll.3s @endif>
    @php
        $money = fn ($cents) => \App\Support\Money::format($cents);
        $date = fn ($d) => $d?->timezone(config('reimbursements.timezone'))->format('d/m/Y H:i') ?? '—';
    @endphp

    <p><a href="{{ route('reimbursements.index') }}">← Voltar para a lista</a></p>
    <h1>Solicitação <small>{{ $r->protocol }}</small></h1>

    @if (session('status')) <p class="success">{{ session('status') }}</p> @endif

    <p><span class="badge {{ $r->status->value }}">{{ $r->status->label() }}</span></p>

    @if ($r->status->inProgress())
        <p class="card">A análise está em andamento. Esta página se atualiza automaticamente.</p>
    @endif

    @if ($r->isDraft())
        <p><a class="button" href="{{ route('reimbursements.edit', $r) }}">Retomar rascunho</a></p>
    @endif

    @if ($r->status === \App\Enums\ReimbursementStatus::Failed)
        <div class="card">
            <p class="error">Não foi possível concluir a análise por um erro técnico.</p>
            <button wire:click="reprocess" wire:loading.attr="disabled">Reprocessar</button>
        </div>
    @endif

    <dl class="card">
        <dt>Solicitante</dt><dd>{{ $r->requester_name ?? '—' }}</dd>
        <dt>CPF</dt><dd>{{ $r->cpf ?? '—' }}</dd>
        <dt>E-mail</dt><dd>{{ $r->email ?? '—' }}</dd>
        <dt>Departamento</dt><dd>{{ $r->department ?? '—' }}</dd>
        <dt>Justificativa</dt><dd>{{ $r->justification ?? '—' }}</dd>
        <dt>Criada em</dt><dd>{{ $date($r->created_at) }}</dd>
        <dt>Enviada em</dt><dd>{{ $date($r->submitted_at) }}</dd>
        <dt>Concluída em</dt><dd>{{ $date($r->processed_at) }}</dd>
        <dt>Total solicitado</dt><dd>{{ $money($r->total_cents) }}</dd>
        @if ($r->status === \App\Enums\ReimbursementStatus::Processed)
            <dt>Total aprovado</dt><dd>{{ $money($r->approved_cents) }} ({{ $r->approved_count }} despesa(s))</dd>
            <dt>Total reprovado</dt><dd>{{ $money($r->rejected_cents) }} ({{ $r->rejected_count }} despesa(s))</dd>
        @endif
    </dl>

    <div class="table card">
        <table>
            <tr><th>Categoria</th><th>Descrição</th><th>Data</th><th>Comprovante</th><th>Observações</th><th>Valor</th><th>Resultado</th></tr>
            @foreach ($r->expenses as $e)
                <tr>
                    <td>{{ $e->category ?? '—' }}</td>
                    <td>{{ $e->description ?? '—' }}</td>
                    <td>{{ $e->expense_date?->format('d/m/Y') ?? '—' }}</td>
                    <td>{{ $e->receipt_number ?? '—' }}</td>
                    <td>{{ $e->notes ?? '—' }}</td>
                    <td>{{ $money($e->amount_cents) }}</td>
                    <td>
                        @if ($e->result === 'approved') <span class="badge processed">Aprovada</span>
                        @elseif ($e->result === 'rejected')
                            <span class="badge failed">Reprovada</span>
                            <ul>@foreach ($e->rejection_reasons as $reason) <li>{{ $reason }}</li> @endforeach</ul>
                        @else —
                        @endif
                    </td>
                </tr>
            @endforeach
        </table>
    </div>

    @if ($r->attempts->isNotEmpty())
        <h2>Histórico de processamento</h2>
        <div class="table card">
            <table>
                <tr><th>#</th><th>Início</th><th>Fim</th><th>Resultado</th></tr>
                @foreach ($r->attempts as $a)
                    <tr>
                        <td>{{ $a->attempt_number }}</td>
                        <td>{{ $date($a->started_at) }}</td>
                        <td>{{ $date($a->finished_at) }}</td>
                        {{-- A mensagem técnica fica no banco e nos logs, não na tela. --}}
                        <td>{{ ['running' => 'Em execução', 'succeeded' => 'Sucesso', 'failed' => 'Erro técnico'][$a->status] ?? $a->status }}</td>
                    </tr>
                @endforeach
            </table>
        </div>
    @endif
</div>
