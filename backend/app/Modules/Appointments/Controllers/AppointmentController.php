<?php

namespace App\Modules\Appointments\Controllers;

use App\Enums\AppointmentStatus;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Modules\Appointments\Requests\CancelAppointmentRequest;
use App\Modules\Appointments\Requests\ListAppointmentsRequest;
use App\Modules\Appointments\Requests\RescheduleAppointmentRequest;
use App\Modules\Appointments\Requests\StoreAppointmentRequest;
use App\Modules\Appointments\Requests\UpdateAppointmentStatusRequest;
use App\Modules\Appointments\Resources\AppointmentResource;
use App\Modules\Appointments\Services\AppointmentService;
use App\Modules\Tenancy\Scopes\TenantScope;
use App\Modules\Tenancy\Scopes\UserTenantScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class AppointmentController extends Controller
{
    public function __construct(
        private readonly AppointmentService $appointmentService,
    ) {}

    public function index(ListAppointmentsRequest $request): AnonymousResourceCollection
    {
        $appointments = $this->appointmentService->listForUser(
            $request->user(),
            $request->validated(),
        );

        return AppointmentResource::collection($appointments);
    }

    public function show(Request $request, Appointment $appointment): AppointmentResource
    {
        Gate::forUser($request->user())->authorize('view', $appointment);

        $appointment->load([
            'patient.user:id,name',
            'doctor' => fn ($query) => $query
                ->withoutGlobalScope(TenantScope::class)
                ->with(['user' => fn ($u) => $u->withoutGlobalScope(UserTenantScope::class)->select(['id', 'name'])]),
            'specialty' => fn ($query) => $query
                ->withoutGlobalScope(TenantScope::class)
                ->select(['id', 'name']),
            'tenant',
        ]);

        return new AppointmentResource($appointment);
    }

    public function store(StoreAppointmentRequest $request): JsonResponse
    {
        $appointment = $this->appointmentService->book(
            $request->user(),
            $request->validated(),
        );

        return (new AppointmentResource($appointment))
            ->response()
            ->setStatusCode(201);
    }

    public function cancel(CancelAppointmentRequest $request, Appointment $appointment): AppointmentResource
    {
        $cancelled = $this->appointmentService->cancel(
            $request->user(),
            $appointment,
            $request->validated('cancellation_reason'),
        );

        return new AppointmentResource($cancelled);
    }

    public function reschedule(RescheduleAppointmentRequest $request, Appointment $appointment): AppointmentResource
    {
        $rescheduled = $this->appointmentService->reschedule(
            $request->user(),
            $appointment,
            $request->validated(),
        );

        return new AppointmentResource($rescheduled);
    }

    public function updateStatus(UpdateAppointmentStatusRequest $request, Appointment $appointment): AppointmentResource
    {
        $updated = $this->appointmentService->updateStatus(
            $request->user(),
            $appointment,
            AppointmentStatus::from((string) $request->validated('status')),
        );

        return new AppointmentResource($updated);
    }
}
