<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AccountViolation extends Model
{
    protected $table = 'account_violations';
    protected $primaryKey = 'violation_id';

    public const CATEGORIES = [
        'duplicate_submission' => 'Repeated duplicate booking submissions',
        'excessive_attempts' => 'Excessive booking attempts',
        'booking_abuse' => 'Abuse of booking functionality',
        'policy_violation' => 'Booking policy violation',
        'other' => 'Other',
    ];

    public const SEVERITIES = ['low', 'medium', 'high'];

    // Warning level => action applied when the violation is confirmed.
    public const LEVEL_ACTIONS = [
        1 => 'warning',
        2 => 'temporary_restriction',
        3 => 'extended_restriction',
        4 => 'suspension',
    ];

    public const RESTRICTING_ACTIONS = ['temporary_restriction', 'extended_restriction', 'suspension'];

    protected $fillable = [
        'user_id', 'category', 'description', 'severity', 'level', 'source', 'status', 'action',
        'action_reason', 'restriction_expires_at', 'restriction_lifted_at', 'lift_reason', 'lifted_by',
        'reviewed_by', 'reviewed_at', 'notification_id', 'appeal_message', 'appeal_status',
        'appeal_submitted_at', 'appeal_response', 'appeal_reviewed_at', 'appeal_reviewed_by',
    ];

    protected function casts(): array
    {
        return [
            'level' => 'integer',
            'restriction_expires_at' => 'datetime',
            'restriction_lifted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'appeal_submitted_at' => 'datetime',
            'appeal_reviewed_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    /** The admin who confirmed or dismissed the violation (or issued it directly). */
    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by', 'user_id');
    }

    /** The admin who lifted the restriction, directly or by accepting an appeal. */
    public function lifter()
    {
        return $this->belongsTo(User::class, 'lifted_by', 'user_id');
    }

    /** The admin who accepted or rejected the customer's appeal. */
    public function appealReviewer()
    {
        return $this->belongsTo(User::class, 'appeal_reviewed_by', 'user_id');
    }

    /**
     * Confirmed restrictions that have not been lifted and have not expired.
     */
    public function scopeActiveRestriction(Builder $query): Builder
    {
        return $query->where('status', 'confirmed')
            ->whereIn('action', self::RESTRICTING_ACTIONS)
            ->whereNull('restriction_lifted_at')
            ->where(function (Builder $q) {
                $q->whereNull('restriction_expires_at')->orWhere('restriction_expires_at', '>', now());
            });
    }

    public function isActiveRestriction(): bool
    {
        return $this->status === 'confirmed'
            && in_array($this->action, self::RESTRICTING_ACTIONS, true)
            && $this->restriction_lifted_at === null
            && ($this->restriction_expires_at === null || $this->restriction_expires_at->isFuture());
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst(str_replace('_', ' ', $this->category));
    }
}
