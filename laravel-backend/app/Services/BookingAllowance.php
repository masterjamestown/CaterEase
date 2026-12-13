<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Daily booking allowance per customer account, plus how many bookings the
 * customer may hold on one event date.
 *
 * Normally a customer gets 1 booking per event date, 3 new bookings per day
 * and 3 pending bookings at a time. When an admin raises a customer's
 * users.max_bookings_per_date (for example to 4, for a company booking a
 * catering per department), the daily and pending limits rise to at least
 * that number too, so the extra bookings can actually be made.
 *
 * Every successfully created booking counts toward the day it was created,
 * including bookings that are later cancelled, so a customer cannot bypass the
 * limit by creating and cancelling. The day boundary is midnight in the
 * application timezone (Asia/Manila).
 */
class BookingAllowance
{
    public const DAILY_LIMIT = 3;
    public const PENDING_LIMIT = 3;
    public const MAX_PER_DATE = 10;

    /** Active (not cancelled) bookings the customer may hold on one event date. */
    public static function perDateLimit(int $customerId): int
    {
        $limit = (int) (User::where('user_id', $customerId)->value('max_bookings_per_date') ?? 1);

        return min(self::MAX_PER_DATE, max(1, $limit));
    }

    public static function dailyLimit(int $customerId): int
    {
        return max(self::DAILY_LIMIT, self::perDateLimit($customerId));
    }

    public static function pendingLimit(int $customerId): int
    {
        return max(self::PENDING_LIMIT, self::perDateLimit($customerId));
    }

    public static function forCustomer(int $customerId, ?Carbon $now = null): array
    {
        $now = ($now ?? now())->copy()->setTimezone(config('app.timezone'));
        $start = $now->copy()->startOfDay();
        $end = $now->copy()->endOfDay();

        $used = Booking::where('customer_id', $customerId)
            ->whereBetween('created_at', [$start, $end])
            ->count();

        $limit = self::dailyLimit($customerId);

        return [
            'limit' => $limit,
            'used' => $used,
            'remaining' => max(0, $limit - $used),
            'per_date' => self::perDateLimit($customerId),
            'resets_at' => $start->copy()->addDay()->toIso8601String(),
            'timezone' => config('app.timezone'),
        ];
    }
}
