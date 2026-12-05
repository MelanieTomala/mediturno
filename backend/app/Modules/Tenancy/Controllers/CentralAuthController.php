<?php

namespace App\Modules\Tenancy\Controllers;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Tenancy\Requests\CentralLoginRequest;
use App\Modules\Users\Resources\UserResource;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;

class CentralAuthController extends Controller
{
    public function login(CentralLoginRequest $request): JsonResponse
    {
        $normalizedEmail = mb_strtolower(trim((string) $request->validated('email')));

        /** @var User|null $user */
        $user = User::withoutTenantScope()
            ->whereRaw('lower(email) = ?', [$normalizedEmail])
            ->orderByRaw('tenant_id IS NOT NULL')
            ->first();

        if ($user === null || ! Hash::check((string) $request->validated('password'), $user->password)) {
            throw new AuthenticationException('Invalid credentials.');
        }

        if (! $user->isSuperAdmin() || $user->tenant_id !== null) {
            abort(403, 'This action is unauthorized.');
        }

        if (! $user->is_active) {
            throw new BusinessRuleException(
                'Your account is inactive. Please contact an administrator.',
                'USER_INACTIVE',
                403,
            );
        }

        $token = $user->createToken('central-api')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => new UserResource($user),
        ]);
    }

    public function logout(Request $request): Response
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->noContent();
    }
}
