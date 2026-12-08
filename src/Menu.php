<?php

namespace GlpiPlugin\Bulkinjection;

use CommonGLPI;

class Menu extends CommonGLPI
{
    public static $rightname = 'plugin_bulkinjection_import';

    public static function getTypeName($nb = 0): string
    {
        return __('Bulk import', 'bulkinjection');
    }

    public static function getIcon(): string
    {
        return 'ti ti-table-import';
    }

    public static function getMenuContent(): array
    {
        $menu = [
            'title' => self::getTypeName(),
            'page'  => Url::front('import.php'),
            'icon'  => self::getIcon(),
        ];
        $menu['options']['model'] = [
            'title' => Model::getTypeName(\Session::getPluralNumber()),
            'page'  => Url::front('model.php'),
            'icon'  => Model::getIcon(),
            'links' => [
                'search' => Url::front('model.php'),
                'add'    => Url::front('model.form.php'),
            ],
        ];

        return $menu;
    }
}
