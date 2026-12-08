<?php

namespace GlpiPlugin\Bulkinjection\Related;

use CommonDBTM;
use GlpiPlugin\Bulkinjection\Importer;

/**
 * Something that hangs off the main item of a row (financial info, network port, software…).
 * It is offered in the "Tables" column of the mapping and applied after the main item is saved.
 */
interface RelatedInterface
{
    /** Stable identifier stored in the models (never change it). */
    public static function key(): string;

    public static function label(): string;

    public static function appliesTo(string $itemtype): bool;

    /**
     * Importable fields. Same shape as FieldCatalog: name => [name,label,kind,dropdown,maxlen].
     * @return array<string,array{name:string,label:string,kind:string,dropdown:?string,maxlen:?int}>
     */
    public function fields(string $itemtype): array;

    /**
     * @param array<string,mixed> $values already converted values, by field name
     * @return string short outcome for the log ("created", "updated", "unchanged"…)
     * @throws \GlpiPlugin\Bulkinjection\RowException when the data cannot be applied
     */
    public function apply(CommonDBTM $primary, array $values, Importer $ctx): string;
}
