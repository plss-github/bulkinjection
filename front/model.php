<?php

use GlpiPlugin\Bulkinjection\Menu;
use GlpiPlugin\Bulkinjection\Model;

Session::checkRight(Model::$rightname, READ);
Html::header(Model::getTypeName(Session::getPluralNumber()), $_SERVER['PHP_SELF'], 'tools', Menu::class, 'model');
Search::show(Model::class);
Html::footer();
