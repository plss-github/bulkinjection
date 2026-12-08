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
     * add() with the item-level rights check (entity, type-specific rules): add() itself checks nothing.
     * @return int id of the new row
     */
    protected function addChecked(CommonDBTM $obj, array $input, Importer $ctx): int
    {
        if (!$obj->can(-1, CREATE, $input)) {
            throw new RowException(sprintf(__('You are not allowed to change %s', 'bulkinjection'), $obj::getTypeName(1)));
        }
        $id = (int) $obj->add($input);
        if (!$id) {
            throw new RowException($ctx->drainMessages() ?: sprintf('%s: creation refused', $obj::class));
        }
        $ctx->drainMessages();
        return $id;
    }

    /** update() with the item-level rights check. $changes must not contain the id. */
    protected function updateChecked(CommonDBTM $obj, int $id, array $changes, Importer $ctx): void
    {
        $input = ['id' => $id] + $changes;
        if (!$obj->can($id, UPDATE, $input)) {
            throw new RowException(sprintf(__('You are not allowed to change %s', 'bulkinjection'), $obj::getTypeName(1)));
        }
        if (!$obj->update($input)) {
            throw new RowException($ctx->drainMessages() ?: sprintf('%s: update refused', $obj::class));
        }
        $ctx->drainMessages();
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
            $this->updateChecked($obj, (int) $row['id'], $changes, $ctx);
            return 'updated';
        }
        $this->addChecked($obj, $where + $input, $ctx);
        return 'created';
    }

    /** Link table row (A↔B): created only if missing. */
    protected function link(string $class, array $keys, Importer $ctx): string
    {
        return $this->upsert($class, $keys, [], $ctx);
    }
}
