<?php

namespace App\Repositories\Implementation;

use App\DTOs\ReimbursementDTO;
use App\Models\ReimbursementRequest;
use App\Repositories\Contracts\ReimbursementRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class ReimbursementRepository implements ReimbursementRepositoryInterface
{
    private ReimbursementRequest $model;
    public function __construct(ReimbursementRequest $model){
        $this->model = $model;
    }

    public function list(ReimbursementDTO $reimbursementDTO): Collection|LengthAwarePaginator
    {
        $query = $this->model->
            when($reimbursementDTO->user_id, function ($query) use ($reimbursementDTO) {
                $query->where('user_id', $reimbursementDTO->user_id);
            })
            ->when($reimbursementDTO->department_id, function ($query) use ($reimbursementDTO) {
                $query->where('department_id', $reimbursementDTO->department_id);
            })
            ->when($reimbursementDTO->status, function ($query) use ($reimbursementDTO) {
                $query->where('status', $reimbursementDTO->status);
            })
            ->when($reimbursementDTO->processed_at, function ($query) use ($reimbursementDTO) {
                $query->whereBetween('processed_at', $reimbursementDTO->processed_at);
            })
            ->when($reimbursementDTO->created_at, function ($query) use ($reimbursementDTO) {
                $query->whereBetween('created_at', $reimbursementDTO->created_at);
            })
            ->when($reimbursementDTO->updated_at, function ($query) use ($reimbursementDTO) {
                $query->whereBetween('updated_at', $reimbursementDTO->updated_at);
            });

        $query->latest('id'); // mais novas primeiro; ordem estável para paginar

        return is_numeric($reimbursementDTO->perPage)
            ? $query->paginate((int) $reimbursementDTO->perPage)
            : $query->get();
    }

    public function findById(int $id): ReimbursementRequest
    {
        return $this->model->with('expenses')->findOrFail($id);
    }

    /**
     * Trava a linha até o fim da transação (só tem efeito dentro de DB::transaction).
     * Não carrega as despesas: reservar a solicitação e registrar falha não dependem delas.
     */
    public function findByIdForUpdate(int $id): ReimbursementRequest
    {
        return $this->model->lockForUpdate()->findOrFail($id);
    }

    public function create(ReimbursementDTO $reimbursementDTO): ReimbursementRequest
    {
        // fresh(): devolve também os defaults do banco (status = draft, totais)
        return $this->model->create($reimbursementDTO->toArray())->fresh();
    }

    public function update(ReimbursementDTO $reimbursementDTO, ReimbursementRequest $reimbursementRequest): ReimbursementRequest
    {
        foreach ($reimbursementDTO->toArray() as $dbCol => $value) {
            if ($value === null) {
                continue; // campo não enviado: mantém o valor atual
            }
            $reimbursementRequest->{$dbCol} = $value;
        }

        $reimbursementRequest->save();
        return $reimbursementRequest;
    }

    public function delete(ReimbursementRequest $reimbursementRequest): void
    {
        $reimbursementRequest->delete();
    }
}
