<?php

namespace App\Modules\Schedules\Resources;

use App\Models\BlockedSlot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin BlockedSlot
 */
class BlockedSlotResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $tz = (string) config('mediturno.timezone', 'America/Guayaquil');

        return [
            'id' => $this->id,
            'doctor_id' => $this->doctor_id,
            'starts_at' => $this->starts_at->copy()->setTimezone($tz)->toIso8601String(),
            'ends_at' => $this->ends_at->copy()->setTimezone($tz)->toIso8601String(),
            'reason' => $this->reason,
        ];
    }
}
