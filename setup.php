<?php

use Glpi\Plugin\Hooks;
use GlpiPlugin\Bulkinjection\Menu;
use GlpiPlugin\Bulkinjection\ProfileTab;

define('PLUGIN_BULKINJECTION_VERSION', '1.0.1');
define('PLUGIN_BULKINJECTION_MIN_GLPI', '11.0.0');
define('PLUGIN_BULKINJECTION_MAX_GLPI', '11.1.0'); // exclusive

if (!defined('PLUGIN_BULKINJECTION_UPLOAD_DIR')) {
    define('PLUGIN_BULKINJECTION_UPLOAD_DIR', GLPI_PLUGIN_DOC_DIR . '/bulkinjection');
}

function plugin_init_bulkinjection(): void
{
    global $PLUGIN_HOOKS;

    $PLUGIN_HOOKS['csrf_compliant']['bulkinjection'] = true;

    Plugin::registerClass(ProfileTab::class, ['addtabon' => ['Profile']]);

    if (Session::getLoginUserID()) {
        $PLUGIN_HOOKS['config_page']['bulkinjection'] = 'front/import.php'; // relative to the plugin dir, as GLPI expects
        if (Session::haveRight(Menu::$rightname, READ)) {
            $PLUGIN_HOOKS[Hooks::MENU_TOADD]['bulkinjection'] = ['tools' => Menu::class];
            // Only the plugin's own pages need the assets (they would hook every ajax call otherwise).
            if (str_contains($_SERVER['REQUEST_URI'] ?? '', '/bulkinjection/')) {
                $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['bulkinjection'] = ['js/import.js'];
                $PLUGIN_HOOKS[Hooks::ADD_CSS]['bulkinjection']        = ['css/import.css'];
            }
        }
    }
}

function plugin_version_bulkinjection(): array
{
    return [
        'name'         => __('Bulk import', 'bulkinjection'),
        'version'      => PLUGIN_BULKINJECTION_VERSION,
        'author'       => 'Matheus Schmidt, Pellissari',
        'license'      => 'GPLv3+',
        'homepage'     => '',
        'requirements' => [
            'glpi' => [
                'min' => PLUGIN_BULKINJECTION_MIN_GLPI,
                'max' => PLUGIN_BULKINJECTION_MAX_GLPI,
            ],
            'php'  => ['min' => '8.2'],
        ],
    ];
}
