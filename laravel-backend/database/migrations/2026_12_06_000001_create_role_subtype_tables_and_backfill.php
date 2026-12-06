<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADMINS and STAFF are subtypes of USERS (users.role is the discriminator).
 * schema.sql already creates both tables; this creates them only on a database
 * built from migrations alone, then adds any missing subtype row for an
 * existing admin or staff account. It only inserts: no row is changed or removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('admins')) {
            Schema::create('admins', function (Blueprint $table) {
                $table->id('admin_id');
                $table->foreignId('user_id')->unique()->constrained('users', 'user_id')->cascadeOnDelete();
            });
        }

        if (!Schema::hasTable('staff')) {
            Schema::create('staff', function (Blueprint $table) {
                $table->id('staff_id');
                $table->foreignId('user_id')->unique()->constrained('users', 'user_id')->cascadeOnDelete();
                $table->string('job_title', 100)->default('Catering Staff');
            });
        }

        foreach (['admin' => 'admins', 'staff' => 'staff'] as $role => $table) {
            $missing = DB::table('users')
                ->where('role', $role)
                ->whereNotIn('user_id', DB::table($table)->select('user_id'))
                ->pluck('user_id');

            foreach ($missing as $userId) {
                DB::table($table)->insert(['user_id' => $userId]);
            }
        }
    }

    public function down(): void
    {
        // The tables may predate this migration (schema.sql), and backfilled
        // rows are valid data, so nothing is dropped or deleted here.
    }
};
