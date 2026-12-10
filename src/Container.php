<?php

/**
 * Container - GLPI Plugin
 *
 * @license   GPL-3.0-or-later
 */

namespace GlpiPlugin\Container;

use CommonDBTM;
use CommonGLPI;
use Computer;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use Log;
use Session;

/**
 * A container (Docker) as an independent asset: Assets > Containers.
 *
 * Rows are created and refreshed by the automatic action (Sync) from the Docker entries GLPI's native inventory
 * already stores on the host computer; users can view, trash, restore and purge them, not create or edit them.
 */
class Container extends CommonDBTM
{
    /** @var string */
    public static $rightname = Profile::RIGHT_ACCESS;

    /** @var bool */
    public $dohistory = true;

    public static function getTypeName($nb = 0)
    {
        return _n('Container', 'Containers', $nb, 'container');
    }

    public static function getIcon()
    {
        return 'ti ti-box';
    }

    public static function getSectorizedDetails(): array
    {
        return ['assets', self::class];
    }

    public static function canCreate(): bool
    {
        return false; // created by the synchronization only
    }

    public static function canUpdate(): bool
    {
        return false; // inventory-driven, read-only
    }

    public function getRights($interface = 'central')
    {
        return Profile::itemRights();
    }

    public function getForbiddenStandardMassiveAction()
    {
        $forbidden   = parent::getForbiddenStandardMassiveAction();
        $forbidden[] = 'update';
        $forbidden[] = 'clone';
        $forbidden[] = 'add_transfer_list';

        return $forbidden;
    }

    public function defineTabs($options = [])
    {
        $ong = [];
        $this->addDefaultFormTab($ong);
        $this->addStandardTab(Log::class, $ong, $options);

        return $ong;
    }

    public function showForm($ID, array $options = [])
    {
        if ((int) $ID <= 0 || !$this->can((int) $ID, READ)) {
            return false;
        }

        $engine = new Engine();
        $has_engine = $engine->getFromDB((int) $this->fields['plugin_container_engines_id']);
        $computer = new Computer();
        $has_computer = $computer->getFromDB((int) $this->fields['computers_id']);

        TemplateRenderer::getInstance()->display('@container/container.html.twig', [
            'item'          => $this,
            'engine_name'   => $has_engine ? $engine->getName() : '',
            'engine_url'    => $has_engine ? Engine::getFormURLWithID($engine->getID()) : '',
            'computer_name' => $has_computer ? $computer->getName() : '',
            'computer_url'  => $has_computer && $computer->canViewItem() ? Computer::getFormURLWithID($computer->getID()) : '',
        ]);

        return true;
    }

    // ------------------------------------------------------------------ tabs on Computer and Engine

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($withtemplate || !self::canView() || !($item instanceof Computer || $item instanceof Engine) || $item->isNewItem()) {
            return '';
        }

        $nb = countElementsInTable(self::getTable(), [self::parentCriteria($item), 'is_deleted' => 0]);
        if ($nb === 0 && $item instanceof Computer) {
            // Not a container host: no tab, keep other computers uncluttered.
            return '';
        }

        return self::createTabEntry(
            self::getTypeName(Session::getPluralNumber()),
            !empty($_SESSION['glpishow_count_on_tabs']) ? $nb : 0,
            $item::class,
            self::getIcon()
        );
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        // ajax/common.tabs.php only checks the host's right before calling this: check the plugin right too.
        if (!self::canView() || !($item instanceof Computer || $item instanceof Engine)) {
            return false;
        }

        TemplateRenderer::getInstance()->display('@container/container_list.html.twig', [
            'rows' => self::listFor($item),
        ]);

        return true;
    }

    /**
     * @return array<string, int> WHERE criterion selecting the containers of a host computer or of an engine.
     */
    private static function parentCriteria(CommonGLPI $item): array
    {
        return $item instanceof Engine
            ? ['plugin_container_engines_id' => (int) $item->getID()]
            : ['computers_id' => (int) $item->getID()];
    }

    /**
     * Active containers of a host or an engine, limited to the user's entities.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function listFor(CommonGLPI $item): array
    {
        global $DB;

        $table  = self::getTable();
        $etable = Engine::getTable();
        $rows   = [];

        $iterator = $DB->request([
            'SELECT'    => [
                "$table.id", "$table.name", "$table.status", "$table.container_uid",
                "$table.date_last_seen", "$table.plugin_container_engines_id",
                "$etable.name AS engine_name",
            ],
            'FROM'      => $table,
            'LEFT JOIN' => [
                $etable => ['ON' => [$table => 'plugin_container_engines_id', $etable => 'id']],
            ],
            'WHERE'     => [
                "$table.is_deleted" => 0,
                self::prefixed($table, self::parentCriteria($item)),
                getEntitiesRestrictCriteria($table, '', '', true),
            ],
            'ORDER'     => ["$etable.name", "$table.name"],
        ]);

        foreach ($iterator as $row) {
            $rows[] = $row + [
                'url'        => self::getFormURLWithID((int) $row['id']),
                'engine_url' => Engine::getFormURLWithID((int) $row['plugin_container_engines_id']),
            ];
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $criteria
     * @return array<string, mixed>
     */
    private static function prefixed(string $table, array $criteria): array
    {
        $out = [];
        foreach ($criteria as $field => $value) {
            $out["$table.$field"] = $value;
        }
        return $out;
    }

    // ------------------------------------------------------------------ search

    public function rawSearchOptions()
    {
        $tab   = parent::rawSearchOptions(); // 'common' header, 1 = name (itemlink), 86 = is_recursive
        $table = self::getTable();

        $tab[] = ['id' => 2, 'table' => $table, 'field' => 'id', 'name' => __('ID'), 'datatype' => 'number', 'massiveaction' => false];
        $tab[] = ['id' => 4, 'table' => $table, 'field' => 'status', 'name' => __('Status'), 'datatype' => 'string', 'massiveaction' => false];
        $tab[] = [
            'id'            => 5,
            'table'         => Engine::getTable(),
            'field'         => 'name',
            'name'          => Engine::getTypeName(1),
            'datatype'      => 'itemlink',
            'massiveaction' => false,
        ];
        $tab[] = [
            'id'            => 6,
            'table'         => Computer::getTable(),
            'field'         => 'name',
            'name'          => __('Host', 'container'),
            'datatype'      => 'itemlink',
            'massiveaction' => false,
        ];
        $tab[] = ['id' => 7, 'table' => $table, 'field' => 'container_uid', 'name' => __('Container ID', 'container'), 'datatype' => 'string', 'massiveaction' => false];
        $tab[] = ['id' => 8, 'table' => $table, 'field' => 'date_last_seen', 'name' => __('Last seen in inventory', 'container'), 'datatype' => 'datetime', 'massiveaction' => false];
        $tab[] = ['id' => 16, 'table' => $table, 'field' => 'comment', 'name' => __('Comments'), 'datatype' => 'text', 'massiveaction' => false];
        $tab[] = ['id' => 19, 'table' => $table, 'field' => 'date_mod', 'name' => __('Last update'), 'datatype' => 'datetime', 'massiveaction' => false];
        $tab[] = ['id' => 121, 'table' => $table, 'field' => 'date_creation', 'name' => __('Creation date'), 'datatype' => 'datetime', 'massiveaction' => false];
        $tab[] = [
            'id'            => 80,
            'table'         => Entity::getTable(),
            'field'         => 'completename',
            'name'          => Entity::getTypeName(1),
            'datatype'      => 'dropdown',
            'massiveaction' => false,
        ];

        return $tab;
    }
}
