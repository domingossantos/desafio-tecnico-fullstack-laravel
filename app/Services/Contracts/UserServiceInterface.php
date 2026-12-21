<?php

namespace App\Services\Contracts;

use App\DTOs\UserDTO;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

interface UserServiceInterface
{
    public function list(UserDTO $userDTO): Collection|LengthAwarePaginator;
    public function findById(int $id): User;
    public function create(UserDTO $userDTO): User;
    public function update(UserDTO $userDTO, int $id): User;
    public function delete(int $id): void;
}
