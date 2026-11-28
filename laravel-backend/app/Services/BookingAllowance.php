<?php

namespace App\Services;

use App\Models\Booking;
use Illuminate\Support\Carbon;

/**
 * Daily booking allowance per customer account.
 *
 * Every successfully created booking counts toward the day it was created,
 * including bookings that are later cancelled, so a customer cannot bypass the
 * limit by creating and cancelling. The day boundary is midnight in the
 * application timezone (Asia/Manila).
 */
class BookingAllowance
{
    public const DAILY_LIMIT = 3;

    public static function forCustomer(int $customerId, ?Carbon $now = null): array
    {
        $now = ($now ?? now())->copy()->setTimezone(config('app.timezone'));
        $start = $now->copy()->startOfDay();
        $end = $now->copy()->endOfDay();

        $used = Booking::where('customer_id', $customerId)
            ->whereBetween('created_at', [$start, $end])
            ->count();

        return [
            'limit' => self::DAILY_LIMIT,
            'used' => $used,
            'remaining' => max(0, self::DAILY_LIMIT - $used),
            'resets_at' => $start->copy()->addDay()->toIso8601String(),
            'timezone' => config('app.timezone'),
        ];
    }
}
