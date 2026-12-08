<?php

namespace GlpiPlugin\Bulkinjection;

use Glpi\Asset\AssetDefinition;
use Glpi\Asset\AssetDefinitionManager;

/**
 * Bridge to GLPI 11 "asset definitions" (custom assets). Each active definition generates three
 * classes (asset, type, model) at runtime; all assets share glpi_assets_assets, split by
 * assets_assetdefinitions_id.
 */
final class CustomAssets
{
    /** @return AssetDefinition[] active definitions */
    public static function definitions(): array
    {
        if (!class_exists(AssetDefinitionManager::class)) {
            return [];
        }
        $defs = [];
        foreach (AssetDefinitionManager::getInstance()->getDefinitions() as $def) {
            if ($def->fields['is_active']) {
                $defs[] = $def;
            }
        }
        return $defs;
    }

    /** @return string[] asset, type and model classes of every active definition */
    public static function classes(): array
    {
        $out = [];
        foreach (self::definitions() as $def) {
            $out[] = $def->getAssetClassName();
            $out[] = $def->getAssetTypeClassName();
            $out[] = $def->getAssetModelClassName();
        }
        return $out;
    }

    /** Definition id when $class belongs to a custom asset definition (asset, type or model). */
    public static function definitionId(string $class): ?int
    {
        if (!str_starts_with($class, 'Glpi\\CustomAsset\\') || !method_exists($class, 'getDefinition')) {
            return null;
        }
        return (int) $class::getDefinition()->getID();
    }

    /**
     * Custom fields defined on the definition of a custom asset class, as FieldCatalog specs.
     * They are written through the input `custom_<system_name>` (GLPI packs them in a JSON column).
     * @return array<string,array{name:string,label:string,kind:string,dropdown:?string,maxlen:?int}>
     */
    public static function customFields(string $class): array
    {
        if (self::definitionId($class) === null) {
            return [];
        }
        $out = [];
        foreach ($class::getDefinition()->getCustomFieldDefinitions() as $cf) {
            $kind = match ($cf->fields['type']) {
                'Glpi\\Asset\\CustomFieldType\\BooleanType'  => 'bool',
                'Glpi\\Asset\\CustomFieldType\\DateType'     => 'date',
                'Glpi\\Asset\\CustomFieldType\\DateTimeType' => 'datetime',
                'Glpi\\Asset\\CustomFieldType\\NumberType'   => 'float',
                'Glpi\\Asset\\CustomFieldType\\TextType'     => 'text',
                'Glpi\\Asset\\CustomFieldType\\DropdownType' => 'dropdown',
                'Glpi\\Asset\\CustomFieldType\\StringType', 'Glpi\\Asset\\CustomFieldType\\URLType' => 'string',
                default => null, // raw / unknown types are not importable
            };
            if ($kind === null) {
                continue;
            }
            $dropdown = null;
            if ($kind === 'dropdown') {
                $dropdown = (string) $cf->fields['itemtype'];
                if (!class_exists($dropdown) || !is_subclass_of($dropdown, \CommonDBTM::class)) {
                    continue;
                }
            }
            $name = 'custom_' . $cf->fields['system_name'];
            $out[$name] = [
                'name' => $name, 'label' => $cf->getFriendlyName(), 'kind' => $kind,
                'dropdown' => $dropdown, 'maxlen' => null,
            ];
        }
        return $out;
    }

    /** The definition-specific class behind a generic foreign key (assets_assettypes_id…). */
    public static function dropdownClass(string $class, string $foreignKey): ?string
    {
        $id = self::definitionId($class);
        if ($id === null) {
            return null;
        }
        $def = $class::getDefinition();
        return match ($foreignKey) {
            'assets_assettypes_id'  => $def->getAssetTypeClassName(),
            'assets_assetmodels_id' => $def->getAssetModelClassName(),
            default                 => null,
        };
    }
}
