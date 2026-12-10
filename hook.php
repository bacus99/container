<?php

/**
 * Container - Install/Uninstall hooks
 *
 * @license   GPL-3.0-or-later
 */

use GlpiPlugin\Container\Container;
use GlpiPlugin\Container\Engine;
use GlpiPlugin\Container\ImportRule;
use GlpiPlugin\Container\Profile;
use GlpiPlugin\Container\Sync;

/**
 * Install and upgrade (0.1.0 had no table). Every step is idempotent: tables are created only when missing, the
 * automatic action and the import rule only when absent.
 */
function plugin_container_install(): bool
{
    global $DB;

    $migration = new Migration(PLUGIN_CONTAINER_VERSION);
    $engines    = Engine::getTable();     // glpi_plugin_container_engines
    $containers = Container::getTable();  // glpi_plugin_container_containers

    $engines_created = false;
    if (!$DB->tableExists($engines)) {
        $DB->doQueryOrDie(
            "CREATE TABLE `$engines` (
                `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `entities_id`    INT UNSIGNED NOT NULL DEFAULT 0,
                `is_recursive`   TINYINT NOT NULL DEFAULT 0,
                `name`           VARCHAR(255) NOT NULL DEFAULT '',
                `engine_type`    VARCHAR(50) NOT NULL DEFAULT '',
                `computers_id`   INT UNSIGNED NOT NULL DEFAULT 0,
                `is_deleted`     TINYINT NOT NULL DEFAULT 0,
                `is_dynamic`     TINYINT NOT NULL DEFAULT 0,
                `comment`        TEXT NULL,
                `date_last_seen` TIMESTAMP NULL DEFAULT NULL,
                `date_creation`  TIMESTAMP NULL DEFAULT NULL,
                `date_mod`       TIMESTAMP NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `host_engine` (`computers_id`, `engine_type`),
                KEY `entities_id` (`entities_id`),
                KEY `is_deleted` (`is_deleted`),
                KEY `name` (`name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
              COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC",
            'Container plugin: create engines table'
        );
        $engines_created = true;
    }

    $containers_created = false;
    if (!$DB->tableExists($containers)) {
        $DB->doQueryOrDie(
            "CREATE TABLE `$containers` (
                `id`                          INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `entities_id`                 INT UNSIGNED NOT NULL DEFAULT 0,
                `is_recursive`                TINYINT NOT NULL DEFAULT 0,
                `name`                        VARCHAR(255) NOT NULL DEFAULT '',
                `plugin_container_engines_id` INT UNSIGNED NOT NULL DEFAULT 0,
                `computers_id`                INT UNSIGNED NOT NULL DEFAULT 0,
                `container_uid`               VARCHAR(64) NOT NULL DEFAULT '',
                `status`                      VARCHAR(32) NOT NULL DEFAULT '',
                `itemvirtualmachines_id`      INT UNSIGNED NOT NULL DEFAULT 0,
                `is_deleted`                  TINYINT NOT NULL DEFAULT 0,
                `is_dynamic`                  TINYINT NOT NULL DEFAULT 0,
                `comment`                     TEXT NULL,
                `date_last_seen`              TIMESTAMP NULL DEFAULT NULL,
                `date_creation`               TIMESTAMP NULL DEFAULT NULL,
                `date_mod`                    TIMESTAMP NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `engine_name` (`plugin_container_engines_id`, `name`),
                KEY `computers_id` (`computers_id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_deleted` (`is_deleted`),
                KEY `container_uid` (`container_uid`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
              COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC",
            'Container plugin: create containers table'
        );
        $containers_created = true;
    }

    // Automatic action. No-op when it already exists. Itemtype + name => Sync::cronContainerSync().
    $migration->addCrontask(
        Sync::class,
        Sync::CRON_NAME,
        HOUR_TIMESTAMP,
        Sync::DEFAULT_MAX_TRASH_PERCENT,
        [
            'mode'    => CronTask::MODE_EXTERNAL,
            'state'   => CronTask::STATE_WAITING,
            'comment' => 'Container: mirror Docker containers from the inventory into Container assets',
        ]
    );

    // Default list columns, first install of each table only (users may change them afterwards).
    $prefs = [];
    if ($containers_created) {
        $prefs[Container::class] = [4, 5, 6, 7, 8]; // status, engine, host, container ID, last seen
    }
    if ($engines_created) {
        $prefs[Engine::class] = [3, 6, 8];          // engine, host, last seen
    }
    if ($prefs !== []) {
        $migration->updateDisplayPrefs($prefs);
    }

    $migration->executeMigration();

    Profile::install();
    ImportRule::install();

    return true;
}

/**
 * Uninstall. Core already called CronTask::unregister('container') before this function.
 * Dropping the tables removes every Container and Engine asset; the import rule is removed, so GLPI creates
 * Computers for Docker containers again if "Create computer for virtual machines" is enabled.
 */
function plugin_container_uninstall(): bool
{
    global $DB;

    foreach ([Container::getTable(), Engine::getTable()] as $table) {
        $DB->doQueryOrDie("DROP TABLE IF EXISTS `$table`", 'Container plugin: drop ' . $table);
    }

    $itemtypes = [Container::class, Engine::class];
    $DB->delete('glpi_displaypreferences', ['itemtype' => $itemtypes]);
    $DB->delete('glpi_savedsearches', ['itemtype' => $itemtypes]);
    $DB->delete('glpi_logs', ['itemtype' => $itemtypes]);

    Profile::uninstall();
    ImportRule::uninstall();

    return true;
}
