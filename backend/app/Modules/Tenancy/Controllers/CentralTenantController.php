<?php

namespace App\Modules\Tenancy\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Modules\Tenancy\Requests\StoreTenantRequest;
use App\Modules\Tenancy\Requests\UpdateTenantRequest;
use App\Modules\Tenancy\Resources\TenantResource;
use App\Modules\Tenancy\Services\CentralTenantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CentralTenantController extends Controller
{
    public function __construct(
        private readonly CentralTenantService $centralTenantService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $tenants = $this->centralTenantService->list([
            'status' => $request->query('status'),
            'search' => $request->query('search'),
            'per_page' => (int) $request->query('per_page', 15),
        ]);

        return TenantResource::collection($tenants);
    }

    public function show(Tenant $tenant): TenantResource
    {
        return new TenantResource($tenant);
    }

    public function store(StoreTenantRequest $request): JsonResponse
    {
        $tenant = $this->centralTenantService->create($request->validated());

        return (new TenantResource($tenant))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateTenantRequest $request, Tenant $tenant): TenantResource
    {
        return new TenantResource(
            $this->centralTenantService->update($tenant, $request->validated())
        );
    }

    public function suspend(Tenant $tenant): TenantResource
    {
        return new TenantResource($this->centralTenantService->suspend($tenant));
    }

    public function activate(Tenant $tenant): TenantResource
    {
        return new TenantResource($this->centralTenantService->activate($tenant));
    }

    public function metrics(): JsonResponse
    {
        return response()->json($this->centralTenantService->platformMetrics());
    }
}
