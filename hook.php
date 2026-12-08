<?php

use GlpiPlugin\Bulkinjection\Model;
use GlpiPlugin\Bulkinjection\ProfileTab;

function plugin_bulkinjection_install(): bool
{
    global $DB;

    $migration = new Migration(PLUGIN_BULKINJECTION_VERSION);

    $charset   = DBConnection::getDefaultCharset();
    $collation = DBConnection::getDefaultCollation();
    $sign      = DBConnection::getDefaultPrimaryKeySignOption();

    $table = Model::getTable();
    if (!$DB->tableExists($table)) {
        $DB->doQuery("CREATE TABLE `$table` (
            `id` int {$sign} NOT NULL AUTO_INCREMENT,
            `name` varchar(255) DEFAULT NULL,
            `comment` text,
            `entities_id` int {$sign} NOT NULL DEFAULT '0',
            `is_recursive` tinyint NOT NULL DEFAULT '1',
            `itemtype` varchar(255) NOT NULL DEFAULT '',
            `behavior_add` tinyint NOT NULL DEFAULT '1',
            `behavior_update` tinyint NOT NULL DEFAULT '1',
            `step` tinyint NOT NULL DEFAULT '1',
            `can_add_dropdown` tinyint NOT NULL DEFAULT '0',
            `overwrite_not_empty` tinyint NOT NULL DEFAULT '1',
            `date_format` varchar(10) NOT NULL DEFAULT 'Y-m-d',
            `float_format` varchar(10) NOT NULL DEFAULT 'auto',
            `has_header` tinyint NOT NULL DEFAULT '1',
            `delimiter` varchar(5) NOT NULL DEFAULT ';',
            `mapping` longtext,
            `infos` longtext,
            `is_private` tinyint NOT NULL DEFAULT '0',
            `users_id` int {$sign} NOT NULL DEFAULT '0',
            `port_unicity` varchar(20) NOT NULL DEFAULT 'name',
            `replace_multiline` tinyint NOT NULL DEFAULT '1',
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `name` (`name`),
            KEY `entities_id` (`entities_id`),
            KEY `itemtype` (`itemtype`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC");
    }

    // Upgrade from 0.1.x: single `behavior` column -> add/update flags, plus model status.
    if ($DB->fieldExists($table, 'behavior')) {
        $migration->addField($table, 'behavior_add', 'bool', ['value' => 1]);
        $migration->addField($table, 'behavior_update', 'bool', ['value' => 1]);
        $migration->addField($table, 'step', 'tinyint', ['value' => 1]);
        $migration->migrationOneTable($table);
        $DB->update($table, ['behavior_update' => 0], ['behavior' => 'add']);
        $DB->update($table, ['behavior_add' => 0], ['behavior' => 'update']);
        $migration->dropField($table, 'behavior');
        $migration->migrationOneTable($table);
    }

    // Upgrade from 0.2.x: additional information, private models, port unicity, multiline option.
    $migration->addField($table, 'infos', 'longtext');
    $migration->addField($table, 'is_private', 'bool', ['value' => 0]);
    $migration->addField($table, 'users_id', "int {$sign} NOT NULL DEFAULT '0'");
    $migration->addField($table, 'port_unicity', "varchar(20) NOT NULL DEFAULT 'name'");
    $migration->addField($table, 'replace_multiline', 'bool', ['value' => 1]);

    $migration->executeMigration();

    ProfileTab::installRights();

    if (!is_dir(PLUGIN_BULKINJECTION_UPLOAD_DIR)) {
        @mkdir(PLUGIN_BULKINJECTION_UPLOAD_DIR, 0770, true);
    }

    return true;
}

function plugin_bulkinjection_uninstall(): bool
{
    global $DB;

    $table = Model::getTable();
    if ($DB->tableExists($table)) {
        $DB->dropTable($table);
    }
    ProfileTab::uninstallRights();

    if (is_dir(PLUGIN_BULKINJECTION_UPLOAD_DIR)) { // flat directory of generated files
        foreach (scandir(PLUGIN_BULKINJECTION_UPLOAD_DIR) ?: [] as $name) {
            $f = PLUGIN_BULKINJECTION_UPLOAD_DIR . '/' . $name;
            if (is_file($f)) {
                @unlink($f);
            }
        }
        @rmdir(PLUGIN_BULKINJECTION_UPLOAD_DIR);
    }

    return true;
}

/**
 * Private models are only listed for their owner (GLPI "default where" hook for plugin itemtypes).
 */
function plugin_bulkinjection_addDefaultWhere(string $itemtype)
{
    if ($itemtype === Model::class) {
        $table = Model::getTable();
        return [
            'OR' => [
                $table . '.is_private' => 0,
                $table . '.users_id'   => Session::getLoginUserID(),
            ],
        ];
    }
    return null;
}
