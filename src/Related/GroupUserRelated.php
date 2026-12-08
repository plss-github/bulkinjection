<?php

namespace GlpiPlugin\Bulkinjection\Related;

use CommonDBTM;
use Group_User;
use GlpiPlugin\Bulkinjection\Importer;
use GlpiPlugin\Bulkinjection\RowException;
use User;

final class GroupUserRelated extends AbstractRelated
{
    public static function key(): string
    {
        return 'groupuser';
    }

    public static function label(): string
    {
        return \Group::getTypeName(1);
    }

    public static function appliesTo(string $itemtype): bool
    {
        return $itemtype === User::class;
    }

    public function fields(string $itemtype): array
    {
        return [
            'groups_id'       => self::spec('groups_id', __('Group'), 'dropdown', 'Group'),
            'is_manager'      => self::spec('is_manager', __('Manager'), 'bool'),
            'is_userdelegate' => self::spec('is_userdelegate', __('Delegatee'), 'bool'),
        ];
    }

    public function apply(CommonDBTM $primary, array $values, Importer $ctx): string
    {
        if (empty($values['groups_id'])) {
            throw new RowException(__('The group is required', 'bulkinjection'));
        }
        $keys = ['users_id' => $primary->getID(), 'groups_id' => $values['groups_id']];
        unset($values['groups_id']);
        return $this->upsert(Group_User::class, $keys, $values, $ctx);
    }
}
