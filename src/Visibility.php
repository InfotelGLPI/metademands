<?php

/**
 * -------------------------------------------------------------------------
 * metademands plugin for GLPI
 * Copyright (C) 2018-2026 by the metademands Development Team.
 *
 * https://github.com/InfotelGLPI/metademands
 * -------------------------------------------------------------------------
 *
 * LICENSE
 *
 * This file is part of metademands.
 *
 * metademands is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * metademands is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with metademands. If not, see <http://www.gnu.org/licenses/>.
 * --------------------------------------------------------------------------
 */

namespace GlpiPlugin\Metademands;

use CommonDBChild;
use CommonDBTM;
use DBConnection;
use DbUtils;
use Glpi\Application\View\TemplateRenderer;
use Migration;
use Profile_User;
use Session;
use Toolbox;

/**
 * Profiles and users allowed to enter a meta-demand, or excluded from it, beside its groups
 * (Group): the visibility of the meta-demand (GroupConfig) applies to the three of them, as
 * the allow list of the forms of the core does (a user named, a group of the user, the
 * active profile of the user). See Group::isUserHaveRight().
 */
class Visibility extends CommonDBChild
{
    public static string $rightname = 'plugin_metademands';

    public static string $itemtype = Metademand::class;
    public static string $items_id = 'plugin_metademands_metademands_id';

    /** Types that can be added, beside the groups */
    public const ITEMTYPES = [\Profile::class, \User::class];

    public static function getTypeName($nb = 0)
    {
        return __('Profiles and users', 'metademands');
    }

    public static function canView(): bool
    {
        return Session::haveRight(self::$rightname, READ);
    }

    public static function canCreate(): bool
    {
        return Session::haveRightsOr(self::$rightname, [CREATE, UPDATE, DELETE]);
    }

    public static function getIcon()
    {
        return "ti ti-user-shield";
    }

    public static function install(Migration $migration)
    {
        global $DB;

        $default_charset   = DBConnection::getDefaultCharset();
        $default_collation = DBConnection::getDefaultCollation();
        $default_key_sign  = DBConnection::getDefaultPrimaryKeySignOption();
        $table             = self::getTable();

        if (!$DB->tableExists($table)) {
            $query = "CREATE TABLE `$table` (
                        `id`                                int {$default_key_sign} NOT NULL auto_increment,
                        `entities_id`                       int {$default_key_sign} NOT NULL DEFAULT '0',
                        `plugin_metademands_metademands_id` int {$default_key_sign} NOT NULL DEFAULT '0',
                        `itemtype`                          varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
                        `items_id`                          int {$default_key_sign} NOT NULL DEFAULT '0',
                        PRIMARY KEY (`id`),
                        UNIQUE KEY `unicity` (`plugin_metademands_metademands_id`, `itemtype`, `items_id`),
                        KEY `item` (`itemtype`, `items_id`),
                        KEY `entities_id` (`entities_id`)
               ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC;";

            $DB->doQuery($query);
        }
    }

    public static function uninstall()
    {
        global $DB;

        $DB->dropTable(self::getTable(), true);
    }

    /**
     * Profiles and users of a meta-demand
     *
     * @return array{profiles: list<int>, users: list<int>}
     */
    public static function getItemsIds(int $metademands_id): array
    {
        $ids = ['profiles' => [], 'users' => []];
        foreach ((new self())->find(['plugin_metademands_metademands_id' => $metademands_id]) as $row) {
            if ($row['itemtype'] === \Profile::class) {
                $ids['profiles'][] = (int) $row['items_id'];
            } elseif ($row['itemtype'] === \User::class) {
                $ids['users'][] = (int) $row['items_id'];
            }
        }

        return $ids;
    }

    /**
     * Users a manager of meta-demands may add: those having a profile in one of the active
     * entities of the session, as the user dropdown offers them
     *
     * @param list<int> $users_id
     *
     * @return list<int>
     */
    public static function filterReachableUsers(array $users_id): array
    {
        global $DB;

        $users_id = array_values(array_unique(array_filter(array_map('intval', $users_id))));
        if ($users_id === []) {
            return [];
        }

        $dbu      = new DbUtils();
        $iterator = $DB->request([
            'SELECT'     => ['glpi_users.id'],
            'DISTINCT'   => true,
            'FROM'       => 'glpi_users',
            'INNER JOIN' => [
                Profile_User::getTable() => [
                    'ON' => [Profile_User::getTable() => 'users_id', 'glpi_users' => 'id'],
                ],
            ],
            'WHERE'      => [
                'glpi_users.id'         => $users_id,
                'glpi_users.is_deleted' => 0,
            ] + $dbu->getEntitiesRestrictCriteria(Profile_User::getTable(), '', '', true),
        ]);

        $reachable = [];
        foreach ($iterator as $row) {
            $reachable[] = (int) $row['id'];
        }

        return $reachable;
    }

    /**
     * Profiles that exist among the given ones
     *
     * @param list<int> $profiles_id
     *
     * @return list<int>
     */
    public static function filterExistingProfiles(array $profiles_id): array
    {
        $profiles_id = array_values(array_unique(array_filter(array_map('intval', $profiles_id))));
        if ($profiles_id === []) {
            return [];
        }

        return array_map('intval', array_keys((new \Profile())->find(['id' => $profiles_id])));
    }

    public function prepareInputForAdd($input)
    {
        $itemtype = (string) ($input['itemtype'] ?? '');
        $items_id = (int) ($input['items_id'] ?? 0);
        if (!in_array($itemtype, self::ITEMTYPES, true) || $items_id <= 0) {
            return false;
        }
        $input['itemtype'] = $itemtype;
        $input['items_id'] = $items_id;

        // Once per meta-demand (unique key)
        if (countElementsInTable(self::getTable(), [
            'plugin_metademands_metademands_id' => (int) ($input['plugin_metademands_metademands_id'] ?? 0),
            'itemtype'                          => $itemtype,
            'items_id'                          => $items_id,
        ]) > 0) {
            return false;
        }

        return parent::prepareInputForAdd($input);
    }

    /**
     * The rows of a profile or a user purged
     */
    public static function cleanForItem(CommonDBTM $item): void
    {
        (new self())->deleteByCriteria([
            'itemtype' => $item::class,
            'items_id' => $item->getID(),
        ]);
    }

    /**
     * Profiles and users of the "Access rights" tab of a meta-demand, after its groups
     */
    public function showForMetademand(Metademand $item): bool
    {
        if (!self::canView()) {
            return false;
        }

        $metademands_id = (int) $item->getID();
        $canedit        = $item->can($metademands_id, UPDATE);

        $rows = [];
        $used = ['profiles' => [], 'users' => []];
        foreach ($this->find(['plugin_metademands_metademands_id' => $metademands_id], ['itemtype', 'id']) as $row) {
            $itemtype = (string) $row['itemtype'];
            if (!in_array($itemtype, self::ITEMTYPES, true)) {
                continue;
            }
            $object = new $itemtype();
            $found  = $object->getFromDB((int) $row['items_id']);
            if ($itemtype === \Profile::class) {
                $used['profiles'][(int) $row['items_id']] = (int) $row['items_id'];
            } else {
                $used['users'][(int) $row['items_id']] = (int) $row['items_id'];
            }
            $rows[] = [
                'id'       => (int) $row['id'],
                'is_user'  => $itemtype === \User::class,
                'type'     => $itemtype::getTypeName(1),
                'link'     => $found ? $object->getLink() : '',
                'name'     => $found ? '' : sprintf(__('%1$s (%2$s)'), __('Item not found'), $row['items_id']),
            ];
        }

        $groupconfig = new GroupConfig();
        $visibility  = $groupconfig->getFromDBByCrit(['plugin_metademands_metademands_id' => $metademands_id])
            ? (int) $groupconfig->fields['visibility']
            : 0;

        TemplateRenderer::getInstance()->display('@metademands/visibility.html.twig', [
            'action'        => Toolbox::getItemTypeFormURL(self::class),
            'metademand_id' => $metademands_id,
            'canedit'       => $canedit,
            'used_profiles' => array_values($used['profiles']),
            'used_users'    => array_values($used['users']),
            'rows'          => $rows,
            'excluding'     => $visibility === 1,
            'itemtype'      => self::class,
        ]);

        return true;
    }

    public function rawSearchOptions()
    {
        $tab = [];

        $tab[] = [
            'id'   => 'common',
            'name' => self::getTypeName(1),
        ];

        $tab[] = [
            'id'       => '30',
            'table'    => $this->getTable(),
            'field'    => 'id',
            'name'     => __('ID'),
            'datatype' => 'number',
        ];

        return $tab;
    }

    public function getForbiddenStandardMassiveAction()
    {
        $forbidden = parent::getForbiddenStandardMassiveAction();

        $forbidden[] = 'update';
        $forbidden[] = 'clone';
        $forbidden[] = 'add_transfer_list';
        return $forbidden;
    }
}
