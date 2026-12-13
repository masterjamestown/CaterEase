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
        'maximum_guests',
        'is_active',
        'is_featured',
        'featured_at',
        'is_halal',
    ];

    protected function casts(): array
    {
        return [
            'is_featured' => 'boolean',
            'is_halal' => 'boolean',
            'maximum_guests' => 'integer',
            'featured_at' => 'datetime',
        ];
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class, 'package_id', 'package_id');
    }

    /** The package's dishes, by course (mains, sides, desserts, drinks), then in the order the admin listed them. */
    public function menuItems()
    {
        return $this->hasMany(PackageMenuItem::class, 'package_id', 'package_id')
            ->orderByRaw("CASE course WHEN 'main' THEN 1 WHEN 'side' THEN 2 WHEN 'dessert' THEN 3 WHEN 'drink' THEN 4 ELSE 5 END")
            ->orderBy('sort_order')
            ->orderBy('menu_item_id');
    }

    /** Courses in which the customer picks some dishes, and how many. */
    public function courseChoices()
    {
        return $this->hasMany(PackageCourseChoice::class, 'package_id', 'package_id')
            ->orderByRaw("CASE course WHEN 'main' THEN 1 WHEN 'side' THEN 2 WHEN 'dessert' THEN 3 WHEN 'drink' THEN 4 ELSE 5 END");
    }
}