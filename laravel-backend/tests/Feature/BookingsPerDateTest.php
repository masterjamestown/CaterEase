<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Package;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * users.max_bookings_per_date: normally 1 booking per event date; an admin can
 * allow a customer more (for example a company with a catering per department).
 */
class BookingsPerDateTest extends TestCase
{
    private Package $package;
    private int $dateOffset = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->package = Package::create([
            'name' => 'Per Date Test Package',
            'description' => 'Package for bookings-per-date tests.',
            'price_per_guest' => 400,
            'minimum_guests' => 20,
            'is_active' => true,
        ]);
    }

    private function customer(string $email = 'company@example.com'): User
    {
        return User::factory()->create(['email' => $email]);
    }

    private function admin(): User
    {
        return User::factory()->admin()->create(['email' => 'admin-' . uniqid() . '@example.com']);
    }

    private function nextEventDate(): string
    {
        return Carbon::create(2027, 3, 1)->addWeekdays($this->dateOffset++)->format('Y-m-d');
    }

    private function as(User $user)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'sanctum');
    }

    private function book(User $user, string $date, string $street = '12 Pilar Street')
    {
        return $this->as($user)->postJson('/api/bookings', [
            'package_id' => $this->package->package_id,
            'event_date' => $date,
            'event_time' => '11:00',
            'guest_count' => 20,
            'venue' => 'Department Hall',
            'barangay_id' => 1,
            'street_address' => $street,
            'contact_number' => '09170000000',
        ]);
    }

    private function setLimit(User $admin, User $customer, $limit)
    {
        return $this->as($admin)->patchJson("/api/admin/users/{$customer->user_id}/booking-limit", ['max_bookings_per_date' => $limit]);
    }

    public function test_every_account_starts_with_one_booking_per_date(): void
    {
        $customer = $this->customer();
        $date = $this->nextEventDate();

        $this->assertSame(1, $customer->fresh()->max_bookings_per_date);
        $this->book($customer, $date)->assertCreated();
        $this->book($customer, $date, '99 Other Street')
            ->assertStatus(400)
            ->assertJsonPath('error', 'You already have a booking request on this date.');
    }

    public function test_admin_raises_the_limit_and_the_row_records_it(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();

        $this->setLimit($admin, $customer, 4)
            ->assertOk()
            ->assertJsonPath('max_bookings_per_date', 4);

        $this->assertDatabaseHas('users', ['user_id' => $customer->user_id, 'max_bookings_per_date' => 4]);

        $this->as($admin)->getJson('/api/admin/users')
            ->assertOk()
            ->assertJsonFragment(['user_id' => $customer->user_id, 'max_bookings_per_date' => 4]);
    }

    public function test_a_raised_limit_allows_that_many_bookings_on_one_date_and_no_more(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();
        $this->setLimit($admin, $customer, 4)->assertOk();
        $date = $this->nextEventDate();

        // Four departments, four bookings on the same date: this goes past the
        // normal 3-per-day and 3-pending limits, which rise with the per-date limit.
        foreach (['HR Office', 'Finance Office', 'IT Office', 'Sales Office'] as $street) {
            $this->book($customer, $date, $street)->assertCreated();
        }

        $this->book($customer, $date, 'Fifth Office')
            ->assertStatus(400)
            ->assertJsonPath('error', 'You already have 4 booking requests on this date, the most your account allows.');

        $this->assertSame(4, Booking::where('customer_id', $customer->user_id)->where('event_date', $date)->count());
    }

    public function test_daily_and_pending_limits_rise_with_the_per_date_limit(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();
        $this->setLimit($admin, $customer, 5)->assertOk();

        $this->as($customer)->getJson('/api/bookings/allowance')
            ->assertOk()
            ->assertJsonPath('allowance.limit', 5)
            ->assertJsonPath('allowance.per_date', 5);

        $date = $this->nextEventDate();
        for ($i = 1; $i <= 5; $i++) {
            $this->book($customer, $date, "Office {$i}")->assertCreated();
        }

        // A sixth booking is first stopped by the raised pending limit (5 pending)...
        $this->book($customer, $this->nextEventDate())
            ->assertStatus(400)
            ->assertJsonPath('error', 'You have 5 pending bookings. Please wait for staff to review them before booking again.');

        // ...and once staff confirm them, by the raised daily limit (5 made today).
        Booking::where('customer_id', $customer->user_id)->update(['status' => 'confirmed']);
        $this->book($customer, $this->nextEventDate())->assertStatus(429);
    }

    public function test_normal_customers_keep_the_normal_limits(): void
    {
        $customer = $this->customer();

        $this->as($customer)->getJson('/api/bookings/allowance')
            ->assertOk()
            ->assertJsonPath('allowance.limit', 3)
            ->assertJsonPath('allowance.per_date', 1);
    }

    public function test_cancelled_bookings_free_a_slot_on_that_date(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();
        $this->setLimit($admin, $customer, 2)->assertOk();
        $date = $this->nextEventDate();

        $first = $this->book($customer, $date, 'A Street')->assertCreated()->json('booking_id');
        $this->book($customer, $date, 'B Street')->assertCreated();
        Booking::where('booking_id', $first)->update(['status' => 'cancelled']);

        $this->book($customer, $date, 'C Street')->assertCreated();
    }

    public function test_moving_a_booking_onto_a_full_date_is_refused(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();
        $this->setLimit($admin, $customer, 2)->assertOk();
        $full = $this->nextEventDate();
        $other = $this->nextEventDate();

        $this->book($customer, $full, 'A Street')->assertCreated();
        $this->book($customer, $full, 'B Street')->assertCreated();
        $movable = $this->book($customer, $other, 'C Street')->assertCreated()->json('booking_id');

        $this->as($customer)->patchJson("/api/bookings/{$movable}", [
            'event_date' => $full,
            'event_time' => '11:00',
            'guest_count' => 20,
            'venue' => 'Department Hall',
            'barangay_id' => 1,
            'street_address' => 'C Street',
            'contact_number' => '09170000000',
        ])->assertStatus(400)
            ->assertJsonPath('error', 'You already have 2 booking requests on this date, the most your account allows.');
    }

    public function test_lowering_the_limit_back_to_one_restores_the_normal_rule(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();
        $this->setLimit($admin, $customer, 3)->assertOk();
        $this->setLimit($admin, $customer, 1)->assertOk();
        $date = $this->nextEventDate();

        $this->book($customer, $date)->assertCreated();
        $this->book($customer, $date, 'Other Street')->assertStatus(400);
    }

    public function test_invalid_limits_are_rejected(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();

        foreach ([0, 11, -1, '4', 2.5, null, [4], true] as $bad) {
            $this->setLimit($admin, $customer, $bad)->assertStatus(400);
        }
        $this->as($admin)->patchJson('/api/admin/users/999999/booking-limit', ['max_bookings_per_date' => 2])->assertNotFound();

        $this->assertSame(1, $customer->fresh()->max_bookings_per_date);
    }

    public function test_only_customer_accounts_get_a_booking_limit(): void
    {
        $admin = $this->admin();
        $staff = User::factory()->staff()->create();

        $this->setLimit($admin, $staff, 3)->assertStatus(400);
        $this->assertSame(1, $staff->fresh()->max_bookings_per_date);
    }

    public function test_only_admins_can_change_the_limit(): void
    {
        $customer = $this->customer();
        $staff = User::factory()->staff()->create();
        $other = $this->customer('other@example.com');

        $this->setLimit($staff, $other, 4)->assertForbidden();
        $this->setLimit($customer, $other, 4)->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->patchJson("/api/admin/users/{$other->user_id}/booking-limit", ['max_bookings_per_date' => 4])->assertUnauthorized();

        $this->assertSame(1, $other->fresh()->max_bookings_per_date);
    }
}
