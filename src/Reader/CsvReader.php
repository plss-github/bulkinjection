<?php

namespace GlpiPlugin\Bulkinjection\Reader;

use SplFileObject;

final class CsvReader implements ReaderInterface
{
    private ?int $count = null;

    public function __construct(
        private readonly string $path,
        private readonly string $delimiter = ';',
        private readonly bool $hasHeader = true,
        private readonly string $encoding = 'auto',
    ) {
    }

    /** Guess the delimiter from the first line. */
    public static function detectDelimiter(string $path): string
    {
        $line = (string) fgets(fopen($path, 'rb'), 8192);
        $best = ';';
        $max  = -1;
        foreach ([';', ',', "\t", '|'] as $d) {
            $n = substr_count($line, $d);
            if ($n > $max) {
                $max  = $n;
                $best = $d;
            }
        }
        return $best;
    }

    private function open(): SplFileObject
    {
        $file = new SplFileObject($this->path, 'rb');
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::READ_AHEAD | SplFileObject::SKIP_EMPTY | SplFileObject::DROP_NEW_LINE);
        $file->setCsvControl($this->delimiter, '"', '');
        return $file;
    }

    /** UTF-8 (strip BOM) with fallback from ISO-8859-1/Windows-1252. */
    private function clean(array $row): array
    {
        return array_map(function ($v): string {
            $v = (string) $v;
            if ($this->encoding === 'iso' || ($this->encoding === 'auto' && !mb_check_encoding($v, 'UTF-8'))) {
                $v = mb_convert_encoding($v, 'UTF-8', 'Windows-1252');
            }
            return trim(preg_replace('/^\xEF\xBB\xBF/', '', $v));
        }, $row);
    }

    private function isBlank(array $row): bool
    {
        return implode('', $row) === '';
    }

    /** Byte position of the first data row (right after the header). */
    public function firstDataPos(): int
    {
        $fh = fopen($this->path, 'rb');
        try {
            if ($this->hasHeader) {
                $this->readRecord($fh);
            }
            return (int) ftell($fh);
        } finally {
            fclose($fh);
        }
    }

    /** Byte position of the data row number $offset (0-based), by walking the file once. */
    public function bytePosOfRow(int $offset): int
    {
        $fh = fopen($this->path, 'rb');
        try {
            if ($this->hasHeader) {
                $this->readRecord($fh);
            }
            for ($seen = 0; $seen < $offset;) {
                $row = $this->readRecord($fh);
                if ($row === null) {
                    break;
                }
                if (!$this->isBlank($row)) {
                    $seen++;
                }
            }
            return (int) ftell($fh);
        } finally {
            fclose($fh);
        }
    }

    /**
     * Up to $limit data rows starting at a byte position, each with the position right after it,
     * so a caller that stops early can resume exactly there (no re-scan from the top of the file).
     * @return list<array{row:list<string>, end:int}>
     */
    public function readFrom(int $byte, int $limit): array
    {
        $fh = fopen($this->path, 'rb');
        $out = [];
        try {
            fseek($fh, $byte);
            while (count($out) < $limit && ($row = $this->readRecord($fh)) !== null) {
                $row = $this->clean($row);
                if (!$this->isBlank($row)) {
                    $out[] = ['row' => $row, 'end' => (int) ftell($fh)];
                }
            }
        } finally {
            fclose($fh);
        }
        return $out;
    }

    /** @param resource $fh */
    private function readRecord($fh): ?array
    {
        $rec = fgetcsv($fh, null, $this->delimiter, '"', '');
        return $rec === false ? null : $rec;
    }

    public function headers(): array
    {
        $file = $this->open();
        $file->rewind();
        $first = $file->current();
        $first = is_array($first) ? $this->clean($first) : [];
        if ($this->hasHeader) {
            return $first;
        }
        return array_map(static fn($i) => sprintf(__('Column %d', 'bulkinjection'), $i + 1), array_keys($first));
    }

    public function count(): int
    {
        if ($this->count === null) {
            $n    = 0;
            $file = $this->open();
            foreach ($file as $row) {
                if (is_array($row) && !$this->isBlank($row)) {
                    $n++;
                }
            }
            $this->count = max(0, $n - ($this->hasHeader ? 1 : 0));
        }
        return $this->count;
    }

    public function rows(int $offset, int $limit): array
    {
        $out    = [];
        $skip   = $offset + ($this->hasHeader ? 1 : 0);
        $seen   = 0;
        foreach ($this->open() as $row) {
            if (!is_array($row)) {
                continue;
            }
            $row = $this->clean($row);
            if ($this->isBlank($row)) {
                continue;
            }
            if ($seen++ < $skip) {
                continue;
            }
            $out[] = $row;
            if (count($out) >= $limit) {
                break;
            }
        }
        return $out;
    }
}
