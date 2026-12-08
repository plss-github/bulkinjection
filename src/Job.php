<?php

namespace GlpiPlugin\Bulkinjection;

use GlpiPlugin\Bulkinjection\Reader\CsvReader;
use GlpiPlugin\Bulkinjection\Reader\XlsxConverter;

/** One uploaded file being imported. State lives in the user session; the file in GLPI_PLUGIN_DOC_DIR. */
final class Job
{
    private const KEY = 'plugin_bulkinjection_jobs';
    public const MAX_BYTES = 20 << 20; // upload size
    public const MAX_ROWS  = 100000;

    public static function create(string $tmpFile, string $originalName, array $state): string
    {
        $dir = PLUGIN_BULKINJECTION_UPLOAD_DIR;
        if (!is_dir($dir)) {
            mkdir($dir, 0770, true);
        }
        self::purgeOld($dir);

        $token = bin2hex(random_bytes(16));
        $ext   = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $path  = "$dir/$token.$ext";
        if (!move_uploaded_file($tmpFile, $path) && !rename($tmpFile, $path)) {
            throw new \RuntimeException('Cannot store the uploaded file');
        }
        // Spreadsheets become CSV now, once; every later batch reads plain CSV.
        try {
            if (in_array($ext, ['xlsx', 'xls', 'ods'], true)) {
                $csv = "$dir/$token.csv";
                try {
                    XlsxConverter::toCsv($path, $csv, 5000, self::MAX_ROWS + 1); // +1: header
                } finally {
                    @unlink($path);
                }
                $path = $csv;
                $state['delimiter'] = XlsxConverter::DELIMITER;
                $state['encoding']  = 'utf8';
            }
            $state['total'] = (new CsvReader($path, $state['delimiter'], (bool) $state['has_header'], $state['encoding'] ?? 'auto'))->count();
            if ($state['total'] > self::MAX_ROWS) {
                throw new \LengthException(sprintf(__('too many rows (maximum %d)', 'bulkinjection'), self::MAX_ROWS));
            }
        } catch (\Throwable $e) {
            @unlink($path);
            @unlink("$dir/$token.csv");
            throw $e;
        }

        $_SESSION[self::KEY][$token] = $state + [
            'path'  => $path,
            'name'  => $originalName,
            'user'  => \Session::getLoginUserID(),
        ];
        return $token;
    }

    public static function get(string $token): ?array
    {
        $job = $_SESSION[self::KEY][$token] ?? null;
        if (!$job || !is_file($job['path']) || $job['user'] !== \Session::getLoginUserID()) {
            return null;
        }
        return $job;
    }

    public static function update(string $token, array $changes): void
    {
        $_SESSION[self::KEY][$token] = $changes + $_SESSION[self::KEY][$token];
    }

    public static function reader(array $job): CsvReader
    {
        return new CsvReader($job['path'], $job['delimiter'], (bool) $job['has_header'], $job['encoding'] ?? 'auto');
    }

    /** Where the last batch stopped (kept in a file: the batch endpoint releases the session lock). */
    public static function cursorPath(array $job): string
    {
        return $job['path'] . '.pos';
    }

    public static function errorsPath(array $job): string
    {
        return $job['path'] . '.errors.csv';
    }

    /** Forget a job and delete its files. */
    public static function discard(string $token): void
    {
        $job = self::get($token);
        if ($job) {
            foreach ([$job['path'], self::errorsPath($job), self::logPath($job), self::cursorPath($job)] as $f) {
                @unlink($f);
            }
        }
        unset($_SESSION[self::KEY][$token]);
    }

    public static function logPath(array $job): string
    {
        return $job['path'] . '.log.csv';
    }

    private static function purgeOld(string $dir): void
    {
        $marker = $dir . '/.purged';
        if (is_file($marker) && filemtime($marker) > time() - 3600) {
            return; // at most once an hour, not on every upload
        }
        touch($marker);
        foreach (glob($dir . '/*') ?: [] as $f) {
            if (is_file($f) && filemtime($f) < time() - 86400) {
                @unlink($f);
            }
        }
    }
}
