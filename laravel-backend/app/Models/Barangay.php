<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Barangay extends Model
{
    protected $table = 'barangays';
    protected $primaryKey = 'barangay_id';
    public $timestamps = false;

    protected $fillable = ['name'];

    public function bookings()
    {
        return $this->hasMany(Booking::class, 'barangay_id', 'barangay_id');
    }
}
