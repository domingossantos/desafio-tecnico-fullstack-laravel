<?php

namespace App\Http\Controllers;

use App\Enums\RequestStatus;
use App\Models\ReimbursementRequest;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    private const RECENT_LIMIT = 5;

    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        $summary = $user->reimbursementRequests()
            ->selectRaw('COUNT(*) AS total_count')
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS draft_count', [RequestStatus::Draft->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS pending_count', [RequestStatus::Pending->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS processing_count', [RequestStatus::Processing->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS processed_count', [RequestStatus::Processed->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS failed_count', [RequestStatus::Failed->value])
            ->selectRaw('COALESCE(SUM(total_requested_cents), 0) AS total_requested_cents')
            ->selectRaw('COALESCE(SUM(total_approved_cents), 0) AS total_approved_cents')
            ->selectRaw('COALESCE(SUM(total_rejected_cents), 0) AS total_rejected_cents')
            ->toBase()
            ->first();

        $recentRequests = $user->reimbursementRequests()
            ->select([
                'uuid',
                'protocol',
                'status',
                'total_requested_cents',
                'created_at',
                'processed_at',
            ])
            ->withCount('expenses')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::RECENT_LIMIT)
            ->get()
            ->map(fn (ReimbursementRequest $reimbursementRequest): array => $this->serializeSummary($reimbursementRequest))
            ->all();

        $pendingCount = (int) ($summary->pending_count ?? 0);
        $processingCount = (int) ($summary->processing_count ?? 0);

        return Inertia::render('dashboard', [
            'overview' => [
                'counts' => [
                    'total' => (int) ($summary->total_count ?? 0),
                    'draft' => (int) ($summary->draft_count ?? 0),
                    'pending' => $pendingCount,
                    'processing' => $processingCount,
                    'in_progress' => $pendingCount + $processingCount,
                    'processed' => (int) ($summary->processed_count ?? 0),
                    'failed' => (int) ($summary->failed_count ?? 0),
                ],
                'totals' => [
                    'requested_cents' => (int) ($summary->total_requested_cents ?? 0),
                    'approved_cents' => (int) ($summary->total_approved_cents ?? 0),
                    'rejected_cents' => (int) ($summary->total_rejected_cents ?? 0),
                ],
                'recentRequests' => $recentRequests,
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeSummary(ReimbursementRequest $request): array
    {
        return [
            'uuid' => $request->getKey(),
            'protocol' => $request->protocol,
            'status' => $request->status->value,
            'status_label' => $request->status->label(),
            'total_requested_cents' => (int) $request->total_requested_cents,
            'created_at' => $request->created_at?->toIso8601String(),
            'processed_at' => $request->processed_at?->toIso8601String(),
            'expenses_count' => (int) ($request->expenses_count ?? 0),
        ];
    }
}
