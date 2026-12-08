<?php

namespace GlpiPlugin\Bulkinjection\Related;

use CommonDBTM;
use GlpiPlugin\Bulkinjection\Importer;
use GlpiPlugin\Bulkinjection\RowException;
use Profile;
use Profile_User;
use Session;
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
            'profiles_id'  => self::spec('profiles_id', Profile::getTypeName(1), 'dropdown', 'Profile'),
            'entities_id'  => self::spec('entities_id', __('Entity'), 'dropdown', 'Entity'),
            'is_recursive' => self::spec('is_recursive', __('Child entities'), 'bool'),
        ];
    }

    public function apply(CommonDBTM $primary, array $values, Importer $ctx): string
    {
        if (empty($values['profiles_id'])) {
            throw new RowException(__('The profile is required', 'bulkinjection'));
        }
        $profileId = (int) $values['profiles_id'];
        $entityId  = (int) ($values['entities_id'] ?? $ctx->option('entities_id'));
        $recursive = (int) ($values['is_recursive'] ?? 0);

        if (!Profile_User::canCreate()) {
            throw new RowException(__('You are not allowed to manage authorizations', 'bulkinjection'));
        }
        if (!Session::haveAccessToEntity($entityId)) {
            throw new RowException(__('You have no access to this entity', 'bulkinjection'));
        }
        // Never grant a profile with more rights than the current user has (e.g. Super-Admin).
        if (!Profile::currentUserHaveMoreRightThan([$profileId])) {
            throw new RowException(__('You cannot grant a profile with more rights than yours', 'bulkinjection'));
        }

        return $this->upsert(Profile_User::class, [
            'users_id'    => $primary->getID(),
            'profiles_id' => $profileId,
            'entities_id' => $entityId,
        ], ['is_recursive' => $recursive], $ctx);
    }
}
