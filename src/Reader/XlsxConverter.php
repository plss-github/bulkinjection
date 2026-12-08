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

    /** Cap on what an xlsx/ods may inflate to (they are zip files): protects against zip bombs. */
    public const MAX_UNCOMPRESSED_BYTES = 256 << 20;

    /** @return int number of rows written (header included) */
    public static function toCsv(string $source, string $dest, int $chunk = 5000, ?int $maxRows = null): int
    {
        @set_time_limit(0);
        self::assertNotZipBomb($source);

        $reader = new XlsxReader($source, false); // no header handling: copy every row
        $total  = $reader->count();               // physical rows of the sheet (from the sheet metadata: cheap)
        if ($maxRows !== null && $total > $maxRows) {
            throw new \LengthException(sprintf(__('too many rows (maximum %d)', 'bulkinjection'), $maxRows));
        }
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

    private static function assertNotZipBomb(string $path): void
    {
        if (!class_exists(\ZipArchive::class)) {
            return;
        }
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return; // not a zip (legacy .xls): nothing to inflate
        }
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $total += (int) ($zip->statIndex($i)['size'] ?? 0);
        }
        $zip->close();
        if ($total > self::MAX_UNCOMPRESSED_BYTES) {
            throw new \LengthException(sprintf(__('the file is too large once uncompressed (maximum %d MB)', 'bulkinjection'), self::MAX_UNCOMPRESSED_BYTES >> 20));
        }
    }
}
