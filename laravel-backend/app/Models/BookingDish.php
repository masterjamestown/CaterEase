<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A dish a booking will be served, as agreed when it was booked or last edited. */
class BookingDish extends Model
{
    protected $table = 'booking_dishes';
    protected $primaryKey = 'booking_dish_id';
    public $timestamps = false;

    protected $fillable = ['booking_id', 'course', 'name', 'is_choice', 'sort_order'];

    protected $hidden = ['booking_dish_id', 'booking_id', 'sort_order'];

    protected function casts(): array
    {
        return ['is_choice' => 'boolean', 'sort_order' => 'integer'];
    }
}
