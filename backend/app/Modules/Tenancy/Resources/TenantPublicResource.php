<?php

namespace App\Modules\Tenancy\Resources;

use App\Models\Tenant;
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
        $timezone = is_string($this->timezone) && $this->timezone !== ''
            ? $this->timezone
            : (string) config('mediturno.timezone', 'America/Guayaquil');

        $primaryColor = $this->setting('branding.primary_color');
        $logoUrl = $this->setting('branding.logo_url');

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'timezone' => $timezone,
            'branding' => [
                'primary_color' => is_string($primaryColor) && $primaryColor !== '' ? $primaryColor : '#696cff',
                'logo_url' => is_string($logoUrl) && $logoUrl !== '' ? $logoUrl : null,
            ],
        ];
    }
}
