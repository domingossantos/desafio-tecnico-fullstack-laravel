<?php

namespace App\Http\Controllers;

use App\Enums\RequestStatus;
use App\Models\ReimbursementRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Início: os rascunhos do usuário, para retomar de onde parou.
     */
    public function __invoke(Request $request): Response
    {
        $drafts = $request->user()->reimbursementRequests()
            ->where('status', RequestStatus::Draft)
            ->latest('updated_at')
            ->get()
            ->map(fn (ReimbursementRequest $draft) => [
                'id' => $draft->id,
                'justification' => Str::limit($draft->justification, 80),
                'department' => $draft->department,
                'total' => $draft->total_requested,
                'updatedAt' => $draft->updated_at->format('d/m/Y H:i'),
                'editUrl' => route('reimbursements.edit', $draft),
            ]);

        return Inertia::render('dashboard', ['drafts' => $drafts]);
    }
}
