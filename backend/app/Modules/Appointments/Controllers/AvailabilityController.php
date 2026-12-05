<?php

namespace App\Modules\Appointments\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Doctor;
use App\Modules\Appointments\Requests\AvailabilityRequest;
use App\Modules\Appointments\Services\AvailabilityService;
use App\Modules\Tenancy\Services\TenantSettingsResolver;
use Illuminate\Http\JsonResponse;

class AvailabilityController extends Controller
{
    public function __construct(
        private readonly AvailabilityService $availabilityService,
        private readonly TenantSettingsResolver $settings,
    ) {}

    public function show(AvailabilityRequest $request, Doctor $doctor): JsonResponse
    {
        $date = (string) $request->validated('date');
        $tz = $this->settings->timezone();

        $slots = $this->availabilityService->getAvailableSlots($doctor, $date);

        return response()->json([
            'doctor_id' => $doctor->id,
            'date' => $date,
            'timezone' => $tz,
            'slots' => $slots,
        ]);
    }
}
