<?php

return [

    /*
    |--------------------------------------------------------------------------
    | MediTurno business rules
    |--------------------------------------------------------------------------
    |
    | Configurable rules referenced by the appointments module.
    | See openspec/changes/add-mediturno-mvp/design.md (D6).
    |
    */

    // Minimum hours in advance a patient needs to cancel or reschedule.
    'cancellation_min_hours' => (int) env('MEDITURNO_CANCELLATION_MIN_HOURS', 2),

    // Maximum number of days ahead an appointment can be booked.
    'booking_max_days_ahead' => (int) env('MEDITURNO_BOOKING_MAX_DAYS_AHEAD', 60),

    // Whether a patient may hold overlapping confirmed appointments.
    'allow_patient_overlap' => (bool) env('MEDITURNO_ALLOW_PATIENT_OVERLAP', false),

    // Allowed slot durations (minutes) for doctor schedules.
    'slot_minutes' => [15, 20, 30, 45, 60],

    // Single system timezone (Ecuador mainland).
    'timezone' => env('APP_TIMEZONE', 'America/Guayaquil'),

];
