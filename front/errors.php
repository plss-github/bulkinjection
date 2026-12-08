<?php

use Glpi\Exception\Http\NotFoundHttpException;
use GlpiPlugin\Bulkinjection\Job;
use GlpiPlugin\Bulkinjection\Menu;

Session::checkRight(Menu::$rightname, READ);

$job  = Job::get((string) ($_GET['token'] ?? ''));
$all  = ($_GET['type'] ?? '') === 'all';
$path = $job ? ($all ? Job::logPath($job) : Job::errorsPath($job)) : null;
if (!$path || !is_file($path)) {
    throw new NotFoundHttpException();
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="bulkinjection-' . ($all ? 'log' : 'errors') . '.csv"');
echo "\xEF\xBB\xBF";
readfile($path);
exit;
