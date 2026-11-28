<?php

namespace App\Support;

/**
 * Safe readers for request values. A JSON request can send a list or an
 * object where a field expects text or a number; these helpers turn that into
 * a validation failure (null) instead of a PHP error and a 500 response.
 */
class Input
{
    /** Trimmed text for a scalar value (missing/null becomes ''), or null when a list or object was sent. */
    public static function text(mixed $value): ?string
    {
        if ($value === null) {
            return '';
        }

        return is_scalar($value) ? trim((string) $value) : null;
    }

    /** A strictly positive whole number ("35" or 35), or null for anything else ("35abc", 35.5, true, []). */
    public static function positiveInt(mixed $value): ?int
    {
        if (is_bool($value)) {
            return null;
        }
        $int = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $int === false ? null : $int;
    }

    /** True when an optional field was left out or sent empty. */
    public static function blank(mixed $value): bool
    {
        return $value === null || $value === '';
    }
}
