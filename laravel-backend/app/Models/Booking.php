<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Booking extends Model
{
    use HasFactory;

    protected $table = 'bookings';
    protected $primaryKey = 'booking_id';

    protected $fillable = [
        'customer_id',
        'package_id',
        'event_date',
        'event_time',
        'guest_count',
        'venue',
        'contact_number',
        'special_requests',
        'quoted_total',
        'status',
    ];

    public function package()
    {
        return $this->belongsTo(Package::class, 'package_id', 'package_id');
    }

    public function customer()
    {
        return $this->belongsTo(User::class, 'customer_id', 'user_id');
    }

    /**
     * The booking's most recent payment, whatever its status (paid, refunded, ...),
     * so the UI can show refunds instead of treating them as "unpaid".
     */
    public function payment()
    {
        return $this->hasOne(Payment::class, 'booking_id', 'booking_id')
            ->latestOfMany('payment_id');
    }
}