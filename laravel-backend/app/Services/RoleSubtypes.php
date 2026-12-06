<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * USER is the supertype; ADMINS and STAFF are its subtypes, with users.role as
 * the subtype discriminator (EER: disjoint, partial specialization; customers
 * have no subtype row). This keeps each subtype table matching the role so the
 * same fact is never recorded two different ways.
 */
class RoleSubtypes
{
    public const TABLES = ['admin' => 'admins', 'staff' => 'staff'];

    public static function sync(User $user): void
    {
        foreach (self::TABLES as $role => $table) {
            if ($user->role === $role) {
                DB::table($table)->insertOrIgnore(['user_id' => $user->user_id]);
            } else {
                DB::table($table)->where('user_id', $user->user_id)->delete();
            }
        }
    }
}
