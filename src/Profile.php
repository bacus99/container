<?php

namespace GlpiPlugin\Container;

use CommonDBTM;
use CommonGLPI;
use Html;
use Profile as GlpiProfile;
use ProfileRight;
use Session;

class Profile extends CommonDBTM
{
    public const RIGHT_ACCESS = 'plugin_container_access';

    public static function getTypeName($nb = 0): string
    {
        return Container::getTypeName(Session::getPluralNumber());
    }

    public static function getIcon(): string
    {
        return 'ti ti-box';
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof GlpiProfile && $item->getID() > 0) {
            return self::createTabEntry(self::getTypeName(), 0, $item::class, self::getIcon());
        }

        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if ($item instanceof GlpiProfile) {
            $profile = new self();
            $profile->displayRightsForm($item->getID());
        }

        return true;
    }

    public function displayRightsForm(int $profiles_id): bool
    {
        $canedit = Session::haveRightsOr(self::$rightname, [CREATE, UPDATE, PURGE]);
        if (!self::canView()) {
            return false;
        }

        $profile = new GlpiProfile();
        $profile->getFromDB($profiles_id);

        if ($canedit) {
            echo '<form method="post" action="' . htmlspecialchars(GlpiProfile::getFormURL()) . '">';
        }

        $profile->displayRightsChoiceMatrix(self::getAllRights(), [
            'canedit'       => $canedit,
            'default_class' => 'tab_bg_2',
        ]);

        if ($canedit) {
            echo '<div class="text-center mt-3">';
            echo Html::hidden('id', ['value' => $profiles_id]);
            echo Html::submit(__('Save'), ['name' => 'update', 'class' => 'btn btn-primary']);
            echo '</div>';
            Html::closeForm();
        }

        return true;
    }

    /**
     * Rights of the inventory-driven assets (Container, Engine): no create / update, rows come from the sync.
     *
     * @return array<int, string>
     */
    public static function itemRights(): array
    {
        return [
            READ   => __('Read'),
            DELETE => _x('button', 'Put in trashbin'),
            PURGE  => _x('button', 'Delete permanently'),
        ];
    }

    public static function getAllRights(): array
    {
        return [
            [
                'itemtype' => Container::class,
                'label'    => __('Containers and container engines', 'container'),
                'field'    => self::RIGHT_ACCESS,
                'rights'   => self::itemRights(),
            ],
        ];
    }

    public static $rightname = 'profile';

    public static function install(): void
    {
        global $DB;

        $right = self::RIGHT_ACCESS;
        $existing_profiles = [];
        if ($DB->tableExists('glpi_profilerights')) {
            foreach ($DB->request([
                'SELECT' => ['profiles_id'],
                'FROM'   => 'glpi_profilerights',
                'WHERE'  => ['name' => $right],
            ]) as $row) {
                $existing_profiles[(int)$row['profiles_id']] = true;
            }
        }

        if (empty($existing_profiles)) {
            ProfileRight::addProfileRights([$right]);
        } else {
            foreach ($DB->request([
                'SELECT' => ['id'],
                'FROM'   => 'glpi_profiles',
            ]) as $profile) {
                $profiles_id = (int)$profile['id'];
                if (!isset($existing_profiles[$profiles_id])) {
                    $DB->insert('glpi_profilerights', [
                        'profiles_id' => $profiles_id,
                        'name'        => $right,
                        'rights'      => 0,
                    ]);
                }
            }
        }

        // Default Super-Admin profile (id 4): every right of the assets (also on upgrade from 0.1.0, which had READ).
        $DB->update(
            'glpi_profilerights',
            ['rights' => READ | DELETE | PURGE],
            ['profiles_id' => 4, 'name' => $right]
        );

        // The Profile form caches the list of all possible rights.
        ProfileRight::cleanAllPossibleRights();
    }

    public static function uninstall(): void
    {
        ProfileRight::deleteProfileRights([self::RIGHT_ACCESS]);
    }
}
