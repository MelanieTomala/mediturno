<?php

namespace App\Modules\Tenancy\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tenancy\Resources\TenantPublicResource;
use App\Modules\Tenancy\Services\TenantContext;

class TenantController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function show(): TenantPublicResource
    {
        return new TenantPublicResource($this->tenantContext->get());
    }
}
