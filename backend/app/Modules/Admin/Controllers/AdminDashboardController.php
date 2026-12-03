<?php

namespace App\Modules\Admin\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Requests\DashboardRequest;
use App\Modules\Admin\Requests\OccupancyRequest;
use App\Modules\Admin\Services\AdminDashboardService;
use Illuminate\Http\JsonResponse;

class AdminDashboardController extends Controller
{
    public function __construct(
        private readonly AdminDashboardService $dashboardService,
    ) {}

    public function dashboard(DashboardRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $metrics = $this->dashboardService->getDashboardMetrics(
            $validated['from'] ?? null,
            $validated['to'] ?? null,
        );

        return response()->json($metrics);
    }

    public function occupancy(OccupancyRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $occupancy = $this->dashboardService->getOccupancy(
            $validated['from'] ?? null,
            $validated['to'] ?? null,
            isset($validated['specialty_id']) ? (int) $validated['specialty_id'] : null,
        );

        return response()->json($occupancy);
    }
}
