<?php

use Database\Seeders\HalalPackageSeeder;
use Database\Seeders\PackageSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * packages.is_halal: a halal package: its dishes are all halal
 * (no pork, no lard, no alcohol). Customers can filter for it and staff see
 * it on every booking of the package.
 *
 * Installations that already have the sample packages also get the halal
 * sample packages. A fresh database gets them from PackageSeeder instead.
 * Only adds a column and rows: existing data is never changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('packages', 'is_halal')) {
            Schema::table('packages', function (Blueprint $table) {
                $table->boolean('is_halal')->default(false)->after('is_featured');
            });
        }

        $sampleNames = array_column(PackageSeeder::PACKAGES, 0);
        if (\App\Models\Package::whereIn('name', $sampleNames)->exists()) {
            HalalPackageSeeder::createMissing();
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('packages', 'is_halal')) {
            Schema::table('packages', function (Blueprint $table) {
                $table->dropColumn('is_halal');
            });
        }
    }
};
