<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('bookings', 'contact_number')) {
            return;
        }

        Schema::table('bookings', function (Blueprint $table) {
            $table->string('contact_number', 20)->nullable()->after('venue');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('contact_number');
        });
    }
};