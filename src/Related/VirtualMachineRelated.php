<?php

namespace GlpiPlugin\Bulkinjection\Related;

use CommonDBTM;
use GlpiPlugin\Bulkinjection\Importer;
use GlpiPlugin\Bulkinjection\RowException;
use ItemVirtualMachine;

/** Virtual machines hosted by the item (matched by name). */
final class VirtualMachineRelated extends AbstractRelated
{
    public static function key(): string
    {
        return 'virtualmachine';
    }

    public static function label(): string
    {
        return ItemVirtualMachine::getTypeName(1);
    }

    public static function appliesTo(string $itemtype): bool
    {
        return $itemtype === 'Computer';
    }

    public function fields(string $itemtype): array
    {
        return self::pick(ItemVirtualMachine::class, [
            'name', 'vcpu', 'ram', 'uuid', 'comment',
            'virtualmachinestates_id', 'virtualmachinesystems_id', 'virtualmachinetypes_id',
        ]);
    }

    public function apply(CommonDBTM $primary, array $values, Importer $ctx): string
    {
        if (empty($values['name'])) {
            throw new RowException(__('The virtual machine name is required', 'bulkinjection'));
        }
        $name = $values['name'];
        unset($values['name']);
        return $this->upsert(ItemVirtualMachine::class, [
            'itemtype' => $primary::class, 'items_id' => $primary->getID(), 'name' => $name,
        ], $values + ['entities_id' => $primary->fields['entities_id'] ?? 0], $ctx);
    }
}
