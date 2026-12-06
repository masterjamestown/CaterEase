<?php

namespace Tests\Feature;

use App\Models\Package;
use Database\Seeders\PackageSeeder;
use Tests\TestCase;

class PackageSeederTest extends TestCase
{
    public function test_seeds_capacity_tiers_within_the_booking_limit(): void
    {
        $this->seed(PackageSeeder::class);

        $limit = config('caterease.booking.max_guests');
        $seeded = Package::whereIn('name', array_column(PackageSeeder::PACKAGES, 0))->get();

        $this->assertCount(count(PackageSeeder::PACKAGES), $seeded);
        foreach ($seeded as $package) {
            $this->assertNotNull($package->maximum_guests);
            $this->assertGreaterThanOrEqual($package->minimum_guests, $package->maximum_guests);
            $this->assertLessThanOrEqual($limit, $package->maximum_guests);
        }
        $this->assertSame(10, $seeded->min('minimum_guests'));
        $this->assertSame($limit, $seeded->max('maximum_guests'));
    }

    public function test_rerun_keeps_admin_edits_and_fills_missing_maximum(): void
    {
        Package::create([
            'name' => 'Grand Feast', 'description' => 'Edited by admin.',
            'price_per_guest' => 999, 'minimum_guests' => 60, 'is_active' => true,
        ]);

        $this->seed(PackageSeeder::class);
        $this->seed(PackageSeeder::class);

        $feast = Package::where('name', 'Grand Feast')->firstOrFail();
        $this->assertSame('Edited by admin.', $feast->description);
        $this->assertEquals(999, $feast->price_per_guest);
        $this->assertSame(300, $feast->maximum_guests);
        $this->assertSame(1, Package::where('name', 'Grand Feast')->count());
    }
}
