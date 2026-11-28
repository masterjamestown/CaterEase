<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FeedbackReportAction extends Model
{
    protected $table = 'feedback_report_actions';
    protected $primaryKey = 'action_id';
    const UPDATED_AT = null;

    protected $fillable = ['report_id', 'user_id', 'action', 'from_status', 'to_status', 'note', 'is_internal'];

    protected function casts(): array
    {
        return [
            'is_internal' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }
}
