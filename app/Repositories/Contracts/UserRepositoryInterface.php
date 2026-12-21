<?php

namespace App\Repositories\Contracts;

use App\DTOs\UserDTO;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

interface UserRepositoryInterface
{
    public function list(UserDTO $userDTO): Collection|LengthAwarePaginator;
    public function findById(int $id): User;
    public function create(UserDTO $userDTO): User;
    public function update(UserDTO $userDTO, User $user): User;
    public function delete(User $user): void;
}
