<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Analytics filter bookings by created_at and payments by status + paid_at.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasIndex('bookings', 'bookings_customer_created_index')) {
            Schema::table('bookings', function (Blueprint $table) {
                $table->index(['customer_id', 'created_at'], 'bookings_customer_created_index');
            });
        }

        if (!Schema::hasIndex('bookings', 'bookings_created_at_index')) {
            Schema::table('bookings', function (Blueprint $table) {
                $table->index('created_at', 'bookings_created_at_index');
            });
        }

        if (!Schema::hasIndex('payments', 'payments_status_paid_at_index')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->index(['status', 'paid_at'], 'payments_status_paid_at_index');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('payments', 'payments_status_paid_at_index')) {
            Schema::table('payments', fn (Blueprint $table) => $table->dropIndex('payments_status_paid_at_index'));
        }

        if (Schema::hasIndex('bookings', 'bookings_created_at_index')) {
            Schema::table('bookings', fn (Blueprint $table) => $table->dropIndex('bookings_created_at_index'));
        }

        if (Schema::hasIndex('bookings', 'bookings_customer_created_index')) {
            Schema::table('bookings', fn (Blueprint $table) => $table->dropIndex('bookings_customer_created_index'));
        }
    }
};
