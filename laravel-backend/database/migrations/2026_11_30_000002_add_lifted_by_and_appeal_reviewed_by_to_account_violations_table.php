<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Records which admin lifted a restriction and which admin reviewed an
     * appeal, so `reviewed_by` keeps the admin who confirmed or dismissed the
     * violation. Both columns are optional; existing rows are left unchanged.
     */
    public function up(): void
    {
        Schema::table('account_violations', function (Blueprint $table) {
            if (!Schema::hasColumn('account_violations', 'lifted_by')) {
                $table->foreignId('lifted_by')->nullable()->after('lift_reason')->constrained('users', 'user_id');
            }
            if (!Schema::hasColumn('account_violations', 'appeal_reviewed_by')) {
                $table->foreignId('appeal_reviewed_by')->nullable()->after('appeal_reviewed_at')->constrained('users', 'user_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('account_violations', function (Blueprint $table) {
            if (Schema::hasColumn('account_violations', 'appeal_reviewed_by')) {
                $table->dropConstrainedForeignId('appeal_reviewed_by');
            }
            if (Schema::hasColumn('account_violations', 'lifted_by')) {
                $table->dropConstrainedForeignId('lifted_by');
            }
        });
    }
};
