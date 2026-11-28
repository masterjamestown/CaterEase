<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the core CaterEase tables defined in database/schema.sql.
 *
 * Each table is only created when it does not exist yet, so this is a no-op on
 * databases that were set up by importing schema.sql, and builds the full
 * schema on a fresh database (including the in-memory test database).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table) {
                $table->id('user_id');
                $table->string('full_name', 120);
                $table->string('email')->unique();
                $table->string('password_hash');
                $table->string('role', 12)->default('customer');
                $table->timestamp('created_at')->useCurrent();
            });
        }

        if (!Schema::hasTable('packages')) {
            Schema::create('packages', function (Blueprint $table) {
                $table->id('package_id');
                $table->string('name', 120)->unique();
                $table->text('description');
                $table->decimal('price_per_guest', 12, 2);
                $table->integer('minimum_guests')->default(20);
                $table->boolean('is_active')->default(true);
                $table->timestamp('created_at')->useCurrent();
            });
        }

        if (!Schema::hasTable('bookings')) {
            Schema::create('bookings', function (Blueprint $table) {
                $table->id('booking_id');
                $table->foreignId('customer_id')->index()->constrained('users', 'user_id');
                $table->foreignId('package_id')->index()->constrained('packages', 'package_id');
                $table->date('event_date')->index();
                $table->time('event_time');
                $table->integer('guest_count');
                $table->string('venue', 255);
                // contact_number is added by 2026_11_06_063240_add_contact_number_to_bookings_table
                $table->text('special_requests')->nullable();
                $table->decimal('quoted_total', 14, 2);
                $table->string('status', 20)->default('pending')->index();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('payments')) {
            Schema::create('payments', function (Blueprint $table) {
                $table->id('payment_id');
                $table->foreignId('booking_id')->index()->constrained('bookings', 'booking_id');
                $table->decimal('amount', 14, 2);
                $table->string('payment_method', 30);
                $table->string('status', 20)->default('pending');
                $table->dateTime('paid_at')->nullable();
                $table->timestamp('created_at')->useCurrent();
            });
        }
    }

    public function down(): void
    {
        // Intentionally left empty: on existing installs these tables hold real
        // data that was not created by this migration, so rolling back must not
        // drop them.
    }
};
