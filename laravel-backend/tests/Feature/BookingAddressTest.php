<?php

namespace Tests\Feature;

use App\Models\Barangay;
use App\Models\Booking;
use App\Models\Package;
use App\Models\User;
use App\Support\ZamboangaBarangays;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class BookingAddressTest extends TestCase
{
    private Package $package;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-01 10:00:00', 'Asia/Manila'));
        $this->package = Package::create([
            'name' => 'Address Package', 'description' => 'Package for address tests.',
            'price_per_guest' => 500, 'minimum_guests' => 20, 'maximum_guests' => 150, 'is_active' => true,
        ]);
    }

    private function as(User $user)
    {
        $this->app['auth']->forgetGuards();
        return $this->actingAs($user, 'sanctum');
    }

    private function barangayId(string $name): int
    {
        return Barangay::where('name', $name)->value('barangay_id');
    }

    private function payload(array $over = []): array
    {
        return array_merge([
            'package_id' => $this->package->package_id,
            'event_date' => '2026-12-10',
            'event_time' => '12:00',
            'guest_count' => 30,
            'venue' => 'Garden Pavilion',
            'barangay_id' => $this->barangayId('Tetuan'),
            'street_address' => '45 Mayor Jaldon Street',
            'landmark' => 'Across Tetuan Church',
            'contact_number' => '09171234567',
        ], $over);
    }

    public function test_migration_loads_all_98_barangays_and_they_are_public(): void
    {
        $this->assertSame(98, count(ZamboangaBarangays::NAMES));
        $this->assertSame(98, count(array_unique(ZamboangaBarangays::NAMES)));
        $this->assertSame(98, Barangay::count());

        $this->getJson('/api/barangays')->assertOk()
            ->assertJsonPath('service_area.city', 'Zamboanga City')
            ->assertJsonCount(98, 'barangays')
            ->assertJsonPath('barangays.0.name', 'Arena Blanco');
    }

    public function test_booking_stores_the_structured_address_and_returns_the_full_address(): void
    {
        $customer = User::factory()->create();
        $id = $this->as($customer)->postJson('/api/bookings', $this->payload())->assertCreated()->json('booking_id');

        $booking = Booking::find($id);
        $this->assertSame($this->barangayId('Tetuan'), (int) $booking->barangay_id);
        $this->assertSame('45 Mayor Jaldon Street', $booking->street_address);
        $this->assertSame('Across Tetuan Church', $booking->landmark);

        $this->as($customer)->getJson('/api/bookings/mine')->assertOk()
            ->assertJsonPath('0.barangay', 'Tetuan')
            ->assertJsonPath('0.landmark', 'Across Tetuan Church')
            ->assertJsonPath('0.full_address', 'Garden Pavilion, 45 Mayor Jaldon Street, Brgy. Tetuan, Zamboanga City');
    }

    public function test_landmark_is_optional(): void
    {
        $customer = User::factory()->create();
        $id = $this->as($customer)->postJson('/api/bookings', $this->payload(['landmark' => '']))->assertCreated()->json('booking_id');
        $this->assertNull(Booking::find($id)->landmark);
    }

    public function test_missing_or_unknown_barangay_and_bad_street_are_rejected(): void
    {
        $customer = User::factory()->create();
        foreach ([
            ['barangay_id' => null],
            ['barangay_id' => 99999],
            ['barangay_id' => 'Tetuan'],
            ['street_address' => ''],
            ['street_address' => 'ab'],
            ['street_address' => str_repeat('a', 256)],
            ['landmark' => str_repeat('a', 256)],
        ] as $over) {
            $this->as($customer)->postJson('/api/bookings', $this->payload($over))->assertStatus(400);
        }
        $this->assertSame(0, Booking::count());
    }

    public function test_editing_a_booking_can_change_its_address(): void
    {
        $customer = User::factory()->create();
        $id = $this->as($customer)->postJson('/api/bookings', $this->payload())->json('booking_id');

        $this->as($customer)->patchJson("/api/bookings/{$id}", $this->payload([
            'barangay_id' => $this->barangayId('Zone II'), 'street_address' => '8 Gov. Lim Avenue', 'landmark' => '',
        ]))->assertOk()
            ->assertJsonPath('booking.barangay', 'Zone II')
            ->assertJsonPath('booking.landmark', null)
            ->assertJsonPath('booking.full_address', 'Garden Pavilion, 8 Gov. Lim Avenue, Brgy. Zone II, Zamboanga City');
    }

    public function test_older_bookings_without_a_barangay_show_their_venue_as_the_address(): void
    {
        $customer = User::factory()->create();
        Booking::create([
            'customer_id' => $customer->user_id, 'package_id' => $this->package->package_id,
            'event_date' => '2026-12-20', 'event_time' => '12:00:00', 'guest_count' => 30,
            'venue' => 'Old Hall, Pasonanca', 'contact_number' => '09171234567',
            'quoted_total' => 15000, 'status' => 'pending',
        ]);

        $this->as($customer)->getJson('/api/bookings/mine')->assertOk()
            ->assertJsonPath('0.barangay', null)
            ->assertJsonPath('0.full_address', 'Old Hall, Pasonanca');
    }

    public function test_a_barangay_used_by_a_booking_cannot_be_deleted(): void
    {
        $customer = User::factory()->create();
        $this->as($customer)->postJson('/api/bookings', $this->payload())->assertCreated();

        $this->expectException(\Illuminate\Database\QueryException::class);
        Barangay::where('name', 'Tetuan')->delete();
    }
}
