<?php

namespace GlpiPlugin\Bulkinjection;

use CommonDBTM;
use CommonGLPI;
use Profile;
use ProfileRight;
use Session;

/**
 * Tab "Bulk import" on Profile + rights bootstrap.
 */
class ProfileTab extends CommonDBTM
{
    public static $rightname = 'profile';

    /** right name => translated label */
    public static function rightLabels(): array
    {
        return [
            'plugin_bulkinjection_import' => __('Run imports', 'bulkinjection'),
            'plugin_bulkinjection_model'  => __('Manage import models', 'bulkinjection'),
        ];
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof Profile && $item->getField('interface') === 'central') {
            return self::createTabEntry(__('Bulk import', 'bulkinjection'));
        }
        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof Profile) {
            return false;
        }
        $profile = new Profile();
        $profile->getFromDB($item->getID());
        $rights = [];
        foreach (self::rightLabels() as $field => $label) {
            $rights[] = [
                'itemtype' => self::class,
                'label'    => $label,
                'field'    => $field,
                'rights'   => [READ => __('Read'), CREATE => __('Create'), UPDATE => __('Update'), PURGE => _x('button', 'Delete permanently')],
            ];
        }
        $profile->displayRightsChoiceMatrix($rights, [
            'canedit'       => Session::haveRightsOr('profile', [CREATE, UPDATE]),
            'default_class' => 'tab_bg_2',
            'title'         => __('Bulk import', 'bulkinjection'),
        ]);
        return true;
    }

    public static function installRights(): void
    {
        global $DB;

        $names = array_keys(self::rightLabels());

        // install() also runs on upgrade: only create what is missing.
        $missing = [];
        foreach ($names as $name) {
            if (!countElementsInTable('glpi_profilerights', ['name' => $name])) {
                $missing[] = $name;
            }
        }
        if ($missing) {
            ProfileRight::addProfileRights($missing);
        }

        // Grant everything to profiles that can already update the global config.
        $all = READ | CREATE | UPDATE | PURGE;
        foreach ($DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => 'config']]) as $row) {
            if (((int) $row['rights'] & UPDATE) === UPDATE) {
                foreach ($missing as $name) { // never overwrite rights an admin already set
                    $DB->update('glpi_profilerights', ['rights' => $all], [
                        'profiles_id' => $row['profiles_id'],
                        'name'        => $name,
                    ]);
                }
            }
        }
    }

    public static function uninstallRights(): void
    {
        ProfileRight::deleteProfileRights(array_keys(self::rightLabels()));
    }
}
