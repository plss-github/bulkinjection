<?php

namespace GlpiPlugin\Bulkinjection\Reader;

final class ReaderFactory
{
    public const EXTENSIONS = ['csv', 'txt', 'xlsx', 'xls', 'ods'];

    public static function make(string $path, string $originalName, bool $hasHeader, string $delimiter, string $encoding = 'auto'): ReaderInterface
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        return match ($ext) {
            'xlsx', 'xls', 'ods' => new XlsxReader($path, $hasHeader),
            default              => new CsvReader($path, $delimiter, $hasHeader, $encoding),
        };
    }

    public static function encodings(): array
    {
        return [
            'auto' => __('Detect automatically', 'bulkinjection'),
            'utf8' => 'UTF-8',
            'iso'  => 'ISO-8859-1 / Windows-1252',
        ];
    }

    public static function isSupported(string $name): bool
    {
        return in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::EXTENSIONS, true);
    }
}
