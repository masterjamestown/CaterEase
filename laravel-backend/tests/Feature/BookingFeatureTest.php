<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Package;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class BookingFeatureTest extends TestCase
{
    private function createCustomerToken(): string
    {
        $user = User::create([
            'full_name' => 'Test Customer',
            'email' => 'customer@example.com',
            'password_hash' => bcrypt('password123'),
            'role' => 'customer',
        ]);

        return $user->createToken('booking_test')->plainTextToken;
    }

    private function createStaffToken(): string
    {
        $user = User::create([
            'full_name' => 'Test Staff',
            'email' => 'staff@example.com',
            'password_hash' => bcrypt('password123'),
            'role' => 'staff',
        ]);

        return $user->createToken('staff_test')->plainTextToken;
    }

    private function createPackage(bool $active = true): Package
    {
        return Package::create([
            'name' => 'Test Celebration Package',
            'description' => 'Package created for automated testing.',
            'price_per_guest' => 500,
            'minimum_guests' => 30,
            'is_active' => $active,
        ]);
    }

    private function futureDate(bool $weekend): string
    {
        $date = new DateTimeImmutable('+7 days');

        while ($weekend ? (int) $date->format('N') < 6 : (int) $date->format('N') > 5) {
            $date = $date->modify('+1 day');
        }

        return $date->format('Y-m-d');
    }

    private function bookingPayload(Package $package, string $date, int $guests = 30): array
    {
        return [
            'package_id' => $package->package_id,
            'event_date' => $date,
            'event_time' => '10:30',
            'guest_count' => $guests,
            'venue' => 'Test Event Hall',
            'barangay_id' => 1,
            'street_address' => '12 Pilar Street',
            'contact_number' => '09123456789',
            'special_requests' => 'Automated booking test',
        ];
    }

    public function test_customer_can_create_a_valid_weekday_booking(): void
    {
        $token = $this->createCustomerToken();
        $package = $this->createPackage();
        $date = $this->futureDate(false);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/bookings', $this->bookingPayload($package, $date));

        $response->assertStatus(201)
            ->assertJsonStructure(['booking_id', 'status'])
            ->assertJson(['status' => 'pending']);

        $this->assertDatabaseHas('bookings', [
            'customer_id' => User::where('email', 'customer@example.com')->value('user_id'),
            'package_id' => $package->package_id,
            'event_date' => $date,
            'guest_count' => 30,
            'quoted_total' => '15000.00',
            'status' => 'pending',
        ]);
    }

    public function test_weekend_booking_includes_fifteen_percent_surcharge(): void
    {
        $token = $this->createCustomerToken();
        $package = $this->createPackage();
        $date = $this->futureDate(true);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/bookings', $this->bookingPayload($package, $date));

        $response->assertStatus(201);

        $this->assertDatabaseHas('bookings', [
            'package_id' => $package->package_id,
            'event_date' => $date,
            'quoted_total' => '17250.00',
        ]);
    }

    public function test_booking_is_rejected_when_guest_count_is_below_package_minimum(): void
    {
        $token = $this->createCustomerToken();
        $package = $this->createPackage();

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/bookings', $this->bookingPayload(
                $package,
                $this->futureDate(false),
                20
            ));

        $response->assertStatus(400)
            ->assertJson([
                'error' => 'This package needs at least 30 guests.',
            ]);

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_inactive_package_cannot_be_booked(): void
    {
        $token = $this->createCustomerToken();
        $package = $this->createPackage(false);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/bookings', $this->bookingPayload(
                $package,
                $this->futureDate(false)
            ));

        $response->assertStatus(404)
            ->assertJson([
                'error' => 'This package is not available.',
            ]);

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_customer_cannot_book_twice_on_the_same_date(): void
    {
        $token = $this->createCustomerToken();
        $package = $this->createPackage();
        $date = $this->futureDate(false);
        $payload = $this->bookingPayload($package, $date);

        $firstResponse = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/bookings', $payload);

        $firstResponse->assertStatus(201);

        $secondResponse = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/bookings', $payload);

        $secondResponse->assertStatus(400)
            ->assertJson([
                'error' => 'You already have a booking request on this date.',
            ]);

        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_customer_cannot_have_more_than_three_pending_bookings(): void
    {
        $token = $this->createCustomerToken();
        $package = $this->createPackage();
        $startDate = new DateTimeImmutable('+7 days');

        for ($i = 0; $i < 3; $i++) {
            $date = $startDate->modify("+{$i} days")->format('Y-m-d');

            $this->withHeader('Authorization', "Bearer {$token}")
                ->postJson('/api/bookings', $this->bookingPayload(
                    $package,
                    $date
                ))
                ->assertStatus(201);
        }

        $fourthDate = $startDate->modify('+3 days')->format('Y-m-d');

        $fourthResponse = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/bookings', $this->bookingPayload(
                $package,
                $fourthDate
            ));

        $fourthResponse->assertStatus(400)
            ->assertJson([
                'error' => 'You have 3 pending bookings. Please wait for staff to review them before booking again.',
            ]);

        $this->assertDatabaseCount('bookings', 3);
    }

    public function test_booking_with_past_event_date_is_rejected(): void
    {
        $token = $this->createCustomerToken();
        $package = $this->createPackage();
        $date = (new DateTimeImmutable('yesterday'))->format('Y-m-d');

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/bookings', $this->bookingPayload($package, $date));

        $response->assertStatus(400)
            ->assertJson([
                'error' => 'The event date cannot be in the past.',
            ]);

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_unauthenticated_user_cannot_create_booking(): void
    {
        $package = $this->createPackage();

        $response = $this->postJson('/api/bookings', $this->bookingPayload(
            $package,
            $this->futureDate(false)
        ));

        $response->assertStatus(401);

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_customer_can_pay_for_booking_online(): void
    {
        $token = $this->createCustomerToken();
        $package = $this->createPackage();

        $bookingResponse = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/bookings', $this->bookingPayload(
                $package,
                $this->futureDate(false)
            ));

        $bookingResponse->assertStatus(201);
        $bookingId = $bookingResponse->json('booking_id');

        $paymentResponse = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/bookings/{$bookingId}/pay-online");

        $paymentResponse->assertStatus(200)
            ->assertJson([
                'message' => 'Payment received. Our team will review and confirm your booking.',
            ]);

        $this->assertDatabaseHas('payments', [
            'booking_id' => $bookingId,
            'amount' => '15000.00',
            'payment_method' => 'Online',
            'status' => 'paid',
        ]);

        // Paying does not bypass staff review: the booking stays pending.
        $this->assertDatabaseHas('bookings', [
            'booking_id' => $bookingId,
            'status' => 'pending',
        ]);
    }

    public function test_customer_cannot_pay_online_twice(): void
    {
        $token = $this->createCustomerToken();
        $package = $this->createPackage();

        $bookingResponse = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/bookings', $this->bookingPayload(
                $package,
                $this->futureDate(false)
            ));

        $bookingId = $bookingResponse->json('booking_id');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/bookings/{$bookingId}/pay-online")
            ->assertStatus(200);

        $secondPayment = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/bookings/{$bookingId}/pay-online");

        $secondPayment->assertStatus(400)
            ->assertJson([
                'error' => 'This booking has already been paid.',
            ]);

        $this->assertDatabaseCount('payments', 1);
    }

    public function test_staff_can_record_cash_payment(): void
    {
        $customerToken = $this->createCustomerToken();
        $staffToken = $this->createStaffToken();
        $package = $this->createPackage();

        $bookingResponse = $this->withHeader('Authorization', "Bearer {$customerToken}")
            ->postJson('/api/bookings', $this->bookingPayload(
                $package,
                $this->futureDate(false)
            ));

        $bookingId = $bookingResponse->json('booking_id');

        $this->app['auth']->forgetGuards();

        $paymentResponse = $this->withHeader('Authorization', "Bearer {$staffToken}")
            ->postJson("/api/staff/bookings/{$bookingId}/pay");

        $paymentResponse->assertStatus(200)
            ->assertJson([
                'message' => 'Payment recorded successfully.',
            ]);

        $this->assertDatabaseHas('payments', [
            'booking_id' => $bookingId,
            'amount' => '15000.00',
            'payment_method' => 'Cash',
            'status' => 'paid',
        ]);
    }

    public function test_staff_can_refund_payment_after_booking_cancellation(): void
    {
        $customerToken = $this->createCustomerToken();
        $staffToken = $this->createStaffToken();
        $package = $this->createPackage();

        $bookingResponse = $this->withHeader('Authorization', "Bearer {$customerToken}")
            ->postJson('/api/bookings', $this->bookingPayload(
                $package,
                $this->futureDate(false)
            ));

        $bookingId = $bookingResponse->json('booking_id');

        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', "Bearer {$staffToken}")
            ->postJson("/api/staff/bookings/{$bookingId}/pay")
            ->assertStatus(200);

        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', "Bearer {$customerToken}")
            ->patchJson("/api/bookings/{$bookingId}/cancel")
            ->assertStatus(200);

        $this->app['auth']->forgetGuards();

        $refundResponse = $this->withHeader('Authorization', "Bearer {$staffToken}")
            ->postJson("/api/staff/bookings/{$bookingId}/refund");

        $refundResponse->assertStatus(200)
            ->assertJson([
                'message' => 'Payment refunded successfully.',
            ]);

        $this->assertDatabaseHas('payments', [
            'booking_id' => $bookingId,
            'status' => 'refunded',
        ]);

        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', "Bearer {$customerToken}")
            ->getJson('/api/bookings/mine')
            ->assertStatus(200)
            ->assertJsonPath('0.payment_status', 'refunded');
    }

    public function test_staff_cannot_refund_an_active_booking(): void
    {
        $customerToken = $this->createCustomerToken();
        $staffToken = $this->createStaffToken();
        $package = $this->createPackage();

        $bookingId = $this->withHeader('Authorization', "Bearer {$customerToken}")
            ->postJson('/api/bookings', $this->bookingPayload($package, $this->futureDate(false)))
            ->json('booking_id');

        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', "Bearer {$staffToken}")
            ->postJson("/api/staff/bookings/{$bookingId}/pay")
            ->assertStatus(200);

        $this->withHeader('Authorization', "Bearer {$staffToken}")
            ->postJson("/api/staff/bookings/{$bookingId}/refund")
            ->assertStatus(400);

        $this->assertDatabaseHas('payments', ['booking_id' => $bookingId, 'status' => 'paid']);
    }

    public function test_customer_can_rebook_a_date_after_cancelling(): void
    {
        $customerToken = $this->createCustomerToken();
        $package = $this->createPackage();
        $date = $this->futureDate(false);

        $bookingId = $this->withHeader('Authorization', "Bearer {$customerToken}")
            ->postJson('/api/bookings', $this->bookingPayload($package, $date))
            ->assertStatus(201)
            ->json('booking_id');

        $this->patchJson("/api/bookings/{$bookingId}/cancel")->assertStatus(200);

        $this->postJson('/api/bookings', $this->bookingPayload($package, $date))
            ->assertStatus(201);
    }

    public function test_staff_status_changes_follow_allowed_transitions(): void
    {
        $customerToken = $this->createCustomerToken();
        $staffToken = $this->createStaffToken();
        $package = $this->createPackage();

        $eventDate = $this->futureDate(false);
        $bookingId = $this->withHeader('Authorization', "Bearer {$customerToken}")
            ->postJson('/api/bookings', $this->bookingPayload($package, $eventDate))
            ->json('booking_id');

        $this->app['auth']->forgetGuards();
        $staff = fn (string $status) => $this->withHeader('Authorization', "Bearer {$staffToken}")
            ->patchJson("/api/staff/bookings/{$bookingId}/status", ['status' => $status]);

        $staff('completed')->assertStatus(400); // cannot skip straight to completed
        $staff('confirmed')->assertStatus(200);
        $staff('in_preparation')->assertStatus(200);
        $staff('completed')->assertStatus(400); // not before the event day

        $this->travelTo(Carbon::parse($eventDate . ' 09:00:00', 'Asia/Manila'));
        $staff('completed')->assertStatus(200);
        $staff('pending')->assertStatus(400);   // completed is final

        $this->assertDatabaseHas('bookings', ['booking_id' => $bookingId, 'status' => 'completed']);
    }

    public function test_logout_revokes_the_token_on_the_server(): void
    {
        $token = $this->createCustomerToken();

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/auth/logout')
            ->assertStatus(200);

        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/auth/me')
            ->assertStatus(401);
    }

    public function test_app_uses_philippine_timezone_by_default(): void
    {
        $this->assertSame('Asia/Manila', config('app.timezone'));
    }

    public function test_admin_can_delete_package_without_bookings(): void
    {
        $admin = User::create([
            'full_name' => 'Test Admin',
            'email' => 'admin@example.com',
            'password_hash' => bcrypt('password123'),
            'role' => 'admin',
        ]);
        $token = $admin->createToken('admin_test')->plainTextToken;
        $package = $this->createPackage();

        $this->withHeader('Authorization', "Bearer {$token}")
            ->deleteJson("/api/admin/packages/{$package->package_id}")
            ->assertStatus(200);

        $this->assertDatabaseMissing('packages', ['package_id' => $package->package_id]);
    }
}
