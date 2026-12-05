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
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| MediTurno API v1
|--------------------------------------------------------------------------
|
| All routes are prefixed with /api/v1. Contract: docs/api.md.
|
*/

Route::prefix('v1')->group(function () {
    Route::get('/health', fn () => response()->json([
        'status' => 'ok',
        'app' => config('app.name'),
        'timezone' => config('app.timezone'),
        'time' => now()->toIso8601String(),
    ]));

    // Central administration routes (no tenant resolution; super_admin only)
    Route::prefix('central')->group(function () {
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

    // Tenant-scoped routes
    Route::middleware('tenant')->group(function () {
        // Public tenant metadata & branding
        Route::get('/tenant', [TenantController::class, 'show']);

        // Auth (public)
        Route::post('/auth/register', [AuthController::class, 'register']);
        Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

        // Public catalog
        Route::get('/specialties', [SpecialtyController::class, 'index']);
        Route::get('/specialties/{specialty}', [SpecialtyController::class, 'show']);
        Route::get('/doctors', [DoctorController::class, 'index']);
        Route::get('/doctors/{doctor}', [DoctorController::class, 'show']);

        // Authenticated tenant routes
        Route::middleware(['auth:sanctum', 'tenant.match', 'role'])->group(function () {
            Route::post('/auth/logout', [AuthController::class, 'logout']);
            Route::get('/me', [AuthController::class, 'me']);
            Route::put('/me', [AuthController::class, 'updateMe']);

            // Doctor profile update (admin or doctor owner via DoctorPolicy)
            Route::put('/doctors/{doctor}', [DoctorController::class, 'update']);

            // Doctor schedules & blocked slots
            Route::get('/doctors/{doctor}/schedules', [ScheduleController::class, 'index']);
            Route::post('/doctors/{doctor}/schedules', [ScheduleController::class, 'store']);
            Route::put('/schedules/{schedule}', [ScheduleController::class, 'update']);
            Route::delete('/schedules/{schedule}', [ScheduleController::class, 'destroy']);

            Route::get('/doctors/{doctor}/blocked-slots', [BlockedSlotController::class, 'index']);
            Route::post('/doctors/{doctor}/blocked-slots', [BlockedSlotController::class, 'store']);
            Route::delete('/blocked-slots/{blockedSlot}', [BlockedSlotController::class, 'destroy']);

            // Availability & appointments
            Route::get('/doctors/{doctor}/availability', [AvailabilityController::class, 'show']);
            Route::get('/appointments', [AppointmentController::class, 'index']);
            Route::get('/appointments/{appointment}', [AppointmentController::class, 'show']);
            Route::post('/appointments', [AppointmentController::class, 'store']);
            Route::patch('/appointments/{appointment}/cancel', [AppointmentController::class, 'cancel']);
            Route::patch('/appointments/{appointment}/reschedule', [AppointmentController::class, 'reschedule']);
            Route::patch('/appointments/{appointment}/status', [AppointmentController::class, 'updateStatus']);

            // Notifications
            Route::get('/notifications', [NotificationController::class, 'index']);
            Route::patch('/notifications/read-all', [NotificationController::class, 'markAllAsRead']);
            Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markAsRead']);

            // Admin-only routes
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
});
