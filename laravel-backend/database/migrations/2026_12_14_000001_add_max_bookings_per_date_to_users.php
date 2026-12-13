<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * users.max_bookings_per_date: how many active (not cancelled) bookings a
 * customer may hold on the same event date. Every account starts at 1, the
 * normal rule. An admin can raise it for a customer who asks, such as a
 * company booking a separate catering for each department on one day.
 *
 * Only adds a column: existing data is never changed or removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'max_bookings_per_date')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unsignedTinyInteger('max_bookings_per_date')->default(1)->after('role');
            });
        }

        // Same range the app enforces, checked by MySQL too (8.0.16+; SQLite tests skip it).
        if (DB::getDriverName() === 'mysql' && !$this->checkExists()) {
            DB::statement('ALTER TABLE `users` ADD CONSTRAINT `chk_users_max_bookings_per_date` CHECK (max_bookings_per_date BETWEEN 1 AND 10)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql' && $this->checkExists()) {
            DB::statement('ALTER TABLE `users` DROP CHECK `chk_users_max_bookings_per_date`');
        }

        if (Schema::hasColumn('users', 'max_bookings_per_date')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('max_bookings_per_date');
            });
        }
    }

    private function checkExists(): bool
    {
        return DB::table('information_schema.TABLE_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('CONSTRAINT_TYPE', 'CHECK')
            ->where('CONSTRAINT_NAME', 'chk_users_max_bookings_per_date')
            ->exists();
    }
};
