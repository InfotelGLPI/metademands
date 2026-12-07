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
use CommonGLPI;
use DBConnection;
use DbUtils;
use Glpi\Application\View\TemplateRenderer;
use Glpi\DBAL\QueryExpression;
use Html;
use MassiveAction;
use Migration;
use Session;
use Toolbox;

/**
 * Class Task
 */
class Task extends CommonDBChild
{
    public static string $rightname = 'plugin_metademands';

    public static string $itemtype = Metademand::class;
    public static string $items_id = 'plugin_metademands_metademands_id';

    public const TICKET_TYPE     = 0;
    public const METADEMAND_TYPE = 1;
    public const TASK_TYPE       = 2;
    public const MAIL_TYPE = 3;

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
        return __('Child creation', 'metademands');
    }


    public static function getIcon()
    {
        return "ti ti-pencil-plus";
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
     * @return bool|int
     */
    public static function canPurge(): bool
    {
        return Session::haveRight(self::$rightname, PURGE);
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
                        `name`                              varchar(255)                    DEFAULT NULL,
                        `completename`                      varchar(255)                    DEFAULT NULL,
                        `comment`                           text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                        `entities_id`                       int {$default_key_sign} NOT NULL           DEFAULT '0',
                        `is_recursive`                      int                     NOT NULL           DEFAULT '0',
                        `level`                             int                     NOT NULL           DEFAULT '0',
                        `type`                              int                     NOT NULL           DEFAULT '0',
                        `ancestors_cache`                   text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                        `sons_cache`                        text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                        `plugin_metademands_tasks_id`       int {$default_key_sign} NOT NULL           DEFAULT '0',
                        `plugin_metademands_metademands_id` int {$default_key_sign} NOT NULL           DEFAULT '0',
                        `block_use`                         varchar(255)            NOT NULL           DEFAULT '[]',
                        `useBlock`                          tinyint                 NOT NULL           DEFAULT '1',
                        `formatastable`                     tinyint                 NOT NULL           DEFAULT '1',
                        `block_parent_ticket_resolution`    tinyint                 NOT NULL           DEFAULT '1',
                        PRIMARY KEY (`id`),
                        KEY `plugin_metademands_metademands_id` (`plugin_metademands_metademands_id`),
                        KEY `plugin_metademands_tasks_id` (`plugin_metademands_tasks_id`),
                        KEY `entities_id` (`entities_id`),
                        KEY `type` (`type`)
               ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC;";

            $DB->doQuery($query);
        }

        $migration->dropForeignKeyContraint($table, 'glpi_plugin_metademands_tasks_ibfk_1');

        //version 2.7.5
        if (!$DB->fieldExists($table, "block_use")) {
            $migration->addField($table, "block_use", "varchar(255) NOT NULL DEFAULT '[]'");
            $migration->migrationOneTable($table);
        }
        //version 2.7.9 - renamed formatastable in 3.0.0: never re-added on a table that has it
        // (fresh installs create formatastable directly)
        if (!$DB->fieldExists($table, "hideTable", false)
            && !$DB->fieldExists($table, "formatastable", false)) {
            $migration->addField($table, "hideTable", "tinyint NOT NULL DEFAULT '0'");
            $migration->migrationOneTable($table);
        }
        if (!$DB->fieldExists($table, "useBlock")) {
            $migration->addField($table, "useBlock", "tinyint NOT NULL DEFAULT '1'");
            $migration->migrationOneTable($table);
        }

        //version 3.0.0
        if ($DB->fieldExists($table, "hideTable", false)
            && $DB->fieldExists($table, "formatastable", false)) {
            // hideTable re-added next to formatastable by the former 2.7.9 step: changeField()
            // would drop formatastable - the setting of every task - and rename hideTable over it
            $migration->dropField($table, 'hideTable');
            $migration->migrationOneTable($table);
        } elseif ($DB->fieldExists($table, "hideTable", false)) {
            $migration->changeField($table, 'hideTable', 'formatastable', "tinyint NOT NULL DEFAULT '1'");
            $migration->migrationOneTable($table);
            $query = $DB->buildUpdate(
                $table,
                [
                    'formatastable' => 1,
                ],
                [new QueryExpression('true')],
            );
            $DB->doQuery($query);
        }

        //version 3.2.19
        $migration->changeField($table, 'formatastable', 'formatastable', "tinyint NOT NULL DEFAULT '1'");

        //version 3.3.0
        if (!$DB->fieldExists($table, "is_recursive")) {
            $migration->addField($table, "is_recursive", "int NOT NULL DEFAULT '0'");
            $migration->migrationOneTable($table);
        }

        //version 3.3.7
        if (!$DB->fieldExists($table, "block_parent_ticket_resolution")) {
            $migration->addField($table, "block_parent_ticket_resolution", "tinyint NOT NULL DEFAULT '1'");
            $migration->migrationOneTable($table);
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
     * @param int        $withtemplate
     *
     * @return array|string
     */
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        $dbu = new DbUtils();
        if ($item->getType() == Metademand::class) {
            if ($_SESSION['glpishow_count_on_tabs']) {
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
        return '';
    }

    /**
     * Display content for each users
     *
     * @static
     *
     * @param CommonGLPI $item
     * @param int        $tabnum
     * @param int        $withtemplate
     *
     * @return bool|true
     * @throws \GlpitestSQLError
     */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        $field = new self();

        if ($item->getType() == Metademand::class) {
            $field->showTaskslist($item);
        }
        return true;
    }

    /**
     * Print the field form
     *
     * @param $item
     *
     * @return bool (display)
     * @throws \GlpitestSQLError
     */
    //    public function showTaskslist($item)
    //    {
    //        global $CFG_GLPI;
    //
    //        if (!$this->canview()) {
    //            return false;
    //        }
    //        if (!$this->cancreate()) {
    //            return false;
    //        }
    //
    //        $canedit = $item->can($item->fields['id'], UPDATE);
    //        $solved  = true;
    //        if ($canedit) {
    //            // Check if metademand tasks has been already created
    //
    //        }
    //
    //
    //        $this->listTasks($item, $canedit, $solved);
    //    }


    /**
     * Print the field form
     *
     * @param $ID integer ID of the item
     * @param $options array
     *     - target filename : where to go when done.
     *     - withtemplate boolean : template or basic item
     *
     * @return bool (display)
     * @throws \GlpitestSQLError
     */
    public function showForm($ID, $options = [])
    {
        if (!$this->canview()) {
            return false;
        }
        if (!$this->cancreate()) {
            return false;
        }

        //        $metademand = new Metademand();

        if (isset($options['parent']) && !empty($options['parent'])) {
            $item = $options['parent'];
        }

        if ($ID > 0) {

            $this->check($ID, READ);
            // The meta-demand of the task, not the posted parent (ajax/viewsubitem.php loads it
            // unchecked): the form lists its fields, its blocks and its tasks
            $item = new Metademand();
            if (!$item->getFromDB((int) $this->fields['plugin_metademands_metademands_id'])) {
                return false;
            }
        } else {
            // Create item
            $options['itemtype'] = get_class($item);
            $options['items_id'] = $item->getID();
            $options['plugin_metademands_metademands_id'] = $options['items_id'];
            //            $metademand->getFromDB($item->getID());
            // Create item
            $this->check(-1, CREATE, $options);
            $this->getEmpty();
        }

        $solved = false;
        if ($item->fields['maintenance_mode'] == 1) {
            $solved = true;
        } else {
            $solved = Ticket::isTicketSolved($item->getID());
        }

        $modal_rand = mt_rand();
        $type_rand  = mt_rand();

        $task_types = [];
        if ($solved && $ID <= 0) {
            $task_types = self::getTaskTypes($item->getID());

            // Only one metademand can be selected
            $metademand_tasks = $this->find([
                'plugin_metademands_metademands_id' => $item->getID(),
                'type' => self::METADEMAND_TYPE,
            ]);
            if (count($metademand_tasks)) {
                unset($task_types[self::METADEMAND_TYPE]);
            }
        }

        // Type of the form showTypeForm() prints first: an existing child's, or the default one
        // of a new child (the ticket, the task when the metademand creates tasks)
        if ($ID > 0) {
            $shown_type = (int) $this->fields['type'];
        } else {
            $shown_type = (int) ($item->fields['force_create_tasks'] ?? 0) === 1 ? self::TASK_TYPE : self::TICKET_TYPE;
        }

        TemplateRenderer::getInstance()->display('@metademands/task_form.html.twig', [
            'modal_id'    => 'modal_task_' . $item->getID() . $modal_rand,
            'is_new'      => $ID <= 0,
            'not_solved'  => !$solved,
            'item'        => $this,
            'parent'      => $item,
            'form_id'     => $ID,
            'options'     => $options + ['no_header' => true],
            'task_types'  => $task_types,
            'type_rand'   => $type_rand,
            'type_url'    => PLUGIN_METADEMANDS_WEBDIR . "/ajax/showAddTaskForm.php",
            // The object chosen as a card (public/scripts/child_object_form.js), then its
            // settings with the tags of the metademand beside them
            'cards'       => $ID <= 0 ? self::getChildObjectCards($item) : [],
            'shown_type'  => $shown_type,
            'with_tags'   => $shown_type !== self::METADEMAND_TYPE,
            'tag_groups'  => self::getTagGroups($item->getID()),
            'known_tags'  => self::getKnownTags($item->getID()),
        ]);

        return true;
    }

    /**
     * Print the part of the task form that depends on the task type.
     * TicketTask::showTicketTaskForm() and MailTask::showMailTaskForm() print their
     * markup, so task_form.html.twig calls this method where the form must appear.
     *
     * @param CommonDBTM $item   parent metademand
     * @param int        $ID     identifier of the task, 0 for a new one
     * @param bool       $solved whether the linked tickets are solved
     *
     * @return void
     */
    public function showTypeForm(CommonDBTM $item, $ID, $solved)
    {
        if ($ID > 0) {
            $type = $this->fields['type'];

            $tickettask = new TicketTask();
            $tickettask->getFromDBByCrit(["plugin_metademands_tasks_id" => $ID]);

            if ($type == self::TICKET_TYPE || $type == self::TASK_TYPE) {
                $values = [
                    'tickettask_id' => $tickettask->getID(),
                    'itilcategories_id' => $tickettask->fields['itilcategories_id'],
                    'type' => $type,
                    'parent_tasks_id' => $this->fields['plugin_metademands_tasks_id'],
                    'plugin_metademands_tasks_id' => $ID,
                    'content' => $tickettask->fields['content'],
                    'name' => $this->fields['name'],
                    'block_use' => json_decode($this->fields['block_use'], true),
                    'useBlock' => $this->fields['useBlock'],
                    'block_parent_ticket_resolution' => $this->fields['block_parent_ticket_resolution'],
                    'formatastable' => $this->fields['formatastable'],
                    'entities_id' => $this->fields['entities_id'],
                    'is_recursive' => $this->fields['is_recursive'],
                    'users_id_requester' => $tickettask->fields['users_id_requester'],
                    'users_id_observer' => $tickettask->fields['users_id_observer'],
                    'users_id_assign' => $tickettask->fields['users_id_assign'],
                    'groups_id_requester' => $tickettask->fields['groups_id_requester'],
                    'groups_id_observer' => $tickettask->fields['groups_id_observer'],
                    'groups_id_assign' => $tickettask->fields['groups_id_assign'],
                    'status' => $tickettask->fields['status'],
                    'requesttypes_id' => $tickettask->fields['requesttypes_id'],
                ];
            } elseif ($this->fields['type'] == self::MAIL_TYPE) {
                $mailtask = new MailTask();
                $mailtask->getFromDBByCrit(["plugin_metademands_tasks_id" => $ID]);
                $values = [
                    'mailtask_id' => $mailtask->getID(),
                    'type' => $type,
                    'itilcategories_id' => $mailtask->fields['itilcategories_id'] ?? 0,
                    'plugin_metademands_tasks_id' => $ID,
                    'content' => $mailtask->fields['content'] ?? "",
                    'name' => $this->fields['name'],
                    'block_use' => json_decode($this->fields['block_use'], true),
                    'useBlock' => $this->fields['useBlock'],
                    'block_parent_ticket_resolution' => $this->fields['block_parent_ticket_resolution'],
                    'formatastable' => $this->fields['formatastable'],
                    'entities_id' => $this->fields['entities_id'],
                    'is_recursive' => $this->fields['is_recursive'],
                    'users_id_recipient' => $mailtask->fields['users_id_recipient'] ?? 0,
                    'groups_id_recipient' => $mailtask->fields['groups_id_recipient'] ?? 0,
                ];
                MailTask::showMailTaskForm($item->getID(), $type, $values);
            } elseif ($type == self::METADEMAND_TYPE) {
                // The link of the child metademand: the task has no setting of its own
                $metademandtask = new MetademandTask();
                if ($metademandtask->getFromDBByCrit(['plugin_metademands_tasks_id' => $ID])) {
                    MetademandTask::showMetademandTaskForm(
                        $item->getID(),
                        $metademandtask->fields['destination_entities_id'] ?? -1,
                        (int) $metademandtask->fields['plugin_metademands_metademands_id'],
                    );
                } else {
                    MetademandTask::showMetademandTaskForm($item->getID());
                }
                return;
            } else {
                $values = [
                    'tickettask_id' => $tickettask->getID(),
                    'type' => $type,
                ];
            }
            if ($type != Task::MAIL_TYPE) {
                TicketTask::showTicketTaskForm($item->getID(), $solved, $type, $values);
            }
        } else {
            $type = "-1";
            if (Session::haveRight(\Ticket::$rightname, CREATE)) {
                $type = self::TICKET_TYPE;
            }
            if ($item->fields['force_create_tasks'] == 1) {
                $type = self::TASK_TYPE;
            }
            if ($type > -1) {
                TicketTask::showTicketTaskForm($item->getID(), $solved, $type);
            } else {
                TemplateRenderer::getInstance()->display('@metademands/alert.html.twig', [
                    'level'   => 'danger',
                    'message' => __("You don't have the ticket creation right", 'metademands'),
                ]);
            }
        }
    }


    public function sortByParentChild($data)
    {
        $sortedData = [];

        // Tasks indexed by id
        $indexedData = [];
        foreach ($data as $item) {
            $indexedData[$item['tasks_id']] = $item;
        }

        // Each root task, followed by its descendants
        foreach ($indexedData as $item) {
            if ($item['parent_task'] === 0) {
                self::addParentAndChildren($item, $sortedData, $indexedData);
            }
        }

        return $sortedData;
    }

    /**
     * Append a task, then its children recursively, to the sorted list.
     * A method rather than a function declared inside sortByParentChild(): that
     * declaration was fatal ("Cannot redeclare") on the second call of a request.
     */
    private static function addParentAndChildren(array $item, array &$sortedData, array $indexedData): void
    {
        $sortedData[] = $item;
        foreach ($indexedData as $child) {
            if ($child['parent_task'] == $item['tasks_id']) {
                self::addParentAndChildren($child, $sortedData, $indexedData);
            }
        }
    }

    /**
     * @param $item
     *
     * @throws \GlpitestSQLError
     */
    private function showTaskslist($item)
    {
        global $CFG_GLPI;

        $tasks = $this->getTasks($item->getID());

        $solved = false;
        if ($item->fields['maintenance_mode'] == 1) {
            $solved = true;
        } else {
            $solved = Ticket::isTicketSolved($item->getID());
        }

        if (!$solved) {
            $metademands = new Metademand();
            $metademands->showDuplication($item->getID());
        }

        $rand = mt_rand();
        $canedit = $item->can($item->getID(), UPDATE);

        // Shared container that AJAX-loads the add/edit sub-item form
        $viewchild_id = "viewchild" . $item->getID() . $rand;
        $viewsubitem_url = $CFG_GLPI["root_doc"] . "/ajax/viewsubitem.php";

        // The add button and the rows of the children load the task form into
        // $viewchild_id: data-md-subitem-* attributes, read by public/scripts/wizard_form.js.
        $subitem_params = [
            'type' => self::class,
            'parenttype' => get_class($item),
            $item->getForeignKeyField() => $item->getID(),
            'solved' => $solved,
        ];

        $known_tags = self::getKnownTags($item->getID());

        $field_names = [];
        $field_url = Toolbox::getItemTypeFormURL(Field::class);

        $entries = [];
        $tasks = $this->sortByParentChild($tasks);

        foreach ($tasks as $value) {
            $id = $value['tasks_id'];
            $is_basic = ($value['type'] == self::TICKET_TYPE
                || $value['type'] == self::TASK_TYPE
                || $value['type'] == self::MAIL_TYPE);

            $mailtask = null;
            if ($value['type'] == self::MAIL_TYPE) {
                $mailtask = new MailTask();
                $mailtask->getFromDBByCrit(['plugin_metademands_tasks_id' => $id]);
            }

            // Row highlight + optional link to a field option
            $row_class = "";
            $meta_class = "metademand_metademandtasks";
            $fieldopt = new FieldOption();
            $options = $fieldopt->find(["plugin_metademands_tasks_id" => $id]);
            // Fields whose answer launches this child, once each
            $condition_sources = [];
            foreach ($options as $option) {
                $fields_id = (int) $option['plugin_metademands_fields_id'];
                if (isset($condition_sources[$fields_id])) {
                    continue;
                }
                if (!array_key_exists($fields_id, $field_names)) {
                    $field = new Field();
                    $field_names[$fields_id] = $field->getFromDB($fields_id) ? $field->fields['name'] : null;
                }
                $condition_sources[$fields_id] = [
                    'id'   => $fields_id,
                    'name' => $field_names[$fields_id] ?? sprintf(__('%1$s (%2$s)'), __('Item not found'), $fields_id),
                    'url'  => $field_names[$fields_id] !== null ? $field_url . "?id=" . $fields_id : '',
                ];
            }
            if ($options) {
                if ($is_basic) {
                    $row_class = "linkedtooption";
                } else {
                    $row_class = "metatooption";
                    $meta_class = "";
                }
            }
            // Cells of a metademand row carry the meta css class, basic rows carry none
            $td_class = $is_basic ? "" : $meta_class;

            $row_style = "";
            if ($value['type'] == self::TICKET_TYPE && $value['level'] > 1) {
                $row_style = "background-color:#ebebeb";
            }

            // Every row opens its settings; the name of a metademand row also links to its form
            $edit_params = [];
            if ($canedit) {
                $edit_params = ['id' => $id] + $subitem_params;
            }

            // Name: atomic label and, for a metademand row, the URL of its form. The
            // template builds the anchor itself so the label stays autoescaped.
            $name_url = "";
            if ($is_basic) {
                $name_label = $value['tickettasks_name'];
            } else {
                $name_label = \Dropdown::getDropdownName(
                    'glpi_plugin_metademands_metademands',
                    $value['link_metademands_id'],
                );
                $name_url = Toolbox::getItemTypeFormURL(Metademand::class)
                    . "?id=" . (int) $value['link_metademands_id'];
            }

            // Entity: for a metademand sub-request, show the configured destination
            // entity of its ticket (destination_entities_id). The NULL sentinel means
            // "no override, use the requester's active entity at launch time".
            if ($value['type'] == self::METADEMAND_TYPE && !empty($value['link_metademands_id'])) {
                if (isset($value['destination_entities_id']) && $value['destination_entities_id'] !== null) {
                    $entity_name = \Dropdown::getDropdownName("glpi_entities", $value['destination_entities_id']);
                } else {
                    $entity_name = __('Active entity', 'metademands');
                }
            } else {
                $entity_name = \Dropdown::getDropdownName("glpi_entities", $value['entities_id']);
            }

            // Category
            $cat = "";
            if ($value['type'] == self::TICKET_TYPE) {
                if (isset($value['itilcategories_id']) && $value['itilcategories_id'] > 0) {
                    $cat = \Dropdown::getDropdownName("glpi_itilcategories", $value['itilcategories_id']);
                }
            } elseif ($value['type'] == self::MAIL_TYPE) {
                if (isset($mailtask->fields['itilcategories_id']) && $mailtask->fields['itilcategories_id'] > 0) {
                    $cat = \Dropdown::getDropdownName("glpi_itilcategories", $mailtask->fields['itilcategories_id']);
                }
            } elseif ($value['type'] == self::TASK_TYPE) {
                $cat = "---";
            }

            // Assigned to / recipients: one plain label per line, the template inserts
            // the line breaks so every actor name stays autoescaped.
            $techdata = [];
            if ($is_basic) {
                if ($value['type'] != self::MAIL_TYPE) {
                    if (isset($value['users_id_assign']) && $value['users_id_assign'] > 0) {
                        $techdata[] = getUserName($value['users_id_assign'], 0, true);
                    }
                    if (isset($value['groups_id_assign']) && $value['groups_id_assign'] > 0) {
                        $techdata[] = \Dropdown::getDropdownName("glpi_groups", $value['groups_id_assign']);
                    }
                }

                if ($value['type'] == self::MAIL_TYPE
                    && (isset($mailtask->fields['users_id_recipient']) || isset($mailtask->fields['groups_id_recipient']))
                    && ($mailtask->fields['users_id_recipient'] > 0 || $mailtask->fields['groups_id_recipient'] > 0)) {
                    $techdata[] = __('Recipients', 'metademands') . " :";
                    if (isset($mailtask->fields['users_id_recipient']) && $mailtask->fields['users_id_recipient'] > 0) {
                        $techdata[] = getUserName($mailtask->fields['users_id_recipient'], 0, true);
                    }
                    if (isset($mailtask->fields['groups_id_recipient']) && $mailtask->fields['groups_id_recipient'] > 0) {
                        $techdata[] = \Dropdown::getDropdownName("glpi_groups", $mailtask->fields['groups_id_recipient']);
                    }
                }
            }

            // Level
            if ($value['type'] == self::TICKET_TYPE) {
                $level_html = ($value['level'] > 1) ? $value['level'] : __('Root', 'metademands');
            } elseif ($value['type'] == self::TASK_TYPE) {
                $level_html = "---";
            } else {
                $level_html = __('Root', 'metademands');
            }

            // Blocks to use: one plain label per line, the template inserts the breaks.
            $blocks = json_decode($value['block_use']);
            $block_labels = [];
            if (!empty($blocks)) {
                foreach ($blocks as $block) {
                    $block_labels[] = sprintf(__("Block %s", 'metademands'), $block);
                }
            } else {
                $block_labels[] = __('All');
            }
            if ($value['type'] == self::TASK_TYPE) {
                $block_labels = ["---"];
            }

            $is_task = $value['type'] == self::TASK_TYPE;

            // Tags of the title and the content that no field (anymore) answers: they
            // would be left as is in the created child
            $unknown_tags = [];
            if ($is_basic) {
                $texts = [
                    $value['tickettasks_name'] ?? '',
                    $value['type'] == self::MAIL_TYPE ? ($mailtask->fields['content'] ?? '') : ($value['content'] ?? ''),
                ];
                $unknown_tags = self::getUnknownTags($texts, $known_tags);
            }

            $entries[] = [
                'unknown_tags' => $unknown_tags,
                'condition_sources' => array_values($condition_sources),
                // Data of the card of the child (templates/task_list.html.twig): the settings
                // only shown when they apply, rather than "Yes / No / ---" columns
                'type_key' => (int) $value['type'],
                'icon' => match ((int) $value['type']) {
                    self::METADEMAND_TYPE => 'ti-sitemap',
                    self::TASK_TYPE       => 'ti-checkbox',
                    self::MAIL_TYPE       => 'ti-mail',
                    default               => 'ti-ticket',
                },
                // A field option launches it: created only for some answers
                'linked_to_option' => $row_class !== '',
                'all_blocks' => !$is_task && empty($blocks),
                'block_numbers' => !$is_task && !empty($blocks) ? array_values((array) $blocks) : [],
                'uses_block' => !$is_task && $value['useBlock'] == 1,
                'as_table' => !$is_task && $value['formatastable'] == 1,
                'blocks_parent' => !$is_task && $value['type'] != self::MAIL_TYPE
                    && $value['block_parent_ticket_resolution'] == 1,
                'is_root' => $value['type'] != self::TICKET_TYPE || $value['level'] <= 1,

                'id' => $id,
                'parent' => $value['parent_task'],
                'level' => $value['level'],
                'row_class' => $row_class,
                'row_style' => $row_style,
                'td_class' => $td_class,
                'edit_params' => $edit_params,
                'name' => $name_label,
                'name_url' => $name_url,
                'entity' => $entity_name,
                'type' => self::getTaskTypeName($value['type']),
                'category' => $cat,
                'assign' => $techdata,
                'level_label' => $level_html,
                'block' => $block_labels,
                'useblock' => ($value['type'] == self::TASK_TYPE) ? "---" : \Dropdown::getYesNo($value['useBlock']),
                'formatastable' => ($value['type'] == self::TASK_TYPE) ? "---" : \Dropdown::getYesNo($value['formatastable']),
                'block_parent' => ($value['type'] == self::TASK_TYPE || $value['type'] == self::MAIL_TYPE)
                    ? "---"
                    : \Dropdown::getYesNo($value['block_parent_ticket_resolution']),
            ];
        }

        TemplateRenderer::getInstance()->display('@metademands/task_list.html.twig', [
            'item' => $item,
            'rand' => $rand,
            'canedit' => $canedit,
            'solved' => $solved,
            'itemtype' => self::class,
            'mass_container' => 'masstasks' . $rand,
            'viewchild_id' => $viewchild_id,
            'viewsubitem_url' => $viewsubitem_url,
            'add_params' => ['id' => -1] + $subitem_params,
            'tags_url' => PLUGIN_METADEMANDS_WEBDIR . "/front/tags.php?metademands_id=" . $item->getID(),
            'entries' => $entries,
        ]);
    }

    /**
     * Tags (#tag#) of texts that are not among the known ones.
     *
     * @param array<string|null> $texts      Plain text or HTML (entities are decoded)
     * @param string[]           $known_tags Tags without their # delimiters
     *
     * @return string[] The unknown tags, with their # delimiters, once each
     */
    /**
     * Tags a child may use (front/tags.php), without their #: those of the fields of the
     * metademand, and those of the requester resolved by Metademand::getContentForUser()
     *
     * @param int $metademands_id
     *
     * @return string[]
     */
    public static function getKnownTags(int $metademands_id): array
    {
        $known_tags = array_map('strval', array_keys((new TicketField())->getTags($metademands_id)));
        foreach (['login', 'name', 'firstname', 'email'] as $user_tag) {
            $known_tags[] = $user_tag;
            $known_tags[] = 'requester.' . $user_tag;
        }
        $known_tags[] = 'entity';

        return $known_tags;
    }

    /**
     * Tags of the child object form, by group: the requester and the entity, then the fields
     * of each block, named by its title (the same tags as getKnownTags(), with labels)
     *
     * @param int $metademands_id
     *
     * @return list<array{title: string, tags: list<array{tag: string, label: string, sub: bool}>}>
     */
    public static function getTagGroups(int $metademands_id): array
    {
        $groups = [[
            'title' => __('Requester and entity', 'metademands'),
            'tags'  => [
                ['tag' => 'requester.login', 'label' => __('Requester login', 'metademands'), 'sub' => false],
                ['tag' => 'requester.name', 'label' => __('Requester name', 'metademands'), 'sub' => false],
                ['tag' => 'requester.firstname', 'label' => __('Requester firstname', 'metademands'), 'sub' => false],
                ['tag' => 'requester.email', 'label' => __('Requester email', 'metademands'), 'sub' => false],
                ['tag' => 'entity', 'label' => __('Entity'), 'sub' => false],
            ],
        ]];

        // The fields giving a value, as TicketField::getTags() lists them
        $tags = (new TicketField())->getTags($metademands_id);
        $block_titles = FieldOption::getBlockTitles($metademands_id);
        $by_block = [];
        foreach ((new Field())->find(
            ['plugin_metademands_metademands_id' => $metademands_id],
            ['rank', 'order'],
        ) as $field) {
            $id = (string) $field['id'];
            if (!isset($tags[$id])) {
                continue;
            }
            $rank = (int) $field['rank'];
            $by_block[$rank][] = ['tag' => $id, 'label' => (string) $tags[$id], 'sub' => false];
            foreach (['login' => __('Login'), 'name' => __('Name'), 'firstname' => __('First name'), 'email' => _n('Email', 'Emails', 1)] as $attribute => $label) {
                if (isset($tags[$id . '.' . $attribute])) {
                    $by_block[$rank][] = ['tag' => $id . '.' . $attribute, 'label' => $label, 'sub' => true];
                }
            }
        }
        ksort($by_block);
        foreach ($by_block as $rank => $block_tags) {
            $groups[] = ['title' => FieldOption::getBlockLabel($rank, $block_titles), 'tags' => $block_tags];
        }

        return $groups;
    }

    /**
     * Cards of the child object form: the objects a metademand may create, the unavailable
     * ones greyed with the reason (getTaskTypes() lists the available ones)
     *
     * @param Metademand $metademand
     *
     * @return list<array{type: int, name: string, description: string, icon: string, family: string, reason: string, tags: bool}>
     */
    public static function getChildObjectCards(Metademand $metademand): array
    {
        $available = self::getTaskTypes($metademand->getID());
        $tasks_mode = (int) ($metademand->fields['force_create_tasks'] ?? 0) === 1;
        $tasks_option = __('Create tasks (not child tickets)', 'metademands');
        $no_ticket_right = __("You don't have the ticket creation right", 'metademands');

        $reasons = [
            self::TICKET_TYPE => $tasks_mode
                ? sprintf(__('Not available with « %s »', 'metademands'), $tasks_option)
                : $no_ticket_right,
            self::TASK_TYPE => sprintf(__('Only with « %s »', 'metademands'), $tasks_option),
            self::MAIL_TYPE => $no_ticket_right,
            self::METADEMAND_TYPE => ($metademand->fields['object_to_create'] ?? '') === 'Ticket'
                ? __('Only one child metademand per metademand', 'metademands')
                : __('Only for a metademand creating tickets', 'metademands'),
        ];
        // Only one metademand can be selected
        if (isset($available[self::METADEMAND_TYPE])
            && countElementsInTable(self::getTable(), [
                'plugin_metademands_metademands_id' => $metademand->getID(),
                'type'                              => self::METADEMAND_TYPE,
            ]) > 0) {
            unset($available[self::METADEMAND_TYPE]);
        }

        $cards = [
            [self::TICKET_TYPE, __('Ticket'), __('Ticket linked to the ticket of the request, with its actors and its category', 'metademands'), 'ti-ticket', 'ticket'],
            [self::TASK_TYPE, __('Task'), __('Task added to the ticket of the request', 'metademands'), 'ti-subtask', 'task'],
            [self::MAIL_TYPE, __('Mail'), __('Message sent to a user or a group', 'metademands'), 'ti-mail', 'mail'],
            [self::METADEMAND_TYPE, Metademand::getTypeName(1), __('Starts another metademand after this one', 'metademands'), 'ti-forms', 'meta'],
        ];
        $list = [];
        foreach ($cards as [$type, $name, $description, $icon, $family]) {
            $list[] = [
                'type'        => $type,
                'name'        => $name,
                'description' => $description,
                'icon'        => $icon,
                'family'      => $family,
                'reason'      => isset($available[$type]) ? '' : $reasons[$type],
                // A child metademand has no title nor description
                'tags'        => $type !== self::METADEMAND_TYPE,
            ];
        }

        return $list;
    }

    public static function getUnknownTags(array $texts, array $known_tags): array
    {
        $unknown = [];
        foreach ($texts as $text) {
            $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5);
            if (!preg_match_all('/#([A-Za-z0-9_]+(?:\.[A-Za-z0-9_]+)*)#/', $text, $matches)) {
                continue;
            }
            foreach ($matches[1] as $tag) {
                if (!in_array($tag, $known_tags, true)) {
                    $unknown['#' . $tag . '#'] = true;
                }
            }
        }

        return array_keys($unknown);
    }

    /**
     * @param       $metademands_id
     * @param array $options
     *
     * @return array
     * @throws \GlpitestSQLError
     */
    public function getTasks($metademands_id, $options = [])
    {
        global $DB;

        $params['condition'] = [];
        foreach ($options as $key => $val) {
            $params[$key] = $val;
        }

        $tasks = [];

        $criteria = [
            'SELECT'    => [
                'glpi_plugin_metademands_tickettasks.id AS tickettasks_id',
                'glpi_plugin_metademands_tasks.name AS tickettasks_name',
                'glpi_plugin_metademands_metademandtasks.id AS metademandtask_id',
                'glpi_plugin_metademands_metademandtasks.plugin_metademands_metademands_id AS link_metademands_id',
                'glpi_plugin_metademands_metademandtasks.destination_entities_id AS destination_entities_id',
                'glpi_plugin_metademands_tasks.type',
                'glpi_plugin_metademands_tasks.plugin_metademands_tasks_id AS parent_task',
                'glpi_plugin_metademands_tasks.plugin_metademands_metademands_id AS parent_metademand',
                'glpi_plugin_metademands_tasks.id AS tasks_id',
                'glpi_plugin_metademands_tasks.completename AS tasks_completename',
                'glpi_plugin_metademands_tasks.level',
                'glpi_plugin_metademands_tasks.block_use',
                'glpi_plugin_metademands_tasks.formatastable',
                'glpi_plugin_metademands_tasks.useBlock',
                'glpi_plugin_metademands_tasks.block_parent_ticket_resolution',
                'glpi_plugin_metademands_tickettasks.itilcategories_id',
                'glpi_plugin_metademands_tickettasks.content',
                'glpi_plugin_metademands_tickettasks.status',
                'glpi_plugin_metademands_tickettasks.actiontime',
                'glpi_plugin_metademands_tickettasks.requesttypes_id',
                'glpi_plugin_metademands_tickettasks.groups_id_assign',
                'glpi_plugin_metademands_tickettasks.users_id_assign',
                'glpi_plugin_metademands_tickettasks.groups_id_observer',
                'glpi_plugin_metademands_tickettasks.users_id_observer',
                'glpi_plugin_metademands_tickettasks.groups_id_requester',
                'glpi_plugin_metademands_tickettasks.users_id_requester',
                'glpi_plugin_metademands_tasks.entities_id',
            ],
            'FROM'      => 'glpi_plugin_metademands_tasks',
            'LEFT JOIN'       => [
                'glpi_plugin_metademands_tickettasks' => [
                    'ON' => [
                        'glpi_plugin_metademands_tickettasks' => 'plugin_metademands_tasks_id',
                        'glpi_plugin_metademands_tasks'          => 'id',
                    ],
                ],
                'glpi_plugin_metademands_metademandtasks' => [
                    'ON' => [
                        'glpi_plugin_metademands_metademandtasks' => 'plugin_metademands_tasks_id',
                        'glpi_plugin_metademands_tasks'          => 'id',
                    ],
                ],
            ],
            'WHERE'       => ['glpi_plugin_metademands_tasks.plugin_metademands_metademands_id' => $metademands_id],
            'ORDERBY'       => ['glpi_plugin_metademands_tasks.id', 'glpi_plugin_metademands_tasks.completename'],
        ];

        if (count($params['condition']) > 0) {
            foreach ($params['condition'] as $cond => $value) {
                $criteria['WHERE'] = $criteria['WHERE'] + [$cond => $value];
            }
        }

        $iterator = $DB->request($criteria);
        if (count($iterator) > 0) {
            foreach ($iterator as $data) {
                $tasks[$data['tasks_id']] = $data;
            }
        }

        return $tasks;
    }


    /**
     * Get ticket types
     *
     * @return array of types
     **/
    public static function getTaskTypes($metademands_id = 0)
    {
        $metademands = new Metademand();

        if (Session::haveRight(\Ticket::$rightname, CREATE)) {
            if ($metademands_id == 0) {
                $options[self::TICKET_TYPE] = __('Ticket');
            } elseif ($metademands->getFromDB($metademands_id)
                       && isset($metademands->fields['force_create_tasks'])
                       && $metademands->fields['force_create_tasks'] == 0) {
                $options[self::TICKET_TYPE] = __('Ticket');
                $options[self::MAIL_TYPE] = __('Mail');
            }
        }
        if ($metademands_id > 0
            && $metademands->getFromDB($metademands_id)
            && isset($metademands->fields['force_create_tasks'])
            && $metademands->fields['force_create_tasks'] == 1) {
            $options[self::TASK_TYPE] = __('Task');
            $options[self::MAIL_TYPE] = __('Mail');
        }
        if ($metademands->fields['object_to_create'] == 'Ticket' || $metademands_id == 0) {
            $options[self::METADEMAND_TYPE] = Metademand::getTypeName(1);
        }
        return $options;
    }

    /**
     * Get ticket type Name
     *
     * @param $value type ID
     **
     *
     * @return string
     * @return string
     */
    public static function getTaskTypeName($value)
    {
        switch ($value) {
            case self::TICKET_TYPE:
                return __('Ticket');
            case self::TASK_TYPE:
                return __('Task');
            case self::METADEMAND_TYPE:
                return Metademand::getTypeName(1);
            case self::MAIL_TYPE:
                return __('Mail');
        }
    }

    /**
     * Get a child for a level given
     *
     * @param int $tasks_id
     * @param int $search_level
     *
     * @return array child
     * @throws \GlpitestSQLError
     */
    public function getChildrenForLevel($tasks_id, $search_level)
    {
        $ChildrenForLevel = [];

        // If no child found get next task
        $task = new self();
        $task->getFromDB($tasks_id);
        $tasks_data = $task->getTasks($task->fields['plugin_metademands_metademands_id']);

        foreach ($tasks_data as $key => $values) {
            if ($values['level'] == $search_level
                && $values['parent_task'] == $tasks_id) {
                $ChildrenForLevel[] = $values['tasks_id'];
            }
        }
        if (count($ChildrenForLevel)) {
            return $ChildrenForLevel;
        }

        return false;
    }


    /**
     * Whether a task belongs to a metademand: the parent of a task is one of its siblings
     */
    public static function isTaskOfMetademand(int $tasks_id, int $metademands_id): bool
    {
        return $tasks_id > 0 && $metademands_id > 0 && countElementsInTable(self::getTable(), [
            'id'                                => $tasks_id,
            'plugin_metademands_metademands_id' => $metademands_id,
        ]) > 0;
    }

    /**
     * Whether the entity, the users and the groups a task (or its ticket / mail definition)
     * gives to the objects it creates are ones the form offers: an entity of the session, the
     * users and groups of its entities. The objects are created later, in the session of
     * whoever submits the form, which no longer checks them.
     *
     * Only the values the input sets or changes are checked: a stored one stays usable when
     * the active entities of the designer change. A value outside is dropped rather than the
     * whole input refused, the import and the duplication of a form creating tasks as well:
     * a user or a group is emptied, an entity keeps the stored one (the active one on add).
     *
     * @param array<string, mixed>      $input
     * @param array<string, mixed>|null $stored the fields of the updated row, null on add
     * @param list<string>              $users  user columns of the class
     * @param list<string>              $groups group columns of the class
     * @param bool                      $with_entity whether the entity of the class is read (the one of a
     *                                               ticket task is not, the task's is)
     *
     * @return array<string, mixed> the input without the values outside
     */
    public static function filterTaskTargets(array $input, ?array $stored, array $users = [], array $groups = [], bool $with_entity = true): array
    {
        $changed = static function (string $key) use ($input, $stored): ?int {
            if (!array_key_exists($key, $input) || is_array($input[$key])) {
                return null;
            }
            $value = (int) $input[$key];
            if ($value < 0 || ($stored !== null && (int) ($stored[$key] ?? 0) === $value)) {
                return null;
            }
            return $value;
        };

        $dropped = false;
        if ($with_entity && ($entities_id = $changed('entities_id')) !== null && !Session::haveAccessToEntity($entities_id)) {
            if ($stored !== null) {
                unset($input['entities_id']);
            } else {
                $input['entities_id'] = (int) ($_SESSION['glpiactive_entity'] ?? 0);
            }
            $dropped = true;
        }
        foreach ($users as $key) {
            if (($users_id = $changed($key)) !== null && $users_id > 0 && !self::isReachableUser($users_id)) {
                $input[$key] = 0;
                $dropped = true;
            }
        }
        foreach ($groups as $key) {
            if (($groups_id = $changed($key)) !== null && $groups_id > 0 && !self::isReachableGroup($groups_id)) {
                $input[$key] = 0;
                $dropped = true;
            }
        }
        if ($dropped) {
            Session::addMessageAfterRedirect(
                __('An entity, a user or a group outside your entities was not kept', 'metademands'),
                false,
                WARNING,
            );
        }

        return $input;
    }

    /**
     * A user with a profile in one of the active entities, as the user dropdowns offer them
     */
    private static function isReachableUser(int $users_id): bool
    {
        if (!(new \User())->getFromDB($users_id)) {
            return false;
        }

        return array_intersect(
            \Profile_User::getUserEntities($users_id, true),
            (array) ($_SESSION['glpiactiveentities'] ?? []),
        ) !== [];
    }

    /**
     * A group of the active entities (its own or an ancestor's, recursive)
     */
    private static function isReachableGroup(int $groups_id): bool
    {
        $group = new \Group();
        if (!$group->getFromDB($groups_id)) {
            return false;
        }

        return Session::haveAccessToEntity(
            (int) $group->fields['entities_id'],
            (bool) $group->fields['is_recursive'],
        );
    }

    public function prepareInputForUpdate($input)
    {
        $input = self::filterTaskTargets($input, $this->fields);

        return parent::prepareInputForUpdate($input);
    }

    /**
     * @param $input
     *
     * @return array|bool
     */
    public function prepareInputForAdd($input)
    {
        if (isset($input['link_metademands_id']) && empty($input['link_metademands_id'])) {
            return [];
        }
        $input = self::filterTaskTargets($input, null);

        // cannot update a used metademand category
        if (isset($input['itilcategories_id']) && !empty($input['itilcategories_id'])) {
            $dbu  = new DbUtils();
            $meta = new Metademand();
            $meta->getFromDB($input["plugin_metademands_metademands_id"]);
            $metas = $dbu->getAllDataFromTable(
                'glpi_plugin_metademands_metademands',
                ["`itilcategories_id`" => $input["itilcategories_id"],
                    "`type`"              => $meta->getField("type")],
            );

            if (!empty($metas)) {
                $input = [];
                Session::addMessageAfterRedirect(__('The category is related to a demand. Thank you to select another', 'metademands'), false, ERROR);
                return false;
            }
        }

        $input = parent::prepareInputForAdd($input);

        return $input;
    }

    //   /**
    //    * @param $params
    //    * @param $protocol
    //    *
    //    * @return array
    //    */
    //   static function methodListTasktypes($params, $protocol) {
    //
    //      if (isset ($params['help'])) {
    //         return ['help' => 'bool,optional'];
    //      }
    //
    //      if (!Session::getLoginUserID()) {
    //         return PluginWebservicesMethodCommon::Error($protocol, WEBSERVICES_ERROR_NOTAUTHENTICATED);
    //      }
    //
    //      $tasks  = new self();
    //      $result = $tasks->getTaskTypes();
    //
    //      if (!Session::haveRight(\Ticket::$rightname, CREATE)) {
    //         unset($result[0]);// unset ticket option
    //      }
    //
    //      $response = [];
    //      foreach ($result as $key => $taskType) {
    //         $response[] = ['id' => $key + 1, 'value' => $taskType];
    //      }
    //
    //      return $response;
    //   }

    /**
     * @param $metademands_id
     * @param $selected_value
     *
     * @throws \GlpitestSQLError
     * @throws \GlpitestSQLError
     */
    public static function showAllTasksDropdown($metademands_id, $selected_value, $display = true, $used_values = [])
    {
        $tasks      = new self();
        $tasks_data = $tasks->getTasks($metademands_id);
        $data       = [\Dropdown::EMPTY_VALUE];

        foreach ($tasks_data as $id => $value) {
            if ($value['type'] == Task::METADEMAND_TYPE) {
                $value['name'] = \Dropdown::getDropdownName('glpi_plugin_metademands_metademands', $value['link_metademands_id']);
                $data[$id]     = $value['name'];
            } elseif (!in_array($id, $used_values) || $id == $selected_value) {
                $value['name'] = $value['tickettasks_name'];
                $data[$id]     = $value['name'];
            }
        }

        return \Dropdown::showFromArray('plugin_metademands_tasks_id', $data, ['value'   => $selected_value,
            'tree'    => true,
            'display' => $display]);
    }

    /**
     * @return array
     */
    /**
     * @return array
     */
    public function rawSearchOptions()
    {
        $tab = [];

        $tab[] = [
            'id'   => 'common',
            'name' => self::getTypeName(1),
        ];

        $tab[] = [
            'id'            => '1',
            'table'         => $this->getTable(),
            'field'         => 'name',
            'name'          => __('Name'),
            'datatype'      => 'itemlink',
            'itemlink_type' => $this->getType(),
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

    /**
     * @return array
     */
    /**
     * @return array
     */
    public function getForbiddenStandardMassiveAction()
    {
        $forbidden = parent::getForbiddenStandardMassiveAction();

        if (!self::canCreate()) {
            $forbidden[] = 'delete';
            $forbidden[] = 'purge';
            $forbidden[] = 'restore';
        }
        $forbidden[] = 'add_transfer_list';
        $forbidden[] = 'move_under';
        $forbidden[] = 'update';
        $forbidden[] = 'merge';
        $forbidden[] = 'clone';
        $forbidden[] = 'amend_comment';

        return $forbidden;
    }

    public function getSpecificMassiveActions($checkitem = null)
    {
        $isadmin = static::canUpdate();
        $actions = parent::getSpecificMassiveActions($checkitem);

        if ($isadmin) {
            $actions['GlpiPlugin\Metademands\Task' . MassiveAction::CLASS_ACTION_SEPARATOR . 'updateBlock'] = _x('button', 'Update block to use', 'metademands');
        }

        return $actions;
    }

    /**
     * @param MassiveAction $ma
     *
     * @return bool|false
     */
    /**
     * @param MassiveAction $ma
     *
     * @return bool|false
     */
    public static function showMassiveActionsSubForm(MassiveAction $ma)
    {
        switch ($ma->getAction()) {
            case "updateBlock":
                $blocks = [];
                for ($i = 1; $i <= 20; $i++) {
                    if (!isset($blocks[$i])) {
                        $blocks[$i] = sprintf(__("Block %s", 'metademands'), $i);
                    }
                }
                ksort($blocks);

                \Dropdown::showFromArray(
                    'block_use',
                    $blocks,
                    [
                        'width'    => '100%',
                        'multiple' => true,
                    ],
                );
                echo Html::submit(_x('button', 'Post'), ['name'  => 'massiveaction',
                    'class' => 'btn btn-primary']);
                return true;
                break;
        }
        return parent::showMassiveActionsSubForm($ma);
    }

    /**
     * @param MassiveAction $ma
     * @param CommonDBTM    $item
     * @param array         $ids
     *
     * @return nothing|void
     * @since version 0.85
     *
     * @see CommonDBTM::processMassiveActionsForOneItemtype()
     *
     */
    public static function processMassiveActionsForOneItemtype(
        MassiveAction $ma,
        CommonDBTM $item,
        array         $ids
    ) {
        $task = new Task();
        $dbu  = new DbUtils();

        switch ($ma->getAction()) {
            case "updateBlock":
                $input = $ma->getInput();

                // The core hands the posted ids over verbatim (MassiveAction::processForSeveralItemtypes
                // does not filter rights for a plugin handler), so validate the posted value once and
                // then re-check the right on every single item, exactly like Metademand::duplicate does.
                $blocks = $input['block_use'] ?? [];
                if (!is_array($blocks)) {
                    $blocks = [];
                }
                $blocks = array_values(array_map('intval', $blocks));

                foreach ($ids as $key) {
                    if (!$item->can($key, UPDATE)) {
                        $ma->itemDone($item->getType(), $key, MassiveAction::ACTION_NORIGHT);
                        $ma->addMessage($item->getErrorMessage(ERROR_RIGHT));
                        continue;
                    }

                    $myvalue = [
                        'id'        => $key,
                        'block_use' => json_encode($blocks),
                    ];
                    if ($task->update($myvalue)) {
                        $ma->itemDone($item->getType(), $key, MassiveAction::ACTION_OK);
                    } else {
                        $ma->itemDone($item->getType(), $key, MassiveAction::ACTION_KO);
                    }
                }

                break;
        }
    }

    public function cleanDBonPurge()
    {
        $field = new self();
        $field->deleteByCriteria(['plugin_metademands_tasks_id' => $this->fields['id']]);

        $temp = new FieldOption();
        $temp->deleteByCriteria(['plugin_metademands_tasks_id' => $this->fields['id']]);

        $temp = new Ticket_Task();
        $temp->deleteByCriteria(['plugin_metademands_tasks_id' => $this->fields['id']]);

        $temp = new TicketTask();
        $temp->deleteByCriteria(['plugin_metademands_tasks_id' => $this->fields['id']]);

        $temp = new MetademandTask();
        $temp->deleteByCriteria(['plugin_metademands_tasks_id' => $this->fields['id']]);
    }
}
