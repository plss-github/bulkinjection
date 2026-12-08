<?php

namespace GlpiPlugin\Bulkinjection\Reader;

/**
 * Spreadsheets (xlsx/xls/ods) are converted to CSV ONCE, when the file is uploaded.
 *
 * Reading a spreadsheet batch by batch means re-parsing the whole workbook for every batch
 * (cost grows with the file size, so the total grows with its square). A CSV can be read
 * from where the previous batch stopped.
 */
final class XlsxConverter
{
    public const DELIMITER = ';';

    /** @return int number of rows written (header included) */
    public static function toCsv(string $source, string $dest, int $chunk = 5000): int
    {
        @set_time_limit(0);

        $reader = new XlsxReader($source, false); // no header handling: copy every row
        $total  = $reader->count();               // physical rows of the sheet
        $out    = fopen($dest, 'wb');
        if ($out === false) {
            throw new \RuntimeException('Cannot write the converted file');
        }
        $written = 0;
        try {
            for ($offset = 0; $offset < $total; $offset += $chunk) {
                foreach ($reader->rows($offset, $chunk) as $row) { // blank rows are dropped
                    fputcsv($out, $row, self::DELIMITER, '"', '');
                    $written++;
                }
            }
        } finally {
            fclose($out);
        }
        return $written;
    }
}
