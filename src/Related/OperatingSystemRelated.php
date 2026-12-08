<?php

namespace GlpiPlugin\Bulkinjection\Related;

use CommonDBTM;
use GlpiPlugin\Bulkinjection\Importer;
use Item_OperatingSystem;

final class OperatingSystemRelated extends AbstractRelated
{
    public static function key(): string
    {
        return 'operatingsystem';
    }

    public static function label(): string
    {
        return \OperatingSystem::getTypeName(1);
    }

    public static function appliesTo(string $itemtype): bool
    {
        global $CFG_GLPI;
        return in_array($itemtype, $CFG_GLPI['operatingsystem_types'] ?? [], true);
    }

    public function fields(string $itemtype): array
    {
        return self::pick(Item_OperatingSystem::class, [
            'operatingsystems_id', 'operatingsystemversions_id', 'operatingsystemservicepacks_id',
            'operatingsystemarchitectures_id', 'operatingsystemkernelversions_id', 'operatingsystemeditions_id',
            'license_number', 'licenseid', 'company', 'owner', 'hostid', 'install_date',
        ], [
            'operatingsystems_id'              => __('Operating system'),
            'operatingsystemversions_id'       => _n('Version', 'Versions', 1),
            'operatingsystemservicepacks_id'   => __('Service pack'),
            'operatingsystemarchitectures_id'  => __('Architecture'),
            'operatingsystemkernelversions_id' => __('Kernel version'),
            'operatingsystemeditions_id'       => __('Edition'),
        ]);
    }

    public function apply(CommonDBTM $primary, array $values, Importer $ctx): string
    {
        return $this->upsert(Item_OperatingSystem::class, [
            'itemtype' => $primary::class, 'items_id' => $primary->getID(),
        ], $values + [
            'entities_id'  => $primary->fields['entities_id'] ?? 0,
            'is_recursive' => $primary->fields['is_recursive'] ?? 0,
        ], $ctx);
    }
}
