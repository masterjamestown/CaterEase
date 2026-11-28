<?php

namespace App\Models;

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
    ];

    protected $hidden = [
        'password_hash',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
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
        static::deleting(function (User $user) {
            $user->tokens()->delete();
            $user->notifications()->delete();
        });
    }
}