<?php

namespace App\Modules\Schedules\Controllers;

use App\Http\Controllers\Controller;
use App\Models\BlockedSlot;
use App\Models\Doctor;
use App\Models\Schedule;
use App\Modules\Schedules\Requests\StoreBlockedSlotRequest;
use App\Modules\Schedules\Resources\BlockedSlotResource;
use App\Modules\Schedules\Services\BlockedSlotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class BlockedSlotController extends Controller
{
    public function __construct(
        private readonly BlockedSlotService $blockedSlotService,
    ) {}

    public function index(Request $request, Doctor $doctor): AnonymousResourceCollection
    {
        if (! $request->user()->can('manageForDoctor', [Schedule::class, $doctor])) {
            abort(403, 'This action is unauthorized.');
        }

        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $slots = $this->blockedSlotService->listForDoctor(
            $doctor,
            $validated['from'] ?? null,
            $validated['to'] ?? null,
        );

        return BlockedSlotResource::collection($slots);
    }

    public function store(StoreBlockedSlotRequest $request, Doctor $doctor): JsonResponse
    {
        $blocked = $this->blockedSlotService->create($doctor, $request->validated());

        return (new BlockedSlotResource($blocked))
            ->response()
            ->setStatusCode(201);
    }

    public function destroy(Request $request, BlockedSlot $blockedSlot): Response
    {
        if (! $request->user()->can('manageBlockedSlot', $blockedSlot)) {
            abort(403, 'This action is unauthorized.');
        }

        $this->blockedSlotService->delete($blockedSlot);

        return response()->noContent();
    }
}
