<?php

namespace GlpiPlugin\Bulkinjection;

use CommonDBTM;

/**
 * Importable fields of an itemtype, derived from its table columns.
 * Labels come from the search options when one matches, so they read like the GLPI UI.
 *
 * Field shape: [name, label, kind, dropdown (itemtype|null), maxlen (int|null)]
 * kind: string|text|int|float|bool|date|datetime|dropdown
 */
final class FieldCatalog
{
    /** Columns never offered for import. */
    private const SKIP = [
        'id', 'date_mod', 'date_creation', 'is_deleted', 'is_template', 'template_name', 'is_dynamic',
        'entities_id', 'users_id_lastupdater', 'completename', 'level', 'ancestors_cache', 'sons_cache',
        'sw_ancestors_cache', 'is_recursive', 'notepad', 'locked', 'assets_assetdefinitions_id', 'custom_fields',
        // user secrets: never importable as raw columns
        'password', 'password_forget_token', 'password_forget_token_date', 'api_token', 'api_token_date',
        'cookie_token', 'cookie_token_date', 'personal_token', 'personal_token_date', 'user_dn', 'sync_field',
    ];

    /** User columns that control authentication or privileges: managed in GLPI, never through an import. */
    private const USER_SENSITIVE = [
        'password', 'authtype', 'auths_id', 'is_active', 'profiles_id', 'entities_id',
        'begin_date', 'end_date', 'is_deleted_ldap',
    ];

    /** @var array<string, array<string, array>> */
    private static array $cache = [];

    /** @return array<string, array{name:string,label:string,kind:string,dropdown:?string,maxlen:?int}> */
    public static function forItemtype(string $itemtype): array
    {
        global $DB;

        if (isset(self::$cache[$itemtype])) {
            return self::$cache[$itemtype];
        }

        /** @var CommonDBTM $item */
        $item   = new $itemtype();
        $table  = $item->getTable();
        $labels = self::labelsFromSearchOptions($item);
        $fields = [];

        foreach ($DB->listFields($table) as $col => $meta) {
            if (in_array($col, self::SKIP, true)) {
                continue;
            }
            $type     = strtolower((string) $meta['Type']);
            $dropdown = null;
            $maxlen   = null;

            if (preg_match('/^(\w+s_id)(_\w+)?$/', $col, $m) || $col === 'entities_id') {
                $dropdown = CustomAssets::dropdownClass($itemtype, $m[1] ?? $col) ?? self::dropdownFor($col, $m[1] ?? $col);
                if ($dropdown === null) {
                    continue; // polymorphic or unknown relation: handled by dedicated relations later
                }
                $kind = 'dropdown';
            } elseif (str_ends_with($col, 'items_id') || $col === 'itemtype') {
                continue;
            } elseif ($col === 'mac' || str_ends_with($col, '_mac')) {
                $kind = 'mac';
            } elseif ($col === 'email' || str_ends_with($col, '_email')) {
                $kind = 'email';
            } elseif (str_starts_with($type, 'tinyint(1)') || ($type === 'tinyint' && str_starts_with($col, 'is_'))) {
                $kind = 'bool';
            } elseif (preg_match('/^(int|bigint|smallint|tinyint|mediumint)/', $type)) {
                $kind = 'int';
            } elseif (preg_match('/^(decimal|float|double)/', $type)) {
                $kind = 'float';
            } elseif (str_starts_with($type, 'datetime') || str_starts_with($type, 'timestamp')) {
                $kind = 'datetime';
            } elseif (str_starts_with($type, 'date')) {
                $kind = 'date';
            } elseif (preg_match('/text/', $type)) {
                $kind = 'text';
            } else {
                $kind = 'string';
                if (preg_match('/\((\d+)\)/', $type, $m)) {
                    $maxlen = (int) $m[1];
                }
            }

            $fields[$col] = [
                'name'     => $col,
                'label'    => $labels[$col] ?? self::humanize($col),
                'kind'     => $kind,
                'dropdown' => $dropdown,
                'maxlen'   => $maxlen,
            ];
        }

        $fields += CustomAssets::customFields($itemtype);

        // Entity: always offered when the type is entity-aware (resolved by completename).
        // (Users are the exception: their entities_id is a default entity tied to their authorizations.)
        if ($item->isEntityAssign() && !($item instanceof \User)) {
            $fields['entities_id'] = [
                'name' => 'entities_id', 'label' => __('Entity'), 'kind' => 'dropdown',
                'dropdown' => 'Entity', 'maxlen' => null,
            ];
        }

        if ($item instanceof \User) {
            $fields = array_diff_key($fields, array_flip(self::USER_SENSITIVE));
        }

        uasort($fields, static fn($a, $b) => strcasecmp($a['label'], $b['label']));

        return self::$cache[$itemtype] = $fields;
    }

    private static function dropdownFor(string $col, string $base): ?string
    {
        // parent_id style columns of tree dropdowns point to the same class
        $class = getItemtypeForForeignKeyField($base);
        if ($class === 'UNKNOWN' || !class_exists($class) || !is_subclass_of($class, CommonDBTM::class)) {
            return null;
        }
        return $class;
    }

    /** @return array<string,string> column => label */
    private static function labelsFromSearchOptions(CommonDBTM $item): array
    {
        $table  = $item->getTable();
        $labels = [];
        foreach ($item->searchOptions() as $opt) {
            if (!is_array($opt) || !isset($opt['table'], $opt['field'], $opt['name']) || isset($opt['joinparams'])) {
                continue;
            }
            if ($opt['table'] === $table) {
                $labels[$opt['field']] ??= $opt['name'];
            } elseif (!empty($opt['linkfield'])) {
                $labels[$opt['linkfield']] ??= $opt['name'];
            } elseif (($opt['datatype'] ?? '') === 'dropdown') {
                $labels[getForeignKeyFieldForTable($opt['table'])] ??= $opt['name'];
            }
        }
        return $labels;
    }

    private static function humanize(string $col): string
    {
        return ucfirst(str_replace('_', ' ', preg_replace('/_id(_|$)/', '$1', $col)));
    }
}
