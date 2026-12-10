<?php

/**
 * Container - GLPI Plugin
 *
 * @license   GPL-3.0-or-later
 */

/**
 * Container details. Read-only: trash, restore and purge are done from the list (massive actions), which GLPI
 * handles and right-checks itself. Any POST here is refused.
 */

use Glpi\Exception\Http\BadRequestHttpException;
use GlpiPlugin\Container\Container;

// No include of GLPI's inc/includes.php: the kernel has already booted before a plugin script runs (GLPI 11).

$plugin = new Plugin();
if (!$plugin->isInstalled('container') || !$plugin->isActivated('container')) {
    Html::displayNotFoundError();
}

Session::checkLoginUser();
Session::checkRight(Container::$rightname, READ);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    throw new BadRequestHttpException();
}

Container::displayFullPageForItem((int) ($_GET['id'] ?? 0), ['assets', Container::class]);
