<?php

namespace App\Services;

use App\Models\AccountViolation;
use App\Models\User;
use App\Notifications\InAppNotice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Violations, warning levels, restrictions and the notifications sent for them.
 *
 * Automated detection only ever records a *suspected* Level 1 notice without
 * any restriction. Restrictions (Levels 2-3) and suspensions (Level 4) are
 * only applied by an administrator, with a recorded reason.
 */
class AccountStanding
{
    public const GUIDANCE = 'Submit each booking request once and wait for it to appear in My Bookings, '
        . 'avoid creating and cancelling bookings repeatedly, and stay within the limit of '
        . BookingAllowance::DAILY_LIMIT . ' new bookings per day.';

    public static function activeRestriction(int $userId): ?AccountViolation
    {
        return AccountViolation::where('user_id', $userId)
            ->activeRestriction()
            ->orderByDesc('level')
            ->orderByDesc('violation_id')
            ->first();
    }

    public static function isSuspended(int $userId): bool
    {
        return AccountViolation::where('user_id', $userId)
            ->activeRestriction()
            ->where('action', 'suspension')
            ->exists();
    }

    public static function summary(int $userId): array
    {
        $restriction = self::activeRestriction($userId);
        $hasWarnings = AccountViolation::where('user_id', $userId)->whereIn('status', ['suspected', 'confirmed'])->exists();

        return [
            'state' => $restriction
                ? ($restriction->action === 'suspension' ? 'suspended' : 'restricted')
                : ($hasWarnings ? 'warned' : 'good'),
            'restriction' => $restriction ? self::restrictionDetails($restriction) : null,
        ];
    }

    public static function restrictionDetails(AccountViolation $v): array
    {
        return [
            'violation_id' => $v->violation_id,
            'action' => $v->action,
            'level' => $v->level,
            'reason' => $v->action_reason,
            'expires_at' => $v->restriction_expires_at?->toIso8601String(),
            'requires_review' => $v->restriction_expires_at === null,
        ];
    }

    public static function blockingMessage(AccountViolation $v): string
    {
        if ($v->action === 'suspension') {
            return 'Your account is suspended. Contact ' . config('caterease.support_email') . ' for assistance.';
        }

        if ($v->restriction_expires_at) {
            return 'Your account is temporarily restricted from making bookings until '
                . $v->restriction_expires_at->timezone(config('app.timezone'))->format('M j, Y g:i A')
                . '. See Account > Warnings for details.';
        }

        return 'Your account is restricted from making bookings until an administrator reviews it. '
            . 'See Account > Warnings for details.';
    }

    /**
     * Records a suspected violation from automated detection, at most once per
     * category per day, and notifies the customer.
     */
    public static function recordAutomated(int $userId, string $category, string $description): ?AccountViolation
    {
        return DB::transaction(function () use ($userId, $category, $description) {
            User::whereKey($userId)->lockForUpdate()->first();

            $alreadyToday = AccountViolation::where('user_id', $userId)
                ->where('category', $category)
                ->where('source', 'automated')
                ->where('created_at', '>=', now()->startOfDay())
                ->exists();

            if ($alreadyToday) {
                return null;
            }

            $violation = AccountViolation::create([
                'user_id' => $userId,
                'category' => $category,
                'description' => $description,
                'severity' => 'low',
                'level' => 1,
                'source' => 'automated',
                'status' => 'suspected',
                'action' => 'none',
            ]);

            self::notify($violation, 'suspected');

            return $violation;
        });
    }

    /**
     * Creates a confirmed violation issued manually by an administrator.
     */
    public static function issueManual(User $admin, User $customer, array $data): AccountViolation
    {
        return DB::transaction(function () use ($admin, $customer, $data) {
            $violation = AccountViolation::create([
                'user_id' => $customer->user_id,
                'category' => $data['category'],
                'description' => $data['description'],
                'severity' => $data['severity'],
                'level' => $data['level'],
                'source' => 'admin',
                'status' => 'suspected',
                'action' => 'none',
            ]);

            return self::confirm($admin, $violation, $data['level'], $data['reason'], $data['restriction_days'] ?? null);
        });
    }

    public static function confirm(User $admin, AccountViolation $violation, int $level, string $reason, ?int $restrictionDays = null): AccountViolation
    {
        $action = AccountViolation::LEVEL_ACTIONS[$level];
        $expiresAt = null;

        if ($action === 'temporary_restriction') {
            $expiresAt = now()->addDays($restrictionDays ?: config('caterease.temporary_restriction_days'));
        }

        $violation->fill([
            'status' => 'confirmed',
            'level' => $level,
            'action' => $action,
            'action_reason' => $reason,
            'restriction_expires_at' => $expiresAt,
            'restriction_lifted_at' => null,
            'reviewed_by' => $admin->user_id,
            'reviewed_at' => now(),
        ])->save();

        if ($action === 'suspension') {
            $violation->user?->tokens()->delete();
        }

        self::notify($violation, 'confirmed');

        return $violation;
    }

    public static function dismiss(User $admin, AccountViolation $violation, string $reason): AccountViolation
    {
        $updates = [
            'status' => 'dismissed',
            'action_reason' => $reason,
            'restriction_lifted_at' => $violation->isActiveRestriction() ? now() : $violation->restriction_lifted_at,
            'reviewed_by' => $admin->user_id,
            'reviewed_at' => now(),
        ];

        // Clear any pending customer appeal so dismissing a violation does not leave it orphaned.
        if ($violation->appeal_status === 'pending') {
            $updates['appeal_status'] = 'accepted';
            $updates['appeal_response'] = $reason;
            $updates['appeal_reviewed_at'] = now();
            $updates['appeal_reviewed_by'] = $admin->user_id;
        }

        $violation->fill($updates)->save();

        self::notify($violation, 'dismissed');

        return $violation;
    }

    public static function lift(User $admin, AccountViolation $violation, string $reason): AccountViolation
    {
        // reviewed_by stays the admin who confirmed the violation.
        $violation->fill([
            'restriction_lifted_at' => now(),
            'lift_reason' => $reason,
            'lifted_by' => $admin->user_id,
        ])->save();

        self::notify($violation, 'lifted');

        return $violation;
    }

    public static function submitAppeal(AccountViolation $violation, string $message): AccountViolation
    {
        $violation->fill([
            'appeal_message' => $message,
            'appeal_status' => 'pending',
            'appeal_submitted_at' => now(),
        ])->save();

        foreach (User::where('role', 'admin')->get() as $admin) {
            $admin->notify(new InAppNotice([
                'kind' => 'appeal_submitted',
                'title' => 'New appeal submitted',
                'message' => ($violation->user?->full_name ?? 'A customer') . ' appealed violation #' . $violation->violation_id . '.',
                'violation_id' => $violation->violation_id,
                'link' => '/admin/violations',
            ]));
        }

        return $violation;
    }

    public static function reviewAppeal(User $admin, AccountViolation $violation, bool $accept, string $response): AccountViolation
    {
        // reviewed_by stays the admin who confirmed the violation.
        $violation->fill([
            'appeal_status' => $accept ? 'accepted' : 'rejected',
            'appeal_response' => $response,
            'appeal_reviewed_at' => now(),
            'appeal_reviewed_by' => $admin->user_id,
        ]);

        if ($accept) {
            if ($violation->isActiveRestriction()) {
                $violation->restriction_lifted_at = now();
                $violation->lift_reason = 'Appeal accepted';
                $violation->lifted_by = $admin->user_id;
            }
            $violation->status = 'dismissed';
        }

        $violation->save();
        self::notify($violation, $accept ? 'appeal_accepted' : 'appeal_rejected');

        return $violation;
    }

    /**
     * Sends the customer a persistent notification describing the violation.
     */
    public static function notify(AccountViolation $violation, string $event): void
    {
        $customer = $violation->user;
        if (!$customer) {
            return;
        }

        $titles = [
            'suspected' => 'Account notice: unusual booking activity',
            'confirmed' => 'Account warning issued',
            'dismissed' => 'Account notice dismissed',
            'lifted' => 'Account restriction lifted',
            'appeal_accepted' => 'Your appeal was accepted',
            'appeal_rejected' => 'Your appeal was reviewed',
        ];

        $restriction = null;
        if ($violation->isActiveRestriction()) {
            $restriction = self::restrictionDetails($violation);
        }

        $explanations = [
            'suspected' => 'Our system detected activity that may break the booking policy. This is a suspected issue and has not been confirmed; no restriction has been applied.',
            'confirmed' => 'An administrator reviewed your account and confirmed a booking policy violation.',
            'dismissed' => 'This notice was reviewed and dismissed. No action is held against your account for it.',
            'lifted' => 'The restriction on your account has been lifted.',
            'appeal_accepted' => 'Your appeal was accepted and the related warning was dismissed.',
            'appeal_rejected' => 'Your appeal was reviewed and the decision stands.',
        ];

        $notice = new InAppNotice([
            'kind' => 'violation_' . $event,
            'title' => $titles[$event],
            'message' => $explanations[$event],
            'violation_id' => $violation->violation_id,
            'category' => $violation->category,
            'category_label' => $violation->categoryLabel(),
            'description' => $violation->description,
            'level' => $violation->level,
            'status' => $violation->status,
            'action' => $violation->action,
            'reason' => $event === 'lifted' ? $violation->lift_reason : ($event === 'appeal_rejected' || $event === 'appeal_accepted' ? $violation->appeal_response : $violation->action_reason),
            'restriction' => $restriction,
            'occurred_at' => $violation->created_at?->toIso8601String(),
            'guidance' => self::GUIDANCE,
            'appeal' => 'You can appeal from Account > Warnings, or contact ' . config('caterease.support_email') . '.',
            'link' => '/account',
        ]);
        $notice->id = (string) Str::uuid();

        $customer->notify($notice);

        if (in_array($event, ['suspected', 'confirmed'], true)) {
            $violation->forceFill(['notification_id' => $notice->id])->save();
        }
    }
}
