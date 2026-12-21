<?php

namespace App\Services\Implementation;

use App\DTOs\ReimbursementDTO;
use App\Enums\RequestStatus;
use App\Models\ReimbursementRequest;
use App\Repositories\Contracts\ReimbursementRepositoryInterface;
use App\Services\Contracts\ReimbursementServiceInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class ReimbursementService implements ReimbursementServiceInterface
{
    private ReimbursementRepositoryInterface $reimbursementRepository;
    public function __construct(
        ReimbursementRepositoryInterface $reimbursementRepository
    ){
        $this->reimbursementRepository = $reimbursementRepository;
    }

    public function list(ReimbursementDTO $reimbursementDTO): Collection|LengthAwarePaginator
    {
        $this->authorizeOwnerOf($reimbursementDTO->user_id);
        return $this->reimbursementRepository->list($reimbursementDTO);
    }

    public function findById(int $id): ReimbursementRequest
    {
        $reimbursement = $this->reimbursementRepository->findById($id);
        abort_unless($reimbursement->user_id === auth()->id(), 404);

        return $reimbursement;
    }

    /** Uso do worker (sem usuário autenticado): busca a solicitação travando a linha. */
    public function findForProcessing(int $id): ReimbursementRequest
    {
        return $this->reimbursementRepository->findByIdForUpdate($id);
    }

    public function create(ReimbursementDTO $reimbursementDTO): ReimbursementRequest
    {
        $this->authorizeOwnerOf($reimbursementDTO->user_id);
        return $this->reimbursementRepository->create($reimbursementDTO);
    }

    public function update(ReimbursementDTO $reimbursementDTO, int $id): ReimbursementRequest
    {
        $reimbursement = $this->findEditableById($id);

        return $this->reimbursementRepository->update($reimbursementDTO, $reimbursement);
    }

    public function updateProcessInProgressRequest(ReimbursementRequest $request): ReimbursementRequest
    {
        $dto = ReimbursementDTO::fromArray([
            'status' => RequestStatus::PROCESSING,
        ]);
        return $this->reimbursementRepository->update($dto, $request);
    }

    public function updateProcessedRequest(ReimbursementRequest $request, ReimbursementDTO $reimbursementDTO): ReimbursementRequest
    {
        return $this->reimbursementRepository->update($reimbursementDTO, $request);
    }

    public function updatePendingRequest(ReimbursementRequest $request): void
    {
        $dto = ReimbursementDTO::fromArray([
            'status' => RequestStatus::PENDING,
        ]);
        $this->reimbursementRepository->update($dto, $request);
    }

    public function updateFailedRequest(ReimbursementRequest $request): void
    {
        $dto = ReimbursementDTO::fromArray([
            'status' => RequestStatus::FAILED,
        ]);
        $this->reimbursementRepository->update($dto, $request);
    }


    public function delete(int $id): void
    {
        $reimbursement = $this->findEditableById($id);
        $this->reimbursementRepository->delete($reimbursement);
    }

    private function authorizeOwnerOf(int $id): void
    {
        abort_unless($id === auth()->id(), 403);
    }

    private function findEditableById(int $id): ReimbursementRequest
    {
        $reimbursement = $this->findById($id);
        abort_unless(
            $reimbursement->status === RequestStatus::DRAFT,
            409,
            'A solicitação já foi enviada e não pode mais ser alterada.'
        );

        return $reimbursement;
    }
}
