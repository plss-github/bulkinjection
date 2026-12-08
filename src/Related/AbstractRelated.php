<?php

namespace GlpiPlugin\Bulkinjection\Related;

use CommonDBTM;
use GlpiPlugin\Bulkinjection\FieldCatalog;
use GlpiPlugin\Bulkinjection\Importer;
use GlpiPlugin\Bulkinjection\RowException;
use GlpiPlugin\Bulkinjection\Value;

abstract class AbstractRelated implements RelatedInterface
{
    /**
     * Subset (and order) of a class' generic fields.
     * @param string[] $only field names to keep
     */
    protected static function pick(string $class, array $only, array $labels = []): array
    {
        $all = FieldCatalog::forItemtype($class);
        $out = [];
        foreach ($only as $name) {
            if (isset($all[$name])) {
                $out[$name] = $all[$name];
                if (isset($labels[$name])) {
                    $out[$name]['label'] = $labels[$name];
                }
            }
        }
        return $out;
    }

    /** Hand-made field spec. */
    protected static function spec(string $name, string $label, string $kind = 'string', ?string $dropdown = null, ?int $maxlen = null): array
    {
        return ['name' => $name, 'label' => $label, 'kind' => $kind, 'dropdown' => $dropdown, 'maxlen' => $maxlen];
    }

    /**
     * Create or update ONE row of $class identified by $where (which also goes into the creation input).
     * @return 'created'|'updated'|'unchanged'
     */
    protected function upsert(string $class, array $where, array $input, Importer $ctx): string
    {
        /** @var CommonDBTM $obj */
        $obj   = new $class();
        $found = $obj->find($where, [], 1);
        if ($found) {
            $row = reset($found);
            $obj->getFromDB($row['id']);
            $changes = [];
            foreach ($input as $f => $v) {
                if (!Value::same($obj->fields[$f] ?? '', $v)) {
                    $changes[$f] = $v;
                }
            }
            if (!$changes) {
                return 'unchanged';
            }
            if (!$obj->update(['id' => $row['id']] + $changes)) {
                throw new RowException($ctx->drainMessages() ?: sprintf('%s: update refused', $class));
            }
            $ctx->drainMessages();
            return 'updated';
        }
        if (!$obj->add($where + $input)) {
            throw new RowException($ctx->drainMessages() ?: sprintf('%s: creation refused', $class));
        }
        $ctx->drainMessages();
        return 'created';
    }

    /** Link table row (A↔B): created only if missing. */
    protected function link(string $class, array $keys, Importer $ctx): string
    {
        return $this->upsert($class, $keys, [], $ctx);
    }
}
