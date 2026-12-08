<?php

namespace GlpiPlugin\Bulkinjection;

use CommonDBTM;
use CommonDropdown;
use Dropdown;
use Entity;
use GlpiPlugin\Bulkinjection\Related\RelatedInterface;
use GlpiPlugin\Bulkinjection\Related\RelatedRegistry;
use Session;
use User;

/**
 * Turns one spreadsheet row into an add/update on a GLPI item plus its related records.
 *
 * options: itemtype, behavior, can_add_dropdown, overwrite_not_empty, replace_multiline, port_unicity,
 *          date_format, float_format, entities_id, defaults (list of table/field/value)
 * mapping: list of [index => column position, table => 'main'|related key, field, is_key]
 */
final class Importer
{
    public const OK      = 'ok';
    public const WARNING = 'warning';
    public const ERROR   = 'error';
    public const MAIN    = 'main';

    /** @var array<string,int> */
    private array $dropdownCache = [];
    private CommonDBTM $proto;
    /** @var array<string,bool> */
    private array $fieldCache = [];
    /** @var array<string, array<string,array>> table => field specs */
    private array $specs = [];

    public function __construct(private readonly array $options, private readonly array $mapping)
    {
        $type = $this->options['itemtype'];
        $this->proto = new $type();
        $this->specs[self::MAIN] = FieldCatalog::forItemtype($type);
        $tables = [];
        foreach (array_merge($this->mapping, $this->options['defaults'] ?? []) as $m) {
            $tables[$m['table'] ?? self::MAIN] = true;
        }
        foreach (array_keys($tables) as $t) {
            if ($t !== self::MAIN && ($h = RelatedRegistry::get($t)) && $h::appliesTo($type)) {
                $this->specs[$t] = $h->fields($type);
            }
        }
    }

    public function option(string $name): mixed
    {
        return $this->options[$name] ?? null;
    }

    /** Config problems detected before any row is touched. @return string[] */
    public function validateSetup(): array
    {
        $errors = [];
        $type   = $this->options['itemtype'];
        if (!Registry::isSupported($type)) {
            return [__('Unsupported item type', 'bulkinjection')];
        }
        if (!$type::canCreate() && $this->options['behavior'] !== Model::BEHAVIOR_UPDATE) {
            $errors[] = __('You are not allowed to create this item type', 'bulkinjection');
        }
        if (!$type::canUpdate() && $this->options['behavior'] !== Model::BEHAVIOR_ADD) {
            $errors[] = __('You are not allowed to update this item type', 'bulkinjection');
        }
        if (!$this->mapping) {
            $errors[] = __('No column is mapped', 'bulkinjection');
        }
        $keys = array_filter($this->mapping, static fn($m) => !empty($m['is_key']));
        if (!$keys) {
            $errors[] = __('Choose at least one link field to find existing items', 'bulkinjection');
        }
        $seen = [];
        foreach (array_merge($this->mapping, $this->options['defaults'] ?? []) as $m) {
            $table = $m['table'] ?? self::MAIN;
            if (!isset($this->specs[$table][$m['field']])) {
                $errors[] = sprintf(__('Unknown field: %s', 'bulkinjection'), $table . '.' . $m['field']);
            }
            if (!empty($m['is_key']) && $table !== self::MAIN) {
                $errors[] = sprintf(__('Only fields of the main table can be link fields (%s)', 'bulkinjection'), $m['field']);
            }
        }
        foreach ($this->mapping as $m) {
            $k = ($m['table'] ?? self::MAIN) . '.' . $m['field'];
            if (isset($seen[$k])) {
                $errors[] = sprintf(__('Field mapped twice: %s', 'bulkinjection'), $k);
            }
            $seen[$k] = true;
        }
        return $errors;
    }

    /**
     * @param list<string> $row
     * @return array{status:string, action:string, message:string, items_id:int}
     */
    public function importRow(array $row): array
    {
        $type   = $this->options['itemtype'];
        $entity = (int) $this->options['entities_id'];

        try {
            // 1. Convert every non-empty mapped cell, then fill gaps with the model's fixed values.
            $main    = [];
            $related = [];
            $keys    = [];
            foreach ($this->mapping as $m) {
                $raw = trim((string) ($row[$m['index']] ?? ''));
                if ($raw === '') {
                    continue;
                }
                $table = $m['table'] ?? self::MAIN;
                $isKey = !empty($m['is_key']);
                if (!isset($this->specs[$table][$m['field']])) {
                    throw new RowException(sprintf(__('Unknown field: %s', 'bulkinjection'), $table . '.' . $m['field']));
                }
                $val   = $this->convert($this->specs[$table][$m['field']], $raw, $entity, !$isKey);
                if ($table === self::MAIN) {
                    $main[$m['field']] = $val;
                    if ($isKey) {
                        $keys[$m['field']] = $val;
                    }
                } else {
                    $related[$table][$m['field']] = $val;
                }
            }
            if (!$main && !$related) {
                return $this->result(self::WARNING, 'skipped', __('Empty row', 'bulkinjection'));
            }
            foreach ($this->options['defaults'] ?? [] as $d) {
                $table = $d['table'] ?? self::MAIN;
                $has   = $table === self::MAIN ? isset($main[$d['field']]) : isset($related[$table][$d['field']]);
                if ($has || (string) $d['value'] === '') {
                    continue;
                }
                if (!isset($this->specs[$table][$d['field']])) {
                    throw new RowException(sprintf(__('Unknown field: %s', 'bulkinjection'), $table . '.' . $d['field']));
                }
                $val = $this->convert($this->specs[$table][$d['field']], (string) $d['value'], $entity, true);
                if ($table === self::MAIN) {
                    $main[$d['field']] = $val;
                } else {
                    $related[$table][$d['field']] = $val;
                }
            }
            if (!$main) {
                return $this->result(self::ERROR, 'skipped', __('No value for the main item', 'bulkinjection'));
            }
            $wantedKeys = count(array_filter($this->mapping, static fn($m) => !empty($m['is_key'])));
            if (count($keys) !== $wantedKeys) {
                return $this->result(self::ERROR, 'skipped', __('Key column is empty', 'bulkinjection'));
            }

            // 2. Entity of the item.
            $scoped = $this->isEntityScoped();
            if ($scoped) {
                $main['entities_id'] ??= $entity;
                if (!Session::haveAccessToEntity((int) $main['entities_id'])) {
                    return $this->result(self::ERROR, 'skipped', __('You have no access to this entity', 'bulkinjection'));
                }
            } elseif ($type === Entity::class) {
                $main['entities_id'] ??= $entity; // parent entity
                if (!Session::haveAccessToEntity((int) $main['entities_id'])) {
                    return $this->result(self::ERROR, 'skipped', __('You have no access to this entity', 'bulkinjection'));
                }
            }

            // 3. Existing item?
            $found = $keys ? $this->find($keys, (int) ($main['entities_id'] ?? $entity), $scoped) : [];
            if (count($found) > 1) {
                return $this->result(self::ERROR, 'skipped', sprintf(__('%d items match the key columns', 'bulkinjection'), count($found)));
            }
            $behavior = $this->options['behavior'];
            if ($found && $behavior === Model::BEHAVIOR_ADD) {
                return $this->result(self::WARNING, 'skipped', __('Already exists (add-only model)', 'bulkinjection'), (int) $found[0]);
            }
            if (!$found && $behavior === Model::BEHAVIOR_UPDATE) {
                return $this->result(self::WARNING, 'skipped', __('Not found (update-only model)', 'bulkinjection'));
            }

            // 4. Main item, then what hangs off it.
            $res = $found ? $this->update((int) $found[0], $main, $keys) : $this->add($main);
            if ($res['status'] === self::ERROR || !$res['items_id'] || !$related) {
                return $res;
            }
            return $this->applyRelated($res, $related);
        } catch (RowException $e) {
            return $this->result(self::ERROR, 'error', $e->getMessage());
        } catch (\Throwable $e) {
            return $this->result(self::ERROR, 'error', self::internalError($e));
        }
    }

    private function applyRelated(array $res, array $related): array
    {
        $item = new ($this->options['itemtype'])();
        $item->getFromDB($res['items_id']);
        $notes = [];
        $bad   = false;
        foreach ($related as $key => $values) {
            /** @var RelatedInterface $handler */
            $handler = RelatedRegistry::get($key);
            try {
                $notes[] = $handler::label() . ': ' . $handler->apply($item, $values, $this);
            } catch (RowException $e) {
                $notes[] = $handler::label() . ' — ' . $e->getMessage();
                $bad = true;
            } catch (\Throwable $e) {
                $notes[] = $handler::label() . ' — ' . self::internalError($e);
                $bad = true;
            }
        }
        $res['message'] = trim($res['message'] . ' ' . implode(' | ', $notes));
        if ($bad && $res['status'] === self::OK) {
            $res['status'] = self::WARNING; // the main item is saved, something around it is not
        }
        return $res;
    }

    private function add(array $input): array
    {
        $item  = new ($this->options['itemtype'])();
        // add() does not check rights: do it per item (entity access, type-specific rules).
        if (!$item->can(-1, CREATE, $input)) {
            return $this->result(self::ERROR, 'error', __('You are not allowed to create this item type', 'bulkinjection'));
        }
        $id = $item->add($input);
        if (!$id) {
            return $this->result(self::ERROR, 'error', $this->drainMessages() ?: __('GLPI refused the creation', 'bulkinjection'));
        }
        $msg = $this->drainMessages();
        return $this->result($msg ? self::WARNING : self::OK, 'created', $msg, (int) $id);
    }

    private function update(int $id, array $input, array $keys): array
    {
        $item = new ($this->options['itemtype'])();
        // update() does not check rights. can() loads the item and applies canUpdateItem()
        // (User: entities of the target's profiles; Entity: access to that entity).
        if (!$item->can($id, UPDATE)) {
            return $this->result(self::ERROR, 'error', __('You are not allowed to update this item', 'bulkinjection'), $id);
        }

        $changes = [];
        foreach ($input as $field => $value) {
            if (array_key_exists($field, $keys)) {
                continue; // matched on it, nothing to change
            }
            $current = $item->fields[$field] ?? null;
            $filled  = $current !== null && $current !== '' && $current !== '0' && $current !== 0;
            if (!$this->options['overwrite_not_empty'] && $filled) {
                continue;
            }
            $kind = $this->specs[self::MAIN][$field]['kind'] ?? 'string';
            if ($kind === 'text' && $filled && empty($this->options['replace_multiline'])) {
                if (str_contains((string) $current, (string) $value)) {
                    continue;
                }
                $value = $current . "\n" . $value; // append instead of replace
            }
            if (!Value::same($current, $value)) {
                $changes[$field] = $value;
            }
        }
        if (!$changes) {
            return $this->result(self::OK, 'unchanged', __('Nothing to change', 'bulkinjection'), $id);
        }
        $before        = $item->fields;
        $changes['id'] = $id;
        if (!$item->can($id, UPDATE, $changes)) {
            return $this->result(self::ERROR, 'error', __('You are not allowed to update this item', 'bulkinjection'), $id);
        }
        if (!$item->update($changes)) {
            return $this->result(self::ERROR, 'error', $this->drainMessages() ?: __('GLPI refused the update', 'bulkinjection'), $id);
        }
        $msg = $this->drainMessages();
        // GLPI may silently drop fields the user has no right on: report what really happened.
        $item->getFromDB($id);
        $applied = array_filter(
            array_keys($changes),
            fn($f) => $f !== 'id' && !Value::same($before[$f] ?? null, $item->fields[$f] ?? null),
        );
        if (!$applied) {
            return $this->result($msg ? self::WARNING : self::OK, 'unchanged', $msg ?: __('Nothing to change', 'bulkinjection'), $id);
        }
        return $this->result($msg ? self::WARNING : self::OK, 'updated', $msg, $id);
    }

    /** Types whose entities_id really means "the entity the item belongs to". */
    private function isEntityScoped(): bool
    {
        return $this->proto->isEntityAssign()
            && !($this->proto instanceof User)
            && !($this->proto instanceof Entity);
    }

    /** @return int[] */
    private function find(array $keys, int $entity, bool $scoped): array
    {
        global $DB;

        $table = $this->proto->getTable();
        $where = [];
        foreach ($keys as $field => $value) {
            $where[$table . '.' . $field] = $value;
        }
        if (($def = CustomAssets::definitionId($this->options['itemtype'])) !== null) {
            $where[$table . '.assets_assetdefinitions_id'] = $def; // custom assets share one table
        }
        if ($this->proto->maybeDeleted()) {
            $where[$table . '.is_deleted'] = 0;
        }
        if ($this->proto->maybeTemplate()) {
            $where[$table . '.is_template'] = 0;
        }
        if ($scoped) {
            $where += getEntitiesRestrictCriteria($table, 'entities_id', $entity, $this->proto->maybeRecursive());
        }
        $ids = [];
        foreach ($DB->request(['SELECT' => $table . '.id', 'FROM' => $table, 'WHERE' => $where, 'LIMIT' => 3]) as $r) {
            $ids[] = (int) $r['id'];
        }
        return $ids;
    }

    // ---------------------------------------------------------------- conversion

    private function convert(array $f, string $raw, int $entity, bool $create): string|int|float
    {
        $label = $f['label'];
        switch ($f['kind']) {
            case 'int':
                $n = str_replace([' ', '.', ','], '', $raw);
                if (!preg_match('/^-?\d+$/', $n)) {
                    throw new RowException(sprintf(__('%1$s: "%2$s" is not an integer', 'bulkinjection'), $label, $raw));
                }
                return (int) $n;
            case 'float':
                return $this->parseFloat($label, $raw);
            case 'bool':
                return $this->parseBool($label, $raw);
            case 'date':
            case 'datetime':
                return $this->parseDate($label, $raw, $f['kind'] === 'datetime');
            case 'mac':
                $hex = preg_replace('/[^0-9a-f]/', '', strtolower($raw));
                if (strlen($hex) !== 12) {
                    throw new RowException(sprintf(__('%1$s: "%2$s" is not a MAC address', 'bulkinjection'), $label, $raw));
                }
                return implode(':', str_split($hex, 2));
            case 'ip':
                if (!filter_var($raw, FILTER_VALIDATE_IP)) {
                    throw new RowException(sprintf(__('%1$s: "%2$s" is not an IP address', 'bulkinjection'), $label, $raw));
                }
                return $raw;
            case 'email':
                if (!filter_var($raw, FILTER_VALIDATE_EMAIL)) {
                    throw new RowException(sprintf(__('%1$s: "%2$s" is not an email address', 'bulkinjection'), $label, $raw));
                }
                return $raw;
            case 'dropdown':
                return $this->resolve($f['dropdown'], $raw, $entity, $create && !empty($this->options['can_add_dropdown']), $label);
            default:
                if ($f['maxlen'] && mb_strlen($raw) > $f['maxlen']) {
                    throw new RowException(sprintf(__('%1$s: value is longer than %2$d characters', 'bulkinjection'), $label, $f['maxlen']));
                }
                return $raw;
        }
    }

    private function parseFloat(string $label, string $raw): float
    {
        $s = str_replace([' ', "\u{00A0}"], '', $raw);
        $mode = $this->options['float_format'] ?? 'auto';
        if ($mode === 'auto') {
            $lc = strrpos($s, ',');
            $ld = strrpos($s, '.');
            $mode = ($lc !== false && ($ld === false || $lc > $ld)) ? 'comma' : 'dot';
        }
        $s = $mode === 'comma' ? str_replace(',', '.', str_replace('.', '', $s)) : str_replace(',', '', $s);
        if (!is_numeric($s)) {
            throw new RowException(sprintf(__('%1$s: "%2$s" is not a number', 'bulkinjection'), $label, $raw));
        }
        return (float) $s;
    }

    private function parseBool(string $label, string $raw): int
    {
        $v = mb_strtolower($raw);
        if (in_array($v, ['1', 'yes', 'y', 'true', 'sim', 's', 'x', 'oui'], true)) {
            return 1;
        }
        if (in_array($v, ['0', 'no', 'n', 'false', 'nao', 'não', 'non'], true)) {
            return 0;
        }
        throw new RowException(sprintf(__('%1$s: "%2$s" is not yes/no', 'bulkinjection'), $label, $raw));
    }

    private function parseDate(string $label, string $raw, bool $withTime): string
    {
        $time = '00:00:00';
        if (preg_match('/^(.*?)[ T](\d{1,2}:\d{2}(?::\d{2})?)$/', $raw, $m)) {
            $raw  = trim($m[1]);
            $time = strlen($m[2]) === 5 ? $m[2] . ':00' : $m[2];
        }
        if (!preg_match('/^(\d{1,4})[-\/.](\d{1,2})[-\/.](\d{1,4})$/', $raw, $m)) {
            throw new RowException(sprintf(__('%1$s: "%2$s" is not a valid date', 'bulkinjection'), $label, $raw));
        }
        // ISO input always wins, whatever the configured format.
        $fmt = strlen($m[1]) === 4 ? 'Y-m-d' : ($this->options['date_format'] ?? 'Y-m-d');
        [$y, $mo, $d] = match ($fmt) {
            'd-m-Y' => [$m[3], $m[2], $m[1]],
            'm-d-Y' => [$m[3], $m[1], $m[2]],
            default => [$m[1], $m[2], $m[3]],
        };
        if (!checkdate((int) $mo, (int) $d, (int) $y)) {
            throw new RowException(sprintf(__('%1$s: "%2$s" is not a valid date', 'bulkinjection'), $label, $raw));
        }
        $date = sprintf('%04d-%02d-%02d', $y, $mo, $d);
        return $withTime ? "$date $time" : $date;
    }

    /** Id of the $class item called $raw (created when allowed). Throws when it does not exist. */
    public function resolve(string $class, string $raw, int $entity, bool $create, string $label): int
    {
        $cacheKey = "$class|$entity|" . mb_strtolower($raw);
        if (isset($this->dropdownCache[$cacheKey])) {
            return $this->dropdownCache[$cacheKey];
        }

        $id = $class === User::class ? $this->findUser($raw) : $this->findByName($class, $raw, $entity);

        $why = '';
        if ($id === null && $create) {
            $id = $this->createMissing($class, $raw, $entity, $why);
        }
        if ($id === null) { // note: the root entity has id 0
            throw new RowException(sprintf(
                __('%1$s: "%2$s" not found in %3$s', 'bulkinjection'),
                $label,
                $raw,
                $class::getTypeName(1),
            ) . ($why !== '' ? ' — ' . $why : ''));
        }
        return $this->dropdownCache[$cacheKey] = $id;
    }

    /**
     * Create the missing referenced item. Dropdowns go through GLPI's own import (trees, "A > B");
     * any other type with a name (supplier, contract, user, group, budget…) is created with just
     * its name, in the import entity, when the user has the right to create it.
     * The entity is never created: its hierarchy needs a deliberate choice.
     */
    private function createMissing(string $class, string $raw, int $entity, string &$why): ?int
    {
        global $DB;

        if ($class === Entity::class) {
            return null;
        }
        if (!$class::canCreate()) {
            $why = __('you are not allowed to create it', 'bulkinjection');
            return null;
        }
        if (is_subclass_of($class, CommonDropdown::class)) {
            $id = (int) Dropdown::importExternal($class, $raw, $entity);
            $this->drainMessages();
            return $id ?: null;
        }
        /** @var CommonDBTM $item */
        $item = new $class();
        if (!$this->hasField($item->getTable(), 'name')) {
            return null;
        }
        $input = ['name' => $raw];
        if ($class === User::class) {
            if (filter_var($raw, FILTER_VALIDATE_EMAIL)) {
                $input['_useremails'] = [-1 => $raw];
            }
        } elseif ($item->isEntityAssign()) {
            $input['entities_id']  = $entity;
            $input['is_recursive'] = 1;
        }
        if (!$item->can(-1, CREATE, $input)) {
            $why = __('you are not allowed to create it', 'bulkinjection');
            return null;
        }
        $id = (int) $item->add($input);
        $msg = $this->drainMessages();
        if (!$id) {
            $why = $msg !== '' ? sprintf(__('it could not be created: %s', 'bulkinjection'), $msg) : __('it could not be created', 'bulkinjection');
        }
        return $id ?: null;
    }

    private function hasField(string $table, string $field): bool
    {
        global $DB;

        return $this->fieldCache["$table.$field"] ??= $DB->fieldExists($table, $field);
    }

    private function findUser(string $raw): ?int
    {
        global $DB;

        $id = (int) User::getIdByName($raw);
        if ($id) {
            return $id;
        }
        if (str_contains($raw, '@')) {
            foreach ($DB->request([
                'SELECT' => 'users_id', 'FROM' => 'glpi_useremails', 'WHERE' => ['email' => $raw], 'LIMIT' => 1,
            ]) as $r) {
                return (int) $r['users_id'];
            }
        }
        return null;
    }

    private function findByName(string $class, string $raw, int $entity): ?int
    {
        global $DB;

        /** @var CommonDBTM $item */
        $item  = new $class();
        $table = $item->getTable();
        $col   = $this->hasField($table, 'completename') && str_contains($raw, '>') ? 'completename' : 'name';
        if ($col === 'name' && !$this->hasField($table, 'name')) {
            return null;
        }
        $where = [];
        if (($def = CustomAssets::definitionId($class)) !== null) {
            $where[$table . '.assets_assetdefinitions_id'] = $def; // custom asset types/models
        }
        $where += [$table . '.' . $col => $col === 'completename' ? preg_replace('/\s*>\s*/', ' > ', $raw) : $raw];
        if ($item instanceof Entity) {
            $where += getEntitiesRestrictCriteria($table, 'id', $entity, true); // an entity is scoped by its own id
        } elseif ($item->isEntityAssign() && !($item instanceof User)) {
            $where += getEntitiesRestrictCriteria($table, 'entities_id', $entity, true);
        }
        foreach ($DB->request(['SELECT' => $table . '.id', 'FROM' => $table, 'WHERE' => $where, 'LIMIT' => 1]) as $r) {
            return (int) $r['id'];
        }
        return null;
    }

    // ------------------------------------------------------------------- helpers

    /** Collect and clear the GLPI flash messages produced by add()/update(). */
    public function drainMessages(): string
    {
        $out = [];
        foreach ($_SESSION['MESSAGE_AFTER_REDIRECT'] ?? [] as $msgs) {
            foreach ((array) $msgs as $m) {
                $out[] = trim(strip_tags(html_entity_decode((string) $m)));
            }
        }
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        return implode(' | ', array_filter($out));
    }

    /** Unexpected failure: details go to the GLPI log, the user only gets a generic message. */
    private static function internalError(\Throwable $e): string
    {
        \Toolbox::logInFile('bulkinjection', get_class($e) . ': ' . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n");
        return __('Unexpected error (see the bulkinjection log)', 'bulkinjection');
    }

    private function result(string $status, string $action, string $message = '', int $id = 0): array
    {
        return ['status' => $status, 'action' => $action, 'message' => $message, 'items_id' => $id];
    }
}
