<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * users.status: whether an account can be used. An admin deactivates an
 * account (status = 'deactivated') and can reactivate it later
 * (status = 'active'); the account and its history are kept either way.
 * A deactivated account cannot log in.
 *
 * deactivated_at / deactivated_by record when, and by which admin, the
 * account was last deactivated. Both are cleared on reactivation.
 *
 * Every existing account starts as 'active'. Only adds columns: existing
 * data is never changed or removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'status')) {
                $table->string('status', 12)->default('active')->after('role');
            }
            if (!Schema::hasColumn('users', 'deactivated_at')) {
                $table->dateTime('deactivated_at')->nullable()->after('status');
            }
            if (!Schema::hasColumn('users', 'deactivated_by')) {
                $table->unsignedBigInteger('deactivated_by')->nullable()->after('deactivated_at');
                $table->foreign('deactivated_by', 'fk_users_deactivated_by')
                    ->references('user_id')->on('users')->nullOnDelete();
            }
        });

        // Same rule the app enforces, checked by MySQL too (8.0.16+; SQLite tests skip it).
        if (DB::getDriverName() === 'mysql' && !$this->checkExists()) {
            DB::statement("ALTER TABLE `users` ADD CONSTRAINT `chk_users_status` CHECK (status IN ('active', 'deactivated'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql' && $this->checkExists()) {
            DB::statement('ALTER TABLE `users` DROP CHECK `chk_users_status`');
        }

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'deactivated_by')) {
                $table->dropForeign('fk_users_deactivated_by');
                $table->dropColumn('deactivated_by');
            }
            if (Schema::hasColumn('users', 'deactivated_at')) {
                $table->dropColumn('deactivated_at');
            }
            if (Schema::hasColumn('users', 'status')) {
                $table->dropColumn('status');
            }
        });
    }

    private function checkExists(): bool
    {
        return DB::table('information_schema.TABLE_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('CONSTRAINT_TYPE', 'CHECK')
            ->where('CONSTRAINT_NAME', 'chk_users_status')
            ->exists();
    }
};
