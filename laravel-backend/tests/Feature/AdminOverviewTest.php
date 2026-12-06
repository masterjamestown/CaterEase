<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Package;
use App\Models\Payment;
use App\Models\User;
use Tests\TestCase;

class AdminOverviewTest extends TestCase
{
    public function test_admin_dashboard_summarises_bookings_in_status_order(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->create();
        $package = Package::create([
            'name' => 'Overview Package', 'description' => 'For the dashboard.',
            'price_per_guest' => 500, 'minimum_guests' => 20, 'is_active' => true,
        ]);

        foreach (['cancelled', 'completed', 'pending', 'confirmed', 'pending'] as $i => $status) {
            $booking = Booking::create([
                'customer_id' => $customer->user_id, 'package_id' => $package->package_id,
                'event_date' => now()->addDays(10 + $i)->toDateString(), 'event_time' => '12:00:00',
                'guest_count' => 30, 'venue' => 'Hall', 'contact_number' => '09171234567',
                'quoted_total' => 15000, 'status' => $status,
            ]);
        }
        Payment::create(['booking_id' => $booking->booking_id, 'amount' => 15000, 'payment_method' => 'Cash', 'status' => 'paid', 'paid_at' => now()]);

        $response = $this->actingAs($admin, 'sanctum')->getJson('/api/admin/overview')->assertOk();

        $this->assertSame(
            ['pending', 'confirmed', 'completed', 'cancelled'],
            array_column($response->json('statusBreakdown'), 'status')
        );
        $this->assertEquals(5, $response->json('summary.total_bookings'));
        $this->assertEquals(2, $response->json('summary.pending_bookings'));
        $this->assertEquals(15000, $response->json('summary.total_collected_revenue'));
        $this->assertCount(3, $response->json('upcomingEvents'));
    }

    public function test_only_admins_can_open_the_dashboard(): void
    {
        $this->actingAs(User::factory()->staff()->create(), 'sanctum')->getJson('/api/admin/overview')->assertForbidden();
        $this->actingAs(User::factory()->create(), 'sanctum')->getJson('/api/admin/overview')->assertForbidden();
    }
}
