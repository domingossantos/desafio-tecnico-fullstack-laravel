<?php

namespace App\Services\Implementation;

use App\Enums\RequestStatus;
use App\Jobs\ProcessReimbursementJob;
use App\Models\ReimbursementRequest;
use App\Services\Contracts\ReimbursementServiceInterface;
use App\Services\Contracts\ReimbursementSubmissionServiceInterface;
use App\Validators\ReimbursementSubmitValidator;
use Illuminate\Support\Facades\DB;

class ReimbursementSubmissionService implements ReimbursementSubmissionServiceInterface
{
    private ReimbursementServiceInterface $reimbursementService;
    private ReimbursementSubmitValidator $submitValidator;
    public function __construct(ReimbursementServiceInterface $reimbursementService, ReimbursementSubmitValidator $submitValidator){
        $this->reimbursementService = $reimbursementService;
        $this->submitValidator = $submitValidator;
    }

    /**
     * Envia o rascunho para processamento (RF03): valida, passa para "pending" e
     * despacha o Job. Responde sem esperar a análise.
     */
    public function submit(int $id): ReimbursementRequest
    {
        // Dono da solicitação (404 se for de outro usuário).
        $this->reimbursementService->findById($id);

        return DB::transaction(function () use ($id) {
            // lockForUpdate: um segundo envio simultâneo espera aqui e então vê "pending" -> 409.
            $reimbursement = ReimbursementRequest::query()->lockForUpdate()->findOrFail($id);

            abort_unless(
                $reimbursement->status === RequestStatus::DRAFT,
                409,
                'A solicitação já foi enviada.'
            );

            $reimbursement->load('expenses');
            $this->submitValidator->validate($reimbursement);

            $reimbursement->total_requested = number_format((float) $reimbursement->expenses->sum('amount'), 2, '.', '');
            $reimbursement->status = RequestStatus::PENDING;
            $reimbursement->save();

            // afterCommit: o Job só vai para a fila depois que o status "pending" estiver gravado.
            ProcessReimbursementJob::dispatch($reimbursement->id)->afterCommit();

            return $reimbursement;
        });
    }

    /**
     * Valida no servidor a etapa do wizard (1, 2 ou 3) sobre o que está salvo no rascunho.
     * Não altera nada: só responde 200 ou 422.
     */
    public function validateStep(int $id, int $step): ReimbursementRequest
    {
        $reimbursement = $this->reimbursementService->findById($id);

        abort_unless(
            $reimbursement->status === RequestStatus::DRAFT,
            409,
            'A solicitação já foi enviada.'
        );

        $this->submitValidator->validate($reimbursement->load('expenses'), $step);

        return $reimbursement;
    }

    /** Reprocessamento manual de solicitação com falha definitiva (RF07). */
    public function reprocess(int $id): ReimbursementRequest
    {
        $this->reimbursementService->findById($id);

        return DB::transaction(function () use ($id) {
            $reimbursement = ReimbursementRequest::query()->lockForUpdate()->findOrFail($id);

            abort_unless(
                $reimbursement->status === RequestStatus::FAILED,
                409,
                'Só é possível reprocessar solicitações com falha.'
            );

            $reimbursement->status = RequestStatus::PENDING;
            $reimbursement->save();

            ProcessReimbursementJob::dispatch($reimbursement->id)->afterCommit();

            return $reimbursement;
        });
    }
}
