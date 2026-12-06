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
        'barangay_id',
        'street_address',
        'landmark',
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

    /** The dishes this booking will be served, in menu order. */
    public function dishes()
    {
        return $this->hasMany(BookingDish::class, 'booking_id', 'booking_id')
            ->orderByRaw("CASE course WHEN 'main' THEN 1 WHEN 'side' THEN 2 WHEN 'dessert' THEN 3 WHEN 'drink' THEN 4 ELSE 5 END")
            ->orderBy('sort_order')
            ->orderBy('booking_dish_id');
    }

    public function barangay()
    {
        return $this->belongsTo(Barangay::class, 'barangay_id', 'barangay_id');
    }

    /**
     * The address fields for API responses. full_address is composed when
     * read (never stored), e.g. "Grand Hall, 12 Gov. Lim Ave., Brgy. Zone II,
     * Zamboanga City". Bookings made before structured addresses have no
     * barangay, so their full address is their free-text venue.
     */
    public function addressFields(): array
    {
        $barangay = $this->barangay;
        $parts = [$this->venue];
        if ($barangay) {
            if ($this->street_address) {
                $parts[] = $this->street_address;
            }
            $parts[] = 'Brgy. ' . $barangay->name;
            $parts[] = config('caterease.service_area.city');
        }

        return [
            'venue' => $this->venue,
            'barangay_id' => $this->barangay_id,
            'barangay' => $barangay?->name,
            'street_address' => $this->street_address,
            'landmark' => $this->landmark,
            'full_address' => implode(', ', array_filter($parts)),
        ];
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