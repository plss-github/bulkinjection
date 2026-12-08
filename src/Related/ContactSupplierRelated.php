<?php

namespace GlpiPlugin\Bulkinjection\Related;

use CommonDBTM;
use Contact;
use Contact_Supplier;
use GlpiPlugin\Bulkinjection\Importer;

final class ContactSupplierRelated extends AbstractRelated
{
    public static function key(): string
    {
        return 'contactsupplier';
    }

    public static function label(): string
    {
        return \Supplier::getTypeName(1);
    }

    public static function appliesTo(string $itemtype): bool
    {
        return $itemtype === Contact::class;
    }

    public function fields(string $itemtype): array
    {
        return ['suppliers_id' => self::spec('suppliers_id', __('Supplier'), 'dropdown', 'Supplier')];
    }

    public function apply(CommonDBTM $primary, array $values, Importer $ctx): string
    {
        return $this->link(Contact_Supplier::class, ['contacts_id' => $primary->getID(), 'suppliers_id' => $values['suppliers_id']], $ctx);
    }
}
