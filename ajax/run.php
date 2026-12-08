<?php

use Glpi\Exception\Http\BadRequestHttpException;
use GlpiPlugin\Bulkinjection\Importer;
use GlpiPlugin\Bulkinjection\Job;
use GlpiPlugin\Bulkinjection\Menu;

global $DB;

Session::checkRight(Menu::$rightname, READ);
header('Content-Type: application/json; charset=utf-8');

/** Seconds of work per request: as many rows as fit, instead of a fixed number. */
const BULKINJECTION_BATCH_SECONDS = 3.0;
const BULKINJECTION_BATCH_MAX_ROWS = 200;

$started = microtime(true);
$job     = Job::get((string) ($_POST['token'] ?? '')) ?? throw new BadRequestHttpException();

$offset = max(0, (int) ($_POST['offset'] ?? 0));
$limit  = min(BULKINJECTION_BATCH_MAX_ROWS, max(1, (int) ($_POST['limit'] ?? BULKINJECTION_BATCH_MAX_ROWS)));
$dry    = (bool) $job['dry_run'];
$total  = (int) $job['total'];

$importer = new Importer($job + ['dry_run' => $dry], $job['mapping']);
if ($offset === 0 && ($errors = $importer->validateSetup())) {
    echo json_encode(['fatal' => implode("\n", $errors)]);
    exit;
}

// Everything needed from the session was read: release its lock so the user's other GLPI tabs
// are not frozen while a batch runs. (Nothing below needs to write to the session.)
session_write_close();

$reader     = Job::reader($job);
$cursorFile = Job::cursorPath($job);

// Where to start reading: the byte where the previous batch stopped (no re-scan of the file).
$byte = null;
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

$items = $reader->readFrom($byte, $limit);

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
    foreach ($items as $item) {
        $row = $item['row'];
        $res = $importer->importRow($row);
        $res['row'] = $offset + $processed + 1;
        if (!$dry && $res['items_id'] && in_array($res['action'], ['created', 'updated', 'unchanged'], true)) {
            $res['url'] = $job['itemtype']::getFormURLWithID($res['items_id'], false);
        }
        $out[] = $res;
        $log[] = array_merge([$res['row'], $res['status'], $res['action'], $res['items_id'], $res['message']], $row);
        if ($res['status'] !== Importer::OK) {
            $err[] = array_merge($row, [$res['status'], $res['message']]);
        }
        $processed++;
        $lastEnd = $item['end'];
        if (microtime(true) - $started >= BULKINJECTION_BATCH_SECONDS) {
            break;
        }
    }
} catch (Throwable $e) {
    $DB->rollBack(); // unexpected failure: nothing of this batch is kept, the client can resume at $offset
    throw $e;
}
if ($dry) {
    $DB->rollBack();
} else {
    $DB->commit();
}

file_put_contents($cursorFile, json_encode(['offset' => $offset + $processed, 'byte' => $lastEnd]));

if ($log) {
    $path = Job::logPath($job);
    $new  = !is_file($path);
    $fh   = fopen($path, 'ab');
    if ($new) {
        fputcsv($fh, array_merge(['row', 'status', 'action', 'items_id', 'message'], $reader->headers()), ';', '"', '');
    }
    foreach ($log as $line) {
        fputcsv($fh, $line, ';', '"', '');
    }
    fclose($fh);
}
if ($err) {
    $path = Job::errorsPath($job);
    $new  = !is_file($path);
    $fh   = fopen($path, 'ab');
    if ($new) {
        fputcsv($fh, array_merge($reader->headers(), ['status', 'message']), ';', '"', '');
    }
    foreach ($err as $line) {
        fputcsv($fh, $line, ';', '"', '');
    }
    fclose($fh);
}

$next = $offset + $processed;
echo json_encode([
    'rows'  => $out,
    'next'  => $next,
    'total' => $total,
    'done'  => $processed === 0 || $next >= $total,
]);
