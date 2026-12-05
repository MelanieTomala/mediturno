<?php

namespace App\Modules\Tenancy\Resources;

use App\Models\Tenant;
use App\Modules\Tenancy\Services\TenantSettingsResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Tenant
 */
class TenantPublicResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var TenantSettingsResolver $settings */
        $settings = app(TenantSettingsResolver::class);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'timezone' => $settings->timezone(),
            'branding' => $settings->branding(),
        ];
    }
}
