<?php

namespace Database\Seeders;

use App\Models\Package;
use Illuminate\Database\Seeder;

/**
 * Sample packages tiered by guest capacity. Together they cover 10 guests up
 * to the booking-wide maximum (caterease.booking.max_guests, 2000 by default).
 *
 * Safe to re-run: existing packages keep their details; one with no guest
 * maximum yet gets the tier's maximum. Mirrors database/seed.sql.
 */
class PackageSeeder extends Seeder
{
    public const PACKAGES = [
        ['Intimate Gathering', 'A cozy plated or family-style spread for small celebrations, dinners, and meetings.', 550, 10, 30],
        ['Classic Celebration', 'A welcoming buffet with crowd-favorite dishes, rice, drinks, and dessert.', 450, 30, 80],
        ['Golden Occasion', 'A premium banquet selection for birthdays, reunions, and milestones.', 650, 40, 150],
        ['Grand Feast', 'An elevated event menu with a wider selection of mains, sides, and sweets.', 850, 50, 300],
        ['Corporate Banquet', 'A polished buffet for company parties, seminars, and conferences, with coffee and snack stations.', 600, 100, 500],
        ['Royal Wedding Reception', 'A full-service reception menu with carving station, dessert table, and dedicated servers.', 950, 150, 800],
        ['Mega Event Buffet', 'A high-volume buffet built for town fiestas, company outings, and large community events.', 400, 500, 2000],
    ];

    public function run(): void
    {
        $limit = (int) config('caterease.booking.max_guests', 2000);

        foreach (self::PACKAGES as [$name, $description, $price, $min, $max]) {
            // Never seed a package the booking rules would make unbookable.
            if ($min > $limit) {
                continue;
            }
            $max = min($max, $limit);

            $package = Package::firstOrCreate(['name' => $name], [
                'description' => $description,
                'price_per_guest' => number_format($price, 2, '.', ''),
                'minimum_guests' => $min,
                'maximum_guests' => $max,
                'is_active' => 1,
            ]);

            if ($package->maximum_guests === null && $max >= $package->minimum_guests) {
                $package->update(['maximum_guests' => $max]);
            }
        }

        // Packages without a menu yet get their sample dishes.
        $this->call(PackageMenuSeeder::class);

        // Halal packages (halal dishes only), each with its menu.
        $this->call(HalalPackageSeeder::class);
    }
}
