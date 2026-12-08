<?php

namespace App\Providers;

use App\Models\Appointment;
use App\Models\BlockedSlot;
use App\Models\Doctor;
use App\Models\Notification;
use App\Models\PersonalAccessToken;
use App\Models\Schedule;
use App\Modules\Appointments\Policies\AppointmentPolicy;
use App\Modules\Doctors\Policies\DoctorPolicy;
use App\Modules\Notifications\Policies\NotificationPolicy;
use App\Modules\Schedules\Policies\SchedulePolicy;
use App\Modules\Tenancy\Services\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(TenantContext::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        JsonResource::withoutWrapping();
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        Gate::policy(Appointment::class, AppointmentPolicy::class);
        Gate::policy(Schedule::class, SchedulePolicy::class);
        Gate::policy(BlockedSlot::class, SchedulePolicy::class);
        Gate::policy(Doctor::class, DoctorPolicy::class);
        Gate::policy(Notification::class, NotificationPolicy::class);

        Route::bind('appointment', function (string $value): Appointment {
            if (! ctype_digit($value)) {
                abort(404);
            }

            /** @var TenantContext $context */
            $context = app(TenantContext::class);

            if ($context->hasTenant()) {
                return Appointment::query()->findOrFail((int) $value);
            }

            return Appointment::withoutTenantScope()
                ->with('tenant')
                ->findOrFail((int) $value);
        });

        RateLimiter::for('login', function (Request $request): Limit {
            $email = mb_strtolower(trim((string) $request->input('email', '')));

            return Limit::perMinute(5)->by($email.'|'.$request->ip());
        });
    }
}
