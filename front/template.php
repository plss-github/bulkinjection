<?php

use Glpi\Exception\Http\NotFoundHttpException;
use GlpiPlugin\Bulkinjection\Menu;
use GlpiPlugin\Bulkinjection\Model;
use GlpiPlugin\Bulkinjection\Value;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Blank spreadsheet for a model: its header (the mapped columns, in order) and one example row,
 * so nobody has to build the file by hand.
 */
Session::checkRight(Menu::$rightname, READ);

$id    = (int) ($_GET['id'] ?? 0);
$model = new Model();
$ok    = isset(Model::getReadyModels()[$id])
    || (Model::canView() && $model->getFromDB($id) && $model->canViewItem());
if (!$ok || !$model->getFromDB($id) || !$model->getMapping()) {
    throw new NotFoundHttpException();
}

$mapping = $model->getMapping();
$header  = array_map(static fn($m) => $m['header'], $mapping);
$example = array_map(static fn($m) => $m['sample'] ?? '', $mapping);
$rows    = $model->fields['has_header'] ? [$header, $example] : [$example];
$name    = 'bulkinjection-' . preg_replace('/[^a-z0-9]+/i', '-', (string) $model->fields['name']);

if (($_GET['format'] ?? 'xlsx') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $name . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'wb');
    foreach ($rows as $r) {
        fputcsv($out, Value::csvSafe($r), $model->fields['delimiter'], '"', '');
    }
    exit;
}

$book  = new Spreadsheet();
$sheet = $book->getActiveSheet();
$sheet->fromArray(array_map([Value::class, 'csvSafe'], $rows), null, 'A1'); // no cell may become a formula
if ($model->fields['has_header']) {
    $last = $sheet->getHighestColumn();
    $sheet->getStyle("A1:{$last}1")->getFont()->setBold(true);
    $sheet->getStyle("A1:{$last}1")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E9ECEF');
    $sheet->freezePane('A2');
}
foreach (range(1, count($header)) as $i) {
    $sheet->getColumnDimensionByColumn($i)->setAutoSize(true);
}
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $name . '.xlsx"');
(new Xlsx($book))->save('php://output');
exit;
