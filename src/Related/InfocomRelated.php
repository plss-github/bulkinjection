<?php

namespace GlpiPlugin\Bulkinjection\Related;

use CommonDBTM;
use GlpiPlugin\Bulkinjection\FieldCatalog;
use GlpiPlugin\Bulkinjection\Importer;
use Infocom;

/** Financial and administrative information (purchase, warranty, supplier, budget…). */
final class InfocomRelated extends AbstractRelated
{
    public static function key(): string
    {
        return 'infocom';
    }

    public static function label(): string
    {
        return __('Financial and administrative information');
    }

    public static function appliesTo(string $itemtype): bool
    {
        global $CFG_GLPI;
        return in_array($itemtype, $CFG_GLPI['infocom_types'] ?? [], true);
    }

    public function fields(string $itemtype): array
    {
        $fields = FieldCatalog::forItemtype(Infocom::class);
        unset($fields['entities_id'], $fields['alert'], $fields['sink_type'], $fields['sink_coeff'], $fields['bill']);
        return $fields;
    }

    public function apply(CommonDBTM $primary, array $values, Importer $ctx): string
    {
        $where = ['itemtype' => $primary::class, 'items_id' => $primary->getID()];
        return $this->upsert(Infocom::class, $where, $values + [
            'entities_id'  => $primary->fields['entities_id'] ?? 0,
            'is_recursive' => $primary->fields['is_recursive'] ?? 0,
        ], $ctx);
    }
}
