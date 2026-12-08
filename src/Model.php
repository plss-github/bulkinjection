<?php

namespace GlpiPlugin\Bulkinjection;

use CommonDBTM;
use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Bulkinjection\Reader\ReaderFactory;
use GlpiPlugin\Bulkinjection\Related\NetworkPortRelated;
use GlpiPlugin\Bulkinjection\Related\RelatedRegistry;
use Session;

/**
 * An import model (same idea as Data Injection): target type, behaviour, and the column
 * mapping of a sample file. A model must be validated before it can be used to import.
 */
class Model extends CommonDBTM
{
    public static $rightname = 'plugin_bulkinjection_model';
    public $dohistory        = false;

    public const BEHAVIOR_ADD_UPDATE = 'add_update';
    public const BEHAVIOR_ADD        = 'add';
    public const BEHAVIOR_UPDATE     = 'update';

    public const STEP_INITIAL = 1; // no sample file yet
    public const STEP_MAPPING = 2; // headers known, mapping being edited
    public const STEP_READY   = 3; // validated, usable on the import screen

    public const TAB_MAPPING    = 1;
    public const TAB_INFOS      = 2;
    public const TAB_VALIDATION = 3;

    public static function getTypeName($nb = 0): string
    {
        return _n('Import model', 'Import models', $nb, 'bulkinjection');
    }

    public static function getIcon(): string
    {
        return 'ti ti-file-spreadsheet';
    }

    public static function getFormURL($full = true): string
    {
        return Url::front('model.form.php');
    }

    public static function getSearchURL($full = true): string
    {
        return Url::front('model.php');
    }

    public static function getBehaviors(): array
    {
        return [
            self::BEHAVIOR_ADD_UPDATE => __('Add new and update existing', 'bulkinjection'),
            self::BEHAVIOR_ADD        => __('Only add new items', 'bulkinjection'),
            self::BEHAVIOR_UPDATE     => __('Only update existing items', 'bulkinjection'),
        ];
    }

    public static function getDateFormats(): array
    {
        return [
            'Y-m-d' => 'YYYY-MM-DD',
            'd-m-Y' => 'DD-MM-YYYY',
            'm-d-Y' => 'MM-DD-YYYY',
        ];
    }

    public static function getFloatFormats(): array
    {
        return [
            'auto'  => __('Automatic', 'bulkinjection'),
            'dot'   => '1,234.56',
            'comma' => '1.234,56',
        ];
    }

    public static function getStatuses(): array
    {
        return [
            self::STEP_INITIAL => __('Model under construction: no file defined', 'bulkinjection'),
            self::STEP_MAPPING => __('Model under construction: mapping to validate', 'bulkinjection'),
            self::STEP_READY   => __('Model ready to use', 'bulkinjection'),
        ];
    }

    /** Import behaviour as the single string the Importer understands. */
    public function behavior(): string
    {
        $add = (bool) $this->fields['behavior_add'];
        $upd = (bool) $this->fields['behavior_update'];
        return match (true) {
            $add && $upd => self::BEHAVIOR_ADD_UPDATE,
            $add         => self::BEHAVIOR_ADD,
            default      => self::BEHAVIOR_UPDATE,
        };
    }

    /** Ready models the current user can import with (entity-restricted). @return array<int,string> */
    public static function getReadyModels(): array
    {
        $table = self::getTable();
        $out   = [];
        foreach ((new self())->find([
            'step' => self::STEP_READY,
            'OR'   => ['is_private' => 0, 'users_id' => Session::getLoginUserID()],
        ] + getEntitiesRestrictCriteria($table, 'entities_id', $_SESSION['glpiactiveentities'] ?? [], true), ['name']) as $id => $row) {
            $out[$id] = $row['name'];
        }
        return $out;
    }

    // ------------------------------------------------------------------ mapping

    /** @return list<array{header:string, table:string, field:string, is_key:bool}> position = column rank */
    public function getMapping(): array
    {
        $decoded = json_decode((string) ($this->fields['mapping'] ?? ''), true);
        if (!is_array($decoded)) {
            return [];
        }
        return array_map(static fn($m) => $m + ['table' => Importer::MAIN, 'is_key' => false], array_values($decoded));
    }

    /** Mapping in the shape Importer expects. */
    public function getImporterMapping(): array
    {
        $out = [];
        foreach ($this->getMapping() as $rank => $m) {
            if ($m['field'] !== '') {
                $out[] = ['index' => $rank, 'table' => $m['table'], 'field' => $m['field'], 'is_key' => !empty($m['is_key'])];
            }
        }
        return $out;
    }

    public function setMapping(array $mapping, int $step): bool
    {
        return $this->update([
            'id'      => $this->getID(),
            'mapping' => json_encode(array_values($mapping), JSON_UNESCAPED_UNICODE),
            'step'    => $step,
        ]);
    }

    /**
     * Mapping proposed for a sample file: one entry per column, fields guessed from the header.
     * @param list<string> $headers
     * @param list<string> $first first data row (shown as an example in the mapping tab)
     */
    public static function mappingFromFile(array $headers, array $first, string $type): array
    {
        $suggest = Mapper::suggest($headers, FieldCatalog::forItemtype($type));
        $mapping = [];
        foreach ($headers as $i => $h) {
            $mapping[] = [
                'header' => $h, 'table' => 'main', 'field' => $suggest[$i]['field'], 'is_key' => $suggest[$i]['is_key'],
                'sample' => mb_substr((string) ($first[$i] ?? ''), 0, 80),
            ];
        }
        return $mapping;
    }

    /** The mapping tab's form applied to the current mapping; only known tables/fields are kept. */
    public static function mappingFromPost(array $mapping, array $catalogs, array $post): array
    {
        foreach ($mapping as $i => &$m) {
            $table = (string) ($post['table'][$i] ?? '');
            $field = (string) ($post['field'][$i] ?? '');
            $on    = isset($catalogs[$table]['fields'][$field]);
            $m['table']  = $on ? $table : 'main'; // ('sample' stays as it was)
            $m['field']  = $on ? $field : '';
            $m['is_key'] = $on && $table === 'main' && !empty($post['is_key'][$i]);
        }
        unset($m);
        return $mapping;
    }

    /** The "additional information" form as the list of fixed values. */
    public static function infosFromPost(array $catalogs, array $post): array
    {
        $infos = [];
        foreach ($post['info_field'] ?? [] as $i => $field) {
            $table = (string) ($post['info_table'][$i] ?? '');
            $value = trim((string) ($post['info_value'][$i] ?? ''));
            if (!empty($post['info_delete'][$i]) || $value === '' || !isset($catalogs[$table]['fields'][$field])) {
                continue;
            }
            $infos[] = ['table' => $table, 'field' => (string) $field, 'value' => $value];
        }
        return $infos;
    }

    /** Fixed values applied to every row (the "Additional information" tab). @return list<array{table:string,field:string,value:string}> */
    public function getInfos(): array
    {
        $decoded = json_decode((string) ($this->fields['infos'] ?? ''), true);
        return is_array($decoded) ? array_values($decoded) : [];
    }

    /**
     * Tables the mapping can target for this model's type, with their fields.
     * @return array<string, array{label:string, fields:array<string,array>}> 'main' first, then related handlers
     */
    public function getCatalogs(): array
    {
        $type = (string) $this->fields['itemtype'];
        if (!$type || !Registry::isSupported($type)) {
            return [];
        }
        $out = [Importer::MAIN => ['label' => Registry::label($type), 'fields' => FieldCatalog::forItemtype($type)]];
        foreach (RelatedRegistry::forItemtype($type) as $key => $handler) {
            $out[$key] = ['label' => $handler::label(), 'fields' => $handler->fields($type)];
        }
        return $out;
    }

    /** Options in the shape Importer expects (entity is filled in at import time). */
    public function getImporterOptions(): array
    {
        return [
            'itemtype'            => $this->fields['itemtype'],
            'behavior'            => $this->behavior(),
            'can_add_dropdown'    => (int) $this->fields['can_add_dropdown'],
            'overwrite_not_empty' => (int) $this->fields['overwrite_not_empty'],
            'replace_multiline'   => (int) $this->fields['replace_multiline'],
            'port_unicity'        => $this->fields['port_unicity'],
            'date_format'         => $this->fields['date_format'],
            'float_format'        => $this->fields['float_format'],
            'defaults'            => $this->getInfos(),
            'entities_id'         => (int) ($_SESSION['glpiactive_entity'] ?? 0),
        ];
    }

    /**
     * What must be true for the model to be validated, as a checklist for the Validation tab.
     * @return list<array{ok:bool, label:string}>
     */
    public function validationChecklist(): array
    {
        $map    = $this->getImporterMapping();
        $keys   = array_filter($map, static fn($m) => $m['is_key']);
        $list   = [
            ['ok' => (bool) $this->getMapping(), 'label' => __('A sample file defines the columns', 'bulkinjection')],
            ['ok' => (bool) $map, 'label' => __('At least one column is mapped', 'bulkinjection')],
            ['ok' => (bool) ($this->fields['behavior_add'] || $this->fields['behavior_update']),
                'label' => __('Lines creation or lines update is allowed', 'bulkinjection')],
            ['ok' => (bool) $keys,
                'label' => __('A link field finds the existing items', 'bulkinjection')],
        ];
        // anything else the importer rejects (unknown field, link field on a related table…)
        $known = [
            __('No column is mapped', 'bulkinjection'),
            __('Allow at least lines creation or lines update', 'bulkinjection'),
            __('Choose at least one link field to find existing items', 'bulkinjection'),
        ];
        foreach (array_diff($this->validationProblems(), $known) as $problem) {
            $list[] = ['ok' => false, 'label' => $problem];
        }
        return $list;
    }

    /** @return string[] reasons why the model cannot be validated yet */
    public function validationProblems(): array
    {
        if (!$this->getImporterMapping()) {
            return [__('No column is mapped', 'bulkinjection')];
        }
        if (!$this->fields['behavior_add'] && !$this->fields['behavior_update']) {
            return [__('Allow at least lines creation or lines update', 'bulkinjection')];
        }
        return (new Importer($this->getImporterOptions(), $this->getImporterMapping()))->validateSetup();
    }

    // ------------------------------------------------------------------ input

    public function prepareInputForAdd($input)
    {
        $input['users_id'] = Session::getLoginUserID();
        return $this->checkInput($input);
    }

    /** A private model belongs to its owner alone: nobody else views, edits or deletes it. */
    private function isForeignPrivate(): bool
    {
        return (bool) ($this->fields['is_private'] ?? 0)
            && (int) ($this->fields['users_id'] ?? 0) !== (int) Session::getLoginUserID();
    }

    public function canViewItem(): bool
    {
        return !$this->isForeignPrivate() && parent::canViewItem();
    }

    public function canUpdateItem(): bool
    {
        return !$this->isForeignPrivate() && parent::canUpdateItem();
    }

    public function canPurgeItem(): bool
    {
        return !$this->isForeignPrivate() && parent::canPurgeItem();
    }

    public function prepareInputForUpdate($input)
    {
        unset($input['users_id']); // ownership is set at creation only
        if ((int) ($this->fields['users_id'] ?? 0) !== (int) Session::getLoginUserID()) {
            unset($input['is_private']); // only the owner can make a model private
        }
        // Once a file is mapped the type of data cannot change (same rule as Data Injection).
        if (isset($input['itemtype']) && ($this->fields['step'] ?? 1) > self::STEP_INITIAL) {
            unset($input['itemtype']);
        }
        return $this->checkInput($input);
    }

    private function checkInput(array $input): array|false
    {
        // can() does not look at a NEW entity: nobody may put a model where they have no access.
        if (isset($input['entities_id']) && !Session::haveAccessToEntity((int) $input['entities_id'])) {
            Session::addMessageAfterRedirect(__('You have no access to this entity', 'bulkinjection'), false, ERROR);
            return false;
        }
        if (isset($input['itemtype']) && !Registry::isSupported($input['itemtype'])) {
            Session::addMessageAfterRedirect(__('Unsupported item type', 'bulkinjection'), false, ERROR);
            return false;
        }
        return $input;
    }

    // ------------------------------------------------------------------ UI

    public function defineTabs($options = [])
    {
        $ong = [];
        $this->addDefaultFormTab($ong);
        $this->addStandardTab(self::class, $ong, $options);
        return $ong;
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof self && !$item->isNewItem()) {
            return [
                self::TAB_MAPPING    => self::createTabEntry(__('Mapping', 'bulkinjection'), 0, null, 'ti ti-arrows-shuffle'),
                self::TAB_INFOS      => self::createTabEntry(__('Additional information', 'bulkinjection'), 0, null, 'ti ti-list-details'),
                self::TAB_VALIDATION => self::createTabEntry(__('Validation', 'bulkinjection'), 0, null, 'ti ti-circle-check'),
            ];
        }
        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof self) {
            return false;
        }
        match ((int) $tabnum) {
            self::TAB_MAPPING    => $item->showMapping(),
            self::TAB_INFOS      => $item->showInfos(),
            self::TAB_VALIDATION => $item->showValidation(),
            default              => null,
        };
        return true;
    }

    public function showForm($ID, array $options = []): bool
    {
        $this->initForm($ID, $options);
        TemplateRenderer::getInstance()->display('@bulkinjection/model.form.html.twig', [
            'item'       => $this,
            'params'     => $options,
            'type_name'  => self::getTypeName(1),
            'status'     => self::getStatuses()[$this->fields['step'] ?? 1] ?? '',
            'locked'     => ($this->fields['step'] ?? 1) > self::STEP_INITIAL,
            'type_label' => Registry::label((string) ($this->fields['itemtype'] ?? '')),
            'itemtypes'  => Registry::grouped(),
            'dates'      => self::getDateFormats(),
            'floats'     => self::getFloatFormats(),
            'delimiters' => [';' => ';', ',' => ',', "\t" => 'TAB', '|' => '|'],
            'unicity'    => NetworkPortRelated::unicityLabels(),
        ]);
        return true;
    }

    private function showMapping(): void
    {
        $canedit  = $this->canUpdateItem();
        $mapping  = $this->getMapping();
        $catalogs = $this->getCatalogs();
        $twig     = TemplateRenderer::getInstance();

        if (!$mapping) {
            $twig->display('@bulkinjection/model_file.html.twig', [
                'model_id'  => $this->getID(),
                'url'       => self::getFormURL(),
                'canedit'   => $canedit,
                'encodings' => ReaderFactory::encodings(),
                'formats'   => implode(', ', array_map('strtoupper', ReaderFactory::EXTENSIONS)),
            ]);
            return;
        }
        $twig->display('@bulkinjection/model_mapping.html.twig', [
            'model_id'      => $this->getID(),
            'url'           => self::getFormURL(),
            'canedit'       => $canedit && $this->fields['step'] < self::STEP_READY,
            'locked'        => $this->fields['step'] >= self::STEP_READY,
            'mapping'       => $mapping,
            'catalogs'      => $catalogs,
            'catalogs_json' => json_encode(self::catalogsForJs($catalogs), JSON_UNESCAPED_UNICODE),
            'problems'      => $this->fields['step'] < self::STEP_READY ? $this->validationProblems() : [],
            'mapped'        => count($this->getImporterMapping()),
            'template_url'  => Url::front('template.php?id=' . $this->getID()),
        ]);
    }

    private function showInfos(): void
    {
        $catalogs = $this->getCatalogs();
        $infos    = $this->getInfos();
        $infos[]  = ['table' => Importer::MAIN, 'field' => '', 'value' => '']; // the "add" row
        TemplateRenderer::getInstance()->display('@bulkinjection/model_infos.html.twig', [
            'model_id'      => $this->getID(),
            'url'           => self::getFormURL(),
            'canedit'       => $this->canUpdateItem() && $this->fields['step'] < self::STEP_READY,
            'infos'         => $infos,
            'catalogs'      => $catalogs,
            'catalogs_json' => json_encode(self::catalogsForJs($catalogs), JSON_UNESCAPED_UNICODE),
        ]);
    }

    /** @return array<string, list<array{name:string,label:string}>> */
    private static function catalogsForJs(array $catalogs): array
    {
        $out = [];
        foreach ($catalogs as $key => $c) {
            $out[$key] = array_values(array_map(static fn($f) => ['name' => $f['name'], 'label' => $f['label']], $c['fields']));
        }
        return $out;
    }

    private function showValidation(): void
    {
        TemplateRenderer::getInstance()->display('@bulkinjection/model_validation.html.twig', [
            'model_id' => $this->getID(),
            'url'      => self::getFormURL(),
            'canedit'  => $this->canUpdateItem(),
            'step'     => (int) $this->fields['step'],
            'ready'    => self::STEP_READY,
            'status'   => self::getStatuses()[$this->fields['step']] ?? '',
            'problems' => $this->validationProblems(),
            'checklist' => $this->validationChecklist(),
            'has_map'  => (bool) $this->getMapping(),
        ]);
    }

    public function rawSearchOptions()
    {
        $tab   = parent::rawSearchOptions();
        $tab[] = [
            'id' => '3', 'table' => $this->getTable(), 'field' => 'itemtype',
            'name' => __('Type of data to import', 'bulkinjection'), 'datatype' => 'specific', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => '4', 'table' => $this->getTable(), 'field' => 'step',
            'name' => __('Model status', 'bulkinjection'), 'datatype' => 'specific', 'massiveaction' => false,
            'searchtype' => ['equals'],
        ];
        $tab[] = [
            'id' => '5', 'table' => $this->getTable(), 'field' => 'behavior_add',
            'name' => __('Allow lines creation', 'bulkinjection'), 'datatype' => 'bool',
        ];
        $tab[] = [
            'id' => '7', 'table' => $this->getTable(), 'field' => 'is_private',
            'name' => __('Is private'), 'datatype' => 'bool',
        ];
        $tab[] = [
            'id' => '6', 'table' => $this->getTable(), 'field' => 'behavior_update',
            'name' => __('Allow lines update', 'bulkinjection'), 'datatype' => 'bool',
        ];
        return $tab;
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        if (!is_array($values)) {
            $values = [$field => $values];
        }
        return match ($field) {
            'itemtype' => Registry::label((string) $values[$field]),
            'step'     => sprintf(
                '<span class="badge bg-%s-lt">%s</span>',
                (int) $values[$field] >= self::STEP_READY ? 'success' : 'warning',
                htmlescape(self::getStatuses()[(int) $values[$field]] ?? (string) $values[$field]),
            ),
            default    => parent::getSpecificValueToDisplay($field, $values, $options),
        };
    }

    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        if ($field === 'step') {
            $options['display'] = false;
            return \Dropdown::showFromArray($name, self::getStatuses(), ['value' => $values] + $options);
        }
        return parent::getSpecificValueToSelect($field, $name, $values, $options);
    }
}
