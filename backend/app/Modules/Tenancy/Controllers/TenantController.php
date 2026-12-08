<?php

namespace App\Modules\Tenancy\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Modules\Tenancy\Resources\TenantPublicResource;
use App\Modules\Tenancy\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TenantController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(): AnonymousResourceCollection
    {
        $tenants = Tenant::query()
            ->active()
            ->orderBy('name')
            ->get();

        return TenantPublicResource::collection($tenants);
    }

    public function show(): TenantPublicResource|JsonResponse
    {
        $tenant = $this->tenantContext->get();

        if ($tenant === null) {
            return response()->json([
                'message' => 'A tenant identifier is required.',
                'code' => 'TENANT_REQUIRED',
            ], 400);
        }

        return new TenantPublicResource($tenant);
    }
}
