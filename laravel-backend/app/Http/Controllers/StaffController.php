<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Payment;
use App\Services\BookingNotifier;
use App\Services\BookingRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StaffController extends Controller
{
    private function formatBooking($booking)
    {
        return $booking->addressFields() + [
            'booking_id' => $booking->booking_id,
            'dishes' => $booking->dishes->map(fn ($d) => ['course' => $d->course, 'name' => $d->name, 'is_choice' => $d->is_choice])->values(),
            'event_date' => $booking->event_date,
            'event_time' => substr($booking->event_time, 0, 5),
            'guest_count' => $booking->guest_count,
            'contact_number' => $booking->contact_number,
            'special_requests' => $booking->special_requests,
            'quoted_total' => number_format((float)$booking->quoted_total, 2, '.', ''),
            'status' => $booking->status,
            'created_at' => $booking->created_at ? $booking->created_at->toDateTimeString() : null,
            'package_name' => $booking->package ? $booking->package->name : null,
            'package_is_halal' => (bool) $booking->package?->is_halal,
            'full_name' => $booking->customer ? $booking->customer->full_name : null,
            'email' => $booking->customer ? $booking->customer->email : null,
            'payment_status' => $booking->payment ? $booking->payment->status : null,
            'payment_method' => $booking->payment ? $booking->payment->payment_method : null,
        ];
    }

    public function index()
    {
        $bookings = Booking::with(['package', 'customer', 'payment', 'barangay', 'dishes'])
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->orderBy('event_date', 'asc')
            ->orderBy('booking_id', 'desc')
            ->get();

        return response()->json($bookings->map(fn($b) => $this->formatBooking($b)));
    }

    /**
     * Allowed staff status changes. One step back is permitted for corrections;
     * completed and cancelled are final.
     */
    private const TRANSITIONS = [
        'pending'        => ['confirmed', 'cancelled'],
        'confirmed'      => ['pending', 'in_preparation', 'cancelled'],
        'in_preparation' => ['confirmed', 'completed', 'cancelled'],
        'completed'      => [],
        'cancelled'      => [],
    ];

    public function updateStatus(Request $request, $id)
    {
        $status = $request->input('status');

        if (!is_string($status) || !array_key_exists($status, self::TRANSITIONS)) {
            return response()->json(['error' => 'Invalid booking or status.'], 400);
        }

        return DB::transaction(function () use ($id, $status) {
            $booking = Booking::lockForUpdate()->find($id);
            if (!$booking) {
                return response()->json(['error' => 'Booking not found.'], 404);
            }

            if ($booking->status === $status) {
                return response()->json(['message' => 'Booking status updated.']);
            }

            if (!in_array($status, self::TRANSITIONS[$booking->status] ?? [], true)) {
                return response()->json([
                    'error' => 'Cannot change a ' . str_replace('_', ' ', $booking->status)
                        . ' booking to ' . str_replace('_', ' ', $status) . '.',
                ], 400);
            }

            // Completed is final and invites the customer to leave feedback, so it
            // cannot be set before the event has taken place (Manila calendar day).
            if ($status === 'completed' && substr((string) $booking->event_date, 0, 10) > BookingRules::today()->toDateString()) {
                return response()->json(['error' => 'A booking can be marked completed on or after its event date.'], 400);
            }

            $from = $booking->status;
            $booking->status = $status;
            $booking->save();

            $paid = Payment::where('booking_id', $booking->booking_id)->where('status', 'paid')->exists();
            BookingNotifier::statusChanged($booking, $from, $status, $paid);

            return response()->json(['message' => 'Booking status updated.']);
        });
    }

    public function pay(Request $request, $id)
    {
        return DB::transaction(function () use ($id) {
            // Lock the booking row so two simultaneous payments cannot both pass the check.
            $booking = Booking::lockForUpdate()->find($id);
            if (!$booking) {
                return response()->json(['error' => 'Booking not found.'], 404);
            }

            if ($booking->status === 'cancelled') {
                return response()->json(['error' => 'Cannot record payment for a cancelled booking.'], 400);
            }

            $existing = Payment::where('booking_id', $booking->booking_id)->where('status', 'paid')->exists();
            if ($existing) {
                return response()->json(['error' => 'This booking has already been paid.'], 400);
            }

            Payment::create([
                'booking_id' => $booking->booking_id,
                'amount' => $booking->quoted_total,
                'payment_method' => 'Cash',
                'status' => 'paid',
                'paid_at' => now(),
            ]);

            BookingNotifier::paymentRecorded($booking, 'Cash', (string) $booking->quoted_total);

            return response()->json(['message' => 'Payment recorded successfully.']);
        });
    }

    public function refund(Request $request, $id)
    {
        return DB::transaction(function () use ($id) {
            $booking = Booking::lockForUpdate()->find($id);
            if (!$booking) {
                return response()->json(['error' => 'Booking not found.'], 404);
            }

            if ($booking->status !== 'cancelled') {
                return response()->json(['error' => 'Only cancelled bookings can be refunded.'], 400);
            }

            $payment = Payment::where('booking_id', $booking->booking_id)->where('status', 'paid')->first();
            if (!$payment) {
                return response()->json(['error' => 'No paid transaction found for this booking.'], 404);
            }

            $payment->status = 'refunded';
            $payment->save();

            BookingNotifier::refunded($booking, (string) $payment->amount);

            return response()->json(['message' => 'Payment refunded successfully.']);
        });
    }
}
