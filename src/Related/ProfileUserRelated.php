<?php

namespace GlpiPlugin\Bulkinjection\Related;

use CommonDBTM;
use GlpiPlugin\Bulkinjection\Importer;
use GlpiPlugin\Bulkinjection\RowException;
use Profile_User;
use User;

/** Authorisation of a user: profile on an entity. */
final class ProfileUserRelated extends AbstractRelated
{
    public static function key(): string
    {
        return 'profileuser';
    }

    public static function label(): string
    {
        return __('Authorizations');
    }

    public static function appliesTo(string $itemtype): bool
    {
        return $itemtype === User::class;
    }

    public function fields(string $itemtype): array
    {
        return [
            'profiles_id'  => self::spec('profiles_id', \Profile::getTypeName(1), 'dropdown', 'Profile'),
            'entities_id'  => self::spec('entities_id', __('Entity'), 'dropdown', 'Entity'),
            'is_recursive' => self::spec('is_recursive', __('Child entities'), 'bool'),
        ];
    }

    public function apply(CommonDBTM $primary, array $values, Importer $ctx): string
    {
        if (empty($values['profiles_id'])) {
            throw new RowException(__('The profile is required', 'bulkinjection'));
        }
        return $this->upsert(Profile_User::class, [
            'users_id'    => $primary->getID(),
            'profiles_id' => $values['profiles_id'],
            'entities_id' => $values['entities_id'] ?? (int) $ctx->option('entities_id'),
        ], ['is_recursive' => $values['is_recursive'] ?? 0], $ctx);
    }
}
