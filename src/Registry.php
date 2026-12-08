<?php

namespace GlpiPlugin\Bulkinjection;

use CommonDBTM;

/**
 * Which itemtypes can be imported. Adding a type here is all it takes: fields are
 * derived from the table schema by FieldCatalog.
 */
final class Registry
{
    private const GROUPS = [
        'Assets' => [
            'Computer', 'Monitor', 'NetworkEquipment', 'Peripheral', 'Phone', 'Printer',
            'Software', 'SoftwareVersion', 'SoftwareLicense', 'CartridgeItem', 'ConsumableItem',
            'Rack', 'Enclosure', 'PDU', 'PassiveDCEquipment', 'Cable', 'Certificate',
            'Appliance', 'Domain', 'DatabaseInstance', 'Database', 'Line',
        ],
        'Management' => ['Supplier', 'Contact', 'Contract', 'Budget'],
        'Administration' => ['User', 'Group', 'Entity'],
        'Assistance' => [
            'ITILCategory', 'TaskCategory', 'SolutionType', 'RequestType', 'SolutionTemplate',
            'ITILFollowupTemplate', 'TaskTemplate',
        ],
        'Knowledge base' => ['KnowbaseItemCategory'],
        'Common dropdowns' => [
            'Location', 'State', 'Manufacturer', 'Network', 'Vlan', 'Netpoint', 'AutoUpdateSystem',
            'OperatingSystem', 'OperatingSystemVersion', 'OperatingSystemServicePack',
            'OperatingSystemKernel', 'OperatingSystemKernelVersion', 'OperatingSystemEdition',
            'OperatingSystemArchitecture', 'Filesystem', 'NetworkInterface', 'Domain',
        ],
        'Types and models' => [
            'ComputerType', 'ComputerModel', 'MonitorType', 'MonitorModel', 'NetworkEquipmentType',
            'NetworkEquipmentModel', 'PeripheralType', 'PeripheralModel', 'PhoneType', 'PhoneModel',
            'PrinterType', 'PrinterModel', 'SoftwareLicenseType', 'ContractType', 'ContactType',
            'SupplierType', 'DocumentType', 'DeviceCaseType', 'DeviceMemoryType', 'RackType',
            'RackModel', 'EnclosureModel', 'PDUType', 'PDUModel', 'CertificateType', 'CableType',
            'CableStrand', 'LineType', 'LineOperator', 'VirtualMachineType', 'VirtualMachineSystem',
            'VirtualMachineState',
        ],
        'Components' => [
            'DeviceCase', 'DeviceControl', 'DeviceProcessor', 'DeviceMemory', 'DeviceHardDrive',
            'DeviceMotherboard', 'DeviceDrive', 'DeviceNetworkCard', 'DeviceGraphicCard',
            'DevicePowerSupply', 'DeviceSoundCard', 'DeviceBattery', 'DeviceFirmware',
        ],
    ];

    private const CUSTOM_GROUP = 'Custom assets';

    /** @var array<string, string[]>|null */
    private static ?array $cache = null;

    /** @return array<string, string[]> group label => itemtypes (existing classes only) */
    public static function all(): array
    {
        if (self::$cache === null) {
            self::$cache = [];
            $seen = [];
            $groups = self::GROUPS;
            if ($custom = CustomAssets::classes()) {
                $groups[self::CUSTOM_GROUP] = $custom;
            }
            foreach ($groups as $group => $types) {
                foreach ($types as $type) {
                    if (isset($seen[$type]) || !class_exists($type) || !is_subclass_of($type, CommonDBTM::class)) {
                        continue;
                    }
                    $seen[$type] = true;
                    self::$cache[$group][] = $type;
                }
            }
        }
        return self::$cache;
    }

    public static function isSupported(string $itemtype): bool
    {
        foreach (self::all() as $types) {
            if (in_array($itemtype, $types, true)) {
                return true;
            }
        }
        return false;
    }

    public static function label(string $itemtype): string
    {
        return class_exists($itemtype) ? $itemtype::getTypeName(\Session::getPluralNumber()) : $itemtype;
    }

    /** @return array<string, array<string,string>> group => [itemtype => label], only what the user may create */
    public static function grouped(): array
    {
        $out = [];
        foreach (self::all() as $group => $types) {
            foreach ($types as $type) {
                if ($type::canCreate() || $type::canUpdate()) {
                    $out[__($group, 'bulkinjection')][$type] = self::label($type);
                }
            }
        }
        return $out;
    }
}
