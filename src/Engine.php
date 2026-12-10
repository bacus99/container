<?php

/**
 * Container - GLPI Plugin
 *
 * @license   GPL-3.0-or-later
 */

namespace GlpiPlugin\Container;

use CommonDBTM;
use Computer;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use Log;

/**
 * A container engine (Docker) running on a host computer: Assets > Container engines.
 * One engine per host and engine type. Inventory-driven and read-only, like Container.
 */
class Engine extends CommonDBTM
{
    public const TYPE_DOCKER = 'docker';

    /** @var string */
    public static $rightname = Profile::RIGHT_ACCESS;

    /** @var bool */
    public $dohistory = true;

    public static function getTypeName($nb = 0)
    {
        return _n('Container engine', 'Container engines', $nb, 'container');
    }

    public static function getIcon()
    {
        return 'ti ti-brand-docker';
    }

    public static function getSectorizedDetails(): array
    {
        return ['assets', self::class];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canUpdate(): bool
    {
        return false;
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
        $this->addStandardTab(Container::class, $ong, $options);
        $this->addStandardTab(Log::class, $ong, $options);

        return $ong;
    }

    /**
     * Purging an engine purges its containers (they cannot exist without it).
     */
    public function cleanDBonPurge()
    {
        (new Container())->deleteByCriteria(['plugin_container_engines_id' => (int) $this->getID()], true);
    }

    public function showForm($ID, array $options = [])
    {
        if ((int) $ID <= 0 || !$this->can((int) $ID, READ)) {
            return false;
        }

        $computer = new Computer();
        $has_computer = $computer->getFromDB((int) $this->fields['computers_id']);

        TemplateRenderer::getInstance()->display('@container/engine.html.twig', [
            'item'          => $this,
            'computer_name' => $has_computer ? $computer->getName() : '',
            'computer_url'  => $has_computer && $computer->canViewItem() ? Computer::getFormURLWithID($computer->getID()) : '',
            'nb_containers' => countElementsInTable(Container::getTable(), [
                'plugin_container_engines_id' => (int) $ID,
                'is_deleted'                  => 0,
            ]),
        ]);

        return true;
    }

    public function rawSearchOptions()
    {
        $tab   = parent::rawSearchOptions();
        $table = self::getTable();

        $tab[] = ['id' => 2, 'table' => $table, 'field' => 'id', 'name' => __('ID'), 'datatype' => 'number', 'massiveaction' => false];
        $tab[] = ['id' => 3, 'table' => $table, 'field' => 'engine_type', 'name' => __('Engine', 'container'), 'datatype' => 'string', 'massiveaction' => false];
        $tab[] = [
            'id'            => 6,
            'table'         => Computer::getTable(),
            'field'         => 'name',
            'name'          => __('Host', 'container'),
            'datatype'      => 'itemlink',
            'massiveaction' => false,
        ];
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
