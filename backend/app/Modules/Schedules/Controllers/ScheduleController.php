<?php

namespace App\Modules\Schedules\Controllers;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Doctor;
use App\Models\Schedule;
use App\Modules\Schedules\Requests\UpsertScheduleRequest;
use App\Modules\Schedules\Resources\ScheduleResource;
use App\Modules\Schedules\Services\ScheduleService;
use App\Modules\Tenancy\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ScheduleController extends Controller
{
    public function __construct(
        private readonly ScheduleService $scheduleService,
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(int $doctor): AnonymousResourceCollection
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

        $schedules = $this->tenantContext->runFor(
            $doctorModel->tenant,
            fn () => $this->scheduleService->listForDoctor($doctorModel),
        );

        return ScheduleResource::collection($schedules);
    }

    public function store(UpsertScheduleRequest $request, Doctor $doctor): JsonResponse
    {
        $schedule = $this->scheduleService->create($doctor, $request->validated());

        return (new ScheduleResource($schedule))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpsertScheduleRequest $request, Schedule $schedule): ScheduleResource
    {
        $updated = $this->scheduleService->update($schedule, $request->validated());

        return new ScheduleResource($updated);
    }

    public function destroy(Request $request, Schedule $schedule): Response
    {
        if (! $request->user()->can('manage', $schedule)) {
            abort(403, 'This action is unauthorized.');
        }

        $this->scheduleService->delete($schedule);

        return response()->noContent();
    }
}
