<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Date-filtered booking and revenue analytics for the admin and staff dashboards.
 *
 * - Bookings are counted by the date they were created (Asia/Manila).
 * - Revenue is the sum of payments with status "paid", dated by paid_at.
 *   Refunded and unpaid payments are never counted as collected revenue, and
 *   each payment row is counted once.
 * - Financial figures and customer activity are only returned to admins.
 */
class AnalyticsController extends Controller
{
    private const STATUSES = ['pending', 'confirmed', 'in_preparation', 'completed', 'cancelled'];
    private const MAX_CUSTOM_DAYS = 731;

    private function resolvePeriod(Request $request): array|string
    {
        $tz = config('app.timezone');
        $type = $request->query('period', 'monthly');
        $anchorInput = $request->query('date');

        if (!is_string($type)) {
            return 'Choose a daily, weekly, monthly, yearly, or custom period.';
        }
        if ($anchorInput !== null && (!is_string($anchorInput) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $anchorInput))) {
            return 'Use the YYYY-MM-DD format for dates.';
        }
        $anchor = $anchorInput ? Carbon::createFromFormat('Y-m-d', $anchorInput, $tz) : now($tz);

        switch ($type) {
            case 'daily':
                $from = $anchor->copy()->startOfDay();
                $to = $anchor->copy()->endOfDay();
                $prevFrom = $from->copy()->subDay();
                $prevTo = $to->copy()->subDay();
                break;
            case 'weekly':
                $from = $anchor->copy()->startOfWeek(Carbon::MONDAY);
                $to = $anchor->copy()->endOfWeek(Carbon::SUNDAY);
                $prevFrom = $from->copy()->subWeek();
                $prevTo = $to->copy()->subWeek();
                break;
            case 'monthly':
                $from = $anchor->copy()->startOfMonth();
                $to = $anchor->copy()->endOfMonth();
                $prevFrom = $from->copy()->subMonthNoOverflow()->startOfMonth();
                $prevTo = $prevFrom->copy()->endOfMonth();
                break;
            case 'yearly':
                $from = $anchor->copy()->startOfYear();
                $to = $anchor->copy()->endOfYear();
                $prevFrom = $from->copy()->subYear();
                $prevTo = $to->copy()->subYear();
                break;
            case 'custom':
                $fromInput = $request->query('from');
                $toInput = $request->query('to');
                if (
                    !is_string($fromInput) || !is_string($toInput)
                    || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromInput) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $toInput)
                ) {
                    return 'Choose a start and end date for the custom range.';
                }
                $from = Carbon::createFromFormat('Y-m-d', $fromInput, $tz)->startOfDay();
                $to = Carbon::createFromFormat('Y-m-d', $toInput, $tz)->endOfDay();
                if ($from->gt($to)) {
                    return 'The start date must be on or before the end date.';
                }
                $days = (int) $from->diffInDays($to) + 1;
                if ($days > self::MAX_CUSTOM_DAYS) {
                    return 'Custom ranges can cover at most two years.';
                }
                $prevTo = $from->copy()->subDay()->endOfDay();
                $prevFrom = $from->copy()->subDays($days)->startOfDay();
                break;
            default:
                return 'Choose a daily, weekly, monthly, yearly, or custom period.';
        }

        $days = (int) $from->diffInDays($to) + 1;
        $granularity = $days <= 1 ? 'hour' : ($days <= 62 ? 'day' : 'month');

        return compact('type', 'from', 'to', 'prevFrom', 'prevTo', 'granularity');
    }

    private function bookingSummary(Carbon $from, Carbon $to): array
    {
        $counts = Booking::whereBetween('created_at', [$from, $to])
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $summary = ['total_bookings' => (int) $counts->sum()];
        foreach (self::STATUSES as $status) {
            $summary[$status] = (int) ($counts[$status] ?? 0);
        }

        return $summary;
    }

    private function revenue(Carbon $from, Carbon $to): float
    {
        return (float) Payment::where('status', 'paid')
            ->whereBetween('paid_at', [$from, $to])
            ->sum('amount');
    }

    private function bucketKey(Carbon $date, string $granularity): string
    {
        return match ($granularity) {
            'hour' => $date->format('Y-m-d H'),
            'day' => $date->format('Y-m-d'),
            default => $date->format('Y-m'),
        };
    }

    private function buckets(Carbon $from, Carbon $to, string $granularity): array
    {
        $buckets = [];
        $cursor = $from->copy();
        while ($cursor->lte($to)) {
            $buckets[$this->bucketKey($cursor, $granularity)] = [
                'key' => $this->bucketKey($cursor, $granularity),
                'label' => match ($granularity) {
                    'hour' => $cursor->format('g A'),
                    'day' => $cursor->format('M j'),
                    default => $cursor->format('M Y'),
                },
                'bookings' => 0,
                'revenue' => 0.0,
            ];
            match ($granularity) {
                'hour' => $cursor->addHour(),
                'day' => $cursor->addDay(),
                default => $cursor->addMonthNoOverflow()->startOfMonth(),
            };
        }

        return $buckets;
    }

    private function percentChange(float $current, float $previous): ?float
    {
        if ($previous == 0.0) {
            return $current == 0.0 ? 0.0 : null;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }

    public function show(Request $request)
    {
        $period = $this->resolvePeriod($request);
        if (is_string($period)) {
            return response()->json(['error' => $period], 400);
        }

        $isAdmin = $request->user()->role === 'admin';
        ['from' => $from, 'to' => $to, 'prevFrom' => $prevFrom, 'prevTo' => $prevTo, 'granularity' => $granularity] = $period;
        $tz = config('app.timezone');

        $summary = $this->bookingSummary($from, $to);
        $previous = $this->bookingSummary($prevFrom, $prevTo);

        $trend = $this->buckets($from, $to, $granularity);
        foreach (Booking::whereBetween('created_at', [$from, $to])->pluck('created_at') as $createdAt) {
            $key = $this->bucketKey(Carbon::parse($createdAt)->setTimezone($tz), $granularity);
            if (isset($trend[$key])) {
                $trend[$key]['bookings']++;
            }
        }

        $topByBookings = Booking::query()
            ->join('packages', 'packages.package_id', '=', 'bookings.package_id')
            ->whereBetween('bookings.created_at', [$from, $to])
            ->where('bookings.status', '!=', 'cancelled')
            ->groupBy('bookings.package_id', 'packages.name')
            ->orderByDesc('bookings')
            ->orderBy('packages.name')
            ->limit(5)
            ->get([
                'bookings.package_id',
                'packages.name',
                DB::raw('COUNT(*) as bookings'),
                DB::raw('SUM(bookings.guest_count) as guests'),
            ])
            ->map(fn ($row) => [
                'package_id' => (int) $row->package_id,
                'name' => $row->name,
                'bookings' => (int) $row->bookings,
                'guests' => (int) $row->guests,
            ]);

        $upcoming = Booking::whereBetween('event_date', [now($tz)->toDateString(), now($tz)->addDays(7)->toDateString()])
            ->whereIn('status', ['pending', 'confirmed', 'in_preparation'])
            ->count();

        $result = [
            'period' => [
                'type' => $period['type'],
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'previous_from' => $prevFrom->toDateString(),
                'previous_to' => $prevTo->toDateString(),
                'granularity' => $granularity,
                'timezone' => $tz,
            ],
            'summary' => $summary + ['upcoming_events_7_days' => $upcoming],
            'previous_summary' => $previous,
            'changes' => [
                'total_bookings' => $this->percentChange($summary['total_bookings'], $previous['total_bookings']),
                'completed' => $this->percentChange($summary['completed'], $previous['completed']),
                'cancelled' => $this->percentChange($summary['cancelled'], $previous['cancelled']),
            ],
            'status_distribution' => collect(self::STATUSES)->map(fn ($s) => ['status' => $s, 'total' => $summary[$s]])->values(),
            'top_packages_by_bookings' => $topByBookings,
            'includes_financials' => $isAdmin,
        ];

        if ($isAdmin) {
            $revenue = $this->revenue($from, $to);
            $previousRevenue = $this->revenue($prevFrom, $prevTo);

            $paidPayments = Payment::where('status', 'paid')->whereBetween('paid_at', [$from, $to])->get(['paid_at', 'amount']);
            foreach ($paidPayments as $payment) {
                $key = $this->bucketKey(Carbon::parse($payment->paid_at)->setTimezone($tz), $granularity);
                if (isset($trend[$key])) {
                    $trend[$key]['revenue'] += (float) $payment->amount;
                }
            }

            $paidCount = $paidPayments->count();

            $topByRevenue = Payment::query()
                ->join('bookings', 'bookings.booking_id', '=', 'payments.booking_id')
                ->join('packages', 'packages.package_id', '=', 'bookings.package_id')
                ->where('payments.status', 'paid')
                ->whereBetween('payments.paid_at', [$from, $to])
                ->groupBy('bookings.package_id', 'packages.name')
                ->orderByDesc('revenue')
                ->limit(5)
                ->get(['bookings.package_id', 'packages.name', DB::raw('SUM(payments.amount) as revenue'), DB::raw('COUNT(*) as payments')])
                ->map(fn ($row) => [
                    'package_id' => (int) $row->package_id,
                    'name' => $row->name,
                    'revenue' => round((float) $row->revenue, 2),
                    'payments' => (int) $row->payments,
                ]);

            $refunded = (float) Payment::where('status', 'refunded')->whereBetween('paid_at', [$from, $to])->sum('amount');

            $activeCustomers = Booking::whereBetween('created_at', [$from, $to])->distinct()->count('customer_id');
            $repeatCustomers = Booking::whereBetween('created_at', [$from, $to])
                ->select('customer_id')
                ->groupBy('customer_id')
                ->havingRaw('COUNT(*) >= 2')
                ->get()
                ->count();

            $result['summary']['revenue'] = round($revenue, 2);
            $result['summary']['paid_transactions'] = $paidCount;
            $result['summary']['average_payment'] = $paidCount ? round($revenue / $paidCount, 2) : 0.0;
            $result['summary']['refunded_amount'] = round($refunded, 2);
            $result['previous_summary']['revenue'] = round($previousRevenue, 2);
            $result['changes']['revenue'] = $this->percentChange($revenue, $previousRevenue);
            $result['top_packages_by_revenue'] = $topByRevenue;
            $result['customers'] = [
                'new_customers' => User::where('role', 'customer')->whereBetween('created_at', [$from, $to])->count(),
                'active_customers' => $activeCustomers,
                'repeat_customers' => $repeatCustomers,
            ];
        }

        $result['trend'] = collect($trend)->values()->map(function ($bucket) use ($isAdmin) {
            if (!$isAdmin) {
                unset($bucket['revenue']);
            } else {
                $bucket['revenue'] = round($bucket['revenue'], 2);
            }
            return $bucket;
        });

        return response()->json($result);
    }
}
