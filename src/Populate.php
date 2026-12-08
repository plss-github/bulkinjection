<?php

namespace GlpiPlugin\Bulkinjection;

use Plugin;

/**
 * Extension point (same idea as Data Injection's plugin_datainjection_populate).
 *
 * A plugin registers in its setup.php:
 *     $PLUGIN_HOOKS['bulkinjection_populate']['myplugin'] = 'plugin_myplugin_bulkinjection_populate';
 * and that function calls GlpiPlugin\Bulkinjection\Registry::register('My group', MyItem::class)
 * and/or GlpiPlugin\Bulkinjection\Related\RelatedRegistry::register(new MyRelated()).
 */
final class Populate
{
    private static bool $done = false;

    public static function run(): void
    {
        if (self::$done) {
            return;
        }
        self::$done = true;
        Plugin::doHook('bulkinjection_populate');
    }
}
