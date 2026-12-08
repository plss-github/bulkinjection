<?php

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Bulkinjection\Job;
use GlpiPlugin\Bulkinjection\Menu;
use GlpiPlugin\Bulkinjection\Model;
use GlpiPlugin\Bulkinjection\Reader\CsvReader;
use GlpiPlugin\Bulkinjection\Reader\ReaderFactory;
use GlpiPlugin\Bulkinjection\Registry;
use GlpiPlugin\Bulkinjection\Url;

Session::checkRight(Menu::$rightname, READ);

$self = Url::front('import.php');

if (isset($_POST['finish'])) {
    Html::redirect($self);
}
if (isset($_POST['cancel']) && !empty($_POST['token'])) {
    Job::discard((string) $_POST['token']);
    Html::redirect($self);
}

// ---- Upload → create the job and start ------------------------------------------
if (isset($_POST['upload'])) {
    $model = new Model();
    $ready = Model::getReadyModels();
    $id    = (int) ($_POST['models_id'] ?? 0);
    $file  = $_FILES['filename'] ?? null;

    if (!isset($ready[$id]) || !$model->getFromDB($id)) {
        Session::addMessageAfterRedirect(__('Choose a model', 'bulkinjection'), false, ERROR);
        Html::redirect($self);
    }
    if (!$file || $file['error'] !== UPLOAD_ERR_OK || !ReaderFactory::isSupported($file['name'])) {
        Session::addMessageAfterRedirect(__('Choose a CSV, XLSX, XLS or ODS file', 'bulkinjection'), false, ERROR);
        Html::redirect($self . '?models_id=' . $id);
    }

    if ($file['size'] > Job::MAX_BYTES) {
        Session::addMessageAfterRedirect(sprintf(__('The file is too large (maximum %d MB)', 'bulkinjection'), Job::MAX_BYTES >> 20), false, ERROR);
        Html::redirect($self . '?models_id=' . $id);
    }

    $delimiter = $model->fields['delimiter'];
    $ext       = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (in_array($ext, ['csv', 'txt'], true) && !str_contains(file_get_contents($file['tmp_name'], false, null, 0, 8192) ?: '', $delimiter)) {
        $delimiter = CsvReader::detectDelimiter($file['tmp_name']); // wrong delimiter in the model: be forgiving
    }
    $encoding = array_key_exists($_POST['file_encoding'] ?? '', ReaderFactory::encodings()) ? $_POST['file_encoding'] : 'auto';

    try {
        $token = Job::create($file['tmp_name'], $file['name'], $model->getImporterOptions() + [
            'models_id'  => $id,
            'mapping'    => $model->getImporterMapping(),
            'has_header' => (int) $model->fields['has_header'],
            'delimiter'  => $delimiter,
            'encoding'   => $encoding,
            'dry_run'    => (int) !empty($_POST['dry_run']),
        ]);
    } catch (Throwable $e) {
        Toolbox::logInFile('bulkinjection', get_class($e) . ': ' . $e->getMessage() . "\n");
        $why = $e instanceof \LengthException ? ': ' . $e->getMessage() : '';
        Session::addMessageAfterRedirect(__('Unable to read the file', 'bulkinjection') . $why, false, ERROR);
        Html::redirect($self . '?models_id=' . $id);
    }
    Html::redirect($self . '?token=' . $token);
}

// ---- Rendering ---------------------------------------------------------------------
Html::header(Menu::getTypeName(), $_SERVER['PHP_SELF'], 'tools', Menu::class);
$twig  = TemplateRenderer::getInstance();
$token = (string) ($_GET['token'] ?? '');
$job   = $token !== '' ? Job::get($token) : null;

if ($job && empty($_GET['run'])) {
    // Step between the upload and the run: show what is about to happen.
    $model   = new Model();
    $model->getFromDB($job['models_id']);
    $catalogs = $model->getCatalogs();
    $mapping  = $model->getMapping();
    $reader   = Job::reader($job);
    $fileHeaders = $reader->headers();
    $norm = static fn(string $s) => preg_replace('/[^a-z0-9]/', '', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s));

    $columns  = [];
    $warnings = [];
    $count    = max(count($fileHeaders), count($mapping));
    for ($i = 0; $i < $count; $i++) {
        $m = $mapping[$i] ?? null;
        $label = '';
        if ($m && $m['field'] !== '' && isset($catalogs[$m['table']]['fields'][$m['field']])) {
            $label = $catalogs[$m['table']]['label'] . ' › ' . $catalogs[$m['table']]['fields'][$m['field']]['label'];
        }
        $columns[] = [
            'header' => $fileHeaders[$i] ?? null,
            'target' => $label,
            'is_key' => $m && !empty($m['is_key']),
        ];
        if ($job['has_header'] && $m && isset($fileHeaders[$i]) && $label !== '' && $norm($fileHeaders[$i]) !== $norm($m['header'])) {
            $warnings[] = sprintf(__('Column %1$d is "%2$s" in the file but "%3$s" in the model', 'bulkinjection'), $i + 1, $fileHeaders[$i], $m['header']);
        }
    }
    $missing = array_filter($job['mapping'], static fn($m) => !isset($fileHeaders[$m['index']]));
    $errors  = $missing ? [sprintf(__('The file has fewer columns than the model maps (%1$d instead of %2$d)', 'bulkinjection'), count($fileHeaders), count($mapping))] : [];

    $twig->display('@bulkinjection/import_preview.html.twig', [
        'token'      => $token,
        'job'        => $job,
        'model_name' => $model->fields['name'],
        'type_label' => Registry::label($job['itemtype']),
        'behavior'   => Model::getBehaviors()[$job['behavior']] ?? $job['behavior'],
        'delimiter'  => $job['delimiter'] === "\t" ? 'TAB' : $job['delimiter'],
        'is_csv'     => in_array(strtolower(pathinfo($job['name'], PATHINFO_EXTENSION)), ['csv', 'txt'], true),
        'total'      => (int) $job['total'],
        'columns'    => $columns,
        'sample'     => $reader->rows(0, 5),
        'warnings'   => $warnings,
        'errors'     => $errors,
        'dry_run'    => (bool) $job['dry_run'],
        'action'     => $self,
        'run_url'    => $self . '?token=' . $token . '&run=1',
    ]);
} elseif ($job) {
    $twig->display('@bulkinjection/import_run.html.twig', [
        'token'      => $token,
        'job'        => $job,
        'type_label' => Registry::label($job['itemtype']),
        'total'      => (int) $job['total'],
        'dry_run'    => (bool) $job['dry_run'],
        'again'      => $self,
        'ajax'       => Url::ajax('run.php'),
        'errors_url' => Url::front('errors.php?token=' . $token),
        'log_url'    => Url::front('errors.php?type=all&token=' . $token),
    ]);
} else {
    $twig->display('@bulkinjection/import_config.html.twig', [
        'models'          => Model::getReadyModels(),
        'models_id'       => (int) ($_GET['models_id'] ?? 0),
        'can_models'      => Model::canView(),
        'can_create_model' => Model::canCreate(),
        'model_type_name' => Model::getTypeName(1),
        'models_url'      => Model::getSearchURL(),
        'new_model_url'   => Model::getFormURL(),
        'upload_url'      => Url::ajax('uploadform.php'),
    ]);
}

Html::footer();
