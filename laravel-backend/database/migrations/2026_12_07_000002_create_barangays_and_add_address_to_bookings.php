<?php

use App\Support\ZamboangaBarangays;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Structured event addresses within the service area (Zamboanga City).
 *
 * BARANGAY is a lookup table of the city's 98 barangays. A booking refers to
 * its barangay by key instead of storing the name, so the city, province and
 * region (which the barangay determines) are never stored per booking (3NF).
 *
 * bookings.venue becomes the venue name. Bookings made before this migration
 * keep their free-text venue and have no barangay, so the new columns are
 * nullable; the application requires them on every new or edited booking.
 * Only adds tables, columns and rows: existing data is never changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('barangays')) {
            Schema::create('barangays', function (Blueprint $table) {
                $table->id('barangay_id');
                $table->string('name', 100)->unique();
            });
        }

        $existing = DB::table('barangays')->pluck('name')->all();
        $missing = array_values(array_diff(ZamboangaBarangays::NAMES, $existing));
        if ($missing) {
            DB::table('barangays')->insert(array_map(fn ($name) => ['name' => $name], $missing));
        }

        Schema::table('bookings', function (Blueprint $table) {
            if (!Schema::hasColumn('bookings', 'barangay_id')) {
                // Restrict: a barangay in use by a booking cannot be deleted.
                $table->foreignId('barangay_id')->nullable()->after('venue')
                    ->constrained('barangays', 'barangay_id')->restrictOnDelete();
            }
            if (!Schema::hasColumn('bookings', 'street_address')) {
                $table->string('street_address', 255)->nullable()->after('barangay_id');
            }
            if (!Schema::hasColumn('bookings', 'landmark')) {
                $table->string('landmark', 255)->nullable()->after('street_address');
            }
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            if (Schema::hasColumn('bookings', 'barangay_id')) {
                $table->dropConstrainedForeignId('barangay_id');
            }
            $drop = array_values(array_filter(['street_address', 'landmark'], fn ($c) => Schema::hasColumn('bookings', $c)));
            if ($drop) {
                $table->dropColumn($drop);
            }
        });
        Schema::dropIfExists('barangays');
    }
};
