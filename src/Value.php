<?php

namespace GlpiPlugin\Bulkinjection;

final class Value
{
    /** Same value as stored in the DB? Numbers compare as numbers ("1234.5600" == 1234.56). */
    public static function same(mixed $stored, mixed $new): bool
    {
        if (is_bool($stored) || is_bool($new)) {
            return (int) $stored === (int) $new;
        }
        if (is_numeric($stored) && is_numeric($new)) {
            return abs((float) $stored - (float) $new) < 1e-9;
        }
        return (string) $stored === (string) $new;
    }
}
