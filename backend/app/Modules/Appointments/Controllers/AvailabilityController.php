<?php

namespace App\Modules\Appointments\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Doctor;
use App\Modules\Appointments\Requests\AvailabilityRequest;
use App\Modules\Appointments\Services\AvailabilityService;
use Illuminate\Http\JsonResponse;

class AvailabilityController extends Controller
{
    public function __construct(
        private readonly AvailabilityService $availabilityService,
    ) {}

    public function show(AvailabilityRequest $request, Doctor $doctor): JsonResponse
    {
        $date = (string) $request->validated('date');
        $tz = (string) config('mediturno.timezone', 'America/Guayaquil');

        $slots = $this->availabilityService->getAvailableSlots($doctor, $date);

        return response()->json([
            'doctor_id' => $doctor->id,
            'date' => $date,
            'timezone' => $tz,
            'slots' => $slots,
        ]);
    }
}
