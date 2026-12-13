<?php

namespace Tests\Feature;

use App\Models\Barangay;
use App\Models\Booking;
use App\Models\Package;
use App\Models\PackageMenuItem;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DishChoicesTest extends TestCase
{
    private function admin(): User
    {
        return User::factory()->admin()->create(['email' => 'admin-' . uniqid() . '@example.com']);
    }

    private function as(User $user)
    {
        $this->app['auth']->forgetGuards();
        return $this->actingAs($user, 'sanctum');
    }

    /** Fiesta menu: choose 2 of 4 mains; rice always included; choose 1 of 2 desserts; iced tea always included. */
    private function menuPayload(array $choices = ['main' => 2, 'dessert' => 1]): array
    {
        return [
            'name' => 'Fiesta Choice',
            'description' => 'Pick your favourite dishes.',
            'price_per_guest' => 500,
            'minimum_guests' => 20,
            'maximum_guests' => 100,
            'menu_items' => [
                ['course' => 'main', 'name' => 'Pork Adobo', 'is_choice' => true],
                ['course' => 'main', 'name' => 'Fried Chicken', 'is_choice' => true],
                ['course' => 'main', 'name' => 'Beef Caldereta', 'is_choice' => true],
                ['course' => 'main', 'name' => 'Fish Fillet', 'is_choice' => true],
                ['course' => 'side', 'name' => 'Steamed Rice'],
                ['course' => 'dessert', 'name' => 'Leche Flan', 'is_choice' => true],
                ['course' => 'dessert', 'name' => 'Buko Pandan', 'is_choice' => true],
                ['course' => 'drink', 'name' => 'Iced Tea'],
            ],
            'course_choices' => $choices,
        ];
    }

    private function createPackage(): Package
    {
        $id = $this->as($this->admin())->postJson('/api/admin/packages', $this->menuPayload())->assertCreated()->json('package_id');
        return Package::findOrFail($id);
    }

    private function dishId(Package $package, string $name): int
    {
        return PackageMenuItem::where('package_id', $package->package_id)->where('name', $name)->value('menu_item_id');
    }

    private function booking(Package $package, mixed $choices): array
    {
        return [
            'package_id' => $package->package_id,
            'event_date' => '2026-12-10',
            'event_time' => '12:00',
            'guest_count' => 30,
            'venue' => 'Choice Hall',
            'barangay_id' => Barangay::value('barangay_id'),
            'street_address' => '12 Pilar Street',
            'contact_number' => '09171234567',
            'dish_choices' => $choices,
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-01 10:00:00', 'Asia/Manila'));
    }

    public function test_admin_sets_customer_picks_and_the_public_menu_shows_them(): void
    {
        $package = $this->createPackage();

        $this->getJson('/api/packages')->assertOk()
            ->assertJsonPath('0.course_choices', [['course' => 'main', 'choose_count' => 2], ['course' => 'dessert', 'choose_count' => 1]])
            ->assertJsonPath('0.menu_items.0.is_choice', true)
            ->assertJsonPath('0.menu_items.4.name', 'Steamed Rice')
            ->assertJsonPath('0.menu_items.4.is_choice', false);
        $this->assertSame(8, $package->menuItems()->count());
    }

    public function test_admin_choice_counts_must_fit_the_options(): void
    {
        $admin = $this->admin();
        foreach ([
            ['dessert' => 1],                         // mains have options but no count
            ['main' => 0, 'dessert' => 1],
            ['main' => 4, 'dessert' => 1],           // choosing all 4 is no choice
            ['main' => 'two', 'dessert' => 1],
            ['main' => 2, 'dessert' => 1, 'snack' => 1],
        ] as $choices) {
            $this->as($admin)->postJson('/api/admin/packages', $this->menuPayload($choices))->assertStatus(400);
        }

        $single = $this->menuPayload();
        $single['menu_items'][6]['is_choice'] = false; // only one dessert option left
        $this->as($admin)->postJson('/api/admin/packages', $single)->assertStatus(400);

        $this->assertSame(0, Package::count());
    }

    public function test_customer_books_with_their_picks_and_the_booking_keeps_them(): void
    {
        $package = $this->createPackage();
        $customer = User::factory()->create();

        $id = $this->as($customer)->postJson('/api/bookings', $this->booking($package, [
            $this->dishId($package, 'Beef Caldereta'),
            $this->dishId($package, 'Pork Adobo'),
            $this->dishId($package, 'Buko Pandan'),
        ]))->assertCreated()->json('booking_id');

        $expected = [
            ['course' => 'main', 'name' => 'Pork Adobo', 'is_choice' => true],
            ['course' => 'main', 'name' => 'Beef Caldereta', 'is_choice' => true],
            ['course' => 'side', 'name' => 'Steamed Rice', 'is_choice' => false],
            ['course' => 'dessert', 'name' => 'Buko Pandan', 'is_choice' => true],
            ['course' => 'drink', 'name' => 'Iced Tea', 'is_choice' => false],
        ];
        $this->as($customer)->getJson('/api/bookings/mine')->assertOk()->assertJsonPath('0.dishes', $expected);

        // A later menu change does not alter what the booking will be served.
        $payload = $this->menuPayload();
        $payload['menu_items'][0]['name'] = 'Chicken Adobo';
        $this->as($this->admin())->putJson("/api/admin/packages/{$package->package_id}", $payload)->assertOk();

        $staff = User::factory()->staff()->create();
        $staffBooking = collect($this->as($staff)->getJson('/api/staff/bookings')->assertOk()->json())->firstWhere('booking_id', $id);
        $this->assertSame($expected, $staffBooking['dishes']);
    }

    public function test_wrong_number_or_unknown_picks_are_rejected(): void
    {
        $package = $this->createPackage();
        $customer = User::factory()->create();
        $adobo = $this->dishId($package, 'Pork Adobo');
        $chicken = $this->dishId($package, 'Fried Chicken');
        $beef = $this->dishId($package, 'Beef Caldereta');
        $flan = $this->dishId($package, 'Leche Flan');
        $rice = $this->dishId($package, 'Steamed Rice');

        foreach ([
            null,                                  // no picks
            [$adobo, $flan],                       // one main short
            [$adobo, $chicken, $beef, $flan],      // one main too many
            [$adobo, $chicken],                    // no dessert
            [$adobo, $chicken, $flan, $rice],      // rice is always included, not a pick
            [$adobo, $adobo, $flan],               // duplicate
            [$adobo, $chicken, 99999],             // not on the menu
            'Pork Adobo',
        ] as $choices) {
            $this->as($customer)->postJson('/api/bookings', $this->booking($package, $choices))->assertStatus(400);
        }
        $this->assertSame(0, Booking::count());

        $this->as($customer)->postJson('/api/bookings', $this->booking($package, [$adobo, $flan]))
            ->assertStatus(400)->assertJsonPath('error', 'Please choose 2 main courses.');
    }

    public function test_editing_a_booking_changes_its_picks(): void
    {
        $package = $this->createPackage();
        $customer = User::factory()->create();
        $id = $this->as($customer)->postJson('/api/bookings', $this->booking($package, [
            $this->dishId($package, 'Pork Adobo'), $this->dishId($package, 'Fried Chicken'), $this->dishId($package, 'Leche Flan'),
        ]))->assertCreated()->json('booking_id');

        $this->as($customer)->patchJson("/api/bookings/{$id}", $this->booking($package, [
            $this->dishId($package, 'Fish Fillet'), $this->dishId($package, 'Fried Chicken'), $this->dishId($package, 'Buko Pandan'),
        ]))->assertOk()
            ->assertJsonPath('booking.dishes.0.name', 'Fried Chicken')
            ->assertJsonPath('booking.dishes.1.name', 'Fish Fillet')
            ->assertJsonPath('booking.dishes.3.name', 'Buko Pandan');

        $this->assertSame(5, Booking::find($id)->dishes()->count());
    }

    public function test_fixed_menus_need_no_picks_and_are_recorded_on_the_booking(): void
    {
        $payload = $this->menuPayload([]);
        foreach ($payload['menu_items'] as &$item) {
            $item['is_choice'] = false;
        }
        $id = $this->as($this->admin())->postJson('/api/admin/packages', $payload)->assertCreated()->json('package_id');
        $package = Package::findOrFail($id);

        $customer = User::factory()->create();
        $bookingId = $this->as($customer)->postJson('/api/bookings', $this->booking($package, []))->assertCreated()->json('booking_id');
        $this->assertSame(8, Booking::find($bookingId)->dishes()->count());
    }
}
