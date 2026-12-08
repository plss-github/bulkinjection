<?php

namespace GlpiPlugin\Bulkinjection\Related;

use CommonDBTM;
use GlpiPlugin\Bulkinjection\Importer;
use GlpiPlugin\Bulkinjection\RowException;
use Item_SoftwareLicense;
use SoftwareLicense;

/** Attach an existing software license (by name) to the item. */
final class SoftwareLicenseLinkRelated extends AbstractRelated
{
    public static function key(): string
    {
        return 'softwarelicense';
    }

    public static function label(): string
    {
        return SoftwareLicense::getTypeName(1);
    }

    public static function appliesTo(string $itemtype): bool
    {
        global $CFG_GLPI;
        return in_array($itemtype, $CFG_GLPI['software_types'] ?? [], true);
    }

    public function fields(string $itemtype): array
    {
        return ['softwarelicenses_id' => self::spec('softwarelicenses_id', __('License'), 'dropdown', SoftwareLicense::class)];
    }

    public function apply(CommonDBTM $primary, array $values, Importer $ctx): string
    {
        if (empty($values['softwarelicenses_id'])) {
            throw new RowException(__('License not found', 'bulkinjection'));
        }
        return $this->link(Item_SoftwareLicense::class, [
            'softwarelicenses_id' => $values['softwarelicenses_id'], 'itemtype' => $primary::class, 'items_id' => $primary->getID(),
        ], $ctx);
    }
}
