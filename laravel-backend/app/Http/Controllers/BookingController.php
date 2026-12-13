<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Package;
use App\Models\Payment;
use App\Models\User;
use App\Services\AccountStanding;
use App\Services\BookingAllowance;
use App\Services\BookingNotifier;
use App\Services\BookingRules;
use App\Services\MenuChoices;
use App\Support\Input;
use Illuminate\Support\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

class BookingController extends Controller
{
    private function formatBooking($booking)
    {
        return $booking->addressFields() + [
            'booking_id'       => $booking->booking_id,
            'package_id'       => $booking->package_id,
            'dishes'           => $booking->dishes->map(fn ($d) => ['course' => $d->course, 'name' => $d->name, 'is_choice' => $d->is_choice])->values(),
            'event_date'       => $booking->event_date,
            'event_time'       => substr($booking->event_time, 0, 5),
            'guest_count'      => $booking->guest_count,
            'contact_number'   => $booking->contact_number,
            'special_requests' => $booking->special_requests,
            'quoted_total'     => number_format((float) $booking->quoted_total, 2, '.', ''),
            'status'           => $booking->status,
            'created_at'       => $booking->created_at
                ? $booking->created_at->toDateTimeString()
                : null,
            'package_name'     => $booking->package ? $booking->package->name : null,
            'package_is_halal' => (bool) $booking->package?->is_halal,
            'full_name'        => $booking->customer ? $booking->customer->full_name : null,
            'email'            => $booking->customer ? $booking->customer->email : null,
            'payment_status'   => $booking->payment ? $booking->payment->status : null,
            'payment_method'   => $booking->payment ? $booking->payment->payment_method : null,
        ];
    }

    public function store(Request $request)
    {
        $packageId = Input::positiveInt($request->input('package_id'));
        $checked = BookingRules::validateDetails($request->all());

        if (!$packageId) {
            return response()->json(['error' => 'Please provide valid event details.'], 400);
        }
        if (isset($checked['error'])) {
            return response()->json(['error' => $checked['error']], 400);
        }

        $details = $checked['data'];
        $userId = $request->user()->user_id;
        $dishChoices = $request->input('dish_choices');

        $result = DB::transaction(function () use ($userId, $packageId, $details, $dishChoices) {
            // Serialize booking creation per customer so simultaneous requests
            // cannot both pass the duplicate, pending and daily-limit checks.
            User::whereKey($userId)->lockForUpdate()->first();

            $restriction = AccountStanding::activeRestriction($userId);
            if ($restriction) {
                return ['response' => response()->json([
                    'error' => AccountStanding::blockingMessage($restriction),
                    'restriction' => AccountStanding::restrictionDetails($restriction),
                ], 403)];
            }

            $package = Package::where('package_id', $packageId)
                ->where('is_active', 1)
                ->first();

            if (!$package) {
                return ['response' => response()->json(['error' => 'This package is not available.'], 404)];
            }

            if ($guestError = BookingRules::packageGuestError($package, $details['guest_count'])) {
                return ['response' => response()->json(['error' => $guestError], 400)];
            }

            $menu = MenuChoices::resolve($package, $dishChoices);
            if (isset($menu['error'])) {
                return ['response' => response()->json(['error' => $menu['error']], 400)];
            }

            $perDate = BookingAllowance::perDateLimit($userId);
            $onThisDate = Booking::where('customer_id', $userId)
                ->where('event_date', $details['event_date'])
                ->where('status', '!=', 'cancelled')
                ->count();

            if ($onThisDate >= $perDate) {
                return ['detect' => 'duplicate', 'response' => response()->json(
                    ['error' => self::sameDateError($perDate)],
                    400
                )];
            }

            $pendingLimit = BookingAllowance::pendingLimit($userId);
            $pendingCount = Booking::where('customer_id', $userId)
                ->where('status', 'pending')
                ->count();

            if ($pendingCount >= $pendingLimit) {
                return ['response' => response()->json(
                    ['error' => "You have {$pendingLimit} pending bookings. Please wait for staff to review them before booking again."],
                    400
                )];
            }

            $allowance = BookingAllowance::forCustomer($userId);
            if ($allowance['remaining'] <= 0) {
                return ['detect' => 'limit', 'response' => response()->json([
                    'error' => 'You have reached the limit of ' . $allowance['limit']
                        . ' bookings per day. You can book again after midnight (Philippine time).',
                    'allowance' => $allowance,
                ], 429)];
            }

            $booking = Booking::create($details + [
                'customer_id' => $userId,
                'package_id' => $packageId,
                'quoted_total' => BookingRules::quote($package, $details['guest_count'], $details['event_date']),
                'status' => 'pending',
            ]);
            MenuChoices::save($booking, $menu['dishes']);

            return ['created' => $booking, 'response' => response()->json([
                'booking_id' => $booking->booking_id,
                'status' => 'pending',
                'allowance' => BookingAllowance::forCustomer($userId),
            ], 201)];
        });

        if (isset($result['detect'])) {
            $this->detectAbuse($userId, $result['detect']);
        }

        if (isset($result['created'])) {
            $this->detectSecondAccount($result['created']);
        }

        return $result['response'];
    }

    /**
     * Customers may change a booking while it is still pending and unpaid, up to
     * the day before the event. Edits are re-validated with the same rules as a
     * new booking, except that keeping the current date skips the notice period
     * and the daily allowance is not used (no new booking is created). The quote
     * is recalculated.
     */
    public function update(Request $request, $id)
    {
        $input = $request->all();
        $userId = $request->user()->user_id;

        return DB::transaction(function () use ($id, $userId, $input) {
            User::whereKey($userId)->lockForUpdate()->first();
            $booking = Booking::lockForUpdate()->find($id);

            if (!$booking || (int) $booking->customer_id !== (int) $userId) {
                return response()->json(['error' => 'Booking not found.'], 404);
            }
            if ($booking->status !== 'pending') {
                return response()->json(['error' => 'Only pending bookings can be changed. For confirmed bookings, please submit a booking problem report.'], 400);
            }
            if (Payment::where('booking_id', $booking->booking_id)->where('status', 'paid')->exists()) {
                return response()->json(['error' => 'Paid bookings cannot be changed online. Please submit a booking problem report.'], 400);
            }

            $restriction = AccountStanding::activeRestriction($userId);
            if ($restriction) {
                return response()->json(['error' => AccountStanding::blockingMessage($restriction)], 403);
            }

            $currentDate = substr((string) $booking->event_date, 0, 10);
            $checked = BookingRules::validateDetails($input, $currentDate);
            if (isset($checked['error'])) {
                return response()->json(['error' => $checked['error']], 400);
            }
            $details = $checked['data'];

            $package = Package::find($booking->package_id);
            if (!$package || !$package->is_active) {
                return response()->json(['error' => 'This package is no longer available. Please cancel and choose another package.'], 400);
            }
            if ($guestError = BookingRules::packageGuestError($package, $details['guest_count'])) {
                return response()->json(['error' => $guestError], 400);
            }

            $menu = MenuChoices::resolve($package, $input['dish_choices'] ?? null);
            if (isset($menu['error'])) {
                return response()->json(['error' => $menu['error']], 400);
            }

            if ($details['event_date'] !== $currentDate) {
                $perDate = BookingAllowance::perDateLimit($userId);
                $onThatDate = Booking::where('customer_id', $userId)
                    ->where('event_date', $details['event_date'])
                    ->where('status', '!=', 'cancelled')
                    ->where('booking_id', '!=', $booking->booking_id)
                    ->count();
                if ($onThatDate >= $perDate) {
                    return response()->json(['error' => self::sameDateError($perDate)], 400);
                }
            }

            $booking->fill($details + [
                'quoted_total' => BookingRules::quote($package, $details['guest_count'], $details['event_date']),
            ])->save();
            MenuChoices::save($booking, $menu['dishes']);

            return response()->json([
                'message' => 'Booking updated.',
                'booking' => $this->formatBooking($booking->fresh(['package', 'customer', 'payment', 'barangay', 'dishes'])),
            ]);
        });
    }

    private static function sameDateError(int $perDate): string
    {
        return $perDate === 1
            ? 'You already have a booking request on this date.'
            : "You already have {$perDate} booking requests on this date, the most your account allows.";
    }

    public function rules()
    {
        return response()->json(BookingRules::publicRules());
    }

    public function allowance(Request $request)
    {
        $userId = $request->user()->user_id;

        return response()->json([
            'allowance' => BookingAllowance::forCustomer($userId),
            'standing' => AccountStanding::summary($userId),
        ]);
    }

    /**
     * Counts rejected attempts that suggest abuse. Crossing a threshold records
     * a suspected Level 1 notice only; ordinary one-off failures are ignored.
     */
    private function detectAbuse(int $userId, string $kind): void
    {
        $config = config('caterease.detection');

        if ($kind === 'limit') {
            $key = "booking-limit-blocked:{$userId}:" . now()->format('Y-m-d');
            $attempts = RateLimiter::hit($key, 86400);
            if ($attempts >= $config['blocked_limit_attempts_per_day']) {
                AccountStanding::recordAutomated(
                    $userId,
                    'excessive_attempts',
                    "Made {$attempts} booking attempts today after reaching the daily limit of " . BookingAllowance::dailyLimit($userId) . ' bookings.'
                );
            }
            return;
        }

        $window = $config['duplicate_window_minutes'];
        $attempts = RateLimiter::hit("booking-duplicate:{$userId}", $window * 60);
        if ($attempts >= $config['duplicate_attempts']) {
            AccountStanding::recordAutomated(
                $userId,
                'duplicate_submission',
                "Submitted {$attempts} booking requests for dates already booked within {$window} minutes."
            );
        }
    }

    /**
     * One person could get around the per-date limit with a second account.
     * When a new booking shares its event date AND its contact number or exact
     * street address (same barangay) with another customer's active booking,
     * record a suspected Level 1 notice so an admin can review it. The booking
     * itself goes through: families and offices can share a phone or an
     * address, so only an admin decides whether it is abuse.
     */
    private function detectSecondAccount(Booking $booking): void
    {
        $digits = fn ($v) => preg_replace('/\D+/', '', (string) $v);
        $street = fn ($v) => mb_strtolower(preg_replace('/\s+/', ' ', trim((string) $v)));

        $match = Booking::where('event_date', $booking->event_date)
            ->where('customer_id', '!=', $booking->customer_id)
            ->where('status', '!=', 'cancelled')
            ->get(['booking_id', 'customer_id', 'contact_number', 'barangay_id', 'street_address'])
            ->first(function ($other) use ($booking, $digits, $street) {
                $samePhone = $digits($booking->contact_number) !== ''
                    && $digits($other->contact_number) === $digits($booking->contact_number);
                $sameAddress = $booking->barangay_id !== null
                    && $other->barangay_id === $booking->barangay_id
                    && $street($booking->street_address) !== ''
                    && $street($other->street_address) === $street($booking->street_address);

                return $samePhone || $sameAddress;
            });

        if (!$match) {
            return;
        }

        $date = Carbon::parse($booking->event_date)->format('Y-m-d');
        $shared = $digits($match->contact_number) === $digits($booking->contact_number) ? 'contact number' : 'event address';

        AccountStanding::recordAutomated(
            $booking->customer_id,
            'booking_abuse',
            "Booking #{$booking->booking_id} for {$date} uses the same {$shared} as booking #{$match->booking_id}"
                . " by another account (user #{$match->customer_id}). Possible second account; review before confirming."
        );
    }

    public function mine(Request $request)
    {
        $userId = $request->user()->user_id;

        $bookings = Booking::with(['package', 'customer', 'payment', 'barangay', 'dishes'])
            ->where('customer_id', $userId)
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json($bookings->map(fn ($b) => $this->formatBooking($b)));
    }

    /**
     * Pending bookings can be cancelled any time before the event. Confirmed
     * bookings only up to the cancellation cutoff; after that the customer
     * must contact staff. Paid bookings are flagged to staff for a refund.
     */
    public function cancel(Request $request, $id)
    {
        $userId = $request->user()->user_id;

        $result = DB::transaction(function () use ($id, $userId) {
            $booking = Booking::lockForUpdate()->find($id);

            // Another customer's booking is reported exactly like a missing one,
            // so booking IDs cannot be probed.
            if (!$booking || (int) $booking->customer_id !== (int) $userId) {
                return ['response' => response()->json(['error' => 'Booking not found.'], 404)];
            }
            if (!in_array($booking->status, ['pending', 'confirmed'])) {
                return ['response' => response()->json(['error' => 'This booking can no longer be cancelled.'], 400)];
            }

            $eventDate = Carbon::createFromFormat('Y-m-d', substr((string) $booking->event_date, 0, 10), config('app.timezone'))->startOfDay();
            $cutoffDays = BookingRules::config('cancellation_cutoff_days');
            if ($booking->status === 'pending' && $eventDate->lte(BookingRules::today())) {
                return ['response' => response()->json([
                    'error' => 'Bookings cannot be cancelled online on or after the event date. Please submit a booking problem report so our team can help.',
                ], 400)];
            }
            if ($booking->status === 'confirmed' && BookingRules::today()->diffInDays($eventDate, false) < $cutoffDays) {
                return ['response' => response()->json([
                    'error' => "Confirmed bookings can only be cancelled online up to {$cutoffDays} days before the event. Please submit a booking problem report so our team can help.",
                ], 400)];
            }

            $paid = Payment::where('booking_id', $booking->booking_id)->where('status', 'paid')->exists();

            $booking->status = 'cancelled';
            $booking->save();

            return ['booking' => $booking, 'paid' => $paid, 'response' => response()->json([
                'message' => $paid
                    ? 'Booking cancelled. Your payment will be refunded by our team; you will be notified once it is processed.'
                    : 'Booking cancelled successfully.',
                'refund_pending' => $paid,
            ])];
        });

        if (isset($result['booking'])) {
            BookingNotifier::cancelledByCustomer($result['booking'], $result['paid']);
        }

        return $result['response'];
    }

    public function payOnline(Request $request, $id)
    {
        $userId = $request->user()->user_id;

        return DB::transaction(function () use ($id, $userId) {
            // Lock the booking row so a double click or two tabs cannot pay twice.
            $booking = Booking::lockForUpdate()->find($id);

            if (!$booking || (int) $booking->customer_id !== (int) $userId) {
                return response()->json(['error' => 'Booking not found.'], 404);
            }
            if (!in_array($booking->status, ['pending', 'confirmed'])) {
                return response()->json(['error' => 'This booking cannot be paid online.'], 400);
            }

            $eventDate = Carbon::createFromFormat('Y-m-d', substr((string) $booking->event_date, 0, 10), config('app.timezone'))->startOfDay();
            if ($eventDate->lt(BookingRules::today())) {
                return response()->json(['error' => 'Past bookings cannot be paid online.'], 400);
            }

            $existingPayment = Payment::where('booking_id', $booking->booking_id)
                ->where('status', 'paid')
                ->exists();

            if ($existingPayment) {
                return response()->json(['error' => 'This booking has already been paid.'], 400);
            }

            Payment::create([
                'booking_id'     => $booking->booking_id,
                'amount'         => $booking->quoted_total,
                'payment_method' => 'Online',
                'status'         => 'paid',
                'paid_at'        => now(),
            ]);

            // Paying does not confirm the booking: staff review stays the only way
            // a booking becomes confirmed, matching the "we review every request" promise.
            BookingNotifier::paymentRecorded($booking, 'Online', (string) $booking->quoted_total);

            return response()->json([
                'message' => $booking->status === 'pending'
                    ? 'Payment received. Our team will review and confirm your booking.'
                    : 'Payment received. Thank you!',
            ]);
        });
    }
}