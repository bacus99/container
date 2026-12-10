<?php

/**
 * Container - GLPI Plugin
 *
 * @license   GPL-3.0-or-later
 */

use Glpi\Plugin\Hooks;
use GlpiPlugin\Container\Container;
use GlpiPlugin\Container\Engine;
use GlpiPlugin\Container\Profile;

define('PLUGIN_CONTAINER_VERSION', '0.2.0');
define('PLUGIN_CONTAINER_MIN_GLPI_VERSION', '11.0.0');
define('PLUGIN_CONTAINER_MAX_GLPI_VERSION', '11.0.99');

function plugin_init_container(): void
{
    global $PLUGIN_HOOKS;

    $PLUGIN_HOOKS[Hooks::CSRF_COMPLIANT]['container'] = true;

    // Rights tab on Profile; "Containers" tab on host computers (hidden when the computer runs none).
    Plugin::registerClass(Profile::class, ['addtabon' => ['Profile']]);
    Plugin::registerClass(Container::class, ['addtabon' => ['Computer']]);

    // Assets > Containers and Assets > Container engines.
    if (Container::canView()) {
        $PLUGIN_HOOKS[Hooks::MENU_TOADD]['container'] = [
            'assets' => [Container::class, Engine::class],
        ];
    }

    // No inventory hook on purpose: on GLPI 11.0.6+ plugins are not loaded during the stateless inventory
    // request, so pre_inventory / post_inventory never reach plugin code. Sync (automatic action) mirrors the
    // rows core stores instead.
}

function plugin_version_container(): array
{
    return [
        'name'         => 'Container',
        'version'      => PLUGIN_CONTAINER_VERSION,
        'author'       => 'Christian Bernard',
        'license'      => 'GPL-3.0-or-later',
        'homepage'     => 'https://github.com/bacus99/GLPI_Container',
        'requirements' => [
            'glpi' => [
                'min' => PLUGIN_CONTAINER_MIN_GLPI_VERSION,
                'max' => PLUGIN_CONTAINER_MAX_GLPI_VERSION,
            ],
            'php' => ['min' => '8.1'],
        ],
    ];
}

function plugin_container_check_prerequisites(): bool
{
    return true;
}

function plugin_container_check_config(bool $verbose = false): bool
{
    return true;
}
