<?php

namespace Tests\Feature;

use App\Models\Package;
use App\Models\User;
use App\Services\MenuChoices;
use Database\Seeders\HalalPackageSeeder;
use Database\Seeders\PackageSeeder;
use Tests\TestCase;

class HalalPackagesTest extends TestCase
{
    public function test_seeder_creates_the_halal_packages_with_valid_menus_once(): void
    {
        $this->seed(PackageSeeder::class);
        $this->seed(HalalPackageSeeder::class); // re-running adds nothing

        $halal = Package::where('is_halal', true)->with(['menuItems', 'courseChoices'])->get();
        $this->assertSame(array_keys(HalalPackageSeeder::PACKAGES), $halal->pluck('name')->all());
        $this->assertSame(0, Package::whereIn('name', array_column(PackageSeeder::PACKAGES, 0))->where('is_halal', true)->count());

        foreach ($halal as $package) {
            $rows = $package->menuItems->map(fn ($i) => ['course' => $i->course, 'is_choice' => $i->is_choice])->all();
            $limits = $package->courseChoices->pluck('choose_count', 'course')->all();
            $this->assertSame($limits, MenuChoices::parseLimits($limits, $rows), $package->name);
        }
    }

    public function test_halal_menus_have_no_pork_lard_or_alcohol(): void
    {
        $forbidden = '/pork|lechon|bacon|\bham\b|chicharon|sisig|lard|liempo|wine|beer|\brum\b|liquor|alcohol/i';
        foreach (HalalPackageSeeder::PACKAGES as $name => $spec) {
            array_walk_recursive($spec['menu'], function ($dish) use ($forbidden, $name) {
                $this->assertDoesNotMatchRegularExpression($forbidden, $dish, "{$name}: {$dish}");
            });
        }
    }

    public function test_admin_marks_a_package_halal_and_customers_and_staff_see_it(): void
    {
        $admin = User::factory()->admin()->create();
        $id = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/packages', [
            'name' => 'Halal Test', 'description' => 'Halal dishes only.', 'price_per_guest' => 500,
            'minimum_guests' => 20, 'maximum_guests' => 100, 'is_halal' => true,
        ])->assertCreated()->json('package_id');

        $this->getJson('/api/packages')->assertOk()->assertJsonPath('0.is_halal', true);

        // Updating without is_halal keeps it; sending false clears it.
        $base = ['name' => 'Halal Test', 'description' => 'Halal dishes only.', 'price_per_guest' => 500, 'minimum_guests' => 20, 'maximum_guests' => 100];
        $this->actingAs($admin, 'sanctum')->putJson("/api/admin/packages/{$id}", $base)->assertOk();
        $this->assertTrue(Package::find($id)->is_halal);
        $this->actingAs($admin, 'sanctum')->putJson("/api/admin/packages/{$id}", $base + ['is_halal' => false])->assertOk();
        $this->assertFalse(Package::find($id)->is_halal);
    }
}
