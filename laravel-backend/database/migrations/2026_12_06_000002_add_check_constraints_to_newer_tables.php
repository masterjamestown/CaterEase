<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Domain and range controls enforced by the DBMS, matching the CHECK
 * constraints schema.sql already has on users, packages, bookings and
 * payments. The application validates the same rules; these stop invalid
 * values that arrive any other way (Workbench, scripts, future code).
 *
 * MySQL 8.0.16+ only. The in-memory SQLite test database skips them.
 * Each constraint is added only if it is not there yet, so re-running is safe.
 */
return new class extends Migration
{
    private function constraints(): array
    {
        return [
            'packages' => [
                'chk_packages_max_guests' => 'maximum_guests IS NULL OR maximum_guests >= minimum_guests',
            ],
            'payments' => [
                // 'Online (GCash/Card)' is kept for payments recorded before the label was shortened.
                'chk_payments_method' => "payment_method IN ('Cash', 'Online', 'Online (GCash/Card)')",
            ],
            'feedback_reports' => [
                'chk_feedback_category' => "category IN ('feedback', 'complaint', 'booking_issue', 'suggestion')",
                'chk_feedback_status' => "status IN ('pending', 'under_review', 'in_progress', 'resolved', 'rejected')",
                'chk_feedback_rating' => 'rating IS NULL OR rating BETWEEN 1 AND 5',
            ],
            'feedback_report_actions' => [
                'chk_feedback_actions_action' => "action IN ('submitted', 'assigned', 'unassigned', 'status_changed', 'responded', 'internal_note')",
                'chk_feedback_actions_from' => "from_status IS NULL OR from_status IN ('pending', 'under_review', 'in_progress', 'resolved', 'rejected')",
                'chk_feedback_actions_to' => "to_status IS NULL OR to_status IN ('pending', 'under_review', 'in_progress', 'resolved', 'rejected')",
            ],
            'account_violations' => [
                'chk_violations_category' => "category IN ('duplicate_submission', 'excessive_attempts', 'booking_abuse', 'policy_violation', 'other')",
                'chk_violations_severity' => "severity IN ('low', 'medium', 'high')",
                'chk_violations_level' => 'level BETWEEN 1 AND 4',
                'chk_violations_source' => "source IN ('automated', 'admin')",
                'chk_violations_status' => "status IN ('suspected', 'confirmed', 'dismissed')",
                'chk_violations_action' => "action IN ('none', 'warning', 'temporary_restriction', 'extended_restriction', 'suspension')",
                'chk_violations_appeal' => "appeal_status IS NULL OR appeal_status IN ('pending', 'accepted', 'rejected')",
            ],
        ];
    }

    private function exists(string $name): bool
    {
        return DB::table('information_schema.TABLE_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('CONSTRAINT_TYPE', 'CHECK')
            ->where('CONSTRAINT_NAME', $name)
            ->exists();
    }

    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach ($this->constraints() as $table => $checks) {
            foreach ($checks as $name => $rule) {
                if (!$this->exists($name)) {
                    DB::statement("ALTER TABLE `{$table}` ADD CONSTRAINT `{$name}` CHECK ({$rule})");
                }
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach ($this->constraints() as $table => $checks) {
            foreach (array_keys($checks) as $name) {
                if ($this->exists($name)) {
                    DB::statement("ALTER TABLE `{$table}` DROP CHECK `{$name}`");
                }
            }
        }
    }
};
