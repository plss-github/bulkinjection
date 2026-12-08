<?php

use Glpi\Exception\Http\BadRequestHttpException;
use GlpiPlugin\Bulkinjection\ImportRunner;
use GlpiPlugin\Bulkinjection\Importer;
use GlpiPlugin\Bulkinjection\Job;
use GlpiPlugin\Bulkinjection\Menu;
use GlpiPlugin\Bulkinjection\Model;

Session::checkRight(Menu::$rightname, READ);
header('Content-Type: application/json; charset=utf-8');

$started = microtime(true);
$job     = Job::get((string) ($_POST['token'] ?? '')) ?? throw new BadRequestHttpException();
$offset  = max(0, (int) ($_POST['offset'] ?? 0));
$limit   = (int) ($_POST['limit'] ?? ImportRunner::BATCH_MAX_ROWS);

// The job was created earlier: the entity and the model must still be usable by this user now.
if (!Session::haveAccessToEntity((int) $job['entities_id']) || !isset(Model::getReadyModels()[(int) ($job['models_id'] ?? 0)])) {
    echo json_encode(['fatal' => __('You have no access to this entity or model any more', 'bulkinjection')]);
    exit;
}

$importer = new Importer($job + ['dry_run' => (bool) $job['dry_run']], $job['mapping']);
// Validated on EVERY request: offset is client-controlled, so it can't gate the rights checks.
if ($errors = $importer->validateSetup()) {
    echo json_encode(['fatal' => implode("\n", $errors)]);
    exit;
}

// Everything needed from the session was read: release its lock so the user's other GLPI tabs
// are not frozen while a batch runs. (Nothing below needs to write to the session.)
session_write_close();

echo json_encode((new ImportRunner($job, $importer))->run($offset, $limit, $started));
