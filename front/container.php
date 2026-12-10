<?php

/**
 * Container - GLPI Plugin
 *
 * @license   GPL-3.0-or-later
 */

/**
 * Assets > Containers list.
 */

use GlpiPlugin\Container\Container;

// No include of GLPI's inc/includes.php: the kernel has already booted before a plugin script runs (GLPI 11).

$plugin = new Plugin();
if (!$plugin->isInstalled('container') || !$plugin->isActivated('container')) {
    Html::displayNotFoundError();
}

Session::checkLoginUser();
Session::checkRight(Container::$rightname, READ);

Html::header(Container::getTypeName(Session::getPluralNumber()), '', 'assets', Container::class);
Search::show(Container::class);
Html::footer();
