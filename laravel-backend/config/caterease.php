<?php

return [
    // Shown to customers in warning notifications as the appeal / support contact.
    'support_email' => env('CATEREASE_SUPPORT_EMAIL', 'hello@caterease.com'),

    // Automated abuse detection thresholds. Reaching a threshold records a
    // *suspected* Level 1 notice only; restrictions always require an admin.
    'detection' => [
        'blocked_limit_attempts_per_day' => (int) env('CATEREASE_DETECT_LIMIT_ATTEMPTS', 5),
        'duplicate_attempts' => (int) env('CATEREASE_DETECT_DUPLICATES', 3),
        'duplicate_window_minutes' => (int) env('CATEREASE_DETECT_DUPLICATE_WINDOW', 10),
    ],

    // Default length of a Level 2 temporary booking restriction.
    'temporary_restriction_days' => (int) env('CATEREASE_TEMP_RESTRICTION_DAYS', 3),

    // Where CaterEase delivers. Event addresses pick one of this city's
    // barangays (the barangays table); the city and region are fixed.
    'service_area' => [
        'city' => 'Zamboanga City',
        'region' => 'Zamboanga Peninsula (Region IX)',
    ],

    // Booking rules (Asia/Manila calendar days).
    'booking' => [
        // Minimum notice: the earliest event date is today + lead_days.
        'lead_days' => (int) env('CATEREASE_BOOKING_LEAD_DAYS', 3),
        // How far ahead a booking may be made.
        'max_advance_days' => (int) env('CATEREASE_BOOKING_MAX_ADVANCE_DAYS', 365),
        // Accepted event start times (24-hour, inclusive).
        'earliest_time' => env('CATEREASE_BOOKING_EARLIEST_TIME', '06:00'),
        'latest_time' => env('CATEREASE_BOOKING_LATEST_TIME', '22:00'),
        // Upper bound for any booking; a package may set a lower maximum_guests.
        'max_guests' => (int) env('CATEREASE_BOOKING_MAX_GUESTS', 2000),
        // Confirmed bookings can be cancelled online only up to this many days before the event.
        'cancellation_cutoff_days' => (int) env('CATEREASE_CANCELLATION_CUTOFF_DAYS', 3),
    ],
];
