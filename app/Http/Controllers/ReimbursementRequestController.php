<?php

namespace App\Http\Controllers;

use App\Enums\RequestStatus;
use App\Models\ReimbursementRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReimbursementRequestController extends Controller
{
    public const PER_PAGE = 10;

    /**
     * Lista as solicitações do usuário logado, 10 por página. Os filtros ficam na
     * query string (?status=pending&de=2026-01-01&ate=2026-01-31&page=2), então
     * dá para recarregar ou compartilhar o endereço sem perder a busca.
     * O período considera a data de criação; valores inválidos são ignorados.
     */
    public function index(Request $request): Response
    {
        $status = RequestStatus::tryFrom($this->queryString($request, 'status'));
        $from = $this->date($this->queryString($request, 'de'));
        $to = $this->date($this->queryString($request, 'ate'));

        $page = $request->user()->reimbursementRequests()
            ->when($status, fn ($query, RequestStatus $status) => $query->where('status', $status))
            ->when($from, fn ($query, CarbonImmutable $from) => $query->where('created_at', '>=', $from->startOfDay()))
            ->when($to, fn ($query, CarbonImmutable $to) => $query->where('created_at', '<=', $to->endOfDay()))
            ->latest()
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // A tela se atualiza sozinha só enquanto alguma solicitação da página está na fila.
        $shouldPoll = $page->getCollection()->contains(
            fn (ReimbursementRequest $item) => in_array($item->status, [RequestStatus::Pending, RequestStatus::Processing], true),
        );

        return Inertia::render('reimbursements/index', [
            'requests' => $page->through(fn (ReimbursementRequest $item) => [
                'id' => $item->id,
                'protocol' => $item->protocol,
                'createdAt' => $item->created_at->format('d/m/Y'),
                'department' => $item->department,
                'status' => $item->status->value,
                'statusLabel' => $item->status->label(),
                'processedAt' => $item->processed_at?->format('d/m/Y H:i'),
                'totalRequested' => $item->total_requested,
                'totalApproved' => $item->status === RequestStatus::Processed ? $item->total_approved : null,
                'showUrl' => route('reimbursements.show', $item),
            ]),
            'filters' => [
                'status' => $status?->value ?? '',
                'de' => $from?->format('Y-m-d') ?? '',
                'ate' => $to?->format('Y-m-d') ?? '',
            ],
            'statuses' => array_map(
                fn (RequestStatus $case) => ['value' => $case->value, 'label' => $case->label()],
                RequestStatus::cases(),
            ),
            'shouldPoll' => $shouldPoll,
        ]);
    }

    private function queryString(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_string($value) ? $value : '';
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
}
