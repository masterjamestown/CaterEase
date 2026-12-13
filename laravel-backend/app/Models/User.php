<?php

namespace App\Models;

use App\Services\RoleSubtypes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $table = 'users';
    protected $primaryKey = 'user_id';
    
    const UPDATED_AT = null;

    protected $fillable = [
        'full_name',
        'email',
        'password_hash',
        'role',
        'max_bookings_per_date',
        'status',
        'deactivated_at',
        'deactivated_by',
    ];

    public const STATUSES = ['active', 'deactivated'];

    protected $hidden = [
        'password_hash',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'max_bookings_per_date' => 'integer',
        ];
    }

    /** True when an admin has deactivated this account (it cannot log in). */
    public function isDeactivated(): bool
    {
        return $this->status === 'deactivated';
    }

    public function violations()
    {
        return $this->hasMany(AccountViolation::class, 'user_id', 'user_id');
    }

    public function feedbackReports()
    {
        return $this->hasMany(FeedbackReport::class, 'customer_id', 'user_id');
    }

    protected static function booted(): void
    {
        // Keep the admins/staff subtype tables in step with users.role.
        static::saved(function (User $user) {
            if ($user->wasRecentlyCreated || $user->wasChanged('role')) {
                RoleSubtypes::sync($user);
            }
        });

        static::deleting(function (User $user) {
            $user->tokens()->delete();
            $user->notifications()->delete();
        });
    }
}