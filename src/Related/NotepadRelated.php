<?php

namespace GlpiPlugin\Bulkinjection\Related;

use CommonDBTM;
use GlpiPlugin\Bulkinjection\Importer;
use Notepad;

final class NotepadRelated extends AbstractRelated
{
    private const EXTRA = ['Contact', 'Contract', 'Supplier', 'Budget', 'Software', 'Domain'];

    public static function key(): string
    {
        return 'notepad';
    }

    public static function label(): string
    {
        return _n('Note', 'Notes', 1);
    }

    public static function appliesTo(string $itemtype): bool
    {
        global $CFG_GLPI;
        return in_array($itemtype, array_merge($CFG_GLPI['asset_types'] ?? [], self::EXTRA), true);
    }

    public function fields(string $itemtype): array
    {
        return ['content' => self::spec('content', _n('Note', 'Notes', 1), 'text')];
    }

    public function apply(CommonDBTM $primary, array $values, Importer $ctx): string
    {
        return $this->upsert(Notepad::class, [
            'itemtype' => $primary::class, 'items_id' => $primary->getID(), 'content' => $values['content'],
        ], [], $ctx);
    }
}
