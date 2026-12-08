<?php

namespace App\Modules\Specialties\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Specialty;
use App\Modules\Specialties\Requests\StoreSpecialtyRequest;
use App\Modules\Specialties\Requests\UpdateSpecialtyRequest;
use App\Modules\Specialties\Resources\SpecialtyResource;
use App\Modules\Specialties\Services\SpecialtyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SpecialtyController extends Controller
{
    public function __construct(
        private readonly SpecialtyService $specialtyService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user('sanctum');
        $includeInactive = $request->boolean('include_inactive') && $user?->isAdmin();
        $tenantId = $request->filled('tenant_id') ? (int) $request->input('tenant_id') : null;

        return SpecialtyResource::collection(
            $this->specialtyService->list($includeInactive, $tenantId),
        );
    }

    public function show(int $specialty): SpecialtyResource
    {
        return new SpecialtyResource($this->specialtyService->findPublic($specialty));
    }

    public function store(StoreSpecialtyRequest $request): JsonResponse
    {
        $specialty = $this->specialtyService->create($request->validated());

        return (new SpecialtyResource($specialty))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateSpecialtyRequest $request, Specialty $specialty): SpecialtyResource
    {
        $updated = $this->specialtyService->update($specialty, $request->validated());

        return new SpecialtyResource($updated);
    }

    public function deactivate(Specialty $specialty): SpecialtyResource
    {
        return new SpecialtyResource($this->specialtyService->setActive($specialty, false));
    }

    public function activate(Specialty $specialty): SpecialtyResource
    {
        return new SpecialtyResource($this->specialtyService->setActive($specialty, true));
    }
}
