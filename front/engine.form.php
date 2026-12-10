<?php

/**
 * Container - GLPI Plugin
 *
 * @license   GPL-3.0-or-later
 */

/**
 * Container engine details. Read-only: trash, restore and purge are done from the list (massive actions), which
 * GLPI handles and right-checks itself. Any POST here is refused.
 */

use Glpi\Exception\Http\BadRequestHttpException;
use GlpiPlugin\Container\Engine;

// No include of GLPI's inc/includes.php: the kernel has already booted before a plugin script runs (GLPI 11).

$plugin = new Plugin();
if (!$plugin->isInstalled('container') || !$plugin->isActivated('container')) {
    Html::displayNotFoundError();
}

Session::checkLoginUser();
Session::checkRight(Engine::$rightname, READ);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    throw new BadRequestHttpException();
}

Engine::displayFullPageForItem((int) ($_GET['id'] ?? 0), ['assets', Engine::class]);
