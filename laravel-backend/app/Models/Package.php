<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Package extends Model
{
    use HasFactory;

    protected $table = 'packages';
    protected $primaryKey = 'package_id';
    public $timestamps = false;
    
    protected $fillable = [
        'name',
        'description',
        'price_per_guest',
        'minimum_guests',
        'is_active'
    ];

    public function bookings()
    {
        return $this->hasMany(Booking::class, 'package_id', 'package_id');
    }
}