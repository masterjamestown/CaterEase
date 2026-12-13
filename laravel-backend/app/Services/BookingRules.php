<?php

namespace App\Services;

use App\Models\Barangay;
use App\Models\Package;
use App\Support\Input;
use Illuminate\Support\Carbon;

/**
 * Validation shared by creating and editing a booking, so both paths enforce
 * the same rules. Limits come from config/caterease.php ("booking").
 */
class BookingRules
{
    public static function config(string $key)
    {
        return config("caterease.booking.$key");
    }

    public static function today(): Carbon
    {
        return now(config('app.timezone'))->startOfDay();
    }

    public static function earliestDate(): Carbon
    {
        return self::today()->addDays(self::config('lead_days'));
    }

    public static function latestDate(): Carbon
    {
        return self::today()->addDays(self::config('max_advance_days'));
    }

    /**
     * Accepts 09XXXXXXXXX, +639XXXXXXXXX or 639XXXXXXXXX (spaces, dashes and
     * brackets ignored) and returns the 09XXXXXXXXX form, or null if invalid.
     */
    public static function normalizePhone(string $raw): ?string
    {
        $digits = preg_replace('/[\s\-().]/', '', $raw);

        if (preg_match('/^09\d{9}$/', $digits)) {
            return $digits;
        }
        if (preg_match('/^\+?639(\d{9})$/', $digits, $m)) {
            return '09' . $m[1];
        }

        return null;
    }

    private static function text(array $input, string $key): ?string
    {
        return Input::text($input[$key] ?? null);
    }

    /**
     * Validates and normalizes the customer-supplied fields.
     * Returns ['data' => [...]] or ['error' => message].
     *
     * $currentDate is the booking's existing event date when editing. Keeping
     * that date skips the notice period, so details can still be corrected
     * inside the window; moving to a new date follows the new-booking rules.
     * Either way, online edits stop on the event day.
     */
    public static function validateDetails(array $input, ?string $currentDate = null): array
    {
        $guestCount = Input::positiveInt($input['guest_count'] ?? null);
        $eventDate = self::text($input, 'event_date');
        $eventTime = self::text($input, 'event_time');
        $venue = self::text($input, 'venue');
        $requests = self::text($input, 'special_requests');
        $rawPhone = self::text($input, 'contact_number');

        if (
            $guestCount === null
            || in_array(null, [$eventDate, $eventTime, $venue, $requests, $rawPhone], true)
            || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $eventDate)
            || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $eventTime)
            || mb_strlen($venue) < 3
            || mb_strlen($venue) > 255
            || mb_strlen($requests) > 1000
        ) {
            return ['error' => 'Please provide valid event details.'];
        }

        [$y, $m, $d] = array_map('intval', explode('-', $eventDate));
        if (!checkdate($m, $d, $y)) {
            return ['error' => 'Please choose a real calendar date.'];
        }

        $phone = self::normalizePhone($rawPhone);
        if ($phone === null) {
            return ['error' => 'Enter a valid Philippine mobile number, for example 09171234567.'];
        }

        if ($currentDate !== null) {
            $current = Carbon::createFromFormat('Y-m-d', substr($currentDate, 0, 10), config('app.timezone'))->startOfDay();
            if ($current->lte(self::today())) {
                return ['error' => 'Bookings can only be changed online until the day before the event. Please submit a booking problem report.'];
            }
        }

        $keepsDate = $currentDate !== null && $eventDate === substr($currentDate, 0, 10);
        $date = Carbon::createFromFormat('Y-m-d', $eventDate, config('app.timezone'))->startOfDay();
        if (!$keepsDate) {
            if ($date->lt(self::today())) {
                return ['error' => 'The event date cannot be in the past.'];
            }
            if ($date->lt(self::earliestDate())) {
                return ['error' => 'Bookings need at least ' . self::config('lead_days') . " days' notice. The earliest date you can book is "
                    . self::earliestDate()->format('M j, Y') . '.'];
            }
            if ($date->gt(self::latestDate())) {
                return ['error' => 'Bookings can be made up to ' . self::config('max_advance_days') . ' days ahead.'];
            }
        }

        if ($eventTime < self::config('earliest_time') || $eventTime > self::config('latest_time')) {
            return ['error' => 'Events must start between ' . self::formatTime(self::config('earliest_time'))
                . ' and ' . self::formatTime(self::config('latest_time')) . '.'];
        }

        if ($guestCount > self::config('max_guests')) {
            return ['error' => 'Bookings are limited to ' . number_format(self::config('max_guests')) . ' guests. Contact us for larger events.'];
        }

        $address = self::validateAddress($input);
        if (isset($address['error'])) {
            return $address;
        }

        return ['data' => $address['data'] + [
            'guest_count' => $guestCount,
            'event_date' => $eventDate,
            'event_time' => $eventTime . ':00',
            'venue' => $venue,
            'contact_number' => $phone,
            'special_requests' => $requests ?: null,
        ]];
    }

    /**
     * The event address inside the service area: a barangay of the city (by
     * key), the house/building and street, and an optional landmark.
     */
    private static function validateAddress(array $input): array
    {
        $barangayId = Input::positiveInt($input['barangay_id'] ?? null);
        if ($barangayId === null || !Barangay::whereKey($barangayId)->exists()) {
            return ['error' => 'Choose the barangay in ' . config('caterease.service_area.city') . ' where the event will be held.'];
        }

        $street = self::text($input, 'street_address');
        if ($street === null || mb_strlen($street) < 3 || mb_strlen($street) > 255) {
            return ['error' => 'Enter the house or building number and street (3 to 255 characters).'];
        }

        $landmark = self::text($input, 'landmark');
        if ($landmark === null || mb_strlen($landmark) > 255) {
            return ['error' => 'Keep the landmark under 255 characters.'];
        }

        return ['data' => [
            'barangay_id' => $barangayId,
            'street_address' => $street,
            'landmark' => $landmark ?: null,
        ]];
    }

    public static function packageGuestError(Package $package, int $guestCount): ?string
    {
        if ($guestCount < $package->minimum_guests) {
            return 'This package needs at least ' . $package->minimum_guests . ' guests.';
        }
        if ($package->maximum_guests && $guestCount > $package->maximum_guests) {
            return 'This package serves at most ' . $package->maximum_guests . ' guests.';
        }

        return null;
    }

    public static function quote(Package $package, int $guestCount, string $eventDate): string
    {
        $baseTotal = $package->price_per_guest * $guestCount;
        $dayOfWeek = date('w', strtotime($eventDate));
        $surcharge = ($dayOfWeek == 0 || $dayOfWeek == 6) ? $baseTotal * 0.15 : 0;

        return number_format($baseTotal + $surcharge, 2, '.', '');
    }

    public static function formatTime(string $hhmm): string
    {
        return Carbon::createFromFormat('H:i', $hhmm)->format('g:i A');
    }

    /** Rules the booking form needs to show limits before the customer submits. */
    public static function publicRules(): array
    {
        return [
            'earliest_date' => self::earliestDate()->toDateString(),
            'latest_date' => self::latestDate()->toDateString(),
            'lead_days' => self::config('lead_days'),
            'earliest_time' => self::config('earliest_time'),
            'latest_time' => self::config('latest_time'),
            'max_guests' => self::config('max_guests'),
            'cancellation_cutoff_days' => self::config('cancellation_cutoff_days'),
            'service_area' => config('caterease.service_area'),
        ];
    }
}
