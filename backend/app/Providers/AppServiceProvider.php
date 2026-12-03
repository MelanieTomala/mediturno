<?php

namespace App\Providers;

use App\Models\Appointment;
use App\Models\BlockedSlot;
use App\Models\Doctor;
use App\Models\Notification;
use App\Models\Schedule;
use App\Modules\Appointments\Policies\AppointmentPolicy;
use App\Modules\Doctors\Policies\DoctorPolicy;
use App\Modules\Notifications\Policies\NotificationPolicy;
use App\Modules\Schedules\Policies\SchedulePolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        JsonResource::withoutWrapping();

        Gate::policy(Appointment::class, AppointmentPolicy::class);
        Gate::policy(Schedule::class, SchedulePolicy::class);
        Gate::policy(BlockedSlot::class, SchedulePolicy::class);
        Gate::policy(Doctor::class, DoctorPolicy::class);
        Gate::policy(Notification::class, NotificationPolicy::class);

        RateLimiter::for('login', function (Request $request): Limit {
            $email = mb_strtolower(trim((string) $request->input('email', '')));

            return Limit::perMinute(5)->by($email.'|'.$request->ip());
        });
    }
}
