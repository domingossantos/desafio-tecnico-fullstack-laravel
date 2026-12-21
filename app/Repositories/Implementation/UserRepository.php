<?php

namespace App\Repositories\Implementation;

use App\DTOs\UserDTO;
use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class UserRepository implements UserRepositoryInterface
{
    private User $model;
    public function __construct(User $user){
        $this->model = $user;
    }

    public function list(UserDTO $userDTO): Collection|LengthAwarePaginator
    {
        $query = $this->model
            ->when($userDTO->name, function ($query) use ($userDTO) {
                $query->where('name', 'LIKE', "%{$userDTO->name}%");
            })
            ->when($userDTO->email, function ($query) use ($userDTO) {
                $query->where('email', 'LIKE', "%{$userDTO->email}%");
            })
            ->when($userDTO->cpf, function ($query) use ($userDTO) {
                $query->where('cpf', $userDTO->cpf);
            })
            ->when($userDTO->created_at, function ($query) use ($userDTO) {
                $query->whereBetween('created_at', $userDTO->created_at);
            })
            ->when($userDTO->updated_at, function ($query) use ($userDTO) {
                $query->whereBetween('updated_at', $userDTO->updated_at);
            });

        return is_numeric($userDTO->perPage)
            ? $query->paginate((int) $userDTO->perPage)
            : $query->get();
    }

    public function findById(int $id): User
    {
        return $this->model->findOrFail($id);
    }

    public function create(UserDTO $userDTO): User
    {
        return $this->model->create($userDTO->toArray());
    }

    public function update(UserDTO $userDTO, User $user): User
    {
        foreach ($userDTO->toArray() as $dbCol => $value) {
            if ($value === null) {
                continue; // campo não enviado: mantém o valor atual
            }
            $user->{$dbCol} = $value;
        }
        $user->save();
        return $user;
    }

    public function delete(User $user): void
    {
        $user->delete();
    }
}
