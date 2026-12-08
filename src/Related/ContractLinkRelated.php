<?php

namespace GlpiPlugin\Bulkinjection\Related;

use CommonDBTM;
use Contract_Item;
use GlpiPlugin\Bulkinjection\Importer;

/** Attach the item to an existing contract (found by name). */
final class ContractLinkRelated extends AbstractRelated
{
    public static function key(): string
    {
        return 'contract';
    }

    public static function label(): string
    {
        return \Contract::getTypeName(1);
    }

    public static function appliesTo(string $itemtype): bool
    {
        global $CFG_GLPI;
        return in_array($itemtype, $CFG_GLPI['contract_types'] ?? [], true);
    }

    public function fields(string $itemtype): array
    {
        return ['contracts_id' => self::spec('contracts_id', __('Contract'), 'dropdown', 'Contract')];
    }

    public function apply(CommonDBTM $primary, array $values, Importer $ctx): string
    {
        return $this->link(Contract_Item::class, [
            'contracts_id' => $values['contracts_id'], 'itemtype' => $primary::class, 'items_id' => $primary->getID(),
        ], $ctx);
    }
}
