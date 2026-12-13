<?php

namespace Tests\Feature;

use App\Models\Package;
use App\Models\PackageMenuItem;
use App\Models\User;
use Database\Seeders\PackageMenuSeeder;
use Database\Seeders\PackageSeeder;
use Tests\TestCase;

class PackageMenuTest extends TestCase
{
    private function admin(): User
    {
        return User::factory()->admin()->create(['email' => 'admin-' . uniqid() . '@example.com']);
    }

    private function packageInput(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Fiesta Spread',
            'description' => 'A festive buffet for family gatherings.',
            'price_per_guest' => 500,
            'minimum_guests' => 20,
            'maximum_guests' => 100,
        ], $overrides);
    }

    public function test_admin_creates_a_package_with_its_menu(): void
    {
        $response = $this->actingAs($this->admin(), 'sanctum')->postJson('/api/admin/packages', $this->packageInput([
            'menu_items' => [
                ['course' => 'dessert', 'name' => 'Leche Flan'],
                ['course' => 'main', 'name' => '  Pork Adobo '],
                ['course' => 'main', 'name' => 'Fried Chicken'],
                ['course' => 'drink', 'name' => 'Iced Tea'],
            ],
        ]))->assertStatus(201);

        $package = Package::findOrFail($response->json('package_id'));
        $this->assertSame(
            [['main', 'Pork Adobo'], ['main', 'Fried Chicken'], ['dessert', 'Leche Flan'], ['drink', 'Iced Tea']],
            $package->menuItems->map(fn ($i) => [$i->course, $i->name])->all()
        );
    }

    public function test_menu_is_optional_when_creating(): void
    {
        $response = $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/admin/packages', $this->packageInput())
            ->assertStatus(201);

        $this->assertSame(0, PackageMenuItem::where('package_id', $response->json('package_id'))->count());
    }

    public function test_invalid_menus_are_rejected_and_nothing_is_saved(): void
    {
        $admin = $this->admin();
        $cases = [
            'not a list' => 'Pork Adobo',
            'unknown course' => [['course' => 'appetizer', 'name' => 'Lumpia']],
            'name too short' => [['course' => 'main', 'name' => 'A']],
            'missing name' => [['course' => 'main']],
            'dish not an object' => ['Pork Adobo'],
            'duplicate dish' => [['course' => 'main', 'name' => 'Pork Adobo'], ['course' => 'side', 'name' => 'pork adobo']],
            'too many dishes' => array_map(fn ($n) => ['course' => 'main', 'name' => "Dish {$n}"], range(1, PackageMenuItem::MAX_PER_PACKAGE + 1)),
        ];

        foreach ($cases as $label => $menu) {
            $this->actingAs($admin, 'sanctum')
                ->postJson('/api/admin/packages', $this->packageInput(['menu_items' => $menu]))
                ->assertStatus(400, "Expected 400 for: {$label}");
        }

        $this->assertSame(0, Package::count());
        $this->assertSame(0, PackageMenuItem::count());
    }

    public function test_update_replaces_the_menu_only_when_one_is_sent(): void
    {
        $admin = $this->admin();
        $id = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/packages', $this->packageInput([
            'menu_items' => [['course' => 'main', 'name' => 'Pork Adobo'], ['course' => 'side', 'name' => 'Steamed Rice']],
        ]))->json('package_id');

        // No menu_items: details change, menu stays.
        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/admin/packages/{$id}", $this->packageInput(['price_per_guest' => 550]))
            ->assertStatus(200);
        $this->assertSame(['Pork Adobo', 'Steamed Rice'], Package::find($id)->menuItems->pluck('name')->all());

        // A new list replaces the old one.
        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/admin/packages/{$id}", $this->packageInput(['menu_items' => [['course' => 'main', 'name' => 'Beef Caldereta']]]))
            ->assertStatus(200);
        $this->assertSame(['Beef Caldereta'], Package::find($id)->menuItems->pluck('name')->all());

        // An invalid list changes nothing.
        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/admin/packages/{$id}", $this->packageInput(['name' => 'Renamed', 'menu_items' => [['course' => 'snack', 'name' => 'Chips']]]))
            ->assertStatus(400);
        $this->assertSame('Fiesta Spread', Package::find($id)->name);
        $this->assertSame(['Beef Caldereta'], Package::find($id)->menuItems->pluck('name')->all());

        // An empty list clears the menu.
        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/admin/packages/{$id}", $this->packageInput(['menu_items' => []]))
            ->assertStatus(200);
        $this->assertSame(0, Package::find($id)->menuItems()->count());
    }

    public function test_customers_see_the_menu_in_course_order(): void
    {
        $package = Package::create([
            'name' => 'Fiesta Spread', 'description' => 'A festive buffet.',
            'price_per_guest' => 500, 'minimum_guests' => 20, 'is_active' => 1, 'is_featured' => true, 'featured_at' => now(),
        ]);
        $package->menuItems()->createMany([
            ['course' => 'drink', 'name' => 'Iced Tea', 'sort_order' => 0],
            ['course' => 'main', 'name' => 'Pork Adobo', 'sort_order' => 0],
            ['course' => 'side', 'name' => 'Steamed Rice', 'sort_order' => 0],
        ]);

        $this->getJson('/api/packages')
            ->assertStatus(200)
            ->assertJsonPath('0.menu_items.0.name', 'Pork Adobo')
            ->assertJsonPath('0.menu_items.1.course', 'side')
            ->assertJsonPath('0.menu_items.2.name', 'Iced Tea');

        $this->getJson('/api/packages/discovery')
            ->assertStatus(200)
            ->assertJsonCount(3, 'featured.0.menu_items');
    }

    public function test_deleting_a_package_deletes_its_menu(): void
    {
        $admin = $this->admin();
        $id = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/packages', $this->packageInput([
            'menu_items' => [['course' => 'main', 'name' => 'Pork Adobo']],
        ]))->json('package_id');

        $this->actingAs($admin, 'sanctum')->deleteJson("/api/admin/packages/{$id}")->assertStatus(200);

        $this->assertSame(0, PackageMenuItem::count());
    }

    public function test_seeder_gives_sample_packages_a_menu_and_keeps_admin_menus(): void
    {
        $this->seed(PackageSeeder::class);

        foreach (array_column(PackageSeeder::PACKAGES, 0) as $name) {
            $package = Package::where('name', $name)->firstOrFail();
            $this->assertNotEmpty($package->menuItems, "{$name} should have a sample menu");
            foreach (PackageMenuItem::COURSES as $course) {
                $this->assertTrue($package->menuItems->contains('course', $course), "{$name} should include a {$course}");
            }
        }

        // An admin's own menu is kept on re-run, and nothing is duplicated.
        $feast = Package::where('name', 'Grand Feast')->firstOrFail();
        $feast->menuItems()->delete();
        $feast->menuItems()->create(['course' => 'main', 'name' => 'Chef Special', 'sort_order' => 0]);
        $total = PackageMenuItem::count();

        $this->seed(PackageSeeder::class);
        $this->seed(PackageMenuSeeder::class);

        $this->assertSame(['Chef Special'], $feast->fresh()->menuItems->pluck('name')->all());
        $this->assertSame($total, PackageMenuItem::count());
    }

    public function test_sample_menus_fit_the_menu_rules(): void
    {
        foreach (PackageMenuSeeder::MENUS as $name => $courses) {
            $this->assertEmpty(array_diff(array_keys($courses), PackageMenuItem::COURSES), "{$name} uses an unknown course");
            $dishes = array_merge(...array_values($courses));
            $this->assertLessThanOrEqual(PackageMenuItem::MAX_PER_PACKAGE, count($dishes));
            $this->assertSame(count($dishes), count(array_unique(array_map('mb_strtolower', $dishes))), "{$name} lists a dish twice");
        }
    }
}
