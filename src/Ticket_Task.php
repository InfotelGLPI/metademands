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

use CommonDBTM;
use CommonGLPI;
use DBConnection;
use DbUtils;
use Migration;
use Session;
use User;

/**
 * Class Ticket_Task
 */
class Ticket_Task extends CommonDBTM
{
    public static string $rightname = 'plugin_metademands';

    public static $itemtype = Task::class;
    public static $items_id = 'plugin_metademands_tasks_id';

    /**
     * functions mandatory
     * getTypeName(), canCreate(), canView()
     *
     * @param int $nb
     *
     * @return string
     */
    public static function getTypeName($nb = 0)
    {
        return __('Task creation', 'metademands');
    }

    /**
     * @return bool|int
     */
    public static function canView(): bool
    {
        return Session::haveRight(self::$rightname, READ);
    }

    /**
     * @return bool
     */
    public static function canCreate(): bool
    {
        return Session::haveRightsOr(self::$rightname, [CREATE, UPDATE, DELETE]);
    }

    /**
     * A link is read with its ticket; only the submission of a form writes one, never a
     * generic route (REST API, generic form route): the table carries no entity
     */
    public function canViewItem(): bool
    {
        $tickets_id = (int) ($this->fields['tickets_id'] ?? 0);

        // can() on an id 0 would evaluate the creation of a ticket
        return $tickets_id > 0 && (new \Ticket())->can($tickets_id, READ);
    }

    public function canCreateItem(): bool
    {
        return false;
    }

    public function canUpdateItem(): bool
    {
        return false;
    }

    public function canDeleteItem(): bool
    {
        return false;
    }

    public function canPurgeItem(): bool
    {
        return false;
    }

    public function post_addItem()
    {
        parent::post_addItem();

        // A son ticket of the meta-demand: linked, as its parent, to the tickets chosen in the form
        Metademand::linkSonTickets(
            (int) ($this->fields['tickets_id'] ?? 0),
            (int) ($this->fields['parent_tickets_id'] ?? 0),
        );
    }

    public static function install(Migration $migration)
    {
        global $DB;

        $default_charset   = DBConnection::getDefaultCharset();
        $default_collation = DBConnection::getDefaultCollation();
        $default_key_sign  = DBConnection::getDefaultPrimaryKeySignOption();
        $table  = self::getTable();

        if (!$DB->tableExists($table)) {
            $query = "CREATE TABLE `$table` (
                        `id` int {$default_key_sign} NOT NULL auto_increment,
                        `plugin_metademands_tasks_id` int {$default_key_sign} NOT NULL DEFAULT '0',
                        `level`                       int          NOT NULL DEFAULT '0',
                        `tickets_id`                  int {$default_key_sign} NOT NULL DEFAULT '0',
                        `parent_tickets_id`           int {$default_key_sign} NOT NULL DEFAULT '0',
                        PRIMARY KEY (`id`),
                        KEY `plugin_metademands_tasks_id` (`plugin_metademands_tasks_id`),
                        KEY `tickets_id` (`tickets_id`),
                        KEY `parent_tickets_id` (`parent_tickets_id`)
               ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC;";

            $DB->doQuery($query);
        }

        $migration->dropForeignKeyContraint($table, 'glpi_plugin_metademands_tickets_tasks_ibfk_1');

        //version 3.3.0
        if (!isIndex($table, "parent_tickets_id")) {
            $migration->addKey($table, "parent_tickets_id");
        }
        if (!isIndex($table, "tickets_id")) {
            $migration->addKey($table, "tickets_id");
        }
        if (!isIndex($table, "plugin_metademands_tasks_id")) {
            $migration->addKey($table, "plugin_metademands_tasks_id");
        }
    }

    public static function uninstall()
    {
        global $DB;

        $DB->dropTable(self::getTable(), true);
    }

    /**
     * Display tab for each users
     *
     * @param CommonGLPI $item
     * @param int $withtemplate
     * @return array|string
     */
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {

        if (!$withtemplate) {
            if ($item->getType() == Metademand::class) {
                if ($_SESSION['glpishow_count_on_tabs']) {
                    $dbu = new DbUtils();
                    return self::createTabEntry(
                        self::getTypeName(),
                        $dbu->countElementsInTable(
                            $this->getTable(),
                            ["plugin_metademands_metademands_id" => $item->getID()],
                        ),
                    );
                }
                return self::getTypeName();
            }
        }
        return '';
    }

    /**
     * Display content for each users
     *
     * @static
     * @param CommonGLPI $item
     * @param int $tabnum
     * @param int $withtemplate
     * @return bool|true
     */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        $field = new self();

        if ($item->getType() == Metademand::class) {
            //         $field->showPluginFromItems($item);
        }
        return true;
    }

    /**
     * @param $field
     * @param $name (default '')
     * @param $values (default '')
     * @param $options   array
     *
     * @return string
     **@since version 0.84
     *
     */
    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {

        if (!is_array($values)) {
            $values = [$field => $values];
        }
        $options['display'] = false;
        $options['toadd'] = ['mygroups' => __('My groups')];
        $options['name'] = $name;
        switch ($field) {
            case 'id':
                return \Group::dropdown($options);
                break;


            case 'plugin_metademands_tasks_id':
                unset($options['toadd']);
                $right = "own_ticket";
                $options = [ 'display' => false,
                    'name' => $name,
                    'entity'      => $_SESSION['glpiactive_entity'],
                    'right'       => $right,
                    'ldap_import' => true];
                return User::dropdown($options);
                break;

        }

        return parent::getSpecificValueToSelect($field, $name, $values, $options);
    }

    /**
     * display a value according to a field
     *
     * @param $field     String         name of the field
     * @param $values    String / Array with the value to display
     * @param $options   array
     *
     * @return a string
     **@since version 0.83
     *
     */
    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {

        if (!is_array($values)) {
            $values = [$field => $values];
        }
        switch ($field) {
            //         case 'id':
            //            return "okkk";
            //            break;
        }
        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    /**
     * display a value according to a field
     *
     * @param $field     String         name of the field
     * @param $values    String / Array with the value to display
     * @param $options   Array          of option
     *
     * @return a string
     **@since version 0.83
     *
     */
    public static function getFirstTicket($ticket_id)
    {

        $self = new self();
        if ($self->getFromDBByCrit(['tickets_id' => $ticket_id])) {
            return self::getFirstTicket($self->fields['parent_tickets_id']);
        } else {
            return $ticket_id;
        }
    }

}
