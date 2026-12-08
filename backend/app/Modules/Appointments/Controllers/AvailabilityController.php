<?php

namespace App\Modules\Appointments\Controllers;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Doctor;
use App\Modules\Appointments\Requests\AvailabilityRequest;
use App\Modules\Appointments\Services\AvailabilityService;
use App\Modules\Tenancy\Services\TenantContext;
use App\Modules\Tenancy\Services\TenantSettingsResolver;
use Illuminate\Http\JsonResponse;

class AvailabilityController extends Controller
{
    public function __construct(
        private readonly AvailabilityService $availabilityService,
        private readonly TenantContext $tenantContext,
        private readonly TenantSettingsResolver $settings,
    ) {}

    public function show(AvailabilityRequest $request, int $doctor): JsonResponse
    {
        $doctorModel = $this->tenantContext->hasTenant()
            ? Doctor::query()->with('tenant')->findOrFail($doctor)
            : Doctor::withoutTenantScope()->with('tenant')->findOrFail($doctor);

        if ($doctorModel->tenant === null || ! $doctorModel->tenant->isActive()) {
            throw new BusinessRuleException(
                'This tenant is currently suspended.',
                'TENANT_SUSPENDED',
                403,
            );
        }

        $date = (string) $request->validated('date');

        [$tz, $slots] = $this->tenantContext->runFor($doctorModel->tenant, function () use ($doctorModel, $date): array {
            return [
                $this->settings->timezone(),
                $this->availabilityService->getAvailableSlots($doctorModel, $date),
            ];
        });

        return response()->json([
            'doctor_id' => $doctorModel->id,
            'date' => $date,
            'timezone' => $tz,
            'slots' => $slots,
        ]);
    }
}
