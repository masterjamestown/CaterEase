<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FeedbackReport extends Model
{
    protected $table = 'feedback_reports';
    protected $primaryKey = 'report_id';

    public const CATEGORIES = ['feedback', 'complaint', 'booking_issue', 'suggestion'];
    public const STATUSES = ['pending', 'under_review', 'in_progress', 'resolved', 'rejected'];
    public const FINAL_STATUSES = ['resolved', 'rejected'];
    public const STAFF_STATUSES = ['under_review', 'in_progress', 'resolved'];

    protected $fillable = [
        'customer_id', 'booking_id', 'category', 'rating', 'subject', 'message',
        'status', 'assigned_to', 'admin_response', 'responded_at',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'responded_at' => 'datetime',
        ];
    }

    public function customer()
    {
        return $this->belongsTo(User::class, 'customer_id', 'user_id');
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to', 'user_id');
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class, 'booking_id', 'booking_id');
    }

    public function actions()
    {
        return $this->hasMany(FeedbackReportAction::class, 'report_id', 'report_id')->orderBy('action_id');
    }
}
