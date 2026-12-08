<?php

use Glpi\Exception\Http\BadRequestHttpException;
use GlpiPlugin\Bulkinjection\FieldCatalog;
use GlpiPlugin\Bulkinjection\Mapper;
use GlpiPlugin\Bulkinjection\Menu;
use GlpiPlugin\Bulkinjection\Model;
use GlpiPlugin\Bulkinjection\Reader\ReaderFactory;

$model = new Model();

if (isset($_POST['add'])) {
    $model->check(-1, CREATE, $_POST);
    if ($id = $model->add($_POST)) {
        Html::redirect($model->getFormURLWithID($id));
    }
    Html::back();
} elseif (isset($_POST['update'])) {
    $model->check($_POST['id'], UPDATE);
    $model->update($_POST);
    Html::back();
} elseif (isset($_POST['purge'])) {
    $model->check($_POST['id'], PURGE);
    $model->delete($_POST, true);
    $model->redirectToList();
} elseif (isset($_POST['id']) && (
    isset($_POST['upload_file']) || isset($_POST['save_mapping']) || isset($_POST['reset_file'])
    || isset($_POST['validate']) || isset($_POST['reopen']) || isset($_POST['save_infos'])
)) {
    $model->check((int) $_POST['id'], UPDATE);
    $type = $model->fields['itemtype'];

    if (isset($_POST['upload_file'])) {
        $file = $_FILES['filename'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK || !ReaderFactory::isSupported($file['name'])) {
            Session::addMessageAfterRedirect(__('Choose a CSV, XLSX, XLS or ODS file', 'bulkinjection'), false, ERROR);
            Html::back();
        }
        $encoding = array_key_exists($_POST['file_encoding'] ?? '', ReaderFactory::encodings()) ? $_POST['file_encoding'] : 'auto';
        try {
            $reader  = ReaderFactory::make($file['tmp_name'], $file['name'], (bool) $model->fields['has_header'], $model->fields['delimiter'], $encoding);
            $headers = array_values(array_filter($reader->headers(), static fn($h) => $h !== ''));
            $first   = $reader->rows(0, 1)[0] ?? [];
        } catch (Throwable $e) {
            Session::addMessageAfterRedirect(__('Unable to read the file', 'bulkinjection') . ': ' . $e->getMessage(), false, ERROR);
            Html::back();
        }
        if (!$headers) {
            Session::addMessageAfterRedirect(__('The file has no column', 'bulkinjection'), false, ERROR);
            Html::back();
        }
        $suggest = Mapper::suggest($headers, FieldCatalog::forItemtype($type));
        $mapping = [];
        foreach ($headers as $i => $h) {
            $mapping[] = [
                'header' => $h, 'table' => 'main', 'field' => $suggest[$i]['field'], 'is_key' => $suggest[$i]['is_key'],
                'sample' => mb_substr((string) ($first[$i] ?? ''), 0, 80), // shown as an example in the mapping tab
            ];
        }
        $model->setMapping($mapping, Model::STEP_MAPPING);
    } elseif (isset($_POST['save_mapping'])) {
        $catalogs = $model->getCatalogs();
        $mapping  = $model->getMapping();
        foreach ($mapping as $i => &$m) {
            $table = (string) ($_POST['table'][$i] ?? '');
            $field = (string) ($_POST['field'][$i] ?? '');
            $on    = isset($catalogs[$table]['fields'][$field]);
            $m['table']  = $on ? $table : 'main'; // ('sample' stays as it was)
            $m['field']  = $on ? $field : '';
            $m['is_key'] = $on && $table === 'main' && !empty($_POST['is_key'][$i]);
        }
        unset($m);
        $model->setMapping($mapping, Model::STEP_MAPPING);
    } elseif (isset($_POST['save_infos'])) {
        $catalogs = $model->getCatalogs();
        $infos    = [];
        foreach ($_POST['info_field'] ?? [] as $i => $field) {
            $table = (string) ($_POST['info_table'][$i] ?? '');
            $value = trim((string) ($_POST['info_value'][$i] ?? ''));
            if (!empty($_POST['info_delete'][$i]) || $value === '' || !isset($catalogs[$table]['fields'][$field])) {
                continue;
            }
            $infos[] = ['table' => $table, 'field' => (string) $field, 'value' => $value];
        }
        $model->update(['id' => $model->getID(), 'infos' => json_encode($infos, JSON_UNESCAPED_UNICODE)]);
    } elseif (isset($_POST['reset_file'])) {
        $model->update(['id' => $model->getID(), 'mapping' => '', 'step' => Model::STEP_INITIAL]);
    } elseif (isset($_POST['validate'])) {
        if ($model->validationProblems()) {
            Session::addMessageAfterRedirect(implode(' / ', $model->validationProblems()), false, ERROR);
        } else {
            $model->update(['id' => $model->getID(), 'step' => Model::STEP_READY]);
        }
    } elseif (isset($_POST['reopen'])) {
        $model->update(['id' => $model->getID(), 'step' => Model::STEP_MAPPING]);
    }
    Html::back();
}

Html::header(Model::getTypeName(1), $_SERVER['PHP_SELF'], 'tools', Menu::class, 'model');
$model->display(['id' => (int) ($_GET['id'] ?? 0)]);
Html::footer();
