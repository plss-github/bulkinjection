<?php

namespace GlpiPlugin\Bulkinjection\Related;

use CommonDBTM;
use GlpiPlugin\Bulkinjection\Importer;
use GlpiPlugin\Bulkinjection\RowException;

/**
 * Fields of the More Fields plugin ("Tables" → More Fields). One importable field per active
 * definition that applies to the item type; the spreadsheet text is converted by the plugin's own API
 * (lists and GLPI items by name, several choices separated by "|", Yes/No…).
 */
final class MorefieldsRelated extends AbstractRelated
{
    private const API = '\\GlpiPlugin\\Morefields\\Api';

    public static function key(): string
    {
        return 'morefields';
    }

    public static function label(): string
    {
        return __('More Fields', 'bulkinjection');
    }

    public static function appliesTo(string $itemtype): bool
    {
        return class_exists(self::API) && (bool) (self::API)::getFields($itemtype);
    }

    public function fields(string $itemtype): array
    {
        $out = [];
        foreach ((self::API)::getFields($itemtype) as $id => $def) {
            $out['mf_' . $id] = self::spec('mf_' . $id, $def['label'], 'string');
        }
        return $out;
    }

    public function apply(CommonDBTM $primary, array $values, Importer $ctx): string
    {
        $answers = [];
        foreach ($values as $name => $raw) {
            $raw = trim((string) $raw);
            if ($raw === '' || !str_starts_with($name, 'mf_')) {
                continue; // an empty cell never erases a value
            }
            $id      = (int) substr($name, 3);
            $checked = (self::API)::convertImportValue($id, $raw);
            if ($checked['error'] !== null) {
                throw new RowException($checked['error']);
            }
            $answers[$id] = $checked['value'];
        }
        if (!$answers) {
            return __('nothing to save', 'bulkinjection');
        }
        $errors = (self::API)::setValues($primary, $answers);
        if ($errors) {
            throw new RowException(implode('; ', $errors));
        }
        return sprintf(__('%d saved', 'bulkinjection'), count($answers));
    }
}
