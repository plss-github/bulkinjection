<?php

namespace GlpiPlugin\Bulkinjection;

/** Absolute URLs of the plugin (always starts with "/", works under a sub-path install too). */
final class Url
{
    public static function base(): string
    {
        global $CFG_GLPI;
        return rtrim($CFG_GLPI['root_doc'] ?? '', '/') . '/plugins/bulkinjection';
    }

    public static function front(string $file): string
    {
        return self::base() . '/front/' . $file;
    }

    public static function ajax(string $file): string
    {
        return self::base() . '/ajax/' . $file;
    }
}
