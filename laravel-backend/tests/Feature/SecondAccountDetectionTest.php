<?php

namespace Tests\Feature;

use App\Models\AccountViolation;
use App\Models\Booking;
use App\Models\Package;
use App\Models\User;
use Tests\TestCase;

/**
 * A second account booking the same date with the same contact number or
 * street address as another customer is flagged for admin review (a suspected
 * notice), never blocked.
 */
class SecondAccountDetectionTest extends TestCase
{
    private Package $package;

    protected function setUp(): void
    {
        parent::setUp();

        $this->package = Package::create([
            'name' => 'Detection Test Package',
            'description' => 'Package for second-account detection tests.',
            'price_per_guest' => 400,
            'minimum_guests' => 20,
            'is_active' => true,
        ]);
    }

    private function customer(string $email): User
    {
        return User::factory()->create(['email' => $email]);
    }

    private function book(User $user, array $overrides = [])
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'sanctum')->postJson('/api/bookings', $overrides + [
            'package_id' => $this->package->package_id,
            'event_date' => '2027-03-03',
            'event_time' => '11:00',
            'guest_count' => 20,
            'venue' => 'Event Hall',
            'barangay_id' => 1,
            'street_address' => '12 Pilar Street',
            'contact_number' => '09170000001',
        ]);
    }

    private function flags(User $user)
    {
        return AccountViolation::where('user_id', $user->user_id)
            ->where('category', 'booking_abuse')
            ->where('source', 'automated')
            ->get();
    }

    public function test_same_date_and_contact_number_from_another_account_is_flagged_not_blocked(): void
    {
        $first = $this->customer('first@example.com');
        $second = $this->customer('second@example.com');

        $firstId = $this->book($first, ['street_address' => 'A Street'])->assertCreated()->json('booking_id');
        $secondId = $this->book($second, ['street_address' => 'B Street'])->assertCreated()->json('booking_id');

        $flags = $this->flags($second);
        $this->assertCount(1, $flags);
        $this->assertSame('suspected', $flags->first()->status);
        $this->assertSame('none', $flags->first()->action);
        $this->assertStringContainsString("Booking #{$secondId}", $flags->first()->description);
        $this->assertStringContainsString("booking #{$firstId}", $flags->first()->description);
        $this->assertStringContainsString('contact number', $flags->first()->description);

        $this->assertCount(0, $this->flags($first), 'The first booker is not flagged.');
    }

    public function test_same_date_and_street_address_is_flagged_even_with_different_spacing_and_case(): void
    {
        $first = $this->customer('first@example.com');
        $second = $this->customer('second@example.com');

        $this->book($first, ['contact_number' => '09170000001', 'street_address' => '12 Pilar Street'])->assertCreated();
        $this->book($second, ['contact_number' => '09189999999', 'street_address' => '  12  pilar STREET '])->assertCreated();

        $this->assertCount(1, $this->flags($second));
        $this->assertStringContainsString('event address', $this->flags($second)->first()->description);
    }

    public function test_same_street_in_a_different_barangay_is_not_flagged(): void
    {
        $first = $this->customer('first@example.com');
        $second = $this->customer('second@example.com');

        $this->book($first, ['contact_number' => '09170000001', 'barangay_id' => 1])->assertCreated();
        $this->book($second, ['contact_number' => '09189999999', 'barangay_id' => 2])->assertCreated();

        $this->assertCount(0, $this->flags($second));
    }

    public function test_different_dates_or_details_are_not_flagged(): void
    {
        $first = $this->customer('first@example.com');
        $second = $this->customer('second@example.com');
        $third = $this->customer('third@example.com');

        $this->book($first)->assertCreated();
        // Same phone and address, different date.
        $this->book($second, ['event_date' => '2027-03-04'])->assertCreated();
        // Same date, different phone and address.
        $this->book($third, ['contact_number' => '09189999999', 'street_address' => '99 Other Street'])->assertCreated();

        $this->assertCount(0, $this->flags($second));
        $this->assertCount(0, $this->flags($third));
    }

    public function test_a_cancelled_booking_is_not_a_match(): void
    {
        $first = $this->customer('first@example.com');
        $second = $this->customer('second@example.com');

        $firstId = $this->book($first)->assertCreated()->json('booking_id');
        Booking::where('booking_id', $firstId)->update(['status' => 'cancelled']);
        $this->book($second)->assertCreated();

        $this->assertCount(0, $this->flags($second));
    }

    public function test_a_customers_own_bookings_never_flag_them(): void
    {
        $company = $this->customer('company@example.com');
        $company->update(['max_bookings_per_date' => 3]);

        $this->book($company, ['street_address' => 'HR Office'])->assertCreated();
        $this->book($company, ['street_address' => 'IT Office'])->assertCreated();

        $this->assertCount(0, $this->flags($company));
    }

    public function test_a_flagged_customer_can_still_book_and_is_flagged_at_most_once_a_day(): void
    {
        $first = $this->customer('first@example.com');
        $second = $this->customer('second@example.com');

        $this->book($first)->assertCreated();
        $this->book($first, ['event_date' => '2027-03-04'])->assertCreated();
        $this->book($second)->assertCreated();
        $this->book($second, ['event_date' => '2027-03-04'])->assertCreated();

        $this->assertCount(1, $this->flags($second));
    }

    public function test_admin_sees_the_flag_and_can_dismiss_it(): void
    {
        $admin = User::factory()->admin()->create();
        $first = $this->customer('first@example.com');
        $second = $this->customer('second@example.com');

        $this->book($first)->assertCreated();
        $this->book($second)->assertCreated();
        $flag = $this->flags($second)->first();

        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/violations/{$flag->violation_id}/review", [
            'decision' => 'dismiss', 'reason' => 'Same family, separate events.',
        ])->assertOk()->assertJsonPath('violation.status', 'dismissed');
    }
}
