<?php

namespace Database\Seeders;

use App\Models\Package;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Halal sample packages (is_halal): halal dishes only, so no pork,
 * no lard and no alcohol, with local Zamboanga, Tausug and Maranao favourites.
 * Each lets the customer choose some dishes (customer picks).
 *
 * Safe to re-run: a package that already exists (by name) is left as it is.
 * Mirrors the halal section of database/seed.sql.
 */
class HalalPackageSeeder extends Seeder
{
    /**
     * name => [description, price per guest, min guests, max guests, menu, choose counts].
     * In a menu, dishes listed under 'pick' are options the customer chooses from.
     */
    public const PACKAGES = [
        'Halal Family Feast' => [
            'description' => 'A halal buffet for family gatherings and birthdays. All dishes are halal: no pork, no lard and no alcohol.',
            'price' => 550,
            'min' => 20,
            'max' => 100,
            'menu' => [
                'main' => ['pick' => ['Chicken Satti', 'Beef Caldereta', 'Chicken Piaparan', 'Grilled Tuna Belly', 'Beef Kare-Kare']],
                'side' => ['Steamed Rice', 'Pancit Bihon with Chicken', 'Ginataang Gulay'],
                'dessert' => ['pick' => ['Panggi-Panggi', 'Leche Flan', 'Buko Pandan']],
                'drink' => ['Calamansi Juice'],
            ],
            'choose' => ['main' => 2, 'dessert' => 1],
        ],
        'Mindanao Halal Celebration' => [
            'description' => 'A halal spread of Mindanao favourites for weddings, reunions and celebrations. No pork, no lard and no alcohol.',
            'price' => 750,
            'min' => 50,
            'max' => 300,
            'menu' => [
                'main' => ['pick' => ['Beef Rendang', 'Tiyula Itum', 'Chicken Inasal', 'Beef Kulma', 'Sweet and Sour Lapu-Lapu', 'Chicken Pastil']],
                'side' => ['Biryani Rice', 'Lumpiang Gulay', 'Seafood Chopsuey'],
                'dessert' => ['pick' => ['Tinagtag', 'Baulo', 'Daral', 'Mango Float']],
                'drink' => ['Fresh Buko Juice', 'Kahawa (Native Coffee)'],
            ],
            'choose' => ['main' => 3, 'dessert' => 2],
        ],
        'Halal Grand Kenduri' => [
            'description' => 'A grand halal feast (kenduri) for large weddings, celebrations and community events, with a carving station. No pork, no lard and no alcohol.',
            'price' => 900,
            'min' => 100,
            'max' => 1000,
            'menu' => [
                'main' => ['pick' => ['Roast Beef Carving Station', 'Kambing Caldereta', 'Chicken Biryani', 'Beef Satti', 'Rellenong Bangus', 'Chicken Korma', 'Grilled Lapu-Lapu']],
                'side' => ['Java Rice', 'Steamed Rice', 'Pancit Canton with Seafood', 'Buttered Vegetables'],
                'dessert' => ['pick' => ['Putli Mandi', 'Panggi-Panggi', 'Tinagtag', 'Fruit Platter', 'Mango Graham Cake']],
                'drink' => ['Fresh Fruit Juice', 'Kahawa (Native Coffee)'],
            ],
            'choose' => ['main' => 4, 'dessert' => 2],
        ],
    ];

    public function run(): void
    {
        self::createMissing();
    }

    /** Creates each halal sample package that does not exist yet, with its menu. */
    public static function createMissing(): void
    {
        $limit = (int) config('caterease.booking.max_guests', 2000);

        foreach (self::PACKAGES as $name => $spec) {
            if (Package::where('name', $name)->exists() || $spec['min'] > $limit) {
                continue;
            }

            DB::transaction(function () use ($name, $spec, $limit) {
                $package = Package::create([
                    'name' => $name,
                    'description' => $spec['description'],
                    'price_per_guest' => number_format($spec['price'], 2, '.', ''),
                    'minimum_guests' => $spec['min'],
                    'maximum_guests' => min($spec['max'], $limit),
                    'is_active' => 1,
                    'is_halal' => true,
                ]);

                foreach ($spec['menu'] as $course => $dishes) {
                    $isChoice = isset($dishes['pick']);
                    foreach ($isChoice ? $dishes['pick'] : $dishes as $order => $dish) {
                        $package->menuItems()->create([
                            'course' => $course,
                            'name' => $dish,
                            'is_choice' => $isChoice,
                            'sort_order' => $order,
                        ]);
                    }
                }

                foreach ($spec['choose'] as $course => $count) {
                    $package->courseChoices()->create(['course' => $course, 'choose_count' => $count]);
                }
            });
        }
    }
}
