<?php

namespace GlpiPlugin\Bulkinjection\Related;

use CommonDBTM;
use GlpiPlugin\Bulkinjection\Importer;
use User;
use UserEmail;

final class UserEmailRelated extends AbstractRelated
{
    public static function key(): string
    {
        return 'useremail';
    }

    public static function label(): string
    {
        return _n('Email', 'Emails', 1);
    }

    public static function appliesTo(string $itemtype): bool
    {
        return $itemtype === User::class;
    }

    public function fields(string $itemtype): array
    {
        return ['email' => self::spec('email', _n('Email', 'Emails', 1), 'email', null, 255)];
    }

    public function apply(CommonDBTM $primary, array $values, Importer $ctx): string
    {
        $keys = ['users_id' => $primary->getID(), 'email' => $values['email']];
        if (countElementsInTable('glpi_useremails', $keys)) {
            return 'unchanged'; // never touch the default flag of an e-mail that is already there
        }
        // the first e-mail of a user becomes its default one
        $isFirst = !countElementsInTable('glpi_useremails', ['users_id' => $primary->getID()]);
        return $this->upsert(UserEmail::class, $keys, ['is_default' => $isFirst ? 1 : 0], $ctx);
    }
}
