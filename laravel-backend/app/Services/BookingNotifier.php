<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\User;
use App\Notifications\InAppNotice;
use Illuminate\Support\Carbon;

/**
 * In-app notifications about a booking's lifecycle (no external services).
 */
class BookingNotifier
{
    private static function label(Booking $booking): string
    {
        $booking->loadMissing('package');
        $date = Carbon::parse($booking->event_date)->format('M j, Y');

        return ($booking->package?->name ?? 'Your booking') . " on {$date}";
    }

    private static function toCustomer(Booking $booking, string $kind, string $title, string $message, array $extra = []): void
    {
        $booking->loadMissing('customer');
        $booking->customer?->notify(new InAppNotice(array_merge([
            'kind' => $kind,
            'title' => $title,
            'message' => $message,
            'booking_id' => $booking->booking_id,
            'status' => $booking->status,
            'link' => '/my-bookings',
        ], $extra)));
    }

    public static function statusChanged(Booking $booking, string $from, string $to, bool $paid): void
    {
        $id = $booking->booking_id;
        $what = self::label($booking);

        [$title, $message, $link] = match ($to) {
            'confirmed' => $from === 'in_preparation'
                ? ["Booking #{$id} updated", "{$what} is confirmed again; preparation has been paused.", '/my-bookings']
                : ["Booking #{$id} confirmed", "Good news! {$what} is confirmed.", '/my-bookings'],
            'pending' => ["Booking #{$id} is back under review", "{$what} is being reviewed again by our team.", '/my-bookings'],
            'in_preparation' => ["Booking #{$id} is being prepared", "Our kitchen has started preparing for {$what}.", '/my-bookings'],
            'completed' => ["Booking #{$id} completed", "Thank you for choosing CaterEase for {$what}! We'd love your feedback.", '/feedback'],
            'cancelled' => ["Booking #{$id} was cancelled", "Our team cancelled {$what}." . ($paid ? ' Your payment will be refunded; you will be notified once it is processed.' : ''), '/my-bookings'],
            default => ["Booking #{$id} updated", "The status of {$what} changed.", '/my-bookings'],
        };

        self::toCustomer($booking, 'booking_status', $title, $message, ['from_status' => $from, 'link' => $link]);
    }

    public static function paymentRecorded(Booking $booking, string $method, string $amount): void
    {
        self::toCustomer(
            $booking,
            'booking_payment',
            "Payment received for booking #{$booking->booking_id}",
            'We received your ' . strtolower($method) . ' payment of PHP ' . number_format((float) $amount, 2) . ' for ' . self::label($booking) . '.'
                . ($booking->status === 'pending' ? ' Our team will review and confirm your booking.' : ''),
            ['amount' => $amount, 'method' => $method]
        );
    }

    public static function refunded(Booking $booking, string $amount): void
    {
        self::toCustomer(
            $booking,
            'booking_refund',
            "Refund processed for booking #{$booking->booking_id}",
            'Your payment of PHP ' . number_format((float) $amount, 2) . ' for ' . self::label($booking) . ' has been refunded.',
            ['amount' => $amount]
        );
    }

    /** Tells staff and admins a customer cancelled; flags when a refund is needed. */
    public static function cancelledByCustomer(Booking $booking, bool $paid): void
    {
        $booking->loadMissing('customer');
        $notice = [
            'kind' => $paid ? 'refund_needed' : 'booking_cancelled',
            'title' => $paid ? "Refund needed: booking #{$booking->booking_id}" : "Booking #{$booking->booking_id} cancelled by customer",
            'message' => ($booking->customer?->full_name ?? 'A customer') . ' cancelled ' . self::label($booking) . '.'
                . ($paid ? ' This booking was paid; please process the refund.' : ''),
            'booking_id' => $booking->booking_id,
            'link' => '/staff',
        ];

        foreach (User::whereIn('role', ['staff', 'admin'])->get() as $member) {
            $member->notify(new InAppNotice($notice));
        }
    }
}
