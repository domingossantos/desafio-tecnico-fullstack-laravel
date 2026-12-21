<?php

namespace App\Http\Controllers;

use App\DTOs\UserDTO;
use App\Http\Requests\User\IndexUserRequest;
use App\Http\Requests\User\StoreUserRequest;
use App\Http\Requests\User\UpdateUserRequest;
use App\Models\User;
use App\Services\Contracts\UserServiceInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Http\Response;

class UserController extends Controller
{
    private UserServiceInterface $userService;
    public function __construct(UserServiceInterface $userService){
        $this->userService = $userService;
    }

    public function index(){

    }

    public function list(IndexUserRequest $request): JsonResponse
    {
        $dto = UserDTO::fromArray($request->validated());

        return response()->json($this->userService->list($dto));
    }

    public function show(int $id): JsonResponse
    {
        Gate::authorize('view', User::findOrFail($id));

        return response()->json($this->userService->findById($id));
    }

    public function create(StoreUserRequest $request): JsonResponse
    {
        $dto = UserDTO::fromArray($request->validated());

        return response()->json($this->userService->create($dto), 201);
    }

    public function update(int $id, UpdateUserRequest $request): JsonResponse
    {
        $dto = UserDTO::fromArray($request->validated());

        return response()->json($this->userService->update($dto, $id));
    }

    public function delete(int $id): Response
    {
        Gate::authorize('delete', User::findOrFail($id));

        $this->userService->delete($id);

        return response()->noContent();
    }
}
