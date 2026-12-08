<?php

namespace GlpiPlugin\Bulkinjection\Reader;

use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Reads xlsx/xls/ods (first sheet by default) in row chunks to keep memory flat. */
final class XlsxReader implements ReaderInterface
{
    private ?string $sheetName = null;
    private ?int $totalRows = null;
    private ?int $totalCols = null;

    public function __construct(
        private readonly string $path,
        private readonly bool $hasHeader = true,
        private readonly int $sheetIndex = 0,
    ) {
    }

    private function load(int $startRow, int $endRow): Worksheet
    {
        $reader = IOFactory::createReaderForFile($this->path);
        $reader->setReadDataOnly(false);
        $reader->setReadEmptyCells(false);
        $reader->setLoadSheetsOnly([$this->sheetName()]);
        $reader->setReadFilter(new class ($startRow, $endRow) implements IReadFilter {
            public function __construct(private int $s, private int $e)
            {
            }

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return $row >= $this->s && $row <= $this->e;
            }
        });
        return $reader->load($this->path)->getSheet(0);
    }

    private function sheetName(): string
    {
        if ($this->sheetName === null) {
            $info = IOFactory::createReaderForFile($this->path)->listWorksheetInfo($this->path);
            $this->sheetName = $info[$this->sheetIndex]['worksheetName'] ?? $info[0]['worksheetName'];
        }
        return $this->sheetName;
    }

    private function dims(): void
    {
        if ($this->totalRows === null) {
            $info = IOFactory::createReaderForFile($this->path)->listWorksheetInfo($this->path);
            $s    = $info[$this->sheetIndex] ?? $info[0];
            $this->totalRows = (int) $s['totalRows'];
            $this->totalCols = (int) $s['totalColumns'];
        }
    }

    /** @return string[] */
    private function readRow(Worksheet $ws, int $row): array
    {
        $this->dims();
        $out = [];
        for ($c = 1; $c <= $this->totalCols; $c++) {
            $addr = Coordinate::stringFromColumnIndex($c) . $row;
            $out[] = $ws->cellExists($addr) ? self::cellToString($ws->getCell($addr)) : '';
        }
        return $out;
    }

    private static function cellToString(Cell $cell): string
    {
        $v = $cell->getValue();
        if ($v instanceof RichText) {
            return trim($v->getPlainText());
        }
        if ($cell->isFormula()) {
            $v = $cell->getCalculatedValue();
        }
        if ($v === null) {
            return '';
        }
        if (is_numeric($v) && Date::isDateTime($cell)) {
            $dt = Date::excelToDateTimeObject((float) $v);
            return $dt->format($dt->format('H:i:s') === '00:00:00' ? 'Y-m-d' : 'Y-m-d H:i:s');
        }
        if (is_float($v) && floor($v) === $v && abs($v) < 1e15) {
            return (string) (int) $v;
        }
        if (is_bool($v)) {
            return $v ? '1' : '0';
        }
        return trim((string) $v);
    }

    public function headers(): array
    {
        $ws    = $this->load(1, 1);
        $first = $this->readRow($ws, 1);
        if ($this->hasHeader) {
            return array_map('trim', $first);
        }
        return array_map(static fn($i) => sprintf(__('Column %d', 'bulkinjection'), $i + 1), array_keys($first));
    }

    public function count(): int
    {
        $this->dims();
        return max(0, $this->totalRows - ($this->hasHeader ? 1 : 0));
    }

    public function rows(int $offset, int $limit): array
    {
        $this->dims();
        $start = $offset + ($this->hasHeader ? 2 : 1);
        $end   = min($this->totalRows, $start + $limit - 1);
        if ($start > $end) {
            return [];
        }
        $ws  = $this->load($start, $end);
        $out = [];
        for ($r = $start; $r <= $end; $r++) {
            $row = $this->readRow($ws, $r);
            if (implode('', $row) !== '') {
                $out[] = $row;
            }
        }
        return $out;
    }
}
