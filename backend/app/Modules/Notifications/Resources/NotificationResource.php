<?php

namespace App\Modules\Notifications\Resources;

use App\Models\Notification;
use App\Modules\Tenancy\Services\TenantSettingsResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Notification
 */
class NotificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $tz = app(TenantSettingsResolver::class)->timezone();

        return [
            'id' => $this->id,
            'type' => $this->type,
            'data' => $this->data,
            'read_at' => $this->read_at?->copy()->setTimezone($tz)->toIso8601String(),
            'created_at' => $this->created_at?->copy()->setTimezone($tz)->toIso8601String(),
        ];
    }
}
