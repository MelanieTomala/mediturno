<?php

namespace App\Modules\Doctors\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Doctor;
use App\Modules\Doctors\Requests\StoreDoctorRequest;
use App\Modules\Doctors\Requests\UpdateDoctorRequest;
use App\Modules\Doctors\Resources\DoctorResource;
use App\Modules\Doctors\Services\DoctorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DoctorController extends Controller
{
    public function __construct(
        private readonly DoctorService $doctorService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user('sanctum');

        $doctors = $this->doctorService->paginate([
            'specialty_id' => $request->filled('specialty_id') ? (int) $request->input('specialty_id') : null,
            'tenant_id' => $request->filled('tenant_id') ? (int) $request->input('tenant_id') : null,
            'search' => $request->input('search'),
            'include_inactive' => $request->boolean('include_inactive') && $user?->isAdmin(),
            'per_page' => $request->integer('per_page', 15),
        ]);

        return DoctorResource::collection($doctors);
    }

    public function show(int $doctor): DoctorResource
    {
        return new DoctorResource($this->doctorService->findPublic($doctor));
    }

    public function store(StoreDoctorRequest $request): JsonResponse
    {
        $doctor = $this->doctorService->create($request->validated());

        return (new DoctorResource($doctor))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateDoctorRequest $request, Doctor $doctor): DoctorResource
    {
        $updated = $this->doctorService->update($doctor, $request->user(), $request->validated());

        return new DoctorResource($updated);
    }
}
