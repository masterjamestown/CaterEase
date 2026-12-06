<?php

namespace Database\Seeders;

use App\Models\Package;
use App\Models\PackageMenuItem;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Sample menus for the sample packages, matched by package name. Admins can
 * change any of it from Manage Packages.
 *
 * Safe to re-run: a package that already has at least one dish keeps its
 * menu as it is, so admin edits are never overwritten.
 * Mirrors the menu section of database/seed.sql.
 */
class PackageMenuSeeder extends Seeder
{
    public const MENUS = [
        'Intimate Gathering' => [
            'main' => ['Chicken Cordon Bleu', 'Beef Caldereta', 'Garlic Butter Shrimp'],
            'side' => ['Steamed Rice', 'Pancit Canton', 'Garden Salad with Mango Vinaigrette'],
            'dessert' => ['Leche Flan'],
            'drink' => ['House Iced Tea'],
        ],
        'Classic Celebration' => [
            'main' => ['Pork Barbecue Skewers', 'Crispy Fried Chicken', 'Pork Menudo'],
            'side' => ['Steamed Rice', 'Pancit Bihon', 'Lumpiang Shanghai'],
            'dessert' => ['Buko Pandan'],
            'drink' => ['House Iced Tea'],
        ],
        'Golden Occasion' => [
            'main' => ['Lechon Kawali', 'Chicken Inasal', 'Beef Mechado', 'Sweet and Sour Fish Fillet'],
            'side' => ['Java Rice', 'Pancit Malabon', 'Chopsuey'],
            'dessert' => ['Mango Graham Float', 'Maja Blanca'],
            'drink' => ['Four Seasons Juice'],
        ],
        'Garden Gathering' => [
            'main' => ['Herb-Grilled Chicken', 'Grilled Tilapia', 'Pork Sisig'],
            'side' => ['Steamed Rice', 'Fresh Lumpia', 'Ensaladang Talong'],
            'dessert' => ['Mango Sago', 'Buko Pandan'],
            'drink' => ['Calamansi Juice', 'Cucumber Lemonade'],
        ],
        'Grand Feast' => [
            'main' => ['Lechon Liempo', 'Beef Kare-Kare', 'Chicken Galantina', 'Baked Salmon in Lemon Butter'],
            'side' => ['Garlic Rice', 'Pancit Palabok', 'Buttered Vegetables', 'Caesar Salad'],
            'dessert' => ['Leche Flan', 'Ube Halaya', 'Creamy Fruit Salad'],
            'drink' => ['Four Seasons Juice', 'House Iced Tea'],
        ],
        'Corporate Banquet' => [
            'main' => ['Chicken Teriyaki', 'Beef with Broccoli', 'Fish Fillet with Tartar Sauce'],
            'side' => ['Steamed Rice', 'Baked Macaroni', 'Garden Salad', 'Clubhouse Sandwiches'],
            'dessert' => ['Chocolate Brownies', 'Fresh Fruit Platter'],
            'drink' => ['Brewed Coffee', 'House Iced Tea', 'Bottled Water'],
        ],
        'Royal Wedding Reception' => [
            'main' => ['Roast Beef Carving Station', 'Lechon Cebu', 'Chicken Cordon Bleu', 'Prawns Thermidor'],
            'side' => ['Seafood Paella', 'Creamy Carbonara', 'Buttered Vegetables', 'Caesar Salad'],
            'dessert' => ['Dessert Table of Mini Cakes and Pastries', 'Panna Cotta', 'Leche Flan'],
            'drink' => ['Cucumber Lemonade', 'Four Seasons Juice', 'Brewed Coffee'],
        ],
        'Mega Event Buffet' => [
            'main' => ['Pork Adobo', 'Crispy Fried Chicken', 'Pork Barbecue Skewers'],
            'side' => ['Steamed Rice', 'Pancit Bihon', 'Chopsuey'],
            'dessert' => ['Buko Salad'],
            'drink' => ['House Iced Tea'],
        ],
    ];

    public function run(): void
    {
        self::fillMissingMenus();
    }

    /** Give each sample package that has no dishes yet its sample menu. */
    public static function fillMissingMenus(): void
    {
        $packages = Package::whereIn('name', array_keys(self::MENUS))
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('package_menu_items')
                    ->whereColumn('package_menu_items.package_id', 'packages.package_id');
            })
            ->get(['package_id', 'name']);

        foreach ($packages as $package) {
            $rows = [];
            foreach (self::MENUS[$package->name] as $course => $dishes) {
                foreach ($dishes as $order => $dish) {
                    $rows[] = [
                        'package_id' => $package->package_id,
                        'course' => $course,
                        'name' => $dish,
                        'sort_order' => $order,
                    ];
                }
            }
            PackageMenuItem::insert($rows);
        }
    }
}
