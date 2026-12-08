<?php

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Bulkinjection\Menu;
use GlpiPlugin\Bulkinjection\Model;
use GlpiPlugin\Bulkinjection\Reader\ReaderFactory;
use GlpiPlugin\Bulkinjection\Registry;
use GlpiPlugin\Bulkinjection\Url;

Session::checkRight(Menu::$rightname, READ);

$id    = (int) ($_POST['models_id'] ?? 0);
$model = new Model();
if (!isset(Model::getReadyModels()[$id]) || !$model->getFromDB($id)) {
    exit;
}

$catalogs = $model->getCatalogs();
$keys     = [];
foreach ($model->getImporterMapping() as $m) {
    if ($m['is_key']) {
        $keys[] = $catalogs[$m['table']]['fields'][$m['field']]['label'] ?? $m['field'];
    }
}

TemplateRenderer::getInstance()->display('@bulkinjection/import_upload_file.html.twig', [
    'url'          => Url::front('import.php'),
    'models_id'    => $id,
    'type_label'   => Registry::label($model->fields['itemtype']),
    'behavior'     => Model::getBehaviors()[$model->behavior()],
    'mapped'       => count($model->getImporterMapping()),
    'keys'         => $keys,
    'template_url' => Url::front('template.php?id=' . $id),
    'encodings'    => ReaderFactory::encodings(),
]);
