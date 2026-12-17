<?php

use App\Modules\Admin\Controllers\AdminDashboardController;
use App\Modules\Admin\Controllers\AdminUserController;
use App\Modules\Appointments\Controllers\AppointmentController;
use App\Modules\Appointments\Controllers\AvailabilityController;
use App\Modules\Auth\Controllers\AuthController;
use App\Modules\Doctors\Controllers\DoctorController;
use App\Modules\Notifications\Controllers\NotificationController;
use App\Modules\Schedules\Controllers\BlockedSlotController;
use App\Modules\Schedules\Controllers\ScheduleController;
use App\Modules\Specialties\Controllers\SpecialtyController;
use App\Modules\Tenancy\Controllers\CentralAuthController;
use App\Modules\Tenancy\Controllers\CentralTenantController;
use App\Modules\Tenancy\Controllers\TenantController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| MediTurno API v1 — Unified Marketplace Multi-Tenant
|--------------------------------------------------------------------------
|
| All routes are prefixed with /api/v1. Contract: docs/api.md.
|
*/

Route::prefix('v1')->group(function () {
    Route::get('/health', function () {
        $healthy = true;
        $payload = [
            'status' => 'ok',
            'app' => config('app.name'),
            'timezone' => config('app.timezone'),
            'time' => now()->toIso8601String(),
            'database' => 'ok',
            'redis' => 'skipped',
        ];

        try {
            DB::connection()->getPdo();
        } catch (\Throwable) {
            $healthy = false;
            $payload['status'] = 'degraded';
            $payload['database'] = 'error';
        }

        if (config('cache.default') === 'redis' || config('queue.default') === 'redis') {
            try {
                Redis::connection()->ping();
                $payload['redis'] = 'ok';
            } catch (\Throwable) {
                $healthy = false;
                $payload['status'] = 'degraded';
                $payload['redis'] = 'error';
            }
        }

        return response()->json($payload, $healthy ? 200 : 503);
    });

    // Public list of active clinics for marketplace filtering
    Route::get('/tenants', [TenantController::class, 'index']);

    // Single-clinic metadata & branding (explicit slug or auto-resolved for authenticated admin/doctor)
    Route::middleware('tenant.optional')->get('/tenant', [TenantController::class, 'show']);

    // Unified authentication (no tenant header required)
    Route::post('/auth/register', [AuthController::class, 'register']);
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

    // Central administration routes (super_admin only)
    Route::prefix('central')->group(function () {
        // Backwards-compatible login alias for central super_admin
        Route::post('/auth/login', [CentralAuthController::class, 'login'])->middleware('throttle:login');

        Route::middleware(['auth:sanctum', 'role:super_admin'])->group(function () {
            Route::post('/auth/logout', [CentralAuthController::class, 'logout']);
            Route::get('/metrics', [CentralTenantController::class, 'metrics']);

            Route::get('/tenants', [CentralTenantController::class, 'index']);
            Route::get('/tenants/{tenant}', [CentralTenantController::class, 'show']);
            Route::post('/tenants', [CentralTenantController::class, 'store']);
            Route::put('/tenants/{tenant}', [CentralTenantController::class, 'update']);
            Route::patch('/tenants/{tenant}/suspend', [CentralTenantController::class, 'suspend']);
            Route::patch('/tenants/{tenant}/activate', [CentralTenantController::class, 'activate']);
        });
    });

    // Public unified marketplace catalog (optional tenant filter via header, query param, or subdomain)
    Route::middleware('tenant.optional')->group(function () {
        Route::get('/specialties', [SpecialtyController::class, 'index']);
        Route::get('/specialties/{specialty}', [SpecialtyController::class, 'show']);
        Route::get('/doctors', [DoctorController::class, 'index']);
        Route::get('/doctors/{doctor}', [DoctorController::class, 'show']);
    });

    // Authenticated routes (automatically resolves clinic TenantContext for admin/doctor; global for patient/super_admin)
    Route::middleware(['auth:sanctum', 'tenant.auth', 'role'])->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::put('/me', [AuthController::class, 'updateMe']);

        // Availability, schedules (read), & appointments (patients deduce tenant from doctor/appointment; clinic staff are auto-scoped)
        Route::get('/doctors/{doctor}/schedules', [ScheduleController::class, 'index']);
        Route::get('/doctors/{doctor}/availability', [AvailabilityController::class, 'show']);
        Route::get('/appointments', [AppointmentController::class, 'index']);
        Route::get('/appointments/{appointment}', [AppointmentController::class, 'show']);
        Route::post('/appointments', [AppointmentController::class, 'store']);
        Route::patch('/appointments/{appointment}/cancel', [AppointmentController::class, 'cancel']);
        Route::patch('/appointments/{appointment}/reschedule', [AppointmentController::class, 'reschedule']);
        Route::patch('/appointments/{appointment}/status', [AppointmentController::class, 'updateStatus']);

        // Notifications (strictly user-scoped; consolidated across clinics for patients)
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::patch('/notifications/read-all', [NotificationController::class, 'markAllAsRead']);
        Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markAsRead']);

        // Clinic staff routes (admin or doctor, strictly scoped to their clinic)
        Route::middleware('role:admin,doctor')->group(function () {
            Route::put('/doctors/{doctor}', [DoctorController::class, 'update']);

            Route::post('/doctors/{doctor}/schedules', [ScheduleController::class, 'store']);
            Route::put('/schedules/{schedule}', [ScheduleController::class, 'update']);
            Route::delete('/schedules/{schedule}', [ScheduleController::class, 'destroy']);

            Route::get('/doctors/{doctor}/blocked-slots', [BlockedSlotController::class, 'index']);
            Route::post('/doctors/{doctor}/blocked-slots', [BlockedSlotController::class, 'store']);
            Route::delete('/blocked-slots/{blockedSlot}', [BlockedSlotController::class, 'destroy']);
        });

        // Clinic admin-only routes (strictly scoped to their clinic)
        Route::middleware('role:admin')->group(function () {
            Route::post('/specialties', [SpecialtyController::class, 'store']);
            Route::put('/specialties/{specialty}', [SpecialtyController::class, 'update']);
            Route::patch('/specialties/{specialty}/deactivate', [SpecialtyController::class, 'deactivate']);
            Route::patch('/specialties/{specialty}/activate', [SpecialtyController::class, 'activate']);

            Route::post('/doctors', [DoctorController::class, 'store']);

            Route::get('/admin/dashboard', [AdminDashboardController::class, 'dashboard']);
            Route::get('/admin/occupancy', [AdminDashboardController::class, 'occupancy']);

            Route::get('/admin/users', [AdminUserController::class, 'index']);
            Route::get('/admin/users/{user}', [AdminUserController::class, 'show']);
            Route::post('/admin/users', [AdminUserController::class, 'store']);
            Route::put('/admin/users/{user}', [AdminUserController::class, 'update']);
            Route::patch('/admin/users/{user}/toggle-active', [AdminUserController::class, 'toggleActive']);
        });
    });
});
