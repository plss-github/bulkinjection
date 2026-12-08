<?php

namespace GlpiPlugin\Bulkinjection\Related;

use CommonDBTM;
use GlpiPlugin\Bulkinjection\Importer;
use GlpiPlugin\Bulkinjection\RowException;
use Item_SoftwareVersion;
use RuleDictionnarySoftwareCollection;
use Software;
use SoftwareVersion;

/** Software installed on the item: software + version (created when allowed), then the link. */
final class SoftwareVersionRelated extends AbstractRelated
{
    public static function key(): string
    {
        return 'software';
    }

    public static function label(): string
    {
        return Software::getTypeName(1);
    }

    public static function appliesTo(string $itemtype): bool
    {
        global $CFG_GLPI;
        return in_array($itemtype, $CFG_GLPI['software_types'] ?? [], true);
    }

    public function fields(string $itemtype): array
    {
        return [
            'software'         => self::spec('software', __('Software'), 'string', null, 255),
            'version'          => self::spec('version', _n('Version', 'Versions', 1), 'string', null, 255),
            'manufacturers_id' => self::spec('manufacturers_id', __('Manufacturer'), 'dropdown', 'Manufacturer'),
            'date_install'     => self::spec('date_install', __('Installation date'), 'date'),
        ];
    }

    public function apply(CommonDBTM $primary, array $values, Importer $ctx): string
    {
        global $DB;

        if (empty($values['software'])) {
            throw new RowException(__('The software name is required', 'bulkinjection'));
        }
        $name    = (string) $values['software'];
        $version = (string) ($values['version'] ?? '');
        $entity  = (int) ($primary->fields['entities_id'] ?? 0);

        // Software dictionary (renames, ignores, assigns manufacturer…) as GLPI does on inventory.
        $rules = new RuleDictionnarySoftwareCollection();
        $out   = $rules->processAllRules(
            ['name' => $name, 'manufacturer' => '', 'old_version' => $version],
            [],
            ['version' => $version],
        );
        if (!empty($out['_ignore_import'])) {
            return 'ignored by the software dictionary';
        }
        $name    = (string) ($out['name'] ?? $name);
        $version = (string) ($out['version'] ?? $version);

        $sw = new Software();
        $found = $sw->find(['name' => $name] + getEntitiesRestrictCriteria('glpi_softwares', 'entities_id', $entity, true), [], 1);
        if ($found) {
            $swId = (int) key($found);
        } else {
            if (!$ctx->option('can_add_dropdown')) {
                throw new RowException(sprintf(__('Software "%s" not found (creation of missing values is off)', 'bulkinjection'), $name));
            }
            $swId = (int) $sw->add(array_filter([
                'name' => $name, 'entities_id' => $entity, 'is_recursive' => 1,
                'manufacturers_id' => $values['manufacturers_id'] ?? null,
            ], static fn($v) => $v !== null));
            if (!$swId) {
                throw new RowException($ctx->drainMessages() ?: 'Software: creation refused');
            }
        }

        $svId = 0;
        if ($version !== '') {
            $sv = new SoftwareVersion();
            $found = $sv->find(['softwares_id' => $swId, 'name' => $version], [], 1);
            if ($found) {
                $svId = (int) key($found);
            } else {
                if (!$ctx->option('can_add_dropdown')) {
                    throw new RowException(sprintf(__('Version "%s" not found (creation of missing values is off)', 'bulkinjection'), $version));
                }
                $svId = (int) $sv->add(['softwares_id' => $swId, 'name' => $version, 'entities_id' => $entity]);
                if (!$svId) {
                    throw new RowException($ctx->drainMessages() ?: 'SoftwareVersion: creation refused');
                }
            }
        }
        if (!$svId) {
            throw new RowException(__('The software version is required to install it on an item', 'bulkinjection'));
        }
        $ctx->drainMessages();

        return $this->upsert(Item_SoftwareVersion::class, [
            'itemtype' => $primary::class, 'items_id' => $primary->getID(), 'softwareversions_id' => $svId,
        ], array_filter(['entities_id' => $entity, 'date_install' => $values['date_install'] ?? null]), $ctx);
    }
}
