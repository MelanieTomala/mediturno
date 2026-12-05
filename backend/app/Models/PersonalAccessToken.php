<?php

namespace App\Models;

use App\Modules\Tenancy\Scopes\UserTenantScope;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

class PersonalAccessToken extends SanctumPersonalAccessToken
{
    /**
     * Resolve the token owner without UserTenantScope so EnsureTenantMatch can
     * explicitly detect cross-tenant token usage and return 403 TENANT_MISMATCH.
     */
    public function tokenable(): MorphTo
    {
        return parent::tokenable()->withoutGlobalScope(UserTenantScope::class);
    }
}
