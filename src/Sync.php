<?php

/**
 * Container - GLPI Plugin
 *
 * @license   GPL-3.0-or-later
 */

namespace GlpiPlugin\Container;

use CommonGLPI;
use CronTask;
use Toolbox;

/**
 * Automatic action "ContainerSync": mirrors the Docker containers GLPI's native inventory stores as virtual machine
 * rows (glpi_itemvirtualmachines, type "docker") into the plugin's Engine and Container assets.
 *
 * Why a cron and not the inventory hooks: on GLPI 11.0.6+ the inventory request is stateless and plugins are not
 * loaded when pre_inventory / post_inventory fire (seen in production by NetstatConnections and winserverroles).
 *
 * Identity: one Engine per host computer; one Container per (engine, container name), so a re-created container
 * (new ID, same name) stays the same asset. A container whose row is gone (core purges rows missing from a full
 * inventory) is moved to the trashbin, never purged, and restored automatically if it is reported again.
 *
 * Destructive guards on the trash step (any doubt = trash nothing, log one line):
 *  - no docker row at all while containers are known: nothing is trashed (type renamed, inventory off, ...);
 *  - more than the task parameter (default 25 %) of the known active containers would go to the trashbin in one
 *    run, from MIN_GUARDED_POPULATION known containers up: nothing is trashed. An administrator who expects it
 *    raises the parameter of the automatic action (100 = no limit) for one run.
 */
final class Sync extends CommonGLPI
{
    public const CRON_NAME                 = 'ContainerSync';
    public const DEFAULT_MAX_TRASH_PERCENT = 25;
    public const MIN_GUARDED_POPULATION    = 5;
    public const LOG                       = 'container'; // <GLPI_LOG_DIR>/container.log

    public static function getTypeName($nb = 0)
    {
        return __('Container synchronization', 'container');
    }

    public static function cronInfo($name): array
    {
        if ($name === self::CRON_NAME) {
            return [
                'description' => __('Mirror Docker containers from the inventory into Container assets', 'container'),
                'parameter'   => __('Maximum share of known containers moved to the trashbin in one run (%)', 'container'),
            ];
        }

        return [];
    }

    /**
     * Entry point (CronTask::launch() calls Sync::cronContainerSync($task)). Never throws.
     *
     * @return int 1 work done, 0 nothing to do, -1 failed
     */
    public static function cronContainerSync(CronTask $task): int
    {
        try {
            $param = (int) ($task->fields['param'] ?? self::DEFAULT_MAX_TRASH_PERCENT);
            $stats = self::run($param > 0 ? $param : self::DEFAULT_MAX_TRASH_PERCENT);
            $task->addVolume($stats['seen']);
            $task->log($stats['message']);

            return ($stats['seen'] + $stats['trashed']) > 0 ? 1 : 0;
        } catch (\Throwable $e) {
            self::log('Run FAILED: ' . get_class($e) . ': ' . $e->getMessage());
            $task->log('Container synchronization failed, see the container log file.');

            return -1;
        }
    }

    /**
     * @return array{seen: int, created: int, updated: int, restored: int, trashed: int, message: string}
     */
    public static function run(int $max_trash_percent = self::DEFAULT_MAX_TRASH_PERCENT): array
    {
        $now   = date('Y-m-d H:i:s');
        $stats = ['seen' => 0, 'created' => 0, 'updated' => 0, 'restored' => 0, 'trashed' => 0, 'message' => ''];

        $hosts = self::readDockerRows();

        $seen_engines    = [];
        $seen_containers = [];
        foreach ($hosts as $host) {
            $engine_id = self::upsertEngine($host, $now, $stats);
            if ($engine_id <= 0) {
                continue;
            }
            $seen_engines[] = $engine_id;
            foreach ($host['containers'] as $row) {
                $container_id = self::upsertContainer($engine_id, $host, $row, $now, $stats);
                if ($container_id > 0) {
                    $seen_containers[] = $container_id;
                    $stats['seen']++;
                }
            }
        }

        $stats['message'] = self::trashMissing($seen_engines, $seen_containers, $max_trash_percent, $stats);
        $stats['message'] = sprintf(
            '%d container(s) seen on %d host(s): %d created, %d updated, %d restored, %d moved to the trashbin. %s',
            $stats['seen'],
            count($seen_engines),
            $stats['created'],
            $stats['updated'],
            $stats['restored'],
            $stats['trashed'],
            $stats['message']
        );
        self::log($stats['message']);

        return $stats;
    }

    /**
     * Docker rows of the native inventory, grouped by host computer (active, non-template hosts only).
     *
     * @return array<int, array{computers_id: int, computer_name: string, entities_id: int, containers: array<string, array<string, mixed>>}>
     */
    private static function readDockerRows(): array
    {
        global $DB;

        $iterator = $DB->request([
            'SELECT'     => [
                'ivm.id AS ivm_id',
                'ivm.name',
                'ivm.uuid',
                'ivm.items_id AS computers_id',
                'st.name AS state',
                'c.name AS computer_name',
                'c.entities_id',
            ],
            'FROM'       => 'glpi_itemvirtualmachines AS ivm',
            'INNER JOIN' => [
                'glpi_virtualmachinetypes AS vt' => ['ON' => ['ivm' => 'virtualmachinetypes_id', 'vt' => 'id']],
                'glpi_computers AS c'            => ['ON' => ['ivm' => 'items_id', 'c' => 'id']],
            ],
            'LEFT JOIN'  => [
                'glpi_virtualmachinestates AS st' => ['ON' => ['ivm' => 'virtualmachinestates_id', 'st' => 'id']],
            ],
            'WHERE'      => [
                'ivm.itemtype'   => 'Computer',
                'ivm.is_deleted' => 0,
                'vt.name'        => Engine::TYPE_DOCKER, // case-insensitive collation: "Docker" matches too
                'c.is_deleted'   => 0,
                'c.is_template'  => 0,
            ],
            'ORDER'      => ['ivm.items_id', 'ivm.name'],
        ]);

        $hosts = [];
        foreach ($iterator as $row) {
            $name = trim((string) $row['name']);
            if ($name === '') {
                continue;
            }
            $cid = (int) $row['computers_id'];
            $hosts[$cid] ??= [
                'computers_id'  => $cid,
                'computer_name' => (string) $row['computer_name'],
                'entities_id'   => (int) $row['entities_id'],
                'containers'    => [],
            ];
            // Docker names are unique per engine; keep the first row if core ever holds duplicates.
            $hosts[$cid]['containers'][mb_strtolower($name)] ??= [
                'ivm_id' => (int) $row['ivm_id'],
                'name'   => mb_substr($name, 0, 255),
                'uuid'   => mb_substr(trim((string) $row['uuid']), 0, 64),
                'state'  => mb_substr(trim((string) ($row['state'] ?? '')), 0, 32),
            ];
        }

        return $hosts;
    }

    /**
     * @param array<string, mixed> $host
     * @param array<string, int|string> $stats
     */
    private static function upsertEngine(array $host, string $now, array &$stats): int
    {
        $input = [
            'name'         => mb_substr('Docker - ' . $host['computer_name'], 0, 255),
            'entities_id'  => $host['entities_id'],
            'computers_id' => $host['computers_id'],
            'engine_type'  => Engine::TYPE_DOCKER,
            'is_dynamic'   => 1,
        ];

        return self::upsert(
            new Engine(),
            ['computers_id' => $host['computers_id'], 'engine_type' => Engine::TYPE_DOCKER],
            $input,
            $now,
            $stats,
            false
        );
    }

    /**
     * @param array<string, mixed> $host
     * @param array<string, mixed> $row
     * @param array<string, int|string> $stats
     */
    private static function upsertContainer(int $engine_id, array $host, array $row, string $now, array &$stats): int
    {
        $input = [
            'name'                        => $row['name'],
            'entities_id'                 => $host['entities_id'],
            'computers_id'                => $host['computers_id'],
            'plugin_container_engines_id' => $engine_id,
            'container_uid'               => $row['uuid'],
            'status'                      => $row['state'],
            'itemvirtualmachines_id'      => $row['ivm_id'],
            'is_dynamic'                  => 1,
        ];

        return self::upsert(
            new Container(),
            ['plugin_container_engines_id' => $engine_id, 'name' => $row['name']],
            $input,
            $now,
            $stats,
            true
        );
    }

    /**
     * Add or update one row through CommonDBTM (history kept); date_last_seen is written directly so that a plain
     * "still there" pass does not add a history line or bump date_mod.
     *
     * @param array<string, mixed> $criteria
     * @param array<string, mixed> $input
     * @param array<string, int|string> $stats
     */
    private static function upsert(
        Engine|Container $item,
        array $criteria,
        array $input,
        string $now,
        array &$stats,
        bool $count
    ): int {
        global $DB;

        if ($item->getFromDBByCrit($criteria)) {
            $id = (int) $item->getID();
            if ((int) $item->fields['is_deleted'] === 1) {
                $item->restore(['id' => $id]);
                if ($count) {
                    $stats['restored']++;
                }
                self::log(sprintf('Restored %s #%d "%s"', $item::class, $id, $input['name']));
            }

            $changes = [];
            foreach ($input as $field => $value) {
                if ((string) ($item->fields[$field] ?? '') !== (string) $value) {
                    $changes[$field] = $value;
                }
            }
            if ($changes !== []) {
                $item->update(['id' => $id] + $changes);
                if ($count) {
                    $stats['updated']++;
                }
            }
        } else {
            $id = (int) $item->add($input + ['date_last_seen' => $now]);
            if ($id <= 0) {
                self::log(sprintf('Could not create %s "%s"', $item::class, $input['name']));
                return 0;
            }
            if ($count) {
                $stats['created']++;
            }
        }

        $DB->update($item::getTable(), ['date_last_seen' => $now], ['id' => $id]);

        return $id;
    }

    /**
     * Move to the trashbin the active engines and containers not seen in this run, behind the guards.
     *
     * @param int[] $seen_engines
     * @param int[] $seen_containers
     * @param array<string, int|string> $stats
     */
    private static function trashMissing(array $seen_engines, array $seen_containers, int $max_trash_percent, array &$stats): string
    {
        $known = countElementsInTable(Container::getTable(), ['is_deleted' => 0]);

        $missing_containers = self::activeIdsNotIn(Container::getTable(), $seen_containers);
        $missing_engines    = self::activeIdsNotIn(Engine::getTable(), $seen_engines);

        if ($missing_containers === [] && $missing_engines === []) {
            return '';
        }

        if ($seen_engines === []) {
            $reason = 'No Docker container in the inventory at all while containers are known: nothing moved to the trashbin.';
            self::log($reason);
            return $reason;
        }

        // $known counts the seen containers (and the restored ones) too: it is the population before this decision.
        $ratio = $known > 0 ? (count($missing_containers) * 100 / $known) : 0;
        if ($known >= self::MIN_GUARDED_POPULATION && $ratio > $max_trash_percent) {
            $reason = sprintf(
                'Guard: %d of %d known containers (%.0f %%) are no longer reported, above the %d %% limit: nothing moved '
                . 'to the trashbin. If expected, raise the parameter of the automatic action for one run.',
                count($missing_containers),
                $known,
                $ratio,
                $max_trash_percent
            );
            self::log($reason);
            return $reason;
        }

        foreach ($missing_containers as $id) {
            $item = new Container();
            if ($item->getFromDB($id) && $item->delete(['id' => $id])) {
                $stats['trashed']++;
                self::log(sprintf('Moved to the trashbin: container #%d "%s" (no longer reported)', $id, $item->fields['name']));
            }
        }
        foreach ($missing_engines as $id) {
            $item = new Engine();
            if ($item->getFromDB($id) && $item->delete(['id' => $id])) {
                self::log(sprintf('Moved to the trashbin: engine #%d "%s" (no container reported)', $id, $item->fields['name']));
            }
        }

        return '';
    }

    /**
     * @param int[] $seen
     * @return int[]
     */
    private static function activeIdsNotIn(string $table, array $seen): array
    {
        global $DB;

        $where = ['is_deleted' => 0, 'is_dynamic' => 1];
        if ($seen !== []) {
            // An empty IN list throws: only add the exclusion when there is something to exclude.
            $where['NOT'] = ['id' => array_values(array_unique($seen))];
        }

        $ids = [];
        foreach ($DB->request(['SELECT' => ['id'], 'FROM' => $table, 'WHERE' => $where]) as $row) {
            $ids[] = (int) $row['id'];
        }

        return $ids;
    }

    private static function log(string $message): void
    {
        Toolbox::logInFile(self::LOG, $message . "\n", true);
    }
}
