<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** How many of a course's option dishes the customer picks ("choose 2 main courses"). */
class PackageCourseChoice extends Model
{
    protected $table = 'package_course_choices';
    protected $primaryKey = 'course_choice_id';
    public $timestamps = false;

    protected $fillable = ['package_id', 'course', 'choose_count'];

    protected $hidden = ['course_choice_id', 'package_id'];

    protected function casts(): array
    {
        return ['choose_count' => 'integer'];
    }
}
