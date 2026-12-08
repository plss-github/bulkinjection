<?php

namespace GlpiPlugin\Bulkinjection;

/**
 * Runs one batch of an import job: reads the rows from where the previous batch stopped, imports them
 * in ONE transaction, appends to the log/error CSV files and tells the client where to go next.
 */
final class ImportRunner
{
    /** Seconds of work per request: as many rows as fit, instead of a fixed number. */
    public const BATCH_SECONDS = 3.0;
    public const BATCH_MAX_ROWS = 200;

    public function __construct(private readonly array $job, private readonly Importer $importer)
    {
    }

    /** @return array{rows:list<array>, next:int, total:int, done:bool} */
    public function run(int $offset, int $limit, float $started): array
    {
        global $DB;

        $limit  = min(self::BATCH_MAX_ROWS, max(1, $limit));
        $dry    = (bool) $this->job['dry_run'];
        $total  = (int) $this->job['total'];
        $reader = Job::reader($this->job);

        // Where to start reading: the byte where the previous batch stopped (no re-scan of the file).
        $cursorFile = Job::cursorPath($this->job);
        $byte       = null;
        if ($offset === 0) {
            @unlink($cursorFile);
            $byte = $reader->firstDataPos();
        } elseif (is_file($cursorFile)) {
            $cur = json_decode((string) file_get_contents($cursorFile), true);
            if (is_array($cur) && (int) ($cur['offset'] ?? -1) === $offset) {
                $byte = (int) $cur['byte'];
            }
        }
        $byte ??= $reader->bytePosOfRow($offset); // resumed from elsewhere: find the row once

        $out       = [];
        $err       = [];
        $log       = [];
        $processed = 0;
        $lastEnd   = $byte;

        // One transaction per batch: a commit per row is what makes GLPI writes slow.
        // A row that fails is only reported (the transaction is not rolled back for it);
        // a simulation is the same code path, always rolled back.
        $DB->beginTransaction();
        try {
            foreach ($reader->readFrom($byte, $limit) as $item) {
                $row = $item['row'];
                $res = $this->importer->importRow($row);
                $res['row'] = $offset + $processed + 1;
                if (!$dry && $res['items_id'] && in_array($res['action'], ['created', 'updated', 'unchanged'], true)) {
                    $res['url'] = $this->job['itemtype']::getFormURLWithID($res['items_id'], false);
                }
                $out[] = $res;
                $log[] = array_merge([$res['row'], $res['status'], $res['action'], $res['items_id'], $res['message']], $row);
                if ($res['status'] !== Importer::OK) {
                    $err[] = array_merge($row, [$res['status'], $res['message']]);
                }
                $processed++;
                $lastEnd = $item['end'];
                if (microtime(true) - $started >= self::BATCH_SECONDS) {
                    break;
                }
            }
        } catch (\Throwable $e) {
            $DB->rollBack(); // unexpected failure: nothing of this batch is kept, the client can resume at $offset
            throw $e;
        }
        if ($dry) {
            $DB->rollBack();
        } else {
            $DB->commit();
        }

        file_put_contents($cursorFile, json_encode(['offset' => $offset + $processed, 'byte' => $lastEnd]));
        $this->append(Job::logPath($this->job), array_merge(['row', 'status', 'action', 'items_id', 'message'], $reader->headers()), $log);
        $this->append(Job::errorsPath($this->job), array_merge($reader->headers(), ['status', 'message']), $err);

        $next = $offset + $processed;
        return ['rows' => $out, 'next' => $next, 'total' => $total, 'done' => $processed === 0 || $next >= $total];
    }

    /** Append rows to a CSV (header written once), neutralising spreadsheet formulas. */
    private function append(string $path, array $header, array $lines): void
    {
        if (!$lines) {
            return;
        }
        $new = !is_file($path);
        $fh  = fopen($path, 'ab');
        if ($new) {
            fputcsv($fh, Value::csvSafe($header), ';', '"', '');
        }
        foreach ($lines as $line) {
            fputcsv($fh, Value::csvSafe($line), ';', '"', '');
        }
        fclose($fh);
    }
}
