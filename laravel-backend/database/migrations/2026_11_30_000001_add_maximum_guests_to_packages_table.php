<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('packages', 'maximum_guests')) {
            Schema::table('packages', function (Blueprint $table) {
                // Optional per-package guest ceiling; null falls back to the global booking maximum.
                $table->unsignedInteger('maximum_guests')->nullable()->after('minimum_guests');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('packages', 'maximum_guests')) {
            Schema::table('packages', function (Blueprint $table) {
                $table->dropColumn('maximum_guests');
            });
        }
    }
};
