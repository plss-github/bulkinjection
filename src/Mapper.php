<?php

namespace GlpiPlugin\Bulkinjection;

/** Suggests which GLPI field each spreadsheet header should go to. */
final class Mapper
{
    private static function norm(string $s): string
    {
        $s = \Normalizer::isNormalized($s) ? $s : (string) $s;
        $s = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s;
        return preg_replace('/[^a-z0-9]/', '', strtolower($s));
    }

    /**
     * @param string[] $headers
     * @param array<string,array> $catalog FieldCatalog::forItemtype()
     * @param array<string,array{field:string,is_key:bool}> $saved model mapping by header
     * @return array<int, array{field:string, is_key:bool}> by header position
     */
    public static function suggest(array $headers, array $catalog, array $saved = []): array
    {
        $index = [];
        foreach ($catalog as $name => $f) {
            $index[self::norm($name)]       ??= $name;
            $index[self::norm($f['label'])] ??= $name;
        }
        $used = [];
        $out  = [];
        foreach ($headers as $i => $h) {
            $pick = null;
            if (isset($saved[$h]) && isset($catalog[$saved[$h]['field']])) {
                $pick = $saved[$h];
            } elseif (($name = $index[self::norm($h)] ?? null) !== null) {
                $pick = ['field' => $name, 'is_key' => false];
            }
            if ($pick && isset($used[$pick['field']])) {
                $pick = null;
            }
            if ($pick) {
                $used[$pick['field']] = true;
            }
            $out[$i] = $pick ?? ['field' => '', 'is_key' => false];
        }
        return $out;
    }
}
