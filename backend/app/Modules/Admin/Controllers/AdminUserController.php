<?php

namespace App\Modules\Admin\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Admin\Requests\ListUsersRequest;
use App\Modules\Admin\Requests\StoreAdminUserRequest;
use App\Modules\Admin\Requests\UpdateAdminUserRequest;
use App\Modules\Admin\Services\AdminUserService;
use App\Modules\Users\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AdminUserController extends Controller
{
    public function __construct(
        private readonly AdminUserService $adminUserService,
    ) {}

    public function index(ListUsersRequest $request): AnonymousResourceCollection
    {
        $users = $this->adminUserService->list($request->validated());

        return UserResource::collection($users);
    }

    public function show(User $user): UserResource
    {
        $user->load(['patient', 'doctor']);

        return new UserResource($user);
    }

    public function store(StoreAdminUserRequest $request): JsonResponse
    {
        $user = $this->adminUserService->create($request->validated());

        return (new UserResource($user))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateAdminUserRequest $request, User $user): UserResource
    {
        $updated = $this->adminUserService->update($user, $request->validated());

        return new UserResource($updated);
    }

    public function toggleActive(Request $request, User $user): UserResource
    {
        $updated = $this->adminUserService->toggleActive($request->user(), $user);

        return new UserResource($updated);
    }
}
