<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PackageMenuItem extends Model
{
    /** Courses in the order a menu lists them. */
    public const COURSES = ['main', 'side', 'dessert', 'drink'];

    /** Most dishes one package may list. */
    public const MAX_PER_PACKAGE = 40;

    protected $table = 'package_menu_items';
    protected $primaryKey = 'menu_item_id';
    public $timestamps = false;

    protected $fillable = ['package_id', 'course', 'name', 'is_choice', 'sort_order'];

    protected $hidden = ['package_id', 'sort_order'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'is_choice' => 'boolean'];
    }

    public function package()
    {
        return $this->belongsTo(Package::class, 'package_id', 'package_id');
    }
}
