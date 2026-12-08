<?php

namespace GlpiPlugin\Bulkinjection;

final class Value
{
    /** Neutralise spreadsheet formulas (=, @, and +/- followed by non-numbers) in cells written to CSV. */
    public static function csvSafe(array $row): array
    {
        return array_map(static function ($cell) {
            return preg_match('/^\s*([=@\x{FF1D}\x{FF20}\t\r]|[+\-](?![\d.,\s]*$))/u', (string) $cell) ? "'" . $cell : $cell;
        }, $row);
    }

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
