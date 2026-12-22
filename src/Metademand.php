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

use GlpiPlugin\Metademands\Fields\Date;
use ChangeTask;
use CommonDBTM;
use CommonGLPI;
use CommonITILActor;
use CommonITILObject;
use DBConnection;
use DbUtils;
use Dropdown;
use Glpi\DBAL\QueryExpression;
use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Exception\Http\BadRequestHttpException;
use Glpi\Form\Category;
use Glpi\Form\ServiceCatalog\ServiceCatalogLeafInterface;
use Glpi\ItemTranslation\Context\ProvideTranslationsInterface;
use Glpi\ItemTranslation\Context\TranslationHandler;
use Glpi\RichText\RichText;
use Glpi\UI\IllustrationManager;
use GlpiPlugin\Metademands\Fields\Dropdownmeta;
use GlpiPlugin\Metademands\Fields\Number;
use GlpiPlugin\Orderfollowup\Metademand as OrderMetademand;
use GlpiPlugin\Resources\Resource;
use GlpiPlugin\Servicecatalog\Category as ServicecatalogCategory;
use Group_Item;
use Group_Ticket;
use Group_User;
use Html;
use ITILCategory;
use ITILValidationTemplate;
use ITILValidationTemplate_Target;
use Log;
use MassiveAction;
use Glpi\Application\View\TemplateRenderer;
use Migration;
use Override;
use Plugin;
use PluginFieldsContainer;
use PluginFieldsField;
use ProblemTask;
use Search;
use Session;
use Ticket_Ticket;
use Ticket_User;
use TicketTemplate;
use Toolbox;
use User;
use UserEmail;
use ValidationStep;

/**
 * Class Metademand
 */
class Metademand extends CommonDBTM implements ServiceCatalogLeafInterface, ProvideTranslationsInterface
{
    /**
     * used_by_ticket of a "Ticket" field linking the chosen ticket to the created one: the
     * "All linked tickets" search option of Ticket
     */
    public const LINKED_TICKETS_OPTION = 40;

    public const LOG_ADD = 1;
    public const LOG_UPDATE = 2;
    public const LOG_DELETE = 3;
    public const SLA_TODO = 1;
    public const SLA_LATE = 2;
    public const SLA_FINISHED = 3;
    public const SLA_PLANNED = 4;
    public const SLA_NOTCREATED = 5;

    public static $PARENT_PREFIX = '';
    public static $SON_PREFIX = '';
    public static string $rightname = 'plugin_metademands';

    public const STEP_INIT = 0;
    public const STEP_LIST = 1;
    public const STEP_SHOW = 2;

    public const STEP_CREATE = "create_metademands";
    public static $types = ['Ticket', 'Problem', 'Change'];
    public const TODO = 1; // todo
    public const DONE = 2; // done
    public const FAIL = 3; // Failed

    public bool $dohistory = true;
    private $config;

    public function __construct()
    {
        $config = Config::getInstance();
        $this->config = $config;
        self::$PARENT_PREFIX = $config['parent_ticket_tag'] . ' ';
        self::$SON_PREFIX = $config['son_ticket_tag'] . ' ';
    }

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
        return _n('Meta-Demand', 'Meta-Demands', $nb, 'metademands');
    }

    public static function getIcon()
    {
        return "ti ti-share";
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
                        `name`                             varchar(255)                             DEFAULT NULL,
                        `entities_id`                      int {$default_key_sign}                    NOT NULL DEFAULT '0',
                        `is_recursive`                     int                             NOT NULL DEFAULT '0',
                        `is_template`                      tinyint                         NOT NULL DEFAULT '0',
                        `template_name`                    varchar(255)                             DEFAULT NULL,
                        `is_active`                        tinyint                         NOT NULL DEFAULT '1',
                        `maintenance_mode`                 tinyint                         NOT NULL DEFAULT '0',
                        `can_update`                       tinyint                         NOT NULL DEFAULT '0',
                        `can_clone`                        tinyint                         NOT NULL DEFAULT '0',
                        `comment`                          text COLLATE utf8mb4_unicode_ci          DEFAULT NULL,
                        `object_to_create`                 varchar(255) collate utf8mb4_unicode_ci  DEFAULT NULL,
                        `type`                             int                             NOT NULL DEFAULT '0',
                        `itilcategories_id`                text COLLATE utf8mb4_unicode_ci NOT NULL,
                        `forms_categories_id`              int {$default_key_sign}         NOT NULL DEFAULT '0',
                        `icon`                             varchar(255)                             DEFAULT NULL,
                        `is_order`                         tinyint                                  DEFAULT 0,
                        `create_one_ticket`                tinyint                         NOT NULL DEFAULT '0',
                        `force_create_tasks`               tinyint                         NOT NULL DEFAULT '0',
                        `date_creation`                    timestamp                       NULL     DEFAULT NULL,
                        `date_mod`                         timestamp                       NULL     DEFAULT NULL,
                        `validation_subticket`             tinyint                         NOT NULL DEFAULT '0',
                        `is_deleted`                       tinyint                         NOT NULL DEFAULT '0',
                        `hide_no_field`                    tinyint                                  DEFAULT '0',
                        `hide_title`                       tinyint                                  DEFAULT '0',
                        `title_color`                      varchar(255)                             DEFAULT '#000000',
                        `background_color`                 varchar(255)                             DEFAULT '#FFFFFF',
                        `icon_color`                       varchar(255)                             DEFAULT NULL,
                        `step_by_step_mode`               tinyint                         NOT NULL DEFAULT '0',
                        `show_rule`                        tinyint                         NOT NULL DEFAULT '1',
                        `initial_requester_childs_tickets` tinyint                         NOT NULL DEFAULT '1',
                        `is_basket`                        tinyint                                  DEFAULT 0,
                        `use_confirm`                      tinyint                         NOT NULL DEFAULT '0',
                        `illustration`                     varchar(255)                             DEFAULT NULL,
                        `is_pinned`                        tinyint                         NOT NULL DEFAULT '0',
                        `usage_count`                      int {$default_key_sign}         NOT NULL DEFAULT '0',
                        `description`                      longtext,
                        PRIMARY KEY (`id`),
                        KEY `name` (`name`),
                        KEY `entities_id` (`entities_id`),
                        KEY `is_recursive` (`is_recursive`),
                        KEY `is_template` (`is_template`),
                        KEY `is_deleted` (`is_deleted`),
                        KEY `forms_categories_id` (`forms_categories_id`)
               ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC;";

            $DB->doQuery($query);
        }

        if (!$DB->fieldExists($table, "is_active")) {
            $migration->addField($table, "is_active", "tinyint NOT NULL DEFAULT '1'");
            $migration->migrationOneTable($table);
        }
        if (!$DB->fieldExists($table, "icon")) {
            $migration->addField($table, "icon", "varchar(255) DEFAULT NULL");
            $migration->migrationOneTable($table);
        }

        //version 2.7.1
        if (($DB->tableExists("glpi_plugin_metademands_fields", false)
            && !$DB->fieldExists("glpi_plugin_metademands_fields", "is_basket", false)
            && !$DB->fieldExists($table, "is_order", false))
            || !$DB->fieldExists($table, "create_one_ticket", false)) {
            $metademands = new Metademand();
            $metademands = $metademands->find();
            $transient_metademands = [];

            foreach ($metademands as $metademand) {
                $itilcat = [$metademand['itilcategories_id']];
                $transient_metademands[$metademand['id']]['itil_categories'] = json_encode($itilcat);
                $transient_metademands[$metademand['id']]['metademands_id'] = $metademand['id'];
            }
            $migration->changeField($table, 'itilcategories_id', 'itilcategories_id', "VARCHAR(255) NOT NULL DEFAULT '[]'");
            $migration->migrationOneTable($table);

            foreach ($transient_metademands as $transient_metademand) {
                $query = $DB->buildUpdate(
                    $table,
                    [
                        'itilcategories_id' => $transient_metademand['itil_categories'],
                    ],
                    [ 'id' => $transient_metademand['metademands_id']],
                );
                $DB->doQuery($query);
            }

            $field = new Field();
            $fields = $field->find();
            foreach ($fields as $f) {
                if (!empty($f["hidden_link"])) {
                    $array = [];
                    $array[] = $f["hidden_link"];
                    $update["id"] = $f["id"];
                    $update["hidden_link"] = json_encode($array);
                    $field->update($update);
                }
            }
        }

        if (!$DB->fieldExists($table, "is_order")) {
            $migration->addField($table, "is_order", "tinyint NOT NULL DEFAULT '0'");
            $migration->migrationOneTable($table);
        }
        if (!$DB->fieldExists($table, "date_creation")) {
            $migration->addField($table, "date_creation", "timestamp NULL DEFAULT NULL");
            $migration->migrationOneTable($table);
        }
        if (!$DB->fieldExists($table, "date_mod")) {
            $migration->addField($table, "date_mod", "timestamp NULL DEFAULT NULL");
            $migration->migrationOneTable($table);
        }
        //version 2.7.2
        if (!$DB->fieldExists($table, "create_one_ticket")) {
            $migration->addField($table, "create_one_ticket", "tinyint NOT NULL DEFAULT '1'");
            $migration->migrationOneTable($table);
        }
        //version 2.7.5
        if (!$DB->fieldExists($table, "validation_subticket")) {
            $migration->addField($table, "validation_subticket", "tinyint NOT NULL DEFAULT '0'");
            $migration->migrationOneTable($table);
        }
        //version 2.7.6
        if (!$DB->fieldExists($table, "is_deleted")) {
            $migration->addField($table, "is_deleted", "tinyint NOT NULL DEFAULT '0'");
            $migration->migrationOneTable($table);
        }
        if (!$DB->fieldExists($table, "object_to_create")) {
            $migration->addField($table, "object_to_create", "varchar(255) COLLATE utf8mb4_unicode_ci default NULL");
            $migration->migrationOneTable($table);
            $query = $DB->buildUpdate(
                $table,
                [
                    'object_to_create' => 'Ticket',
                ],
                [new QueryExpression('true')],
            );
            $DB->doQuery($query);
        }
        if (!$DB->fieldExists($table, "hide_no_field")) {
            $migration->addField($table, "hide_no_field", "tinyint DEFAULT '0'");
            $migration->migrationOneTable($table);
        }
        if (!$DB->fieldExists($table, "background_color")) {
            $migration->addField($table, "background_color", "varchar(255) COLLATE utf8mb4_unicode_ci default '#FFFFFF'");
            $migration->migrationOneTable($table);
        }
        if (!$DB->fieldExists($table, "title_color")) {
            $migration->addField($table, "title_color", "varchar(255) COLLATE utf8mb4_unicode_ci default '#000000'");
            $migration->migrationOneTable($table);
        }
        // Colour of the icon; empty: the one of the title
        if (!$DB->fieldExists($table, "icon_color")) {
            $migration->addField($table, "icon_color", "varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL");
            $migration->migrationOneTable($table);
        }
        //version 2.7.8
        if (!$DB->fieldExists($table, "maintenance_mode")) {
            $migration->addField($table, "maintenance_mode", "tinyint NOT NULL DEFAULT '0'");
            $migration->migrationOneTable($table);
        }
        //version 3.1.0
        if (!$DB->fieldExists($table, "can_update")) {
            $migration->addField($table, "can_update", "tinyint NOT NULL DEFAULT '0'");
            $migration->migrationOneTable($table);
        }
        if (!$DB->fieldExists($table, "can_clone")) {
            $migration->addField($table, "can_clone", "tinyint NOT NULL DEFAULT '0'");
            $migration->migrationOneTable($table);
        }
        //version 3.2.0
        if (!$DB->fieldExists($table, "force_create_tasks")) {
            $migration->addField($table, "force_create_tasks", "tinyint NOT NULL DEFAULT '0'");
            $migration->migrationOneTable($table);
        }
        //version 3.2.8
        if (!$DB->fieldExists($table, "step_by_step_mode")) {
            $migration->addField($table, "step_by_step_mode", "tinyint NOT NULL DEFAULT '0'");
            $migration->migrationOneTable($table);
        }
        //version 3.2.19
        $migration->changeField($table, 'create_one_ticket', 'create_one_ticket', "tinyint NOT NULL DEFAULT '0'");

        //version 3.3.0
        if (!$DB->fieldExists($table, "is_template")) {
            $migration->addField($table, "is_template", "tinyint NOT NULL DEFAULT '0'");
            $migration->migrationOneTable($table);
        }
        if (!$DB->fieldExists($table, "template_name")) {
            $migration->addField($table, "template_name", "varchar(255) DEFAULT NULL");
            $migration->migrationOneTable($table);
        }
        if (!isIndex($table, "name")) {
            $migration->addKey($table, "name");
        }
        if (!isIndex($table, "entities_id")) {
            $migration->addKey($table, "entities_id");
        }
        if (!isIndex($table, "is_recursive")) {
            $migration->addKey($table, "is_recursive");
        }
        if (!isIndex($table, "is_template")) {
            $migration->addKey($table, "is_template");
        }
        if (!isIndex($table, "is_deleted")) {
            $migration->addKey($table, "is_deleted");
        }
        //version 3.3.3
        if (!$DB->fieldExists($table, "show_rule")) {
            $migration->addField($table, "show_rule", "tinyint NOT NULL DEFAULT '1'");
            $migration->migrationOneTable($table);
        }
        //version 3.3.7
        if (!$DB->fieldExists($table, "initial_requester_childs_tickets")) {
            $migration->addField($table, "initial_requester_childs_tickets", "tinyint NOT NULL DEFAULT '1'");
            $migration->migrationOneTable($table);
        }
        //version 3.3.8
        if (!$DB->fieldExists($table, "is_basket")) {
            $migration->addField($table, "is_basket", "tinyint DEFAULT 0");
            $migration->migrationOneTable($table);
        }
        //version 3.3.9
        $migration->changeField($table, 'itilcategories_id', 'itilcategories_id', "text COLLATE utf8mb4_unicode_ci NOT NULL");
        $migration->dropKey($table, "itilcategories_id");
        //version 3.3.23
        if (!$DB->fieldExists($table, "hide_title")) {
            $migration->addField($table, "hide_title", "tinyint DEFAULT '0'");
            $migration->migrationOneTable($table);
        }
        //version 3.4.0
        if (!$DB->fieldExists($table, "use_confirm")) {
            $migration->addField($table, "use_confirm", "tinyint NOT NULL DEFAULT '0'");
            $migration->migrationOneTable($table);
        }
        //version 3.5.0
        if (!$DB->fieldExists($table, "forms_categories_id")) {
            $migration->addField($table, "forms_categories_id", "int {$default_key_sign} NOT NULL DEFAULT '0'");
            $migration->migrationOneTable($table);
        }
        if (!isIndex($table, "forms_categories_id")) {
            $migration->addKey($table, "forms_categories_id");
        }
        if (!$DB->fieldExists($table, "illustration")) {
            $migration->addField($table, "illustration", "varchar(255) DEFAULT NULL");
            $migration->migrationOneTable($table);
        }
        if (!$DB->fieldExists($table, "is_pinned")) {
            $migration->addField($table, "is_pinned", "tinyint NOT NULL DEFAULT '0'");
            $migration->migrationOneTable($table);
        }
        if (!$DB->fieldExists($table, "usage_count")) {
            $migration->addField($table, "usage_count", "int unsigned NOT NULL DEFAULT '0'");
            $migration->migrationOneTable($table);
        }
        if (!$DB->fieldExists($table, "description")) {
            $migration->addField($table, "description", "longtext");
            $migration->migrationOneTable($table);
        }

        $query = $DB->buildUpdate(
            'glpi_displaypreferences',
            [
                'itemtype' => self::class,
            ],
            [
                'itemtype' => 'PluginMetademandsMetademand',
            ],
        );
        $DB->doQuery($query);

        $query = $DB->buildUpdate(
            'glpi_savedsearches',
            [
                'itemtype' => self::class,
            ],
            [
                'itemtype' => 'PluginMetademandsMetademand',
            ],
        );
        $DB->doQuery($query);

        $query = $DB->buildUpdate(
            'glpi_savedsearches_users',
            [
                'itemtype' => self::class,
            ],
            [
                'itemtype' => 'PluginMetademandsMetademand',
            ],
        );
        $DB->doQuery($query);

        $migration->migrationOneTable($table);
    }

    public static function uninstall()
    {
        global $DB;

        $DB->dropTable(self::getTable(), true);

        $itemtypes = ['Alert',
            'DisplayPreference',
            'Document_Item',
            'ImpactItem',
            'Item_Ticket',
            'Link_Itemtype',
            'Notepad',
            'SavedSearch',
            'DropdownTranslation',
            'NotificationTemplate',
            'Notification'];
        foreach ($itemtypes as $itemtype) {
            $item = new $itemtype();
            $item->deleteByCriteria(['itemtype' => self::class]);
        }
    }

    /**
     * Display tab for each tickets
     *
     * @param CommonGLPI $item
     * @param int $withtemplate
     *
     * @return array|string
     */
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        $dbu = new DbUtils();
        if ($item->getType() == 'Ticket' && ($dbu->countElementsInTable(
            "glpi_plugin_metademands_tickets_metademands",
            ["tickets_id" => $item->fields['id']],
        )
            || $dbu->countElementsInTable(
                "glpi_plugin_metademands_tickets_tasks",
                ["tickets_id" => $item->fields['id']],
            ))) {
            if (!$withtemplate
                && $_SESSION['glpiactiveprofile']['interface'] == 'central') {
                if ($item->getType() == 'Ticket' && $this->canView()) {
                    $ticket_metademand = new Ticket_Metademand();
                    $ticket_metademand_data = $ticket_metademand->find(['tickets_id' => $item->fields['id']]);
                    $tickets_found = [];
                    // If ticket is Parent : Check if all sons ticket are closed
                    if (count($ticket_metademand_data)) {
                        $ticket_metademand_data = reset($ticket_metademand_data);
                        $tickets_found = Ticket::getSonTickets(
                            $item->fields['id'],
                            $ticket_metademand_data['plugin_metademands_metademands_id'],
                        );
                        $total = 0;
                        foreach ($tickets_found as $ticket_found) {
                            if (isset($ticket_found['parent_tickets_id'])
                                && $ticket_found['tickets_id'] == 0) {
                                continue;
                            }
                            $total++;
                        }
                        $name = _n('Child ticket', 'Child tickets', 2, 'metademands');
                    } else {
                        $ticket_task = new Ticket_Task();
                        $ticket_task_data = $ticket_task->find(['tickets_id' => $item->fields['id']]);

                        if (count($ticket_task_data)) {
                            $tickets_found = Ticket::getAncestorTickets(
                                $item->fields['id'],
                                true,
                            );
                        }
                        $total = (is_array($tickets_found)) ? count($tickets_found) : 0;
                        $name = self::getTypeName($total);
                    }

                    return self::createTabEntry(
                        $name,
                        $total,
                    );
                }
            } else {
                $ticket_metademand = new Ticket_Metademand();
                $ticket_metademand_datas = $ticket_metademand->find(['tickets_id' => $item->fields['id']]);

                // If ticket is Parent : Check if all sons ticket are closed
                $tickets_found = [];
                if (count($ticket_metademand_datas)) {
                    $ticket_metademand_datas = reset($ticket_metademand_datas);
                    $tickets_found = Ticket::getSonTickets(
                        $item->fields['id'],
                        $ticket_metademand_datas['plugin_metademands_metademands_id'],
                        [],
                        true,
                        true,
                    );
                }
                if (count($tickets_found) > 0
                    && $item->getType() == 'Ticket'
                    && $this->canView()
                ) {
                    $name = __('Demand Progression', 'metademands');
                    return self::createTabEntry(
                        $name,
                        1,
                    );
                }
            }
        }
        return '';
    }

    /**
     * Display content for each users
     *
     * @static
     *
     * @param CommonGLPI $item
     * @param int $tabnum
     * @param int $withtemplate
     *
     * @return bool|true
     * @throws \GlpitestSQLError
     */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        $metademands = new self();

        switch ($item->getType()) {
            case 'Ticket':
                if ($_SESSION['glpiactiveprofile']['interface'] == 'central') {
                    $form = new Form();
                    $form->showFormsForItilObject($item);
                    $metademands->showPluginForTicket($item);
                    $tovalidate = 0;
                    $metaValidation = new MetademandValidation();
                    if ($metaValidation->getFromDBByCrit(['tickets_id' => $item->fields['id']])
                        && ($metaValidation->fields['validate'] == MetademandValidation::TO_VALIDATE
                            || $metaValidation->fields['validate'] == MetademandValidation::TO_VALIDATE_WITHOUTTASK)) {
                        $tovalidate = 1;
                    }
                    if ($tovalidate == 0) {
                        $metademands->showProgressionForm($item);
                    }
                } else {
                    $metademands->showProgressionForm($item);
                }
                break;
        }

        return true;
    }

    /**
     * Display tab for each metademands
     *
     * @param array $options
     *
     * @return array
     */
    public function defineTabs($options = [])
    {
        $ong = [];

        $this->addDefaultFormTab($ong);
        $this->addStandardTab(Field::class, $ong, $options);
        $this->addStandardTab(TextAssistant::class, $ong, $options);
        // No "Form preview" tab: the "Preview" button of the "Wizard creation" tab opens the
        // form as the requesters fill it, in a new browser tab
        if ($this->getField('step_by_step_mode') == 1) {
            $this->addStandardTab(Configstep::class, $ong, $options);
            $this->addStandardTab(Step::class, $ong, $options);
        }
        $this->addStandardTab(TicketField::class, $ong, $options);
        $this->addStandardTab(MetademandTranslation::class, $ong, $options);
        $this->addStandardTab(Task::class, $ong, $options);
        $this->addStandardTab(TaskTree::class, $ong, $options);
        $this->addStandardTab(Group::class, $ong, $options);
        // The service catalog tab of the core, whose illustration can be removed
        $this->addStandardTab(ServiceCatalogConfig::class, $ong, $options);
        if (Session::getCurrentInterface() == 'central') {
            $this->addStandardTab('Log', $ong, $options);
        }
        //TODO Change / problem ?
        if (!isset($options['withtemplate']) || empty($options['withtemplate'])) {
            if ($this->getField('object_to_create') == 'Ticket') {
                $this->addStandardTab(Ticket_Metademand::class, $ong, $options);
                if ($this->getField('step_by_step_mode') == 1) {
                    $this->addStandardTab(Stepform::class, $ong, $options);
                }
            }
        }
        $this->addStandardTab(Form::class, $ong, $options);
        $this->addStandardTab(Condition::class, $ong, $options);
        $this->addStandardTab(Export::class, $ong, $options);
        return $ong;
    }

    /**
     * @param        $object
     * @param string $type
     *
     * @return bool|string
     */
    public static function redirectForm($object, $type = 'show')
    {
        global $CFG_GLPI;

        $conf = new Config();
        $config = $conf->getInstance();
        if ($config['simpleticket_to_metademand']) {
            if (($type == 'show' && $object->fields["id"] == 0)
                || ($type == 'update' && $object->fields["id"] > 0)) {
                if (!empty($object->input["itilcategories_id"])) {
                    $dbu = new DbUtils();
                    $metademand = new self();
                    $metas = $metademand->find([
                        'is_active' => 1,
                        'is_deleted' => 0,
                        'is_template' => 0,
                        'type' => $object->input["type"],
                    ]);
                    $cats = [];

                    foreach ($metas as $meta) {
                        $categories = [];
                        if (isset($meta['itilcategories_id'])) {
                            if (is_array(json_decode($meta['itilcategories_id'], true))) {
                                $categories = $meta['itilcategories_id'];
                            } else {
                                $array = [$meta['itilcategories_id']];
                                $categories = json_encode($array);
                            }
                        }
                        $cats[$meta['id']] = json_decode($categories);
                    }

                    $meta_concerned = 0;
                    foreach ($cats as $meta => $meta_cats) {
                        if (in_array($object->input['itilcategories_id'], $meta_cats)) {
                            $meta_concerned = $meta;
                        }
                    }

                    if ($meta_concerned) {
                        //$meta = reset($metas);
                        // Redirect if not linked to a resource contract type
                        if (!$dbu->countElementsInTable(
                            "glpi_plugin_metademands_metademands_resources",
                            ["plugin_metademands_metademands_id" => $meta_concerned],
                        )) {
                            unset($_SESSION['plugin_metademands']);
                            return PLUGIN_METADEMANDS_WEBDIR . "/front/wizard.form.php?itilcategories_id="
                                . $object->input['itilcategories_id'] . "&metademands_id=" . $meta_concerned
                                . "&tickets_id=" . $object->fields["id"] . "&step=" . self::STEP_SHOW;
                        }
                    }
                }
            }
        }
        return false;
    }

    public function post_getEmpty()
    {
        $this->fields["background_color"] = '#ffffff';
        $this->fields["hide_no_field"] = 1;
        $this->fields["is_active"] = 1;
    }

    /**
     * Illustration posted by the service catalog tab (ServiceCatalogConfig): "Remove the
     * illustration" goes back to the inherited one (of its category, or the default one), and
     * the inherited one, shown in the picker, stays inherited when saved unchanged instead of
     * becoming the illustration of the metademand.
     *
     * @param array $input
     *
     * @return array
     */
    private static function handleIllustrationInput($input)
    {
        if (!empty($input['_blank_illustration'])) {
            $input['illustration'] = '';
        } elseif (
            isset($input['illustration'], $input['_inherited_illustration'])
            && $input['illustration'] === $input['_inherited_illustration']
        ) {
            $input['illustration'] = '';
        }
        unset($input['_blank_illustration'], $input['_inherited_illustration']);

        return $input;
    }

    /**
     * Restrict the style-color fields to a strict hex color so a crafted value
     * cannot break out of the style='...' attributes they are injected into when
     * a metademand is rendered (stored-XSS defense, closing the sink class at the
     * source; the rendering in Wizard/Basketline also escapes for existing data).
     * An invalid value is dropped: on add the column keeps its default, on update
     * it keeps its previous value.
     *
     * @param array $input
     *
     * @return array
     */
    public static function sanitizeColorInput($input)
    {
        // A colour input always posts a colour: the "same as the title" checkbox empties the
        // colour of the icon instead
        if (Config::isColorReset($input, 'icon_color')) {
            $input['icon_color'] = '';
        }
        foreach (['title_color', 'background_color', 'icon_color'] as $color_field) {
            if (
                isset($input[$color_field])
                && $input[$color_field] !== ''
                && !preg_match('/^#[0-9A-Fa-f]{3,8}$/', (string) $input[$color_field])
            ) {
                unset($input[$color_field]);
            }
        }
        return $input;
    }

    /**
     * Blend a colour picked in the configuration with the theme's own surface, in the share
     * the stylesheet sets for the palette in use: none under a light palette, where the
     * colour comes out exactly as it was picked, enough under a dark one for it to sit on a
     * dark background without losing what makes it recognisable.
     *
     * Only the hex shapes `sanitizeColorInput()` lets through get wrapped. Anything else
     * yields an empty string rather than a malformed `color-mix()`, which would take down
     * the whole declaration it lands in instead of just being ignored.
     *
     * @param string|null $color
     *
     * @return string
     */
    public static function toThemedBackground($color)
    {
        $color = trim((string) $color);
        if (!preg_match('/^#[0-9A-Fa-f]{3,8}$/', $color)) {
            return '';
        }

        return 'color-mix(in srgb, ' . $color . ', var(--tblr-bg-surface) var(--md-dark-bg-mix, 0%))';
    }

    /**
     * The same idea as `toThemedBackground()`, for a colour picked for text: blended with
     * white rather than the surface, so a dark pick — black being the one people reach for —
     * lifts off a dark background while keeping its hue (the body colour of most dark
     * palettes is a grey, which left it dull). Text takes a smaller share of the theme than a
     * background, which only has to sit behind something, whereas this has to keep its hue.
     *
     * Unlike the background helper, an unrecognised value is handed back untouched instead
     * of dropped: no `sanitizeColorInput()` guards the per-field colours, so older rows may
     * hold a plain CSS keyword that still has to render as it does today.
     *
     * @param string|null $color
     *
     * @return string
     */
    /**
     * Icon the plugin configuration gives to a type of metademand (incident, request,
     * problem, change), empty when none.
     *
     * @param int|string|null $type
     */
    public static function getConfigTypeIcon($type): string
    {
        $config = Config::getInstance();
        $key = match (true) {
            $type == \Ticket::INCIDENT_TYPE => 'icon_incident',
            $type == \Ticket::DEMAND_TYPE   => 'icon_request',
            $type === 'Problem'             => 'icon_problem',
            $type === 'Change'              => 'icon_change',
            default                         => '',
        };

        return $key !== '' ? (string) ($config[$key] ?? '') : '';
    }

    /**
     * Icon of a metademand in the wizard: its own one, except a Font Awesome one (fa-...)
     * from the former versions, replaced by the icon the plugin configuration gives to its
     * type; then the configured one, then $default.
     *
     * @param array<string, mixed> $fields fields of the metademand (icon, type)
     */
    public static function getDisplayIcon(array $fields, string $default = 'ti-share'): string
    {
        $icon = trim((string) ($fields['icon'] ?? ''));
        if ($icon !== '' && !str_contains($icon, 'fa-')) {
            return $icon;
        }
        $type_icon = self::getConfigTypeIcon($fields['type'] ?? null);
        if ($type_icon !== '') {
            return $type_icon;
        }

        return $icon !== '' ? $icon : $default;
    }

    /**
     * Whether a text colour of a field is the default of its parameter (black, or none): the
     * wizard then keeps the colours of the theme instead of painting the field in black.
     *
     * @param mixed $color
     */
    /**
     * Colour of the title of a meta-demand: the one forced by the configuration, otherwise
     * its own.
     *
     * @param array $fields fields of the meta-demand
     */
    public static function getTitleColor(array $fields): string
    {
        return Config::getForcedColor('title_color') ?: (string) ($fields['title_color'] ?? '');
    }

    /**
     * Colour of the icon of a meta-demand: the one forced by the configuration, otherwise
     * its own, otherwise the one of its title.
     *
     * @param array $fields fields of the meta-demand
     */
    public static function getIconColor(array $fields): string
    {
        return Config::getForcedColor('icon_color')
            ?: (preg_match('/^#[0-9A-Fa-f]{3,8}$/', (string) ($fields['icon_color'] ?? '')) ? (string) $fields['icon_color'] : '')
            ?: self::getTitleColor($fields);
    }

    /**
     * Colour of a title-block field: the one forced by the configuration, otherwise the one
     * of the field.
     *
     * @param mixed $color colour of the field
     */
    public static function getTitleblockColor($color): string
    {
        return Config::getForcedColor('titleblock_color') ?: (string) ($color ?? '');
    }

    public static function isDefaultTextColor($color): bool
    {
        return in_array(strtolower(trim((string) $color)), ['', '#000', '#000000'], true);
    }

    public static function toThemedForeground($color)
    {
        $color = trim((string) $color);
        // Put into style attributes: anything but a hexadecimal colour gives no colour, a CSS
        // declaration would pass through otherwise
        if (!preg_match('/^#[0-9A-Fa-f]{3,8}$/', $color)) {
            return '';
        }

        // Blended with white, not with the body colour of the theme: a grey in most dark
        // palettes, which left a dark pick a dull grey; white lifts it and keeps its hue
        return 'color-mix(in srgb, ' . $color . ', #fff var(--md-dark-fg-mix, 0%))';
    }

    /**
     * Restrict the icon field to a plain icon class token: it is echoed into HTML class
     * attributes by the wizard and the helpdesk tiles, so a crafted value would break out
     * of the attribute (stored XSS). Same allow-list as the change_icon massive action and
     * as FieldCustomvalue. An invalid value is emptied; the 'NULL' sentinel used by the
     * _blank_picture button is preserved.
     *
     * @param array $input
     *
     * @return array
     */
    public static function sanitizeIconInput($input)
    {
        if (
            isset($input['icon'])
            && $input['icon'] !== ''
            && $input['icon'] !== 'NULL'
            && !preg_match('/^[a-zA-Z0-9 _-]+$/', (string) $input['icon'])
        ) {
            $input['icon'] = '';
        }
        return $input;
    }

    /**
     * Tell whether a client-provided ticket identifier may be read by the current session.
     *
     * tickets_id and ancestor_tickets_id both travel from $_GET to the session and back into
     * the wizard options, so they stay client-controlled all the way down to the Ticket_Ticket
     * link, to the Ticket_Field read performed by createSonsTickets() and to the requester
     * lookup of Wizard::showWizard(). can(READ) applies both the right bit and checkEntity(),
     * and on a Ticket it also grants the helpdesk requester his own ticket.
     *
     * @param mixed $tickets_id
     *
     * @return bool
     */
    public static function canReadTicket($tickets_id): bool
    {
        $tickets_id = (int) $tickets_id;
        if ($tickets_id <= 0) {
            return false;
        }

        return (new \Ticket())->can($tickets_id, READ);
    }

    /**
     * @param mixed $ancestor_tickets_id
     *
     * @return bool
     */
    public static function isReadableAncestorTicket($ancestor_tickets_id)
    {
        return self::canReadTicket($ancestor_tickets_id);
    }

    /**
     * Whether new requests may be made with the form (#377): active, not in the trashbin, not a template
     */
    public function isAvailable(): bool
    {
        return (int) ($this->fields['is_active'] ?? 0) === 1
            && (int) ($this->fields['is_deleted'] ?? 0) === 0
            && (int) ($this->fields['is_template'] ?? 0) === 0;
    }

    /**
     * Check that the form can be filled (#377): an inactive meta-demand, one in the trashbin or a template is not
     * opened from its URL, nor a ticket created from it, whoever asks. The step form of a request already sent
     * (loaded by its next actor, ajax/loadstepform.php) is still completed: only the new requests stop.
     *
     * @param bool $designer_preview Rendering asked by the "Preview" button of the "Wizard creation" tab (or the
     *                               checks of the form it shows): allowed to the designers (update right on it)
     *
     * @return bool
     */
    public function canBeFilled(bool $designer_preview = false): bool
    {
        if ($this->isAvailable()) {
            return true;
        }
        // The step form the session loaded, as long as it is one of this form the caller still holds (the session
        // outlives its forwarding and its deletion): its last sender and its former actors no longer complete it
        $stepforms_id = (int) ($_SESSION['plugin_metademands'][$this->getID()]['plugin_metademands_stepforms_id'] ?? 0);
        if ((int) ($this->fields['is_template'] ?? 0) === 0 && $stepforms_id > 0) {
            $stepform = new Stepform();
            if ($stepform->getFromDB($stepforms_id)
                && (int) $stepform->fields['plugin_metademands_metademands_id'] === $this->getID()
                && $stepform->isHeldBy((int) Session::getLoginUserID())) {
                return true;
            }
        }

        return $designer_preview && $this->can($this->getID(), UPDATE);
    }

    /**
     * The identifier of an existing row posted by a form: a plain positive integer, nothing
     * else. The same value must then serve the right check and the action: check() reads
     * "5x12" as 512 (getFromDB(), Toolbox::cleanInteger()) while (int) gives 5, and a string
     * such as "/512" is even taken for a new item by CommonDBTM::isNewID(), whose creation
     * right is then evaluated instead, before delete() or update() load the row 512.
     *
     * @param mixed $id
     *
     * @throws BadRequestHttpException for anything but a positive integer
     */
    public static function getPostedId($id): int
    {
        $id = is_int($id) || is_string($id)
            ? filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        if ($id === false) {
            throw new BadRequestHttpException();
        }

        return $id;
    }

    /**
     * Assert that the current session may act on a client-provided ticket identifier.
     *
     * tickets_id, current_ticket_id and ancestor_tickets_id all reach this class from $_GET
     * or $_POST and then travel through $_SESSION, which several ajax endpoints also feed.
     * The check therefore belongs to the sink, not to the caller: a guard placed on a single
     * front/ entry point would be bypassed by ajax/loadform.php or ajax/loaddraft.php.
     * can() applies both the right bit and checkEntity(), and for a Ticket it also covers
     * the helpdesk requester through canUpdateItem().
     *
     * @param mixed $tickets_id
     * @param int   $right
     *
     * @return int the normalised identifier, 0 when none was provided
     */
    public static function assertCanActOnTicket($tickets_id, int $right): int
    {
        $tickets_id = (int) $tickets_id;
        if ($tickets_id <= 0) {
            return 0;
        }

        if (!(new \Ticket())->can($tickets_id, $right)) {
            throw new AccessDeniedHttpException();
        }

        return $tickets_id;
    }

    /**
     * Assert that the current session may act on a client-provided meta-demand identifier.
     *
     * The plugin_metademands right is global, not split per entity, so a bare
     * Session::checkRight() on an entry point leaves nothing between an administrator of
     * one entity and the meta-demands of every other one. Endpoints that bypass
     * CommonDBChild::can() -- by handing $_POST straight to a model method -- must
     * therefore re-establish the entity boundary themselves.
     *
     * @param mixed $metademands_id
     *
     * @return void
     */
    public static function assertCanAccessEntity($metademands_id): void
    {
        $metademand = new self();
        if (
            !$metademand->getFromDB((int) $metademands_id)
            || !Session::haveAccessToEntity(
                $metademand->fields['entities_id'],
                $metademand->fields['is_recursive'],
            )
        ) {
            throw new AccessDeniedHttpException();
        }
    }

    /**
     * Keep only the actor identifiers the current session is actually allowed to designate.
     *
     * The used_by_ticket mapping loops rebuild _users_id_requester, _users_id_observer,
     * _groups_id_* and _validation_targets from posted form values. The dropdown that
     * produced those values restricts the choices to the active entities on the client
     * side only ('entity' => $_SESSION['glpiactiveentities']), and
     * Dropdownobject::checkMandatoryFields() only tests emptiness: nothing ever replays
     * that criterion server side. The VALUE, not just the field row, therefore has to be
     * revalidated here, otherwise a replayed submission attributes the ticket to -- or
     * grants read on it to -- a user of an entity the submitter cannot reach.
     *
     * @param mixed  $value    posted identifier, scalar or array
     * @param string $itemtype User::class or \Group::class
     *
     * @return array<int> the accepted identifiers, empty when none survives
     */
    private static function filterActorValues($value, string $itemtype, array $field = []): array
    {
        $accepted = [];

        // "Only users of my groups": the picker offered the members of the groups of the
        // submitter (User::dropdown() right 'groups') and the submitter themself
        $my_groups_only = $itemtype === User::class
            && (int) ($field['custom_values']['user_group'] ?? 0) === 1;
        // "Members of these groups": the picker offered no one else
        $member_groups = $itemtype === User::class
            ? FieldParameter::getMemberGroupsIds($field['custom'] ?? ($field['custom_values'] ?? []))
            : [];

        foreach (is_array($value) ? $value : [$value] as $actor_id) {
            $actor_id = (int) $actor_id;
            if ($actor_id <= 0) {
                continue;
            }

            if ($itemtype === \Group::class) {
                $group = new \Group();
                if (
                    !$group->getFromDB($actor_id)
                    || !Session::haveAccessToEntity(
                        $group->fields['entities_id'],
                        $group->fields['is_recursive'],
                    )
                ) {
                    continue;
                }
            } else {
                $user = new User();
                // The picker only offers active accounts, within their validity dates
                if (!$user->getFromDB($actor_id) || !self::isSelectableUser($user)) {
                    continue;
                }
                if ($my_groups_only && !self::sharesAGroupWithMe($actor_id)) {
                    continue;
                }
                if ($member_groups !== [] && !FieldParameter::isMemberOfGroups($actor_id, $member_groups)) {
                    continue;
                }
                // A user carries no entities_id of its own: reachability is the
                // intersection of its profiles' entities with the caller's.
                $reachable = false;
                foreach (\Profile_User::getUserEntities($actor_id) as $entities_id) {
                    if (Session::haveAccessToEntity($entities_id)) {
                        $reachable = true;
                        break;
                    }
                }
                if (!$reachable) {
                    continue;
                }
            }

            $accepted[] = $actor_id;
        }

        return $accepted;
    }

    /**
     * Whether User::dropdown() would offer this account: not deleted, active, within its dates
     */
    private static function isSelectableUser(User $user): bool
    {
        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');

        return !$user->isDeleted()
            && $user->isActive()
            && (empty($user->fields['begin_date']) || $user->fields['begin_date'] <= $now)
            && (empty($user->fields['end_date']) || $user->fields['end_date'] >= $now);
    }

    /**
     * Whether the user is the submitter or a member of one of the submitter's groups, as the
     * "Only users of my groups" picker offers them
     */
    private static function sharesAGroupWithMe(int $users_id): bool
    {
        if ($users_id === (int) Session::getLoginUserID()) {
            return true;
        }
        $my_groups = $_SESSION['glpigroups'] ?? [];

        return $my_groups !== [] && countElementsInTable(\Group_User::getTable(), [
            'users_id'  => $users_id,
            'groups_id' => $my_groups,
        ]) > 0;
    }

    /**
     * Filter the identifiers posted through a form field mapped to the ticket requester.
     *
     * Unlike the hidden _users_id_requester input of the wizard -- which is never user
     * editable and is therefore still pinned to the connected user in addObjects() --
     * a field configured with "used_by_ticket = requester" IS the supported way to
     * declare a demand on behalf of a third party (staff mobility, account creation,
     * onboarding...). Restricting it to central-interface users holding ticket CREATE
     * broke that feature for every self-service submitter: nothing survived the filter,
     * the caller kept the previously computed value and the ticket fell back to its
     * author as requester.
     *
     * The posted value is still revalidated: filterActorValues() replays server side the
     * entity criterion the dropdown only enforced on the client, so a replayed submission
     * cannot attribute the ticket to a user the submitter cannot reach.
     *
     * @param mixed $value
     *
     * @return array<int>
     */
    private static function filterRequesterValues($value, array $field = []): array
    {
        return self::filterActorValues($value, User::class, $field);
    }

    /**
     * Append the accepted actor identifiers to a ticket actor field.
     *
     * @param array  $fields
     * @param string $name     the actor key, e.g. _users_id_observer
     * @param mixed  $value    posted identifier, scalar or array
     * @param string $itemtype User::class or \Group::class
     *
     * @return void
     */
    private static function appendActorValues(array &$fields, string $name, $value, string $itemtype, array $field = []): void
    {
        $accepted = self::filterActorValues($value, $itemtype, $field);
        if ($accepted === []) {
            return;
        }

        if (isset($fields[$name]) && !is_array($fields[$name])) {
            $fields[$name] = [$fields[$name]];
        }

        foreach ($accepted as $actor_id) {
            $fields[$name][] = $actor_id;
        }
    }

    /**
     * Revalidate a posted value before it overwrites a column of the ITIL object being created.
     *
     * The projection loops below map a field onto the ticket column named by its search option
     * ("used_by_ticket"), then assign the posted value straight into the input of add(). Most
     * of those columns are harmless, but FieldParameter::getUsedByTicketValues() explicitly
     * grants option 80 -- entities_id -- to a dropdown_object built on Entity, whose dropdown
     * is only entity-restricted on the client. A replayed submission could therefore overwrite
     * the entity computed from $_SESSION['glpiactive_entity'] and drop the ticket, its content
     * and its attachments into an entity the submitter has no access to.
     *
     * Returning null means "keep the value already computed server side" rather than throwing:
     * the wizard has no recovery path at this point, and failing the whole submission would
     * discard a form the user legitimately filled in.
     *
     * Both projection loops (parent ticket and son tickets) call this method, so the control
     * cannot diverge between them.
     *
     * @param string $name  Target column of the ITIL object
     * @param mixed  $value Posted value
     *
     * @return mixed|null The value to project, or null when it must be dropped
     */
    private static function filterProjectedValue(string $name, $value)
    {
        if ($name !== 'entities_id') {
            return $value;
        }

        if (!is_scalar($value)) {
            return null;
        }

        $entities_id = (int) $value;

        return Session::haveAccessToEntity($entities_id) ? $entities_id : null;
    }

    /**
     * Keep a resource identifier only when the current session may actually read that resource.
     *
     * resources_id reaches createObjects() through the wizard options, which nine distinct
     * endpoints feed from $_GET, $_POST or the session. The control therefore belongs to this
     * sink: CommonITILObject::handleItemsIdInput() adds the Item_Ticket link without checking
     * anything, so an arbitrary identifier used to attach any resource of any entity to the
     * created ticket -- and the "tickets of this item" views then disclose it back.
     *
     * Metademand_Resource::getTableResource() already refuses to render an out-of-scope
     * resource; the read side and the write side now apply the same rule.
     *
     * @param mixed $resources_id
     *
     * @return int The identifier to link, 0 when it must be dropped
     */
    private static function filterResourceValue($resources_id): int
    {
        if (!is_scalar($resources_id)) {
            return 0;
        }

        $resources_id = (int) $resources_id;
        if ($resources_id <= 0 || !class_exists(Resource::class)) {
            return 0;
        }

        // The right of the resources plugin on that resource, its entity included: the entity
        // alone let any submitter link (and display) HR records
        return (new Resource())->can($resources_id, READ) ? $resources_id : 0;
    }

    /**
     * Revalidate the itemtype/id couple posted by a "my devices" field before it becomes the
     * associated item of the created ITIL object.
     *
     * The wizard posts this field as the raw "<itemtype>_<items_id>" key of the dropdown built
     * by Field::dropdownMyDevices(), and the browser is free to rewrite it. Unlike the
     * neighbouring dropdown_object branch -- which calls Ticket::isPossibleToAssignType() --
     * nothing used to check it: any itemtype reached glpi_items_tickets, and any identifier of
     * any entity could be attached to the ticket, revealing the asset through the "tickets of
     * this item" views and polluting its history.
     *
     * The three constraints the list builder applies are replayed here: the itemtype must be
     * assignable to a ticket, the asset must live in an entity the session can see, and it
     * must belong to the user whose devices the field lists -- the submitter, or the user the
     * linked field designates when the submitter may legitimately target him, exactly as
     * ajax/umydevicesUpdate.php resolves it before rendering.
     *
     * @param mixed $posted        Raw "<itemtype>_<items_id>" value
     * @param array $posted_values Values of the whole step, indexed by field id
     * @param array $fields_values Definition of the posted field
     *
     * @return array|null The items_id input of the ITIL object, or null when the couple is refused
     */
    private static function filterMyDeviceValue($posted, array $posted_values, array $fields_values)
    {
        if (!is_scalar($posted)) {
            return null;
        }

        // Split on the LAST underscore: the dropdown key is "<itemtype>_<id>" and an itemtype
        // may contain underscores.
        $posted    = (string) $posted;
        $separator = strrpos($posted, '_');
        if ($separator === false) {
            return null;
        }

        $itemtype = substr($posted, 0, $separator);
        $items_id = (int) substr($posted, $separator + 1);
        if ($itemtype === '' || $items_id <= 0) {
            return null;
        }

        if (!\Ticket::isPossibleToAssignType($itemtype)) {
            return null;
        }

        $item = getItemForItemtype($itemtype);
        if (!$item instanceof CommonDBTM || !$item->getFromDB($items_id)) {
            return null;
        }

        if (($item->maybeDeleted() && $item->fields['is_deleted'])
            || ($item->maybeTemplate() && $item->fields['is_template'])) {
            return null;
        }

        if (!Session::haveAccessToEntity(
            (int) ($item->fields['entities_id'] ?? 0),
            $item->maybeRecursive() && $item->fields['is_recursive'],
        )) {
            return null;
        }

        return self::isDeviceOwnedBy($item, self::resolveMyDevicesOwner($posted_values, $fields_values))
            ? [$itemtype => [$items_id]]
            : null;
    }

    /**
     * The values of the list fields of a form, as their dropdowns offer them: the values name
     * objects by id, which the ticket content, the PDF, the associated items and the wizard
     * then display by their names. A value no dropdown offered (another entity, another user's
     * device, any ticket...) is emptied.
     *
     * @param array<int|string, array<string, mixed>> $fields definitions of the fields, by id
     * @param array<int|string, mixed>                $values posted values, by field id
     *
     * @return array<int|string, mixed>
     */
    public static function filterOfferedValues(array $fields, array $values): array
    {
        foreach ($values as $fields_id => $value) {
            if (isset($fields[$fields_id]) && is_array($fields[$fields_id])) {
                $values[$fields_id] = self::filterOfferedValue($fields[$fields_id], $value, $values);
            }
        }

        return $values;
    }

    /**
     * The values of a line of a basket (Basketline), as filterSubmittedValues(): stored as posted, those of a multiple
     * field serialized (FieldParameter::_serialize()), which they stay
     *
     * @param array<int|string, array<string, mixed>> $fields       definitions of the fields with their parameters
     * @param array<int|string, mixed>                $line         values of the line, by field id
     * @param bool                                    $with_presets see filterSubmittedValues()
     * @param array<int|string, mixed>                $context      the other values of the form (linked fields)
     *
     * @return array<int|string, mixed>
     */
    private static function filterSubmittedBasketValues(array $fields, array $line, bool $with_presets, array $context = []): array
    {
        $multiples = [];
        foreach ($line as $fields_id => $value) {
            if (is_string($value) && ($fields[$fields_id]['type'] ?? '') === 'dropdown_multiple') {
                $line[$fields_id]      = self::decodeBasketList($value);
                $multiples[$fields_id] = true;
            }
        }
        $line = self::filterSubmittedValues($fields, $line, $with_presets, $context);
        foreach (array_keys($multiples) as $fields_id) {
            $line[$fields_id] = is_array($line[$fields_id]) && $line[$fields_id] !== []
                ? FieldParameter::_serialize($line[$fields_id])
                : '';
        }

        return $line;
    }

    /**
     * The identifiers of a multiple field stored in a basket (FieldParameter::_serialize()): its scalar items only,
     * whatever the stored string holds
     *
     * @return list<string>
     */
    private static function decodeBasketList(string $value): array
    {
        $list = json_decode($value, true);
        if (!is_array($list)) {
            return is_numeric($value) ? [$value] : [];
        }

        return array_values(array_map(
            static fn($item) => urldecode((string) $item),
            array_filter($list, 'is_scalar'),
        ));
    }

    /**
     * The fields of a form with their parameters (read-only, presets, "only users of my groups", "members of these
     * groups", linked field...), which the filters of the posted values need: the definitions of
     * constructMetademands() carry the rows of the fields only
     *
     * @param array<int|string, array<string, mixed>> $form       fields of the form, by id
     * @param bool                                    $its_author the values are judged for who filled them; not for
     *                                                            values filled by somebody else (a locked field of
     *                                                            a step by step request): "only users of my groups"
     *                                                            is left aside
     *
     * @return array<int|string, array<string, mixed>>
     */
    private static function getFieldsWithParameters(array $form, bool $its_author = true): array
    {
        $ids = array_map('intval', array_keys($form));
        FieldParameter::preloadForFields($ids);
        FieldCustomvalue::preloadForFields($ids);
        foreach ($form as $fields_id => $definition) {
            $field = Field::getCachedField((int) $fields_id);
            if (is_array($definition) && $field !== null) {
                $form[$fields_id] = array_merge($definition, Field::getAllParamsFromField($field));
                if (!$its_author && is_array($form[$fields_id]['custom_values'] ?? null)) {
                    $form[$fields_id]['custom_values']['user_group'] = 0;
                }
            }
        }

        return $form;
    }

    /**
     * The values a form was submitted with, as its fields offer them to the submitter: the read-only user fields hold
     * what the server presets (filterReadonlyPreset(), first the fields linked to no other one, then those reading
     * the user of their linked field), and the list fields what their dropdowns offer (filterOfferedValues()). The
     * ticket content, its actors, the stored answers (Ticket_Field) and the children then use them.
     *
     * @param array<int|string, array<string, mixed>> $form         fields of the form with their parameters, by id
     * @param array<int|string, mixed>                $values       posted values, by field id
     * @param bool                                    $with_presets the read-only presets as well: not for values
     *                                                              filled by somebody else (the locked fields of a
     *                                                              step by step request, kept as stored)
     * @param array<int|string, mixed>                $context      the other values of the form (linked fields)
     *
     * @return array<int|string, mixed>
     */
    private static function filterSubmittedValues(
        array $form,
        array $values,
        bool $with_presets,
        array $context = [],
        bool $with_absent_presets = false,
    ): array {
        if ($with_presets) {
            if ($with_absent_presets) {
                // A preset field the wizard always shows is filled by the server, its hidden input removed
                // or emptied included (it then reaches neither the session nor the values)
                foreach (self::getAlwaysShownReadonlyPresets($form) as $fields_id) {
                    if (!isset($values[$fields_id]) || $values[$fields_id] === '' || $values[$fields_id] === '0' || $values[$fields_id] === 0) {
                        $values[$fields_id] = '';
                    }
                }
            }
            foreach ([false, true] as $linked) {
                foreach ($values as $fields_id => $value) {
                    if (isset($form[$fields_id]) && is_array($form[$fields_id])
                        && ((int) ($form[$fields_id]['link_to_user'] ?? 0) > 0) === $linked) {
                        $values[$fields_id] = self::filterReadonlyPreset($form[$fields_id], $value, $values + $context);
                    }
                }
            }
            foreach ($values as $fields_id => $value) {
                if ($value === '' && isset($form[$fields_id]) && self::isReadonlyPreset($form[$fields_id])) {
                    unset($values[$fields_id]);
                }
            }
        }

        // The other values of the form as well, for the fields reading a linked one (location of a user, his
        // devices...), the values themselves only returned
        return array_intersect_key(self::filterOfferedValues($form, $values + $context), $values);
    }

    /**
     * The values of the locked fields of a step by step request (Step::prepareCreation()), "<id>-2" keys included,
     * apart from the others: what the previous actors stored, already judged for them
     *
     * @param array<int|string, mixed> $values by field id
     * @param array<int, int|true>     $locked the locked field ids, as keys
     *
     * @return array{0: array<int|string, mixed>, 1: array<int|string, mixed>} the other values, the locked ones
     */
    private static function splitLockedValues(array $values, array $locked): array
    {
        $locked_values = [];
        if ($locked === []) {
            return [$values, $locked_values];
        }
        foreach ($values as $key => $value) {
            if (preg_match('/^(\d+)(-2)?$/', (string) $key, $matches) && isset($locked[(int) $matches[1]])) {
                $locked_values[$key] = $value;
                unset($values[$key]);
            }
        }

        return [$values, $locked_values];
    }

    /**
     * The values an actor of a step form fills, as its fields offer them to him (filterSubmittedValues()): read-only
     * presets filled by the server, absent ones included, "only users of my groups" and the objects of the lists
     * judged for the current user. Only the fields of $form are his: the presets of the other blocks are left alone.
     *
     * @param array<int|string, array<string, mixed>> $form    the actor's fields, by id (constructMetademands())
     * @param array<int|string, mixed>                $values  his posted values, by field id, "<id>-2" keys included
     * @param array<int|string, mixed>                $context the values already kept (linked fields), not returned
     *
     * @return array<int|string, mixed>
     */
    public static function filterValuesForActor(array $form, array $values, array $context = []): array
    {
        return self::filterSubmittedValues(self::getFieldsWithParameters($form, true), $values, true, $context, true);
    }

    /**
     * The read-only preset fields (isReadonlyPreset()) of a form the wizard always shows: no option of the form hides
     * them (hidden_link) nor their block (hidden_block, childs_blocks), so that their value may be missing on purpose
     * only
     *
     * @param array<int|string, array<string, mixed>> $form fields of the form with their parameters, by id
     *
     * @return list<int>
     */
    private static function getAlwaysShownReadonlyPresets(array $form): array
    {
        $presets = [];
        foreach ($form as $fields_id => $definition) {
            if (is_array($definition) && self::isReadonlyPreset($definition)) {
                $presets[(int) $fields_id] = (int) ($definition['rank'] ?? 0);
            }
        }
        if ($presets === [] || $form === []) {
            return [];
        }

        $hidden_fields = [];
        $hidden_ranks  = [];
        foreach ((new FieldOption())->find(['plugin_metademands_fields_id' => array_map('intval', array_keys($form))]) as $option) {
            $hidden_fields[(int) $option['hidden_link']] = true;
            $hidden_ranks[(int) $option['hidden_block']] = true;
            foreach (json_decode((string) ($option['childs_blocks'] ?? '[]'), true) ?: [] as $blocks) {
                foreach ((array) $blocks as $rank) {
                    if (is_scalar($rank)) {
                        $hidden_ranks[(int) $rank] = true;
                    }
                }
            }
        }

        return array_keys(array_filter(
            $presets,
            static fn(int $rank, int $fields_id) => !isset($hidden_fields[$fields_id]) && !isset($hidden_ranks[$rank]),
            ARRAY_FILTER_USE_BOTH,
        ));
    }

    /**
     * The value of one list field, as its dropdown offers it (filterOfferedValues())
     *
     * @param array<string, mixed>     $field         definition of the field
     * @param mixed                    $value         posted value, scalar or list
     * @param array<int|string, mixed> $posted_values values of the whole form (linked fields)
     *
     * @return mixed the value, or its offered part; '' (or []) when nothing is offered
     */
    public static function filterOfferedValue(array $field, $value, array $posted_values = [])
    {
        $type = (string) ($field['type'] ?? '');
        $item = (string) ($field['item'] ?? '');
        if (!in_array($type, ['dropdown', 'dropdown_object', 'dropdown_multiple', 'dropdown_meta'], true)
            || $value === null || $value === '' || $value === 0 || $value === '0' || $value === []) {
            return $value;
        }

        if ($type === 'dropdown_meta') {
            // "My devices": "<itemtype>_<id>" of a device of the user the field lists
            if ($item === 'mydevices') {
                return self::filterMyDeviceValue($value, $posted_values, $field) !== null ? $value : '';
            }
            // Its own values otherwise (custom values, urgency...)
            return $value;
        }

        if ($item === User::class || $item === \Group::class) {
            $accepted = self::filterActorValues($value, $item, $field);
            if ($item === User::class) {
                // The supervisors the user fields preselect, wherever they are: the one of the
                // submitter, the one of the user of the linked field (ajax/umanagerUpdate.php)
                $supervisors = [];
                $user        = new User();
                if ($user->getFromDB((int) Session::getLoginUserID())) {
                    $supervisors[] = (int) $user->fields['users_id_supervisor'];
                }
                $link_to_user = (int) ($field['link_to_user'] ?? 0);
                $linked_users_id = $link_to_user > 0 && is_scalar($posted_values[$link_to_user] ?? null)
                    ? (int) $posted_values[$link_to_user]
                    : 0;
                if ($linked_users_id > 0
                    && Config::canCurrentUserViewRequester($linked_users_id, $link_to_user)
                    && $user->getFromDB($linked_users_id)) {
                    $supervisors[] = (int) $user->fields['users_id_supervisor'];
                }
                // Within "members of these groups", as the wizard keeps them (Fields\Dropdownobject)
                $member_groups = FieldParameter::getMemberGroupsIds($field['custom'] ?? ($field['custom_values'] ?? []));
                foreach (is_array($value) ? $value : [$value] as $users_id) {
                    if (is_scalar($users_id) && (int) $users_id > 0
                        && in_array((int) $users_id, $supervisors, true)
                        && !in_array((int) $users_id, $accepted, true)
                        && ($member_groups === [] || FieldParameter::isMemberOfGroups((int) $users_id, $member_groups))) {
                        $accepted[] = (int) $users_id;
                    }
                }
                // "Cannot select oneself": the submitter is not offered, whatever the browser posts
                if (FieldParameter::isSelfExcluded($field['custom'] ?? ($field['custom_values'] ?? []))) {
                    $accepted = array_values(array_diff($accepted, [(int) Session::getLoginUserID()]));
                }
            }
        } elseif (is_a($item, CommonDBTM::class, true)) {
            $accepted = [];
            foreach (is_array($value) ? $value : [$value] as $items_id) {
                if (is_scalar($items_id) && (int) $items_id > 0
                    && self::isOfferedItem($item, (int) $items_id, (int) ($field['id'] ?? 0))) {
                    $accepted[] = (int) $items_id;
                }
            }
        } else {
            return $value;
        }

        if (is_array($value)) {
            return $accepted;
        }

        return $accepted !== [] ? $accepted[0] : '';
    }

    /**
     * Whether a dropdown of a form offers this object: one of the active entities, neither
     * deleted nor a template; a ticket, a problem or a change the session may read; a
     * location under the root and within the depth of its field
     */
    private static function isOfferedItem(string $itemtype, int $items_id, int $fields_id): bool
    {
        if ($itemtype === \Entity::class) {
            return Session::haveAccessToEntity($items_id);
        }
        if ($itemtype === \Location::class && $fields_id > 0) {
            $parameter = new FieldParameter();
            if ($parameter->getFromDBByCrit(['plugin_metademands_fields_id' => $fields_id])) {
                $allowed_ids = Fields\Dropdown::getAllowedLocationIds(
                    (int) ($parameter->fields['root_items_id'] ?? 0),
                    (int) ($parameter->fields['location_depth'] ?? 0),
                );
                if ($allowed_ids !== null && !in_array($items_id, $allowed_ids, true)) {
                    return false;
                }
            }
        }

        $item = getItemForItemtype($itemtype);
        if (!$item instanceof CommonDBTM || !$item->getFromDB($items_id)) {
            return false;
        }
        if ($item instanceof \CommonITILObject) {
            return $item->can($items_id, READ);
        }
        if (($item->maybeDeleted() && $item->fields['is_deleted'])
            || ($item->maybeTemplate() && $item->fields['is_template'])) {
            return false;
        }
        if ($item->isEntityAssign()) {
            return Session::haveAccessToEntity(
                (int) ($item->fields['entities_id'] ?? 0),
                $item->maybeRecursive() && $item->fields['is_recursive'],
            );
        }

        return true;
    }

    /**
     * Resolve the user whose devices a "my devices" field lists.
     *
     * Mirrors ajax/umydevicesUpdate.php: the field may be linked to another field holding a
     * user, in which case that user's devices are listed, but only when the submitter may
     * target him. Anything else falls back to the submitter himself.
     *
     * @param array $posted_values Values of the whole step, indexed by field id
     * @param array $fields_values Definition of the posted field
     *
     * @return int
     */
    private static function resolveMyDevicesOwner(array $posted_values, array $fields_values): int
    {
        $link_to_user = (int) ($fields_values['link_to_user'] ?? 0);
        if ($link_to_user > 0 && isset($posted_values[$link_to_user]) && is_scalar($posted_values[$link_to_user])) {
            $linked_users_id = (int) $posted_values[$link_to_user];
            if ($linked_users_id > 0 && Config::canCurrentUserViewRequester($linked_users_id, $link_to_user)) {
                return $linked_users_id;
            }
        }

        return (int) Session::getLoginUserID();
    }

    /**
     * Is this asset one of the devices Field::dropdownMyDevices() would list for that user?
     *
     * The builder feeds the dropdown from two sources: the assets whose users_id is the user,
     * and -- when the profile holds show_group_hardware -- the assets linked to one of his
     * groups or their ancestors. Both are replayed here.
     *
     * @param CommonDBTM $item
     * @param int        $users_id
     *
     * @return bool
     */
    private static function isDeviceOwnedBy(CommonDBTM $item, int $users_id): bool
    {
        global $DB;

        if ($users_id > 0 && (int) ($item->fields['users_id'] ?? 0) === $users_id) {
            return true;
        }

        if (!Session::haveRight(\Profile::HELPDESK_RIGHT_SHOW_GROUP_HARDWARE, 1)) {
            return false;
        }

        $groups = [];
        foreach (Group_User::getUserGroups($users_id) as $group) {
            $groups[(int) $group['id']] = (int) $group['id'];
            $groups += getAncestorsOf('glpi_groups', (int) $group['id']);
        }

        if ($groups === []) {
            return false;
        }

        return count($DB->request([
            'COUNT' => 'cpt',
            'FROM'  => Group_Item::getTable(),
            'WHERE' => [
                'itemtype'  => $item->getType(),
                'items_id'  => $item->getID(),
                'type'      => Group_Item::GROUP_TYPE_NORMAL,
                'groups_id' => $groups,
            ],
        ])) > 0;
    }

    /**
     * @param array $input
     *
     * @return array|bool
     */
    public function prepareInputForAdd($input)
    {
        global $DB;
        $input = self::sanitizeColorInput($input);
        $input = self::sanitizeIconInput($input);
        $cat_already_store = false;
        if (isset($input['itilcategories_id']) && !empty($input['itilcategories_id'])) {
            //retrieve all multiple cats from all metademands
            $iterator_cats = $DB->request([
                'SELECT' => ['id', 'itilcategories_id'],
                'FROM' => $this->getTable(),
                'WHERE' => ['is_deleted' => 0, 'is_template' => 0, 'type' => $input['type']],
            ]);

            $cats = $input['itilcategories_id'];
            foreach ($iterator_cats as $data) {
                if (is_array(json_decode($data['itilcategories_id'])) && is_array($cats)) {
                    $cat_already_store = !empty(array_intersect($cats, json_decode($data['itilcategories_id'])));
                }
                if ($cat_already_store) {
                    $error = __('The category is related to a demand. Thank you to select another', 'metademands');
                    Session::addMessageAfterRedirect($error, false, ERROR);
                    return false;
                }
                $iterator_cats->next();
            }
        }

        if (!$cat_already_store) {
            if (isset($input['itilcategories_id'])) {
                if ($input['itilcategories_id'] != null) {
                    $input['itilcategories_id'] = json_encode($input['itilcategories_id']);
                } else {
                    $input['itilcategories_id'] = '';
                }
            } else {
                $input['itilcategories_id'] = '';
            }
        }

        if (empty($input['object_to_create'])) {
            Session::addMessageAfterRedirect(__('Object to create is mandatory', 'metademands'), false, ERROR);
            return false;
        }

        if (isset($input['object_to_create'])
            && ($input['object_to_create'] == 'Problem' || $input['object_to_create'] == 'Change')) {
            $input['type'] = 0;
            $input['force_create_tasks'] = 1;
        }

        // The meta-demand whose definition post_addItem() copies: a template the session may read
        // only, never a posted id (the fields of any form of any entity were copied)
        unset($input['metademands_oldID']);
        $template = new self();
        if (isset($this->input['id_template'])) {
            $template_id = is_scalar($this->input['id_template']) ? (int) $this->input['id_template'] : 0;
            if ($template_id > 0
                && $template->getFromDBByCrit([
                    'id' => $template_id,
                    'is_template' => 1,
                ])
                && $template->can($template_id, READ)) {
                $input["metademands_oldID"] = $template_id;
                unset($input['id']);
                unset($input['withtemplate']);
            }
        }

        return $input;
    }

    /**
     * @param array $input
     *
     * @return array|bool
     */
    public function prepareInputForUpdate($input)
    {
        global $DB;
        $input = self::handleIllustrationInput($input);
        $input = self::sanitizeColorInput($input);
        $input = self::sanitizeIconInput($input);
        $cat_already_store = false;

        if (isset($input['itilcategories_id'])) {
            if (is_array($input['itilcategories_id']) && count($input['itilcategories_id']) > 0) {
                //retrieve all multiple cats from all metademands

                // The categories may be updated alone
                if (($input['object_to_create'] ?? $this->fields['object_to_create']) != 'Ticket') {
                    $input['type'] = 0;
                }
                $input['type'] ??= $this->fields['type'];

                $iterator_cats = $DB->request([
                    'SELECT' => ['id', 'itilcategories_id'],
                    'FROM' => $this->getTable(),
                    'WHERE' => ['is_deleted' => 0, 'is_template' => 0, 'type' => $input['type']],
                ]);
                $iterator_meta_existing_cats = $DB->request([
                    'SELECT' => 'itilcategories_id',
                    'FROM' => $this->getTable(),
                    'WHERE' => ['id' => $input['id'], 'is_deleted' => 0, 'is_template' => 0, 'type' => $input['type']],
                ]);
                $cats = [];
                $number_cats_meta = count($iterator_meta_existing_cats);
                if ($number_cats_meta) {
                    foreach ($iterator_meta_existing_cats as $data) {
                        $cats = json_decode($data['itilcategories_id']);
                        $iterator_meta_existing_cats->next();
                    }
                    if (!isset($cats) || $cats == null) {
                        $cats = [];
                    }
                }

                if (count($input['itilcategories_id']) >= count($cats)) {
                    foreach ($input['itilcategories_id'] as $post_cats) {
                        if (in_array($post_cats, $cats)) {
                            unset($cats[array_search($post_cats, $cats)]);
                        } else {
                            $cats[] = $post_cats;
                        }
                    }
                    foreach ($iterator_cats as $data) {
                        if (is_array(json_decode($data['itilcategories_id'])) && $input['id'] != $data['id']) {
                            $cat_already_store = !empty(
                                array_intersect(
                                    $cats,
                                    json_decode($data['itilcategories_id']),
                                )
                            );
                        }
                        if ($cat_already_store) {
                            $error = __(
                                'The category is related to a demand. Thank you to select another',
                                'metademands',
                            );
                            Session::addMessageAfterRedirect($error, false, ERROR);
                            return false;
                        }
                        $iterator_cats->next();
                    }
                    if (!$cat_already_store) {
                        $input['itilcategories_id'] = json_encode($input['itilcategories_id']);
                    }
                } else {
                    $input['itilcategories_id'] = json_encode($input['itilcategories_id']);
                }
            } else {
                $input['itilcategories_id'] = json_encode($input['itilcategories_id']);
            }
        }
        if (isset($input['is_pinned'])) {
            unset($input['itilcategories_id']);
        }

        if (isset($input['is_order']) && $input['is_order'] == 1) {
            $metademands_data = self::constructMetademands($this->getID());
            $metademands_data = array_values($metademands_data);
            if (isset($metademands_data['tasks'])
                && is_array($metademands_data['tasks'])
                && count($metademands_data['tasks']) > 0) {
                $error = __(
                    'There are sub-metademands or this is a sub-metademand. This metademand cannot be in basket mode',
                    'metademands',
                );
                Session::addMessageAfterRedirect($error, false, ERROR);
                return false;
            }
        }

        if (empty($input['object_to_create']) && empty($this->fields['object_to_create'])) {
            Session::addMessageAfterRedirect(__('Object to create is mandatory', 'metademands'), false, ERROR);
            return false;
        }

        if (isset($input['object_to_create'])
            && $input['object_to_create'] != 'Ticket') {
            $input['type'] = 0;
            $input['force_create_tasks'] = 1;
        }
        if (isset($input["_blank_picture"])) {
            $input['icon'] = 'NULL';
        }

        return $input;
    }

    public function post_addItem()
    {
        parent::post_addItem();

        if (!isset($this->input['id']) || empty($this->input['id'])) {
            $this->input['id'] = $this->fields['id'];
        }
        if (!isset($this->input["metademands_oldID"])) {
            TicketField::updateMandatoryTicketFields($this->input);
        }

        $confStep = new Configstep();

        $confStep->add(
            [
                'plugin_metademands_metademands_id' => $this->fields['id'],
                'step_by_step_interface' => Configstep::BOTH_INTERFACE,
                // Created in step by step mode: its blocks shown as tabs by default
                'see_blocks_as_tab' => ($this->fields['step_by_step_mode'] ?? 0) == 1 ? 1 : 0,
            ],
        );

        if (isset($this->input["metademands_oldID"])) {
            // ADD fields
            $fields = Field::getItemsAssociatedTo(
                Metademand::class,
                $this->input["metademands_oldID"],
            );
            if (!empty($fields)) {
                // Old field id => id of its copy
                $cloned_fields = [];
                foreach ($fields as $field) {
                    $override_input['plugin_metademands_metademands_id'] = $this->getID();
                    $override_input['name'] = $field->fields["name"];
                    $override_input['link_to_user'] = 0;
                    $override_input['plugin_metademands_fields_id'] = 0;
                    $override_input['plugin_metademands_tasks_id'] = 0;
                    $idfield = $field->clone($override_input);
                    if ($idfield) {
                        $cloned_fields[$field->getID()] = (int) $idfield;
                    }

                    //                    $fields_parameters = FieldParameter::getItemsAssociatedTo(
                    //                        Field::class,,
                    //                        $field->fields["id"]
                    //                    );
                    //                    if (!empty($fields_parameters)) {
                    //                        $override_input['plugin_metademands_fields_id'] = $idfield;
                    //                        Toolbox::logInfo($override_input);
                    //                        $fields_parameters[0]->clone($override_input);
                    //                    }
                    //
                    //                    $fields_options = FieldOption::getItemsAssociatedTo(
                    //                        Field::class,,
                    //                        $field->fields["id"]
                    //                    );
                    //                    if (!empty($fields_options)) {
                    //                        foreach ($fields_options as $k => $fields_option) {
                    //                            $override_input['plugin_metademands_fields_id'] = $idfield;
                    //                            $fields_options[$k]->clone($override_input);
                    //                        }
                    //
                    //                    }
                    //                    $fields_customvalues = FieldCustomvalue::getItemsAssociatedTo(
                    //                        Field::class,,
                    //                        $field->fields["id"]
                    //                    );
                    //                    if (!empty($fields_customvalues)) {
                    //                        foreach ($fields_customvalues as $k => $fields_customvalue) {
                    //                            $override_input['plugin_metademands_fields_id'] = $idfield;
                    //                            $override_input['name'] = $fields_customvalue->fields["name"];
                    //                            $fields_customvalues[$k]->clone($override_input);
                    //                        }
                    //                    }
                }

                // Date fields compared with another one: the copy of that one (the parameters
                // were cloned with the old field, refused by FieldParameter::prepareInputForAdd())
                self::cloneDateCompareFields($cloned_fields);
            }

            // ADD tasks
            $tasks = Task::getItemsAssociatedTo(
                Metademand::class,
                $this->input["metademands_oldID"],
            );
            if (!empty($tasks)) {
                foreach ($tasks as $task) {
                    $override_input['plugin_metademands_metademands_id'] = $this->getID();
                    $override_input['name'] = $task->fields["name"];
                    $override_input['plugin_metademands_tasks_id'] = 0;
                    $idtask = $task->clone($override_input);

                    $fields_task = TicketTask::getItemsAssociatedTo(
                        Task::class,
                        $task->fields["id"],
                    );
                    if (!empty($fields_task)) {
                        $override_input['plugin_metademands_tasks_id'] = $idtask;
                        $fields_task[0]->clone($override_input);
                    }
                }
            }
            if ($this->input['object_to_create'] == 'Ticket') {
                // ADD ticket fields
                $ticketfields = TicketField::getItemsAssociatedTo(
                    Metademand::class,
                    $this->input["metademands_oldID"],
                );
                if (!empty($ticketfields)) {
                    foreach ($ticketfields as $ticketfield) {
                        $override_input['plugin_metademands_metademands_id'] = $this->getID();
                        $ticketfield->clone($override_input);
                    }
                }
            }

            // ADD groups
            $groups = Group::getItemsAssociatedTo(
                Metademand::class,
                $this->input["metademands_oldID"],
            );
            if (!empty($groups)) {
                foreach ($groups as $group) {
                    $override_input['plugin_metademands_metademands_id'] = $this->getID();
                    $group->clone($override_input);
                }
            }
            // ADD steps
            $steps = Step::getItemsAssociatedTo(
                Metademand::class,
                $this->input["metademands_oldID"],
            );
            if (!empty($steps)) {
                foreach ($steps as $step) {
                    $override_input['plugin_metademands_metademands_id'] = $this->getID();
                    $step->clone($override_input);
                }
            }
        }
    }

    /**
     * @param int $history
     */
    public function post_updateItem($history = 1)
    {
        parent::post_updateItem($history);

        if (isset($this->updates['is_order']) && $this->input['is_order'] == 1) {
            $fields = new Field();
            $fields_data = $fields->find(['plugin_metademands_metademands_id' => $this->getID()]);
            if (count($fields_data) > 0) {
                foreach ($fields_data as $field) {
                    $fields->update(['is_basket' => 1, 'id' => $field['id']]);
                }
            }
        }
        $confStep = new Configstep();

        // Step by step mode switched on: its blocks shown as tabs by default ("Use as tabs"
        // checked in its configuration), left as set afterwards while the mode stays on
        $step_by_step_on = in_array('step_by_step_mode', $this->updates, true)
            && $this->fields['step_by_step_mode'] == 1;

        if (!$confStep->getFromDBByCrit(['plugin_metademands_metademands_id' => $this->fields['id']])) {
            $confStep->add([
                'plugin_metademands_metademands_id' => $this->fields['id'],
                'step_by_step_interface' => Configstep::BOTH_INTERFACE,
                'see_blocks_as_tab' => $step_by_step_on ? 1 : 0,
            ]);
        } elseif ($step_by_step_on && $confStep->fields['see_blocks_as_tab'] != 1) {
            $confStep->update(['id' => $confStep->getID(), 'see_blocks_as_tab' => 1]);
        }
        // The fields of the object to create follow the template when it may have changed
        // only: saving any tab used to synchronise them again
        if (array_intersect(['itilcategories_id', 'type', 'object_to_create', 'entities_id'], $this->updates) !== []) {
            TicketField::updateMandatoryTicketFields($this->input);
        }
    }

    /**
     * @param $metademands_id
     *
     * @return string
     */
    public function getURL($metademands_id)
    {
        global $CFG_GLPI;
        if (!empty($metademands_id)) {
            // Direct link to the wizard (handled by its "id" parameter): GLPI only resolves
            // index.php?redirect=<itemtype>_<id> in the central interface, the simplified one
            // answered "Redirection failed". A user not logged in is sent back here after login.
            return $CFG_GLPI["url_base"] . Wizard::getFormURLWithID((int) $metademands_id, false);
        }
        return "";
    }

    /**
     * @return array
     */
    public function rawSearchOptions()
    {
        $tab = [];

        $tab[] = [
            'id' => 'common',
            'name' => self::getTypeName(2),
        ];

        $tab[] = [
            'id' => '1',
            'table' => $this->getTable(),
            'field' => 'name',
            'name' => __('Name'),
            'datatype' => 'itemlink',
            'itemlink_type' => $this->getType(),
        ];

        $tab[] = [
            'id' => '2',
            'table' => $this->getTable(),
            'field' => 'comment',
            'name' => __('Comments'),
            'datatype' => 'text',
        ];

        $tab[] = [
            'id' => '3',
            'table' => $this->getTable(),
            'field' => 'is_active',
            'name' => __('Active'),
            'datatype' => 'bool',
        ];

        $tab[] = [
            'id'       => '4',
            'table'    => $this->getTable(),
            'field'    => 'hide_no_field',
            'name'     => __('Hide the "No" and empty values of fields in the tickets', 'metademands'),
            'datatype' => 'bool',
        ];

        $tab[] = [
            'id' => '5',
            'table' => $this->getTable(),
            'field' => 'is_order',
            'name' => __('Permit multiple form', 'metademands'),
            'datatype' => 'bool',
        ];

        $tab[] = [
            'id' => '6',
            'table' => $this->getTable(),
            'field' => 'create_one_ticket',
            'name' => __('Create one ticket for all lines of the basket', 'metademands'),
            'datatype' => 'bool',
        ];

        $tab[] = [
            'id' => '7',
            'table' => $this->getTable(),
            'field' => 'type',
            'name' => __('Type'),
            'searchtype' => ['equals', 'notequals'],
            'datatype' => 'specific',
            'massiveaction' => false,
        ];

        $tab[] = [
            'id' => '8',
            'table' => $this->getTable(),
            'field' => 'object_to_create',
            'name' => __('Object to create', 'metademands'),
            'searchtype' => ['equals', 'notequals'],
            'datatype' => 'specific',
            'massiveaction' => false,
        ];

        $tab[] = [
            'id' => '9',
            'table' => $this->getTable(),
            'field' => 'maintenance_mode',
            'name' => __('Maintenance mode'),
            'datatype' => 'bool',
        ];

        $tab[] = [
            'id' => '10',
            'table' => $this->getTable(),
            'field' => 'title_color',
            'name' => __('Title color', 'metademands'),
            'searchtype' => 'equals',
            'datatype' => 'color',
        ];

        $tab[] = [
            'id' => '11',
            'table' => $this->getTable(),
            'field' => 'background_color',
            'name' => __('Background color', 'metademands'),
            'searchtype' => 'equals',
            'datatype' => 'color',
        ];

        $tab[] = [
            'id' => '12',
            'table' => $this->getTable(),
            'field' => 'can_update',
            'name' => __('Allow form modification before validation', 'metademands'),
            'datatype' => 'bool',
        ];

        $tab[] = [
            'id' => '13',
            'table' => $this->getTable(),
            'field' => 'can_clone',
            'name' => __('Allow form modification after validation', 'metademands'),
            'datatype' => 'bool',
        ];

        $tab[] = [
            'id' => '14',
            'table' => $this->getTable(),
            'field' => 'is_basket',
            'name' => __('Use as basket', 'metademands'),
            'datatype' => 'bool',
        ];

        $tab[] = [
            'id' => '15',
            'table'         => Category::getTable(),
            'field'         => 'completename',
            'name'          => Category::getTypeName(1),
            'datatype'      => 'dropdown',
            'massiveaction' => true,
        ];

        $tab[] = [
            'id' => '121',
            'table' => $this->getTable(),
            'field' => 'date_creation',
            'name' => __('Creation date'),
            'datatype' => 'datetime',
            'massiveaction' => false,
        ];

        $tab[] = [
            'id' => '19',
            'table' => $this->getTable(),
            'field' => 'date_mod',
            'name' => __('Last update'),
            'datatype' => 'datetime',
            'massiveaction' => false,
        ];

        $tab[] = [
            'id' => '20',
            'table' => $this->getTable(),
            'field' => 'step_by_step_mode',
            'name' => __('Step-by-step mode', 'metademands'),
            'datatype' => 'bool',
        ];

        $tab[] = [
            'id' => '92',
            'table' => $this->getTable(),
            'field' => 'itilcategories_id',
            'name' => __('Category'),
            'searchtype' => ['equals', 'notequals'],
            'datatype' => 'specific',
            'massiveaction' => false,
        ];

        $tab[] = [
            'id' => '30',
            'table' => $this->getTable(),
            'field' => 'id',
            'name' => __('ID'),
            'datatype' => 'number',
        ];

        $tab[] = [
            'id' => '80',
            'table' => 'glpi_entities',
            'field' => 'completename',
            'name' => __('Entity'),
            'datatype' => 'dropdown',
        ];

        $tab[] = [
            'id' => '86',
            'table' => $this->getTable(),
            'field' => 'is_recursive',
            'name' => __('Child entities'),
            'datatype' => 'bool',
        ];

        return $tab;
    }

    /**
     * @param string $field
     * @param array|string $values
     * @param array $options
     *
     * @return string
     */
    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        global $PLUGIN_HOOKS;

        if (!is_array($values)) {
            $values = [$field => $values];
        }

        switch ($field) {
            case 'itilcategories_id':
                if (is_array(json_decode($values[$field], true))) {
                    $categories = json_decode($values[$field], true);
                } else {
                    $categories = [$values[$field]];
                }
                $display = "";
                if (count($categories) > 0) {
                    foreach ($categories as $category) {
                        $pass = false;
                        if (isset($PLUGIN_HOOKS['metademands'])) {
                            foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                                $new_drop = Dropdownmeta::getPluginDropdownItilcategoryName(
                                    $plug,
                                    $category,
                                );
                                if (Plugin::isPluginActive($plug) && $new_drop > 0) {
                                    $display .= htmlescape((string) $new_drop) . "<br>";
                                    $pass = true;
                                }
                            }
                        }

                        if (!$pass) {
                            $display .= htmlescape(Dropdown::getDropdownName("glpi_itilcategories", $category)) . "<br>";
                        }
                    }
                }
                return $display;

            case 'type':
                // Only tickets have a type: it is stored as 0 for changes and problems.
                if (empty($values[$field])) {
                    return '';
                }
                return htmlescape(\Ticket::getTicketTypeName($values[$field]));

            case 'object_to_create':
                return self::getObjectTypeName($values[$field]);

        }
        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        if (!is_array($values)) {
            $values = [$field => $values];
        }
        switch ($field) {
            //            case 'itilcategories_id':
            //                $opt = ['name' => $name,
            //                    'value' => $values[$field],
            //                    'display' => false];
            //                return ITILCategory::dropdown($opt);
            case 'type':
                $options['value'] = $values[$field];
                return \Ticket::dropdownType($name, $options);
            case 'object_to_create':
                return Dropdown::showFromArray($name, self::getObjectTypes(), $options);
        }
        return parent::getSpecificValueToSelect($field, $name, $values, $options);
    }

    public static function registerType($type)
    {
        if (!in_array($type, self::$types)) {
            self::$types[] = $type;
        }
    }

    /**
     * Type than could be linked to a Rack
     *
     * @param $all boolean, all type, or only allowed ones
     *
     * @return array of types
     **/
    public static function getTypes($all = false)
    {
        if ($all) {
            return self::$types;
        }

        // Only allowed types
        $types = self::$types;

        foreach ($types as $key => $type) {
            if (!class_exists($type)) {
                continue;
            }

            $item = new $type();
            if (!$item->canView()) {
                unset($types[$key]);
            }
        }
        return $types;
    }

    /**
     * @param $value
     *
     * @return string
     */
    private static function getObjectTypeName($value)
    {
        if (class_exists($value)) {
            $item = new $value();
            return $item->getTypeName(1);
        }
        return "";
    }

    /**
     * @return array
     */
    private static function getObjectTypes()
    {
        $types = [Dropdown::EMPTY_VALUE];
        foreach (self::getTypes(true) as $type) {
            $item = new $type();
            $types[$type] = $item->getTypeName(1);
        }
        if (isset($PLUGIN_HOOKS['metademands'])) {
            foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                if (Plugin::isPluginActive($plug)) {
                    $datas = Metademand::getPluginObjectType($plug);
                    if (is_array($datas)) {
                        $type = $datas['type'];
                        $name = $datas['name'];

                        $types[$type] = $name;
                    }
                }
            }
        }
        return $types;
    }

    public function showForm($ID, $options = [])
    {
        $options['formoptions'] = "data-track-changes=false";
        $this->initForm($ID, $options);

        $is_template = isset($options['withtemplate']) && (int) $options['withtemplate'] === 1;

        $available_categories = [];
        $category_values      = [];
        $categories_all_checked = false;
        if (!$this->isNewItem()) {
            $available_categories = self::getAvailableItilCategories($ID);
            $raw = $this->fields['itilcategories_id'] ?? null;
            if ($raw) {
                if (is_array($raw)) {
                    $category_values = $raw;
                } elseif (is_array(json_decode($raw, true))) {
                    $category_values = json_decode($raw, true);
                } else {
                    $category_values = [$raw];
                }
            }
            if (count($available_categories)) {
                $diff1 = array_diff($category_values, array_keys($available_categories));
                $diff2 = array_diff(array_keys($available_categories), $category_values);
                $categories_all_checked = empty($diff1) && empty($diff2);
            }
        }

        TemplateRenderer::getInstance()->display('@metademands/metademand.html.twig', [
            'item'                    => $this,
            'params'                  => $options,
            'is_template'             => $is_template,
            'object_types'            => self::getObjectTypes(),
            'object_type_name'        => self::getObjectTypeName($this->fields['object_to_create']),
            'available_categories'    => $available_categories,
            'category_values'         => $category_values,
            'categories_all_checked'  => $categories_all_checked,
            'metademand_url'          => $this->getURL($ID),
            'plugin_web_dir'          => PLUGIN_METADEMANDS_WEBDIR,
        ]);

        return true;
    }

    /**
     * @param $metademands_id
     */
    public function showDuplication($metademands_id)
    {
        TemplateRenderer::getInstance()->display(
            '@metademands/forms/metademand_duplication.html.twig',
            [
                'message'        => __(
                    'Tasks tree cannot be changed as unresolved related tickets exist or activate maintenance mode',
                    'metademands',
                ),
                'action'         => Toolbox::getItemTypeFormURL(self::class),
                'metademands_id' => $metademands_id,
            ],
        );
    }

    /**
     * Add Logs
     *
     * @param $input
     * @param $logtype
     *
     * @return void
     */
    public static function addLog($input, $logtype)
    {
        $new_value = $_SESSION["glpiname"] . " ";
        if ($logtype == self::LOG_ADD) {
            $new_value .= __('field add on demand', 'metademands') . " : ";
        } elseif ($logtype == self::LOG_UPDATE) {
            $new_value .= __('field update on demand', 'metademands') . " : ";
        } elseif ($logtype == self::LOG_DELETE) {
            $new_value .= __('field delete on demand', 'metademands') . " : ";
        }

        $metademand = new self();
        $metademand->getFromDB($input['plugin_metademands_metademands_id']);

        $field = Field::getCachedField((int) $input['id']) ?? new Field();

        $new_value .= $metademand->getName() . " - " . $field->getName();

        self::addHistory($input['plugin_metademands_metademands_id'], __CLASS__, "", $new_value);
        self::addHistory($input['id'], Field::class, "", $new_value);
    }

    /**
     * Add an history
     *
     * @param        $ID
     * @param        $type
     * @param string $old_value
     * @param string $new_value
     *
     * @return void
     */
    public static function addHistory($ID, $type, $old_value = '', $new_value = '')
    {
        $changes[0] = 0;
        $changes[1] = $old_value;
        $changes[2] = $new_value;
        Log::history($ID, $type, $changes, 0, Log::HISTORY_LOG_SIMPLE_MESSAGE);
    }

    /**
     * methodAddMetademands : Add metademand from WEBSERVICE plugin
     *
     * @param  $params
     * @param  $protocol
     *
     * @return
     * @throws \GlpitestSQLError
     *
     */
    //   static function methodAddMetademands($params, $protocol) {
    //
    //      if (isset($params['help'])) {
    //         return ['help'           => 'bool,optional',
    //                 'metademands_id' => 'int,mandatory',
    //                 'values'         => 'array,optional'];
    //      }
    //
    //      if (!Session::getLoginUserID()) {
    //         return PluginWebservicesMethodCommon::Error($protocol, WEBSERVICES_ERROR_NOTAUTHENTICATED);
    //      }
    //
    //      if (!isset($params['metademands_id'])) {
    //         return PluginWebservicesMethodCommon::Error($protocol, WEBSERVICES_ERROR_MISSINGPARAMETER);
    //      }
    //
    //      if (isset($params['metademands_id']) && !is_numeric($params['metademands_id'])) {
    //         return PluginWebservicesMethodCommon::Error($protocol, WEBSERVICES_ERROR_BADPARAMETER, '', 'metademands_id');
    //      }
    //
    //      $metademands = new self();
    //
    //      if (!$metademands->can(-1, UPDATE) && !Group::isUserHaveRight($params['metademands_id'])) {
    //         return PluginWebservicesMethodCommon::Error($protocol, WEBSERVICES_ERROR_NOTALLOWED);
    //      }
    //
    //      $meta_data = [];
    //
    //      if (isset($params['values']['fields']) && count($params['values']['fields'])) {
    //         foreach ($params['values']['fields'] as $data) {
    //            $meta_data['fields'][$data['id']] = $data['values'];
    //         }
    //      }
    //      return $metademands->addObjects($params['metademands_id'], $meta_data);
    //   }

    //   /**
    //    * methodGetIntervention : Get intervention from WEBSERVICE plugin
    //    *
    //    * @param type  $params
    //    * @param type  $protocol
    //    *
    //    * @return type
    //    * @throws \GlpitestSQLError
    //    * @global type $DB
    //    *
    //    */
    //   static function methodShowMetademands($params, $protocol) {
    //
    //      if (isset($params['help'])) {
    //         return ['help'           => 'bool,optional',
    //                 'metademands_id' => 'int'];
    //      }
    //
    //      if (!Session::getLoginUserID()) {
    //         return PluginWebservicesMethodCommon::Error($protocol, WEBSERVICES_ERROR_NOTAUTHENTICATED);
    //      }
    //
    //      if (!isset($params['metademands_id'])) {
    //         return PluginWebservicesMethodCommon::Error($protocol, WEBSERVICES_ERROR_MISSINGPARAMETER);
    //      }
    //
    //      $metademands = new self();
    //
    //      if (!$metademands->canCreate() && !Group::isUserHaveRight($params['metademands_id'])) {
    //         return PluginWebservicesMethodCommon::Error($protocol, WEBSERVICES_ERROR_NOTALLOWED);
    //      }
    //
    //      $result = Metademand::constructMetademands($params['metademands_id']);
    //
    //      $response = [];
    //      foreach ($result as $step => $values) {
    //         foreach ($values as $metademands_id => $form) {
    //            $response[] = ['metademands_id'   => $metademands_id,
    //                           'metademands_name' => Dropdown::getDropdownName('glpi_plugin_metademands_metademands', $metademands_id),
    //                           'form'             => $form['form'],
    //                           'tasks'            => $form['tasks']];
    //         }
    //      }
    //
    //      return $response;
    //   }

    //   /**
    //    * @param $params
    //    * @param $protocol
    //    *
    //    * @return array
    //    * @throws \GlpitestSQLError
    //    */
    //   static function methodListMetademands($params, $protocol) {
    //
    //      if (isset($params['help'])) {
    //         return ['help' => 'bool,optional'];
    //      }
    //
    //      if (!Session::getLoginUserID()) {
    //         return PluginWebservicesMethodCommon::Error($protocol, WEBSERVICES_ERROR_NOTAUTHENTICATED);
    //      }
    //
    //      $metademands = new self();
    //      $result      = $metademands->listMetademands();
    //
    //      $response = [];
    //
    //      foreach ($result as $key => $val) {
    //         $response[] = ['id' => $key, 'value' => $val];
    //      }
    //
    //      return $response;
    //   }

    /**
     * @param bool $forceview
     * @param array $options
     *
     * @return array
     * @throws \GlpitestSQLError
     */
    public function listMetademands($forceview = false, $options = [])
    {
        global $DB;

        $dbu = new DbUtils();
        $params['condition'] = '';

        foreach ($options as $key => $value) {
            $params[$key] = $value;
        }

        $meta_data = [];
        if (isset($options['empty_value'])) {
            $meta_data[0] = Dropdown::EMPTY_VALUE;
        }

        if (!empty($params['type']) || $forceview) {

            $query
                = [
                    'SELECT' => [$this->getTable() . ".name",
                        $this->getTable() . ".id",
                        "glpi_entities.completename AS entities_name"],
                    'FROM' => $this->getTable(),
                    'INNER JOIN'       => [
                        'glpi_entities' => [
                            'ON' => [
                                $this->getTable() => 'entities_id',
                                'glpi_entities'          => 'id',
                            ],
                        ],
                    ],
                    'WHERE' => [$this->getTable() . ".is_active" => 1,
                        $this->getTable() . ".is_deleted" => 0,
                        $this->getTable() . ".is_template" => 0],
                    'ORDERBY' => $this->getTable() . ".name",
                ];

            $type = \Ticket::DEMAND_TYPE;
            if (isset($params['type'])) {
                $type = $params['type'];
            }
            if ($type == \Ticket::INCIDENT_TYPE || $type == \Ticket::DEMAND_TYPE) {
                $query['WHERE'] = $query['WHERE'] + [$this->getTable() . ".type" => $type];
            } else {
                $query['WHERE'] = $query['WHERE'] + [$this->getTable() . ".object_to_create" => $type];
            }

            // Honor recursivity: a metademand shared from an ancestor entity (is_recursive = 1)
            // must be listed in child entities, so enable the recursive restriction (4th arg).
            $query['WHERE'] = $query['WHERE'] + getEntitiesRestrictCriteria(
                $this->getTable(),
                '',
                '',
                true,
            );

            $iterator = $DB->request($query);

            if (count($iterator) > 0) {
                foreach ($iterator as $data) {
                    if ($this->canCreate() || Group::isUserHaveRight($data['id'])) {
                        if (!$dbu->countElementsInTable(
                            "glpi_plugin_metademands_metademands_resources",
                            ["plugin_metademands_metademands_id" => $data['id']],
                        )) {
                            if (empty($name = self::displayField($data['id'], 'name'))) {
                                $name = $data['name'];
                            }
                            $meta_data[$data['id']] = $name . ' (' . $data['entities_name'] . ')';
                        }
                    }
                }
            }
        }

        return $meta_data;
    }

    public function listMetademandsForDraft($options)
    {
        global $DB;

        $meta_data = [];

        if (isset($options['empty_value'])) {
            $meta_data[0] = Dropdown::EMPTY_VALUE;
        }

        $itil_cat = [];

        // Restrict to the entities the caller can see: the names are only displayed for
        // meta-demands he may already open, but loading the whole table is needless work
        // on large instances.
        $query_cat = [
            'SELECT' => ["name", "id"],
            'FROM' => "glpi_itilcategories",
            'WHERE' => getEntitiesRestrictCriteria("glpi_itilcategories", '', '', true),
        ];

        $iterator_cat = $DB->request($query_cat);

        if (count($iterator_cat) > 0) {
            foreach ($iterator_cat as $data) {
                $itil_cat[$data['id']] = [
                    "id" => $data['id'],
                    "name" => $data['name'],
                ];
            }
        }

        $query
            = [
                'SELECT' => [$this->getTable() . ".name",
                    $this->getTable() . ".id",
                    $this->getTable() . ".itilcategories_id",
                    "glpi_entities.completename AS entities_name"],
                'FROM' => $this->getTable(),
                'INNER JOIN'       => [
                    'glpi_entities' => [
                        'ON' => [
                            $this->getTable() => 'entities_id',
                            'glpi_entities'          => 'id',
                        ],
                    ],
                ],
                'WHERE' => [$this->getTable() . ".is_active" => 1,
                    $this->getTable() . ".is_deleted" => 0,
                    $this->getTable() . ".is_template" => 0],
                'ORDERBY' => $this->getTable() . ".name",
            ];

        // Honor recursivity: a metademand shared from an ancestor entity (is_recursive = 1)
        // must be listed in child entities, so enable the recursive restriction (4th arg).
        $query['WHERE'] = $query['WHERE'] + getEntitiesRestrictCriteria(
            $this->getTable(),
            '',
            '',
            true,
        );

        $iterator = $DB->request($query);

        if (count($iterator) > 0) {
            foreach ($iterator as $data) {
                if ($this->canCreate() || Group::isUserHaveRight($data['id'])) {
                    $name = $data['name'];

                    //clean string
                    $data['itilcategories_id'] = json_decode($data['itilcategories_id']);

                    if (is_array($data['itilcategories_id']) && count($data['itilcategories_id']) > 1) {
                        foreach ($data['itilcategories_id'] as $datum) {
                            $meta_data[$data['id']][] = [
                                'name' => $name . ' (' . $data['entities_name'] . ')' . ' - ' . $itil_cat[$datum]['name'],
                                'itilcategory' => $itil_cat[$datum]['id'],
                            ];
                        }
                    } else {
                        $meta_data[$data['id']]['name'] = $name . ' (' . $data['entities_name'] . ')';
                        if (isset($data['itilcategories_id'][0])) {
                            $meta_data[$data['id']]['itilcategory'] = $data['itilcategories_id'][0];
                        } else {
                            $meta_data[$data['id']]['itilcategory'] = 0;
                        }
                    }
                }
            }
        }

        return $meta_data;
    }

    /**
     * Get all datas for a metademand
     * @param       $metademands_id
     * @param array $forms
     * @param int $step
     *
     * @return array $form[$step][$metademands_id] then 2 keys :
     * 'form' => Field->find(), pour chacun ajout des options associé dans une clé 'options' (avec clé = check_value et valeur = le reste)
     * 'tasks' => array,Task->getTasks()
     * @throws \GlpitestSQLError
     */
    /**
     * @param int   $metademands_id
     * @param array $forms
     * @param int   $step
     * @param bool  $with_inactive also the inactive fields (Field.is_active): only to copy the
     *                             metademand, they are left out of the wizard, of the ticket and
     *                             of the PDF, and their options have no effect
     *
     * @return array
     */
    public static function constructMetademands($metademands_id, $forms = [], $step = self::STEP_SHOW, bool $with_inactive = false)
    {
        $metademands = new self();
        $metademands->getFromDB($metademands_id);

        $hidden = false;
        if (isset($_SESSION['metademands_hide'])) {
            $hidden = in_array($metademands_id, $_SESSION['metademands_hide']);
        }

        if (!empty($metademands_id) && !$hidden) {
            // get normal form data
            $field = new Field();
            $criteria = ['plugin_metademands_metademands_id' => $metademands_id];
            if (!$with_inactive) {
                $criteria['is_active'] = 1;
            }
            $fields_data = $field->find($criteria, ['rank', 'order']);
            // An option making an inactive field mandatory or visible has no effect
            $listed_ids = array_flip(array_keys($fields_data));

            // Construct array
            $forms[$step][$metademands_id]['form'] = [];
            $forms[$step][$metademands_id]['tasks'] = [];

            if (count($fields_data)) {
                //TODO add array options
                foreach ($fields_data as $id => $field_data) {
                    $fieldparameter = new FieldParameter();
                    if ($fieldparameter->getFromDBByCrit(['plugin_metademands_fields_id' => $field_data["id"]])) {
                        $fields_data[$id]['informations_to_display'] = $fieldparameter->fields['informations_to_display'];
                        $fields_data[$id]['show_location_card'] = (int) ($fieldparameter->fields['show_location_card'] ?? 0);
                        $fields_data[$id]['parent_fields_id'] = (int) ($fieldparameter->fields['parent_fields_id'] ?? 0);
                        if ($fieldparameter->fields['link_to_user']) {
                            continue;
                        }
                    }

                    // An option on any value but one applies to each other value
                    if ($opts = FieldOption::findApplied(["plugin_metademands_fields_id" => $id])) {
                        foreach ($opts as $opt) {
                            $check_value = $opt["check_value"];
                            if ($opt["check_type_value"] == 2) {
                                $check_value = $opt["check_value_regex"];
                            }
                            foreach (['fields_link', 'hidden_link'] as $target) {
                                if ($opt[$target] && !isset($listed_ids[$opt[$target]])) {
                                    $opt[$target] = 0;
                                }
                            }

                            if ($id > 0) {
                                $fields_data[$id]["options"][$check_value]['check_type_value'] = $opt['check_type_value'] ?? 0;
                                if ($opt['plugin_metademands_tasks_id']) {
                                    $fields_data[$id]["options"][$check_value]['plugin_metademands_tasks_id'][] = $opt['plugin_metademands_tasks_id'];
                                } elseif (isset($fields_data[$id]["options"][$check_value]['plugin_metademands_tasks_id'])) {
                                    $fields_data[$id]["options"][$check_value]['plugin_metademands_tasks_id'] = $fields_data[$id]["options"][$check_value]['plugin_metademands_tasks_id'];
                                } else {
                                    $fields_data[$id]["options"][$check_value]['plugin_metademands_tasks_id'] = [];
                                }
                                if ($opt['fields_link']) {
                                    $fields_data[$id]["options"][$check_value]['fields_link'][] = $opt['fields_link'];
                                } elseif (isset($fields_data[$id]["options"][$check_value]['fields_link'])) {
                                    $fields_data[$id]["options"][$check_value]['fields_link'] = $fields_data[$id]["options"][$check_value]['fields_link'];
                                } else {
                                    $fields_data[$id]["options"][$check_value]['fields_link'] = [];
                                }
                                if ($opt['hidden_link']) {
                                    $fields_data[$id]["options"][$check_value]['hidden_link'][] = $opt['hidden_link'];
                                } elseif (isset($fields_data[$id]["options"][$check_value]['hidden_link'])) {
                                    $fields_data[$id]["options"][$check_value]['hidden_link'] = $fields_data[$id]["options"][$check_value]['hidden_link'];
                                } else {
                                    $fields_data[$id]["options"][$check_value]['hidden_link'] = [];
                                }
                                if ($opt['hidden_block']) {
                                    $fields_data[$id]["options"][$check_value]['hidden_block'][] = $opt['hidden_block'];
                                } elseif (isset($fields_data[$id]["options"][$check_value]['hidden_block'])) {
                                    $fields_data[$id]["options"][$check_value]['hidden_block'] = $fields_data[$id]["options"][$check_value]['hidden_block'];
                                } else {
                                    $fields_data[$id]["options"][$check_value]['hidden_block'] = [];
                                }
                                $fields_data[$id]["options"][$check_value]['users_id_validate'] = isset($opt['users_id_validate']) && $opt['users_id_validate'] > 0 ? $opt['users_id_validate'] : ($fields_data[$id]["options"][$check_value]['users_id_validate'] ?? 0);
                                $fields_data[$id]["options"][$check_value]['childs_blocks'] = isset($opt['childs_blocks']) && $opt['childs_blocks'] != '[]' ? $opt['childs_blocks'] : (isset($fields_data[$id]["options"][$check_value]['childs_blocks']) && $fields_data[$id]["options"][$check_value]['childs_blocks'] != '[]' ? $fields_data[$id]["options"][$check_value]['childs_blocks'] : $opt['childs_blocks']);
                                $fields_data[$id]["options"][$check_value]['checkbox_value'] = isset($opt['checkbox_value']) && $opt['checkbox_value'] > 0 ? $opt['checkbox_value'] : ($fields_data[$id]["options"][$check_value]['checkbox_value'] ?? 0);
                                $fields_data[$id]["options"][$check_value]['checkbox_id'] = isset($opt['checkbox_id']) && $opt['checkbox_id'] > 0 ? $opt['checkbox_id'] : ($fields_data[$id]["options"][$check_value]['checkbox_id'] ?? 0);
                                $fields_data[$id]["options"][$check_value]['parent_field_id'] = isset($opt['parent_field_id']) && $opt['parent_field_id'] > 0 ? $opt['parent_field_id'] : ($fields_data[$id]["options"][$check_value]['parent_field_id'] ?? 0);
                                // Values given by default to other fields (FieldOption::displayDefaultValueTrigger()),
                                // not to an inactive one
                                $fields_data[$id]["options"][$check_value]['default_values'] ??= [];
                                if (($opt['default_field_id'] ?? 0) > 0 && isset($listed_ids[$opt['default_field_id']])) {
                                    $fields_data[$id]["options"][$check_value]['default_values'][] = [
                                        'fields_id' => (int) $opt['default_field_id'],
                                        'value'     => (string) ($opt['default_value'] ?? ''),
                                    ];
                                }
                            }
                            //                            $fields_data[$id]["options"][$opt["check_value"]][] = $opt;
                        }
                    }
                }

                $forms[$step][$metademands_id]['form'] = $fields_data;
            }

            // Task only for demands
            if (isset($metademands->fields['type'])) {
                if (isset($metademands->fields['force_create_tasks'])
                    && $metademands->fields['force_create_tasks'] > 0) {
                    $tasks = new Task();
                    $tasks_data = $tasks->getTasks(
                        $metademands_id,
                        [
                            'condition' => [
                                'glpi_plugin_metademands_tasks.type' => [
                                    Task::TASK_TYPE,
                                    Task::MAIL_TYPE,
                                ],
                            ],
                        ],
                    );

                    $forms[$step][$metademands_id]['tasks'] = $tasks_data;
                } else {
                    $tasks = new Task();
                    $tasks_data = $tasks->getTasks(
                        $metademands_id,
                        [
                            'condition' => [
                                'glpi_plugin_metademands_tasks.type' => [
                                    Task::TICKET_TYPE,
                                    Task::MAIL_TYPE,
                                ],
                            ],
                        ],
                    );

                    $forms[$step][$metademands_id]['tasks'] = $tasks_data;
                }
            }

            // Check if task are metademands, if some found : recursive call
            //            if (isset($metademands->fields['type'])) {
            //                $query = "SELECT `glpi_plugin_metademands_metademandtasks`.`plugin_metademands_metademands_id` AS link_metademands_id
            //                        FROM `glpi_plugin_metademands_tasks`
            //                        RIGHT JOIN `glpi_plugin_metademands_metademandtasks`
            //                          ON (`glpi_plugin_metademands_metademandtasks`.`plugin_metademands_tasks_id` = `glpi_plugin_metademands_tasks`.`id`)
            //                        WHERE `glpi_plugin_metademands_tasks`.`plugin_metademands_metademands_id` = " . $metademands_id;
            //                $result = $DB->query($query);
            //                if ($DB->numrows($result)) {
            //                    while ($data = $DB->fetchAssoc($result)) {
            //                        $step++;
            //                        $forms = self::constructMetademands($data['link_metademands_id'], $forms, $step);
            //                    }
            //                }
            //            }
        }
        return $forms;
    }

    /**
     * @param $ticket
     * @param $metademands_id
     *
     * @throws \GlpitestSQLError
     */
    //    public function convertMetademandToTicket($ticket, $metademands_id)
    //    {
    //        $tickets_id = $ticket->input["id"];
    //        $oldlanguage = $_SESSION['glpilanguage'];
    //        $ticket_task = new Ticket_Task();
    //        $ticket_metademand = new Ticket_Metademand();
    //        $ticket_field = new Ticket_Field();
    //        $ticket_ticket = new Ticket_Ticket();
    //
    //
    //        // Try to convert name
    //        $ticket->input["name"] = addslashes(
    //            str_replace(
    //                self::$PARENT_PREFIX .
    //                Dropdown::getDropdownName($this->getTable(), $metademands_id) . '&nbsp;:&nbsp;',
    //                '',
    //                $ticket->fields["name"]
    //            )
    //        );
    //        if ($ticket->input["name"] == $ticket->fields["name"]) {
    //            $ticket->input["name"] = addslashes(str_replace(self::$PARENT_PREFIX, '', $ticket->fields["name"]));
    //        }
    //
    //        // Delete metademand linked to the ticket
    //        $ticket_metademand->deleteByCriteria(['tickets_id' => $tickets_id]);
    //        $ticket_field->deleteByCriteria(['tickets_id' => $tickets_id]);
    //        $ticket_ticket->deleteByCriteria(['tickets_id_1' => $tickets_id]);
    //
    //        // For each sons tickets linked to metademand
    //        $tickets_found = Ticket::getSonTickets($tickets_id, $metademands_id, [], true);
    //        foreach ($tickets_found as $value) {
    //            // If son is a metademand : recursive call
    //            if (isset($value['metademands_id'])) {
    //                $son_metademands_ticket = new Ticket();
    //                $son_metademands_ticket->getFromDB($value['tickets_id']);
    //                //TODO To translate ?
    //                $son_metademands_ticket->input = $son_metademands_ticket->fields;
    //                $this->convertMetademandToTicket($son_metademands_ticket, $value['metademands_id']);
    //                $son_metademands_ticket->fields["name"] = addslashes(
    //                    str_replace(self::$PARENT_PREFIX, '', $ticket->input["name"])
    //                );
    //                $son_metademands_ticket->updateInDB(['name']);
    //            } elseif (!empty($value['tickets_id'])) {
    //                // Try to convert name
    //                $son_ticket = new Ticket();
    //                $son_ticket->getFromDB($value['tickets_id']);
    //                //TODO To translate ?
    //                $son_ticket->fields["name"] = addslashes(
    //                    str_replace(self::$SON_PREFIX, '', $son_ticket->fields["name"])
    //                );
    //                $son_ticket->updateInDB(['name']);
    //
    //                // Delete links
    //                $ticket_task->deleteByCriteria(['tickets_id' => $value['tickets_id']]);
    //                $ticket_metademand->deleteByCriteria(['tickets_id' => $value['tickets_id']]);
    //                $ticket_field->deleteByCriteria(['tickets_id' => $value['tickets_id']]);
    //                $ticket_ticket->deleteByCriteria(['tickets_id_1' => $value['tickets_id']]);
    //            }
    //        }
    //    }

    /**
     * The step form a request was completed from (verified as held, Step::prepareCreation()) goes with its
     * values and its actors as soon as the object of the request exists: added, or an existing ticket
     * rewritten or completed. A child ticket or a task failing afterwards ("Demand add failed"), an
     * exception, a child meta-demand launched by a redirection, would otherwise leave it waiting, to be
     * created a second time. Kept when nothing was created: it may be completed again.
     *
     * Once only: the id leaves the options.
     *
     * @param array<string, mixed> $options the options of addObjects()
     *
     * @return void
     */
    private static function deleteCreatedStepform(array &$options): void
    {
        $stepforms_id = (int) ($options['plugin_metademands_stepforms_id'] ?? 0);
        unset($options['plugin_metademands_stepforms_id']);
        if ($stepforms_id > 0) {
            (new Stepform())->deleteAfterCreate($stepforms_id, false);
        }
    }

    /**
     * @param       $metademands_id
     * @param       $values
     * @param array $options
     *
     * @return array
     * @throws \GlpitestSQLError
     */
    public static function addObjects($metademands_id, $values, $options = [])
    {
        global $PLUGIN_HOOKS;
        $tasklevel = 1;

        $metademands_data = self::constructMetademands($metademands_id);

        $metademand_initial = new self();
        $metademand_initial->getFromDB($metademands_id);

        // A Ticket, a Problem or a Change only: the stored value names the class instantiated
        // and given the answers of the form
        if (!$metademand_initial->fields['object_to_create']
            || !in_array($metademand_initial->fields['object_to_create'], self::getTypes(true), true)
            || !getItemForItemtype($metademand_initial->fields['object_to_create'])) {
            return false;
        }
        $object_class = $metademand_initial->fields['object_to_create'];
        $object = new $object_class();

        $ticket_metademand = new Ticket_Metademand();
        $ticket_field = new Ticket_Field();
        $ticket_ticket = new Ticket_Ticket();
        $KO = [];
        $ancestor_tickets_id = 0;
        $ticket_exists_array = [];
        $config = Config::getInstance();
        // A request of a step form (Step::prepareCreation()), whose id leaves the options once deleted
        $from_stepform = (int) ($options['plugin_metademands_stepforms_id'] ?? 0) > 0;


        unset($values['freetables']);

        // A value of an inactive field (from a draft or a form saved before) is not used:
        // the field is not in the wizard, and its options have no effect
        if (isset($values['fields']) && is_array($values['fields'])) {
            $field_ids = [];
            foreach (array_keys($values['fields']) as $key) {
                $field_id = (int) str_replace('-2', '', (string) $key);
                if ($field_id > 0) {
                    $field_ids[$key] = $field_id;
                }
            }
            if ($field_ids !== []) {
                $inactive = (new Field())->find(['id' => array_values($field_ids), 'is_active' => 0]);
                foreach ($field_ids as $key => $field_id) {
                    if (isset($inactive[$field_id])) {
                        unset($values['fields'][$key]);
                    }
                }
            }
        }

        $itilcategory = 0;
        if (isset($values['field_plugin_servicecatalog_itilcategories_id'])) {
            $itilcategory = $values['field_plugin_servicecatalog_itilcategories_id'];
            // One of the categories of the meta-demand only, as its category field offers them
            $categories = json_decode((string) ($metademand_initial->fields['itilcategories_id'] ?? ''), true);
            if (!is_scalar($itilcategory)
                || ((int) $itilcategory > 0 && is_array($categories) && $categories !== []
                    && !in_array((int) $itilcategory, array_map('intval', $categories), true))) {
                $itilcategory = 0;
                $values['field_plugin_servicecatalog_itilcategories_id'] = 0;
            }
        }

        if (count($metademands_data)) {
            foreach ($metademands_data as $form_step => $data) {
                $docitem = null;
                foreach ($data as $form_metademands_id => $line) {
                    //                    if ($object_class == 'Ticket') {
                    //                        $noChild = false;
                    //                        if ($ancestor_tickets_id > 0) {
                    //                            // Skip ticket creation if not allowed by metademand form
                    //                            $metademandtasks_tasks_ids = MetademandTask::getMetademandTask_TaskId($form_metademands_id);
                    //                            //                  foreach ($metademandtasks_tasks_ids as $metademandtasks_tasks_id) {
                    //                            if (!Ticket_Field::checkTicketCreation($metademandtasks_tasks_ids, $ancestor_tickets_id)) {
                    //                                $noChild = true;
                    //                            }
                    //                            //                  }
                    //                        } else {
                    //                            $values['fields']['tickets_id'] = 0;
                    //                        }
                    //                        if ($noChild) {
                    //                            continue;
                    //                        }
                    //                    }
                    $metademand = new self();
                    $metademand->getFromDB($form_metademands_id);

                    // Create parent ticket
                    // Get form fields
                    //                    $parent_fields['content'] = '';

                    // The submitted values are judged for who filled them: the fields with their parameters
                    // ("only users of my groups", read-only presets...), for the user creating the objects. The
                    // locked fields of a step by step request (Step::prepareCreation()) hold what their actors
                    // stored, judged for them when they forwarded it: kept as such, the context of the others.
                    $locked       = array_flip(array_map('intval', $options['step_locked_fields'] ?? []));
                    $offered_form = self::getFieldsWithParameters($line['form'], true);
                    $creator_form = array_diff_key($offered_form, $locked);

                    if ($metademand->fields['is_order'] == 0) {
                        if (count($line['form'])
                            && isset($values['fields'])) {
                            // The list fields name objects by id: only the ones their dropdowns
                            // offered reach the ticket content, the PDF and the associated items,
                            // and the read-only user fields hold what the server preset
                            if (is_array($values['fields'])) {
                                [$own_values, $locked_values] = self::splitLockedValues($values['fields'], $locked);
                                $values['fields'] = self::filterSubmittedValues($creator_form, $own_values, true, $locked_values, true)
                                    + $locked_values;
                            }
                            $forms_id = 0;
                            if (isset($_SESSION['plugin_metademands'][$form_metademands_id]['form_to_compare'])) {
                                $forms_id = $_SESSION['plugin_metademands'][$form_metademands_id]['form_to_compare'];
                            } elseif (isset($values['plugin_metademands_forms_id'])) {
                                $forms_id = $values['plugin_metademands_forms_id'];
                            }
                            //                            if ($config['show_form_changes'] && $forms_id > 0) {
                            //                                foreach ($values['fields'] as $idField => $valueField) {
                            //                                    $diffRemove = "";
                            //                                    $oldFormValues = new Form_Value();
                            //                                    if ($oldFormValues->getFromDBByCrit([
                            //                                        'plugin_metademands_forms_id' => $forms_id,
                            //                                        'plugin_metademands_fields_id' => $idField,
                            //                                    ])) {
                            //                                        $jsonDecode = json_decode($oldFormValues->getField('value'), true);
                            //                                        if (is_array($jsonDecode)) {
                            //                                            if (empty($valueField)) {
                            //                                                $valueField = [];
                            //                                            }
                            //                                            $diffAdd = array_diff($valueField, $jsonDecode);
                            //                                            $diffRemove = array_diff($jsonDecode, $valueField);
                            //                                        } elseif (is_array($oldFormValues->getField('value'))) {
                            //                                            if (empty($valueField)) {
                            //                                                $valueField = [];
                            //                                            }
                            //                                            $diffRemove = array_diff($oldFormValues->getField('value'), $valueField);
                            //                                            $diffAdd = array_diff($valueField, $oldFormValues->getField('value'));
                            //                                        } elseif ($oldFormValues->getField('value') != $valueField) {
                            //                                            $values['fields'][$idField . '#orange'] = $valueField;
                            //                                        }
                            //                                        if ($oldFormValues->getField('value') == $valueField ||
                            //                                            (isset($diffRemove) && empty($diffRemove) && empty($diffAdd))) {
                            //                                            unset($values['fields'][$idField]);
                            //                                        } else {
                            //                                            if (isset($diffRemove) && !empty($diffRemove)) {
                            //                                                if (!empty($diffAdd)) {
                            //                                                    $values['fields'][$idField . '#green'] = $diffAdd;
                            //                                                }
                            //                                                $values['fields'][$idField . '#red'] = $diffRemove;
                            //                                            } elseif (!isset($values['fields'][$idField . '#orange'])) {
                            //                                                $values['fields'][$idField . '#green'] = $valueField;
                            //                                            }
                            //                                        }
                            //                                    }
                            //                                }
                            //                            }
                            unset($_SESSION['plugin_metademands'][$form_metademands_id]['form_to_compare']);
                            $values_form[0] = $values['fields'];
                            $parent_fields = self::formatFields($line['form'], $metademands_id, $values_form, $options);

                        }
                    } elseif ($metademand->fields['is_order'] == 1) {
                        $options['is_order'] = true;
                        // The values of the form and of the lines of its basket, as for a form, in the format of
                        // the basket (Basketline stores them as posted, a multiple field serialized): the ticket,
                        // its actors, its stored answers and its children
                        $basket_lines = [];
                        if (isset($values['basket']) && is_array($values['basket'])) {
                            // One line, one ticket (Wizard::createMetademands()), or all of them
                            $basket_lines = $metademand->fields['create_one_ticket'] == 0
                                ? [$values['basket']]
                                : array_filter($values['basket'], 'is_array');
                        }
                        // The values of the form outside the lines are those of the last line (ajax/createmetademands.php)
                        $last_line = $basket_lines !== [] ? end($basket_lines) : [];
                        if (isset($values['fields']) && is_array($values['fields'])) {
                            [$own_values, $locked_values] = self::splitLockedValues($values['fields'], $locked);
                            $values['fields'] = self::filterSubmittedBasketValues($creator_form, $own_values, true, $locked_values + $last_line)
                                + $locked_values;
                        }
                        // The lines of the basket are the creator's own (Basketline)
                        $fields_context = is_array($values['fields'] ?? null) ? $values['fields'] : [];
                        if ($metademand->fields['create_one_ticket'] == 0 && $basket_lines !== []) {
                            $values['basket'] = self::filterSubmittedBasketValues($offered_form, $values['basket'], true, $fields_context);
                        } elseif ($basket_lines !== []) {
                            foreach ($basket_lines as $basket_line => $basket_values) {
                                $values['basket'][$basket_line] = self::filterSubmittedBasketValues($offered_form, $basket_values, true, $fields_context);
                            }
                        }
                        if ($metademand->fields['create_one_ticket'] == 0) {
                            //create one ticket for each basket
                            $values_form[0] = $values['basket'] ?? [];
                            foreach ($values_form[0] as $id => $value) {
                                if (isset($line['form'][$id]['item'])
                                    && $line['form'][$id]['item'] == "ITILCategory_Metademands") {
                                    $itilcategory = $value;
                                }
                            }
                        } else {
                            //create one ticket for all basket
                            $values_form = $values['basket'] ?? [];
                            foreach ($values_form as $id => $value) {
                                if (isset($line['form'][$id]['item'])
                                    && $line['form'][$id]['item'] == "ITILCategory_Metademands") {
                                    $itilcategory = $value;
                                }
                            }
                        }
                        // One of the categories of the meta-demand only, as its field offers them
                        $categories = json_decode((string) ($metademand_initial->fields['itilcategories_id'] ?? ''), true);
                        if (!is_scalar($itilcategory)
                            || ((int) $itilcategory > 0 && is_array($categories) && $categories !== []
                                && !in_array((int) $itilcategory, array_map('intval', $categories), true))) {
                            $itilcategory = 0;
                        }

                        $parent_fields = self::formatFields($line['form'], $metademands_id, $values_form, $options);

                    }

                    // preload FieldOption for all submitted field IDs (batch, avoids N+1)
                    $submitted_field_ids = array_filter(
                        array_map(fn($k) => (int) str_replace("-2", "", (string) $k), array_keys($values['fields'])),
                        fn($id) => $id > 0,
                    );
                    FieldOption::preloadForFields($submitted_field_ids);

                    foreach ($values['fields'] as $id => $datav) {
                        if (strpos($id, '-2')) {
                            $id = str_replace("-2", "", $id);
                        }
                        $metademands_fields = Field::getCachedField((int) $id);
                        if ($metademands_fields !== null) {
                            switch ($metademands_fields->fields['item']) {
                                case 'ITILCategory_Metademands':
                                    $parent_fields['itilcategories_id'] = $datav;
                                    if ($itilcategory > 0) {
                                        $parent_fields['itilcategories_id'] = $itilcategory;
                                    }
                                    break;
                            }

                            $opts = FieldOption::getFromStaticCache((int) $id);
                            if ($opts === false) {
                                $fieldopt = new FieldOption();
                                $opts = $fieldopt->find(["plugin_metademands_fields_id" => $id]) ?: [];
                            }
                            // An option on any value but one applies to each other value
                            $opts = FieldOption::expandNegated($opts);
                            foreach ($opts as $opt) {
                                // A validation launched by the option: by a user, and / or by
                                // the validators of a validation template, with its step and
                                // its comment
                                if (!empty($opt['users_id_validate'])
                                    || !empty($opt['itilvalidationtemplates_id'])) {
                                    if (!is_array($datav)) {
                                        $datav = [$datav];
                                    }

                                    if (isset($opt['check_value'])
                                        && is_array($datav)
                                        && in_array($opt['check_value'], $datav)) {
                                        $add_validation = '0';
                                        $validatortype = 'user';
                                        if ($opt['users_id_validate'] > 0) {
                                            $users_id_validate[] = $opt['users_id_validate'];
                                        }
                                        if (($opt['itilvalidationtemplates_id'] ?? 0) > 0) {
                                            $validation_templates_id[] = (int) $opt['itilvalidationtemplates_id'];
                                        }
                                    }
                                }
                            }
                        }
                    }

                    if (empty($n = self::displayField($form_metademands_id, 'name'))) {
                        $n =  $metademand->getName();
                    }

                    $parent_fields['name'] = self::$PARENT_PREFIX
                        . $n;

                    if ($object_class == 'Ticket') {
                        $parent_fields['type'] = $metademand->fields['type'];
                        // Existing tickets id field
                        if (isset($values['fields']['tickets_id'])) {
                            // Promoted to the target object id below, so the write right is
                            // required here as well as at each sink it reaches.
                            $parent_fields['id'] = self::assertCanActOnTicket(
                                $values['fields']['tickets_id'],
                                UPDATE,
                            );
                        }
                    }
                    $entities_id = $_SESSION['glpiactive_entity'];
                    // A linked sub-metademand can target a specific destination entity
                    // configured on its metademand task; honor it when this metademand is
                    // launched as a child (its ticket must be created in that entity, not
                    // in the active one). NULL means "no override, keep the active entity".
                    // The task is the one of the metademand of the ancestor ticket: the same
                    // child can be linked by several metademands.
                    $ancestor = $_SESSION['plugin_metademands'][$metademand->getID()]['ancestor_tickets_id'] ?? 0;
                    if (self::isReadableAncestorTicket($ancestor)) {
                        $destination = MetademandTask::getDestinationEntity($metademand->getID(), (int) $ancestor);
                        if ($destination !== null) {
                            $entities_id = $destination;
                        }
                    }
                    if (!Session::haveAccessToEntity($metademand->fields['entities_id'], $metademand->fields['is_recursive'])) {
                        $entities_id = $metademand->fields['entities_id'];
                        $message = __('This metademand cannot be used with this entity', 'metademands');
                        Session::addMessageAfterRedirect($message, false, ERROR);

                        if (Session::getCurrentInterface() != 'central'
                            && Plugin::isPluginActive('servicecatalog')) {
                            Html::redirect(PLUGIN_SERVICECATALOG_WEBDIR . "/front/main.form.php");
                        } else {
                            $wizard = new Wizard();
                            Html::redirect($wizard->getFormURL() . "?step=" . self::STEP_INIT);
                        }
                    }
                    $parent_fields['entities_id'] = $entities_id;

                    $parent_fields['status'] = CommonITILObject::INCOMING;

                    // Resources id
                    $resources_id = self::filterResourceValue($options['resources_id'] ?? 0);
                    if ($resources_id > 0) {
                        $parent_fields['items_id'] = [Resource::class => [$resources_id]];
                    }

                    // Requester user field

                    $parent_fields['_users_id_requester'] = [];
                    $parent_fields['_users_id_observer'] = [];

                    // Prevent requester spoofing: _users_id_requester ultimately
                    // originates from client-supplied $_POST in the various load*/add*
                    // ajax entry points and is stored verbatim in the session before
                    // reaching this sink. A self-service submitter may only declare
                    // themselves; only a central-interface user allowed to create
                    // tickets may declare the demand on behalf of another user
                    // (mirrors the rule enforced in Wizard::showWizard()). Otherwise
                    // force the requester back to the connected user so a forged id
                    // cannot attribute the ticket to a third party.
                    if (isset($values['fields']['_users_id_requester'])) {
                        $requested_requester = (int) $values['fields']['_users_id_requester'];
                        if ($requested_requester !== Session::getLoginUserID()
                            && !(Session::getCurrentInterface() === 'central'
                                && Session::haveRight(\Ticket::$rightname, CREATE))) {
                            $values['fields']['_users_id_requester'] = Session::getLoginUserID();
                        }
                    }

                    // Every contributor of a step by step request as requester (add_user_as_requester): the actors
                    // of the step form verified as held by the creator (Step::prepareCreation()), never of an id
                    // the session carries
                    foreach ($options['step_requesters'] ?? [] as $requesters_id) {
                        if ((int) $requesters_id > 0) {
                            $parent_fields['_users_id_requester'][] = (int) $requesters_id;
                        }
                    }
                    if (count($parent_fields['_users_id_requester']) == 0) {
                        if (isset($values['fields']['_users_id_requester'])) {
                            $parent_fields['_users_id_requester'][] = $values['fields']['_users_id_requester'];
                            if ($values['fields']['_users_id_requester'] != Session::getLoginUserID()) {
                                $parent_fields['_users_id_observer'][] = Session::getLoginUserID();
                            }
                        }
                    }

                    // Get predefined ticket fields
                    $parent_ticketfields = [];
                    $parent_ticketfields = self::formatTicketFields(
                        $form_metademands_id,
                        $itilcategory,
                        $values,
                        $parent_fields['_users_id_requester'],
                        $parent_fields['entities_id'],
                    );
                    $list_fields = $line['form'];

                    // preload FieldParameter + FieldCustomvalue for all form fields (batch)
                    $list_field_ids = array_map('intval', array_keys($list_fields));
                    FieldParameter::preloadForFields($list_field_ids);
                    FieldCustomvalue::preloadForFields($list_field_ids);

                    $searchOption = Search::getOptions($object_class);
                    $linked_tickets = [];
                    // Approvals of the "Approver" fields having a validation template: requested
                    // once the object exists (addTemplateApprovals())
                    $template_approvals = [];
                    foreach ($list_fields as $id => $fields_values) {
                        $metafield = Field::getCachedField((int) $id);
                        $params = [];
                        if ($metafield !== null) {
                            $params = Field::getAllParamsFromField($metafield);
                        }
                        $fields_values = array_merge($fields_values, $params);
                        // "Only users of my groups" is the one of who filled the field: left aside for a locked
                        // field of a step by step request, filled by a previous actor (see $locked above)
                        if (isset($locked[(int) $id]) && is_array($fields_values['custom_values'] ?? null)) {
                            $fields_values['custom_values']['user_group'] = 0;
                        }

                        // ignore used_by_ticket when used to autofill text field
                        if ($fields_values['used_by_ticket'] > 0
                            && !(($fields_values['type'] == 'text'
                                    || $fields_values['type'] == 'tel'
                                    || $fields_values['type'] == 'email')
                                && $fields_values['link_to_user'] > 0)) {
                            foreach ($values_form as $k => $v) {
                                if (isset($v[$id])) {
                                    $name = $searchOption[$fields_values['used_by_ticket']]['linkfield'] ?? "";

                                    if ($v[$id] > 0 && $fields_values['used_by_ticket'] == 4) {
                                        $name = "_users_id_requester";
                                        // This branch rebuilds the requester from the posted value and
                                        // would otherwise undo the anti-spoofing control applied above:
                                        // replay it, and leave the computed requester in place when
                                        // nothing survives rather than clearing the field.
                                        $requesters = self::filterRequesterValues($v[$id], $fields_values);
                                        if ($requesters !== []) {
                                            unset($parent_fields[$name]);
                                            foreach ($requesters as $usr) {
                                                $parent_fields[$name][] = $usr;
                                            }
                                        } else {
                                            // Not silent: the demand is not made for the one chosen
                                            Session::addMessageAfterRedirect(
                                                __('The requester chosen cannot be selected: the demand is made for the default requester.', 'metademands'),
                                                false,
                                                WARNING,
                                            );
                                        }
                                    }
                                    if ($fields_values['used_by_ticket'] == 71) {
                                        $name = "_groups_id_requester";
                                        self::appendActorValues($parent_fields, $name, $v[$id], \Group::class);
                                    }
                                    if ($fields_values['used_by_ticket'] == 66) {
                                        $name = "_users_id_observer";
                                        self::appendActorValues($parent_fields, $name, $v[$id], User::class, $fields_values);
                                    }
                                    if ($fields_values['used_by_ticket'] == 65) {
                                        $name = "_groups_id_observer";
                                        self::appendActorValues($parent_fields, $name, $v[$id], \Group::class);
                                    }
                                    if ($fields_values['used_by_ticket'] == self::LINKED_TICKETS_OPTION) {
                                        foreach ((array) $v[$id] as $linked_ticket) {
                                            $linked_tickets[] = (int) $linked_ticket;
                                        }
                                    }
                                    if ($fields_values['used_by_ticket'] != 4
                                        && $fields_values['used_by_ticket'] != 71
                                        && $fields_values['used_by_ticket'] != 66
                                        && $fields_values['used_by_ticket'] != 65
                                        && $fields_values['used_by_ticket'] != self::LINKED_TICKETS_OPTION) {
                                        $projected = self::filterProjectedValue($name, $v[$id]);
                                        // Text field used as title (Fields\Text::showFieldParameters()):
                                        // same prefix as the title it replaces, kept when unanswered
                                        if ($name === 'name' && $projected !== null) {
                                            $projected = is_scalar($projected) && trim((string) $projected) !== ''
                                                ? self::$PARENT_PREFIX . trim((string) $projected)
                                                : null;
                                        }
                                        if ($projected !== null) {
                                            $parent_fields[$name] = $projected;
                                            $parent_ticketfields[$name] = $projected;
                                        }
                                    }

                                    if ($fields_values['used_by_ticket'] == 59) {
                                        $parent_fields["_add_validation"] = '0';
                                        $parent_ticketfields["_add_validation"] = '0';
                                        $parent_fields["validatortype"] = 'user';
                                        $parent_ticketfields["validatortype"] = 'user';
                                        // A validation target grants the designated user a say on the
                                        // ticket, so the posted identifier gets the same treatment as
                                        // the other actors.
                                        $approver_templates_id = (int) ($fields_values['itilvalidationtemplates_id'] ?? 0);
                                        foreach (self::filterActorValues($v[$id], User::class, $fields_values) as $validator_id) {
                                            if ($approver_templates_id > 0) {
                                                $template_approvals[] = [
                                                    'users_id'                   => (int) $validator_id,
                                                    'itilvalidationtemplates_id' => $approver_templates_id,
                                                ];
                                                continue;
                                            }
                                            $parent_fields["_validation_targets"][] = ['itemtype_target' => User::class, 'items_id_target' => $validator_id];
                                            $parent_ticketfields["_validation_targets"][] = ['itemtype_target' => User::class, 'items_id_target' => $validator_id];
                                        }
                                    }
                                    if ($fields_values['used_by_ticket'] == 13) {
                                        if ($fields_values['type'] == "dropdown_meta"
                                            && $fields_values["item"] == "mydevices") {
                                            $device = self::filterMyDeviceValue($v[$id], $v, $fields_values);
                                            if ($device !== null) {
                                                $parent_fields["items_id"] = $device;
                                            }

                                        }
                                        if ($fields_values['type'] == "dropdown_object"
                                            && \Ticket::isPossibleToAssignType($fields_values["item"])) {
                                            $parent_fields["items_id"] = [$fields_values["item"] => [$v[$id]]];
                                        }
                                        if ($fields_values['type'] == "dropdown_multiple"
//                                            && \Ticket::isPossibleToAssignType("Appliance")
                                            && $fields_values["item"] == "Appliance") {
                                            foreach ($v[$id] as $key => $items_id) {
                                                $parent_fields["items_id"] = ['Appliance' => [$items_id]];
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    }

                    if (count($parent_fields['_users_id_requester']) == 0) {
                        if (isset($values['fields']['_users_id_requester'])) {
                            $parent_fields['_users_id_requester'][] = $values['fields']['_users_id_requester'];
                            if ($values['fields']['_users_id_requester'] != Session::getLoginUserID()) {
                                $parent_fields['_users_id_observer'][] = Session::getLoginUserID();
                            }
                        }
                    }

                    // If requester is different of connected user : Force his requester group on ticket
                    //TODO Add options ?
                    //               if (isset($parent_fields['_users_id_requester'])
                    //                   && $parent_fields['_users_id_requester'] != Session::getLoginUserID()) {
                    //                  $query  = "SELECT `glpi_groups`.`id` AS _groups_id_requester
                    //                           FROM `glpi_groups_users`
                    //                           LEFT JOIN `glpi_groups`
                    //                             ON (`glpi_groups_users`.`groups_id` = `glpi_groups`.`id`)
                    //                           WHERE `glpi_groups_users`.`users_id` = " . $parent_fields['_users_id_requester'] . "
                    //                           AND `glpi_groups`.`is_requester` = 1
                    //                           LIMIT 1";
                    //                  $result = $DB->query($query);
                    //                  if ($DB->numrows($result)) {
                    //                     $groups_id_requester                   = $DB->result($result, 0, '_groups_id_requester');
                    //                     $parent_fields['_groups_id_requester'] = $groups_id_requester;
                    //                  }
                    //               }
                    // Affect requester group to son metademand
                    //               if ($form_metademands_id != $metademands_id) {
                    //                  $groups_id_assign = Ticket::getUsedActors($ancestor_tickets_id,
                    //                                                                             CommonITILActor::ASSIGN,
                    //                                                                             'groups_id');
                    //                  if (count($groups_id_assign)) {
                    //                     $parent_fields['_groups_id_requester'] = $groups_id_assign[0];
                    //                  }
                    //               }
                    //END TODO Add options

                    if (isset($users_id_validate) || isset($validation_templates_id)) {
                        $parent_fields["_add_validation"] = $add_validation;
                        $parent_ticketfields["_add_validation"] = $add_validation;
                        $parent_fields["validatortype"] = $validatortype;
                        $parent_ticketfields["validatortype"] = $validatortype;
                        $validation_targets = array_map(
                            fn($uid) => ['itemtype_target' => User::class, 'items_id_target' => (int) $uid],
                            $users_id_validate ?? [],
                        );
                        // The validators, step and comment of a template, read by the core
                        // (CommonITILObject: "_template_id" of a validation target)
                        foreach (array_unique($validation_templates_id ?? []) as $templates_id) {
                            $template = ITILValidationTemplate::getById($templates_id);
                            if (!$template) {
                                continue;
                            }
                            if ((new ValidationStep())->getFromDB($template->fields['validationsteps_id'])) {
                                $validation_targets[] = ['_template_id' => $templates_id];
                                continue;
                            }
                            // A template saved without approval step makes the core throw:
                            // ask its validators with the default step instead
                            foreach (ITILValidationTemplate_Target::getTargets($templates_id) as $target) {
                                $validation_targets[] = [
                                    'itemtype_target' => $target['itemtype'],
                                    'items_id_target' => (int) $target['items_id'],
                                ];
                            }
                        }
                        if (!isset($parent_fields["_validation_targets"])) {
                            $parent_fields["_validation_targets"] = [];
                            $parent_ticketfields["_validation_targets"] = [];
                        }
                        $parent_fields["_validation_targets"] = array_merge($parent_fields["_validation_targets"], $validation_targets);
                        $parent_ticketfields["_validation_targets"] = array_merge($parent_ticketfields["_validation_targets"], $validation_targets);
                    }

                    // Case of update existing ticket with form
                    // Ticket does not exist : ADD
                    $ticket_exists = false;

                    if (empty($parent_fields['id'])) {
                        unset($parent_fields['id']);

                        $input = self::mergeFields($parent_fields, $parent_ticketfields);

                        $input['_filename'] = [];
                        $input['_tag_filename'] = [];

                        if ($metademand->fields['is_order'] == 0) {
                            if (isset($values['fields']['uploaded_files']['_filename'])) {
                                $input['_filename'] = $values['fields']['uploaded_files']['_filename'];
                            }
                            if (isset($values['fields']['uploaded_files']['_prefix_filename'])) {
                                $input['_prefix_filename'] = $values['fields']['uploaded_files']['_prefix_filename'];
                            }
                            if (isset($values['fields']['uploaded_files']['_tag_filename'])) {
                                $input['_tag_filename'] = $values['fields']['uploaded_files']['_tag_filename'];
                            }
                        } else {
                            if (isset($values['fields']['_filename'])) {
                                $input['_filename'] = $values['fields']['_filename'];
                            }
                            if (isset($values['fields']['_prefix_filename'])) {
                                $input['_prefix_filename'] = $values['fields']['_prefix_filename'];
                            }
                            if (isset($values['fields']['_tag_filename'])) {
                                $input['_tag_filename'] = $values['fields']['_tag_filename'];
                            }
                        }

                        if ($itilcategory > 0) {
                            $input['itilcategories_id'] = $itilcategory;
                        } else {
                            $cats = json_decode($metademand->fields['itilcategories_id'], true);
                            if (is_array($cats) && count($cats) == 1) {
                                foreach ($cats as $cat) {
                                    $input['itilcategories_id'] = $cat;
                                }
                            }
                        }
                        // load pluginfields once; reused by the post-ticket block below
                        $pluginfields_for_meta = [];
                        if (Plugin::isPluginActive('fields')) {
                            $pluginfields_for_meta = (new Pluginfields())->find(
                                ['plugin_metademands_metademands_id' => $form_metademands_id],
                            );
                        }

                        $inputFieldMain = [];
                        if (Plugin::isPluginActive('fields')) {
                            $pluginfields = $pluginfields_for_meta;
                            foreach ($pluginfields as $plfield) {
                                $fields_field = new PluginFieldsField();
                                $fields_container = new PluginFieldsContainer();
                                if ($fields_field->getFromDB($plfield['plugin_fields_fields_id'])) {
                                    if ($fields_container->getFromDB(
                                        $fields_field->fields['plugin_fields_containers_id'],
                                    )) {
                                        if (isset($values['fields'][$plfield['plugin_metademands_fields_id']])) {
                                            if ($fields_field->fields['type'] === 'dropdown') {
                                                $val_f = 0;
                                                if ($values['fields'][$plfield['plugin_metademands_fields_id']] == "") {
                                                    $values['fields'][$plfield['plugin_metademands_fields_id']] = 0;
                                                }
                                                $className = 'PluginFields' . ucfirst($fields_field->fields['name']) . 'Dropdown';
                                                if (getItemForItemtype($className)) {
                                                    $classf = new $className();
                                                    $valuesf = $classf->find();

                                                    $field_custom = new FieldCustomvalue();
                                                    if ($customs = $field_custom->find(
                                                        ["plugin_metademands_fields_id" => $plfield['plugin_metademands_fields_id']],
                                                    )) {
                                                        if (count($customs) > 0) {
                                                            foreach ($customs as $custom) {
                                                                foreach ($valuesf as $valuef) {
                                                                    if ($custom['name'] == $valuef['name']) {
                                                                        $val_f = $valuef['id'];
                                                                    }
                                                                }
                                                            }
                                                        }
                                                    } else {
                                                        $val_f = $values['fields'][$plfield['plugin_metademands_fields_id']];
                                                    }
                                                }
                                                if ($values['fields'][$plfield['plugin_metademands_fields_id']] > 0) {
                                                    $input["plugin_fields_" . $fields_field->fields['name'] . "dropdowns_id"] = $val_f;
                                                    $inputFieldMain["plugin_fields_" . $fields_field->fields['name'] . "dropdowns_id"] = $val_f;
                                                }
                                            } elseif ($fields_field->fields['type'] == 'yesno') {
                                                $input[$fields_field->fields['name']] = $values['fields'][$plfield['plugin_metademands_fields_id']];
                                                $inputFieldMain[$fields_field->fields['name']] = $values['fields'][$plfield['plugin_metademands_fields_id']];
                                            } else {
                                                $input[$fields_field->fields['name']] = $values['fields'][$plfield['plugin_metademands_fields_id']];
                                                $inputFieldMain[$fields_field->fields['name']] = $values['fields'][$plfield['plugin_metademands_fields_id']];
                                            }
                                        }
                                    }
                                }
                            }
                        }

                        if (isset($input['items_id'][Resource::class])) {
                            $resource = new Resource();
                            foreach ($input['items_id'][Resource::class] as $resource_id) {
                                if ($resource->getFromDB($resource_id)) {
                                    $input['name'] .= " " . $resource->fields['name'] . " " . $resource->fields['firstname'];
                                }
                            }
                        }

                        if ($input['name'] == 0 || $input['name'] == "0" || empty($input['name'])) {
                            $input['name'] = $metademand->getName();
                        }

                        //                        $input['name'] = Glpi\RichText\RichText::getTextFromHtml($input['name']);

                        if (Plugin::isPluginActive('collectmetademand')) {
                            if (isset($_SESSION['plugin_collectmetademands']['textOrigin'])) {
                                $input['content'] = $_SESSION['plugin_collectmetademands']['textOrigin'] . "<br>" . $input['content'];
                                unset($_SESSION['plugin_collectmetademands']['textOrigin']);
                            }

                            if (isset($options['text_ticket_collectmetademand'])) {
                                $input['content'] = $options['text_ticket_collectmetademand'] . "<br>" . $input['content'];
                            }

                            if (isset($options['collectmetademand_entity'])) {
                                $input['entities_id'] = $options['collectmetademand_entity'];
                            }
                        }

                        // Case of update existing ticket with form
                        if (isset($options['current_ticket_id'])
                            && $options['current_ticket_id'] > 0
                            && !$options['meta_validated']) {
                            // The identifier comes from the client (GET/POST, then session): update()
                            // performs no right nor entity check at all, so bind the write to the
                            // object here. can() applies both the right bit and checkEntity(); for a
                            // Ticket it also covers the helpdesk requester through canUpdateItem().
                            $current_ticket_id = (int) $options['current_ticket_id'];
                            if (!$object->can($current_ticket_id, UPDATE)) {
                                throw new AccessDeniedHttpException();
                            }
                            // The rule of the wizard (Wizard::showWizardSteps()), replayed where the
                            // ticket is rewritten: the right to modify a form, a meta-demand
                            // accepting modifications, a ticket created by this meta-demand
                            if (!Session::haveRight(Profile::RIGHT_UPDATEMETA, READ)
                                || !$metademand->fields['can_update']
                                || countElementsInTable(Ticket_Metademand::getTable(), [
                                    'tickets_id'                        => $current_ticket_id,
                                    'plugin_metademands_metademands_id' => $metademand->getID(),
                                ]) === 0) {
                                throw new AccessDeniedHttpException();
                            }
                            $inputUpdate['id'] = $current_ticket_id;
                            $inputUpdate['content'] = $input['content'];
                            $inputUpdate['name'] = $input['name'];
                            $parent_tickets_id = $inputUpdate['id'];
                            if ($object->update($inputUpdate)) {
                                self::deleteCreatedStepform($options);
                            }
                            $object->getFromDB($inputUpdate['id']);
                            $ticket_exists_array[] = 1;
                        } else {
                            //ADD TICKET / CHANGE / PROBLEM / OTHERS
                            if (empty($input['content'])) {
                                $message = __('There is a problem on object creation', 'metademands');
                                Session::addMessageAfterRedirect($message, false, ERROR);
                                return false;
                            }
                            //                            $input['_actors'] = [];

                            $parent_tickets_id = $object->add($input);
                            if ($parent_tickets_id && $object instanceof CommonITILObject) {
                                self::addTemplateApprovals($object, $template_approvals);
                            }
                            self::incrementFormUsageCount($metademand);
                            if ($parent_tickets_id) {
                                self::deleteCreatedStepform($options);
                            }
                        }
                        if ($parent_tickets_id && $object_class == 'Ticket' && $linked_tickets !== []) {
                            self::linkTickets((int) $parent_tickets_id, $linked_tickets);
                        }

                        //delete drafts
                        if (isset($_SESSION['plugin_metademands'][$form_metademands_id]['plugin_metademands_drafts_id'])) {
                            // The draft of the submitter, by its integer id (the session slot is
                            // fed by several endpoints)
                            $draft = new Draft();
                            $draft->deleteByCriteria([
                                'id'       => (int) $_SESSION['plugin_metademands'][$form_metademands_id]['plugin_metademands_drafts_id'],
                                'users_id' => (int) Session::getLoginUserID(),
                            ]);
                        }
                        //Link object to forms_id
                        if (isset($_SESSION['plugin_metademands'][$form_metademands_id]['plugin_metademands_forms_id'])) {
                            // The form saved by the submitter for this object only: a public model
                            // of another user, loaded into the same slot, was bound to this ticket
                            // and purged with it
                            $form = new Form();
                            $forms_id = (int) $_SESSION['plugin_metademands'][$form_metademands_id]['plugin_metademands_forms_id'];
                            if ($forms_id > 0
                                && $form->getFromDB($forms_id)
                                && (int) $form->fields['users_id'] === (int) Session::getLoginUserID()
                                && (int) $form->fields['is_model'] === 0) {
                                $form->update([
                                    'id' => $forms_id,
                                    'items_id' => $parent_tickets_id,
                                    'itemtype' => $object_class,
                                ]);
                            }
                            unset($_SESSION['plugin_metademands'][$form_metademands_id]['plugin_metademands_forms_id']);
                        }
                        $inputField = [];
                        if ($parent_tickets_id) {
                            if (Plugin::isPluginActive('fields')) {
                                $inputField = [];
                                $pluginfields = $pluginfields_for_meta;

                                foreach ($pluginfields as $plfield) {
                                    $fields_field = new PluginFieldsField();
                                    $fields_container = new PluginFieldsContainer();
                                    if ($fields_field->getFromDB($plfield['plugin_fields_fields_id'])) {
                                        if ($fields_container->getFromDB(
                                            $fields_field->fields['plugin_fields_containers_id'],
                                        )) {

                                            if (isset($values['fields'][$plfield['plugin_metademands_fields_id']])) {
                                                if ($fields_field->fields['type'] === 'dropdown') {
                                                    $val_f = 0;
                                                    if ($values['fields'][$plfield['plugin_metademands_fields_id']] == "") {
                                                        $values['fields'][$plfield['plugin_metademands_fields_id']] = 0;
                                                    }
                                                    if ($values['fields'][$plfield['plugin_metademands_fields_id']] > 0) {
                                                        $className = 'PluginFields' . ucfirst($fields_field->fields['name']) . 'Dropdown';
                                                        if (getItemForItemtype($className)) {
                                                            $classf = new $className();
                                                            $valuesf = $classf->find();

                                                            $field_custom = new FieldCustomvalue();
                                                            if ($customs = $field_custom->find(
                                                                ["plugin_metademands_fields_id" => $plfield['plugin_metademands_fields_id']],
                                                            )) {
                                                                if (count($customs) > 0) {
                                                                    foreach ($customs as $custom) {
                                                                        foreach ($valuesf as $valuef) {
                                                                            if ($custom['name'] == $valuef['name']) {
                                                                                $val_f = $valuef['id'];
                                                                            }
                                                                        }
                                                                    }
                                                                }
                                                            } else {
                                                                $val_f = $values['fields'][$plfield['plugin_metademands_fields_id']];
                                                            }
                                                        }
                                                        $inputField[$fields_field->fields['plugin_fields_containers_id']]["plugin_fields_" . $fields_field->fields['name'] . "dropdowns_id"] = $val_f;
                                                    }
                                                } elseif ($fields_field->fields['type'] == 'yesno') {
                                                    $inputField[$fields_field->fields['plugin_fields_containers_id']][$fields_field->fields['name']] = $values['fields'][$plfield['plugin_metademands_fields_id']];
                                                } else {
                                                    $inputField[$fields_field->fields['plugin_fields_containers_id']][$fields_field->fields['name']] = $values['fields'][$plfield['plugin_metademands_fields_id']];
                                                }
                                            }
                                        }
                                    }
                                }
                                $cleaninput = [];
                                foreach ($inputField as $c_id => $c_vals) {
                                    foreach ($c_vals as $c_name => $c_val) {
                                        if (!empty($c_val)) {
                                            $cleaninput[$c_id][$c_name] = $c_val;
                                        }
                                    }
                                }
                                foreach ($cleaninput as $containers_id => $vals) {
                                    $container = new PluginFieldsContainer();
                                    $vals['plugin_fields_containers_id'] = $containers_id;
                                    $vals['itemtype'] = $object_class;
                                    $vals['items_id'] = $parent_tickets_id;
                                    $container->updateFieldsValues($vals, $object_class, false);
                                }
                            }
                            //Hook to do action after ticket creation with metademands
                            if (isset($PLUGIN_HOOKS['metademands'])) {
                                foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                                    $p = [];
                                    $options["tickets_id"] = $parent_tickets_id;
                                    $p["options"] = $options;
                                    $p["values"] = $values;
                                    $p["line"] = $line;

                                    $new_res = self::getPluginAfterCreateTicket($plug, $p);
                                }
                            }

                            if ($docitem == null && $config['create_pdf']) {
                                //document PDF Generation
                                //TODO TO Tranlate
                                if (empty($n = self::displayField($metademand->getID(), 'name'))) {
                                    $n = $metademand->getName();
                                }

                                $comm = Dropdown::getDropdownName("glpi_entities", $_SESSION['glpiactive_entity']);
                                $docPdf = new MetademandPdf($n, $comm, $parent_tickets_id);
                                if ($metademand->fields['is_order'] == 0) {
                                    $values_form['0'] = $values ?? [];
                                    $docPdf->drawPdf(
                                        $line['form'],
                                        $values_form,
                                        $metademand->getID(),
                                        $parent_tickets_id,
                                        false,
                                    );
                                } elseif ($metademand->fields['is_order'] == 1) {
                                    if ($metademand->fields['create_one_ticket'] == 0) {
                                        //create one ticket for each basket
                                        $values_form['0'] = $values ?? [];
                                    } else {
                                        //create one ticket for all basket
                                        $baskets = [];
                                        $values['basket'] ??= [];
                                        foreach ($values['basket'] as $k => $v) {
                                            $baskets[$k]['basket'] = $v;
                                        }

                                        $values_form = $baskets;
                                    }
                                    $docPdf->drawPdf(
                                        $line['form'],
                                        $values_form,
                                        $metademand->getID(),
                                        $parent_tickets_id,
                                        true,
                                    );
                                }
                                $docPdf->Close();
                                //TODO TO Tranlate
                                $name = MetademandPdf::cleanTitle($comm . " " . $n);
                                $docitem = $docPdf->addDocument(
                                    $name,
                                    $object_class,
                                    $object->getID(),
                                    $_SESSION['glpiactive_entity'],
                                );
                            }
                        }
                        // Ticket already exists
                    } else {
                        if ($object_class == 'Ticket') {
                            // Replayed at the sink: the identifier travels through the session.
                            $parent_tickets_id = self::assertCanActOnTicket($parent_fields['id'], READ);
                            $object->getFromDB($parent_tickets_id);
                            $parent_fields['content'] = $object->fields['content']
                                . "<br>" . $parent_fields['content'];
                            $parent_fields['name'] = $parent_fields['name']
                                . '&nbsp;:&nbsp;' . $object->fields['name'];
                            $ticket_exists_array[] = 1;
                            $ticket_exists = true;
                            $values['fields']['tickets_id'] = 0;
                        }
                    }

                    //Prevent create subtickets
                    //                    $tasks = [];
                    //                    foreach ($values['fields'] as $key => $field) {
                    //                        $fieldDbtm = new Field();
                    //                        if ($fieldDbtm->getFromDB($key)) {
                    //
                    //                            $check_value = $fieldDbtm->fields['check_value'];
                    //                            $type = $fieldDbtm->fields['type'];
                    //                            $test = Ticket_Field::isCheckValueOK($field, $check_value, $type);
                    //                            $check[] = ($test == false) ? 0 : 1;
                    //                            if (in_array(0, $check)) {
                    //                                $tasks[] .= $fieldDbtm->fields['plugin_metademands_tasks_id'];
                    //                            }
                    //                        }
                    //                    }

                    //                    foreach ($tasks as $k => $task) {
                    //                        unset($line['tasks'][$task]);
                    //                    }

                    if ($parent_tickets_id) {
                        // The request goes on an existing ticket as well
                        self::deleteCreatedStepform($options);
                        // Create link for metademand task with ancestor metademand
                        if ($form_metademands_id == $metademands_id) {
                            $ancestor_tickets_id = $parent_tickets_id;
                        }

                        if ($object_class == 'Ticket') {
                            // Metademands - ticket relation
                            //TODO Change / problem ?
                            if (!$ticket_metademand->getFromDBByCrit([
                                'tickets_id' => $parent_tickets_id,
                                'parent_tickets_id' => $ancestor_tickets_id,
                                'plugin_metademands_metademands_id' => $form_metademands_id,
                            ])) {
                                $ticket_metademand->add([
                                    'tickets_id' => $parent_tickets_id,
                                    'parent_tickets_id' => $ancestor_tickets_id,
                                    'plugin_metademands_metademands_id' => $form_metademands_id,
                                    'status' => Ticket_Metademand::RUNNING,
                                ]);
                            }

                            // Save all form values of the ticket
                            if (count($line['form']) && isset($values['fields'])) {
                                //TODO Change / problem ?
                                $ticket_field->deleteByCriteria(['tickets_id' => $parent_tickets_id]);
                                $input['_filename'] = [];
                                $input['_tag_filename'] = [];

                                if ($metademand->fields['is_order'] == 0) {
                                    if (isset($values['fields']['uploaded_files']['_filename'])) {
                                        $input['_filename'] = $values['fields']['uploaded_files']['_filename'];
                                    }
                                    if (isset($values['fields']['uploaded_files']['_prefix_filename'])) {
                                        $input['_prefix_filename'] = $values['fields']['uploaded_files']['_prefix_filename'];
                                    }
                                    if (isset($values['fields']['uploaded_files']['_tag_filename'])) {
                                        $input['_tag_filename'] = $values['fields']['uploaded_files']['_tag_filename'];
                                    }
                                } else {
                                    if (isset($values['fields']['_filename'])) {
                                        $input['_filename'] = $values['fields']['_filename'];
                                    }
                                    if (isset($values['fields']['_prefix_filename'])) {
                                        $input['_prefix_filename'] = $values['fields']['_prefix_filename'];
                                    }
                                    if (isset($values['fields']['_tag_filename'])) {
                                        $input['_tag_filename'] = $values['fields']['_tag_filename'];
                                    }
                                }
                                $ticket_field->setTicketFieldsValues(
                                    $line['form'],
                                    $values['fields'],
                                    $parent_tickets_id,
                                    $input,
                                );
                            }
                            if (isset($_SESSION['plugin_metademands'][$metademand->getID()]['ancestor_tickets_id'])) {
                                $options['ancestor_tickets_id'] = $_SESSION['plugin_metademands'][$metademand->getID()]['ancestor_tickets_id'];
                            }
                            // Whichever carrier it came from, the ancestor identifier originates from
                            // the client: drop it unless the caller may actually read that ticket,
                            // so a crafted value cannot graft this ticket under an unrelated one.
                            if (!self::isReadableAncestorTicket($options['ancestor_tickets_id'] ?? 0)) {
                                unset($options['ancestor_tickets_id']);
                            }

                            //case of child metademands for link it
                            if (!empty($options['ancestor_tickets_id'])) {
                                // Add son link to parent
                                $ticket_ticket->add([
                                    'tickets_id_1' => $parent_tickets_id,
                                    'tickets_id_2' => $options['ancestor_tickets_id'],
                                    'link' => Ticket_Ticket::SON_OF,
                                ]);
                                // As a son ticket: linked to the tickets chosen in the form of its parent, those
                                // the submitter may read (the ancestor is only checked readable)
                                self::linkSonTickets((int) $parent_tickets_id, (int) $options['ancestor_tickets_id'], true);
                                $ancestor_tickets_id = $parent_tickets_id;
                            }
                            if (!empty($ancestor_tickets_id) && $object_class == 'Ticket') {
                                // Add son link to parent
                                $ticket_ticket->add([
                                    'tickets_id_1' => $parent_tickets_id,
                                    'tickets_id_2' => $ancestor_tickets_id,
                                    'link' => Ticket_Ticket::SON_OF,
                                ]);
                                $ancestor_tickets_id = $parent_tickets_id;
                            }
                        }
                        //create tasks (for problem / change)
                        if ($object_class == 'Problem' || $object_class == 'Change') {
                            $meta_tasks = $line['tasks'];
                            if (is_array($meta_tasks)) {
                                foreach ($meta_tasks as $meta_task) {
                                    if (Ticket_Field::checkTicketCreation(
                                        $meta_task['tasks_id'],
                                        $parent_tickets_id,
                                    )) {
                                        $input = [];
                                        if ($object_class == 'Problem') {
                                            $task = new ProblemTask();
                                            $input['problems_id'] = $parent_tickets_id;
                                        } else {
                                            $task = new ChangeTask();
                                            $input['changes_id'] = $parent_tickets_id;
                                        }
                                        $input['content'] = $meta_task['tickettasks_name']
                                         . " " . $meta_task['content'];
                                        $input['groups_id_tech'] = $meta_task["groups_id_assign"];
                                        $input['users_id_tech'] = $meta_task["users_id_assign"];
                                        $task->add($input);
                                    }
                                }
                            }
                        }

                        // Create sons tickets
                        if ($object_class == 'Ticket') {
                            if (isset($line['tasks'])
                                && is_array($line['tasks'])
                                && count($line['tasks'])) {
                                //                     $line['tasks'] = $this->checkTaskAllowed($metademands_id, $values, $line['tasks']);

                                if ($metademand->fields["validation_subticket"] == 0) {
                                    $ticket2 = new \Ticket();
                                    $ticket2->getFromDB($parent_tickets_id);
                                    $parent_fields["requesttypes_id"] = $ticket2->fields['requesttypes_id'];
                                    foreach ($line['tasks'] as $key => $l) {
                                        if ($l['type'] != Task::MAIL_TYPE) {
                                            //replace #id# in title with the value
                                            $line['tasks'][$key]['tickettasks_name'] = $l['tickettasks_name'] = self::resolvePlaceholders(
                                                $l['tickettasks_name'],
                                                $values,
                                                $parent_fields['_users_id_requester'],
                                                (int) $_SESSION['glpiactive_entity'],
                                            );

                                            //replace #id# in content with the value
                                            $line['tasks'][$key]['content'] = $l['content'] = self::resolvePlaceholders(
                                                $l['content'],
                                                $values,
                                                $parent_fields['_users_id_requester'],
                                                (int) $_SESSION['glpiactive_entity'],
                                                true,
                                                (int) ($line['tasks'][$key]['formatastable'] ?? 1),
                                            );
                                        } else {

                                            //Content of mail

                                            $mail = new MailTask();
                                            $mail->getFromDBByCrit(["plugin_metademands_tasks_id" => $l['tasks_id']]);

                                            // Reset on each task : the parent content must only reflect
                                            // the blocks configured on the current task.
                                            $parent_fields_content = ['content' => ''];
                                            if ($l['useBlock']) {
                                                $blocks_use = json_decode($l['block_use']);
                                                if (!empty($blocks_use)) {
                                                    // Filter a copy : $line['form'] is shared by every task of the
                                                    // form, removing entries from it would also strip the blocks
                                                    // of the tasks processed afterwards.
                                                    $task_form   = self::filterFormOnBlocks($line['form'], $blocks_use);
                                                    $task_values = $values_form;
                                                    foreach ($line['form'] as $i => $f) {
                                                        if (!isset($task_form[$i])) {
                                                            unset($task_values[$i]);
                                                        }
                                                    }

                                                    $values[$metademand->getID()] = $task_values[0]['fields'] ?? [];
                                                    $parent_fields_content = self::formatFields(
                                                        $task_form,
                                                        $metademand->getID(),
                                                        $values,
                                                        ['formatastable' => $l['formatastable']],
                                                    );

                                                } else {
                                                    $parent_fields_content['content'] = $parent_fields['content'];
                                                }
                                            }
                                            $content = "";
                                            $son_ticket_data['content'] = $mail->fields['content'] ?? "";
                                            if (!empty($son_ticket_data['content'])) {
                                                $content .= self::renderContentSection(
                                                    __('Child Ticket', 'metademands'),
                                                    $son_ticket_data['content'],
                                                    isset($task->fields['formatastable']) && $task->fields['formatastable'] == true,
                                                );
                                            }

                                            if (!empty($parent_fields_content['content'])) {
                                                // The answers of the form: never read as placeholders by
                                                // resolvePlaceholders() below, which restores them
                                                $content .= (string) self::protectPlaceholderValue(self::renderContentSection(
                                                    _n('Parent tickets', 'Parent tickets', 1, 'metademands'),
                                                    $parent_fields_content['content'],
                                                    true,
                                                ));
                                            }

                                            $metatask = new Task();
                                            $metatask->getFromDB($l['tasks_id']);

                                            $line['tasks'][$key]['tickettasks_name'] = $metatask->fields['name'];
                                            $line['tasks'][$key]['content'] = $content;

                                            //replace #id# in title with the value
                                            $line['tasks'][$key]['tickettasks_name'] = self::resolvePlaceholders(
                                                $line['tasks'][$key]['tickettasks_name'],
                                                $values,
                                                $parent_fields['_users_id_requester'],
                                                (int) $_SESSION['glpiactive_entity'],
                                            );
                                            //replace #id# for content
                                            $line['tasks'][$key]['content'] = self::resolvePlaceholders(
                                                $line['tasks'][$key]['content'],
                                                $values,
                                                $parent_fields['_users_id_requester'],
                                                (int) $_SESSION['glpiactive_entity'],
                                                true,
                                                (int) ($line['tasks'][$key]['formatastable'] ?? 1),
                                            );
                                            $recipients = [];
                                            $email = new UserEmail();
                                            $user = new User();
                                            if (isset($mail->fields['groups_id_recipient']) && $mail->fields['groups_id_recipient'] > 0) {
                                                $users = Group_User::getGroupUsers(
                                                    $mail->fields['groups_id_recipient'],
                                                );
                                                foreach ($users as $usr) {
                                                    $address = $email->find(['users_id' => $usr['id']], [], 1);
                                                    if (count($address) > 0) {
                                                        foreach ($address as $id => $adr) {
                                                            $recipients[$usr['id']]['email'] = $adr['email'];
                                                        }
                                                        $recipients[$usr['id']]['name'] = $usr['realname'] . " " . $usr['firstname'];
                                                    }
                                                }
                                            }
                                            if (isset($mail->fields['users_id_recipient']) && $mail->fields['users_id_recipient'] > 0) {
                                                $address = $email->find(
                                                    ['users_id' => $mail->fields['users_id_recipient']],
                                                    [],
                                                    1,
                                                );
                                                $user->getFromDB($mail->fields['users_id_recipient']);
                                                if (count($address) > 0) {
                                                    foreach ($address as $id => $adr) {
                                                        $recipients[$user->fields['id']]['email'] = $adr['email'];
                                                        $recipients[$user->fields['id']]['name'] = $user->fields['realname'] . " " . $user->fields['firstname'];
                                                    }
                                                }
                                            }
                                            if (count($recipients) > 0) {
                                                MailTask::sendMail(
                                                    $line['tasks'][$key]['tickettasks_name'],
                                                    $recipients,
                                                    $line['tasks'][$key]['content'],
                                                );
                                            }

                                            unset($line['tasks'][$key]);
                                        }
                                    }

                                    // Child tickets waiting for the validation of a user chosen in the form
                                    $line['tasks'] = self::holdTasksForFieldValidation(
                                        (int) $metademands_id,
                                        (int) $form_metademands_id,
                                        (int) $parent_tickets_id,
                                        $line['tasks'],
                                        $tasklevel,
                                        $line['form'],
                                        $values['fields'] ?? [],
                                        self::mergeFields($parent_fields, $parent_ticketfields),
                                        $inputField ?? [],
                                        $inputFieldMain ?? [],
                                    );

                                    if ($metademand->fields['force_create_tasks'] == 0) {
                                        //first sons
                                        if (!self::createSonsTickets(
                                            $metademands_id,
                                            $parent_tickets_id,
                                            self::mergeFields(
                                                $parent_fields,
                                                $parent_ticketfields,
                                            ),
                                            $parent_tickets_id,
                                            $line['tasks'],
                                            $tasklevel,
                                            $inputField,
                                            $inputFieldMain,
                                        )) {
                                            $KO[] = 1;
                                        }
                                    } else {
                                        // Always an array: returned by holdTasksForFieldValidation()
                                        foreach ($line['tasks'] as $meta_task) {
                                            if (Ticket_Field::checkTicketCreation(
                                                $meta_task['tasks_id'],
                                                $parent_tickets_id,
                                            )) {
                                                $ticket_task = new \TicketTask();
                                                $input = [];
                                                $input['content'] = $meta_task['tickettasks_name']
                                                 . " " . $meta_task['content'];
                                                $input['tickets_id'] = $parent_tickets_id;
                                                $input['groups_id_tech'] = $meta_task["groups_id_assign"];
                                                $input['users_id_tech'] = $meta_task["users_id_assign"];
                                                if (!$ticket_task->add($input)) {
                                                    $KO[] = 1;
                                                }
                                            }
                                        }
                                    }
                                } else {
                                    $metaValid = new MetademandValidation();
                                    $paramIn["tickets_id"] = $parent_tickets_id;
                                    $paramIn["plugin_metademands_metademands_id"] = $metademands_id;
                                    $paramIn["users_id"] = 0;
                                    $paramIn["validate"] = MetademandValidation::TO_VALIDATE;
                                    $paramIn["date"] = date("Y-m-d H:i:s");

                                    foreach ($line['tasks'] as $key => $l) {
                                        //replace #id# in title with the value
                                        if (isset($resource_id)) {
                                            $resource = new Resource();
                                            if ($resource->getFromDB($resource_id)) {
                                                $line['tasks'][$key]['tickettasks_name'] .= " - " . $resource->getField('name')
                                                    . " " . $resource->getField('firstname');
                                            }
                                            $line['tasks'][$key]['items_id'] = [Resource::class => [$resource_id]];
                                        }
                                        $line['tasks'][$key]['tickettasks_name'] = $l['tickettasks_name'] = self::resolvePlaceholders(
                                            $line['tasks'][$key]['tickettasks_name'],
                                            $values,
                                            $parent_fields['_users_id_requester'],
                                            (int) $_SESSION['glpiactive_entity'],
                                        );

                                        //replace #id# in content with the value
                                        $line['tasks'][$key]['content'] = $l['content'] = self::resolvePlaceholders(
                                            $l['content'],
                                            $values,
                                            $parent_fields['_users_id_requester'],
                                            (int) $_SESSION['glpiactive_entity'],
                                            true,
                                            (int) ($line['tasks'][$key]['formatastable'] ?? 1),
                                        );
                                    }

                                    $tasks = $line['tasks'];
                                    foreach ($tasks as $key => $val) {
                                        if (Ticket_Field::checkTicketCreation(
                                            $val['tasks_id'],
                                            $parent_tickets_id,
                                        )) {
                                            $tasks[$key]['tickettasks_name'] = addslashes(
                                                urlencode($val['tickettasks_name']),
                                            );
                                            if (isset($input['items_id'][Resource::class])) {
                                                if ($resource->getFromDB($resource_id)) {
                                                    $tasks[$key]['tickettasks_name'] .= " " . $resource->fields['name'] . " " . $resource->fields['firstname'];
                                                    $tasks[$key]['items_id'] = [Resource::class => [$resource_id]];
                                                }
                                            }
                                            if ($val['tasks_completename'] != null) {
                                                $tasks[$key]['tasks_completename'] = addslashes(
                                                    urlencode($val['tasks_completename']),
                                                );
                                            }
                                            if (!empty($val['content'])) {
                                                $tasks[$key]['content'] = addslashes(urlencode($val['content']));
                                            }
                                            $tasks[$key]['block_use'] = json_decode($val["block_use"], true);
                                        } else {
                                            unset($tasks[$key]);
                                        }
                                    }

                                    $paramIn["tickets_to_create"] = json_encode($tasks);
                                    if ($metaValid->getFromDBByCrit(['tickets_id' => $paramIn["tickets_id"]])) {
                                        $paramIn['id'] = $metaValid->getID();
                                        $metaValid->update($paramIn);
                                    } else {
                                        $metaValid->add($paramIn);
                                    }
                                }
                            } else {
                                if ($metademand->fields["validation_subticket"] == 1) {
                                    $metaValid = new MetademandValidation();
                                    $paramIn["tickets_id"] = $parent_tickets_id;
                                    $paramIn["plugin_metademands_metademands_id"] = $metademands_id;
                                    $paramIn["users_id"] = 0;
                                    $paramIn["validate"] = MetademandValidation::TO_VALIDATE_WITHOUTTASK;
                                    $paramIn["date"] = date("Y-m-d H:i:s");

                                    $paramIn["tickets_to_create"] = "";
                                    if ($metaValid->getFromDBByCrit(['tickets_id' => $paramIn["tickets_id"]])) {
                                        $paramIn['id'] = $metaValid->getID();
                                        $metaValid->update($paramIn);
                                    } else {
                                        $metaValid->add($paramIn);
                                    }
                                }
                            }

                            // Case of simple ticket convertion
                            if ($ticket_exists) {
                                if (isset($parent_ticketfields['_users_id_observer'])
                                    && !empty($parent_ticketfields['_users_id_observer'])) {
                                    $parent_ticketfields['_itil_observer'] = [
                                        'users_id' => $parent_ticketfields['_users_id_observer'],
                                        '_type' => 'user',
                                    ];
                                }
                                if (isset($parent_ticketfields['_groups_id_observer'])
                                    && !empty($parent_ticketfields['_groups_id_observer'])) {
                                    $parent_ticketfields['_itil_observer'] = [
                                        'groups_id' => $parent_ticketfields['_groups_id_observer'],
                                        '_type' => 'group',
                                    ];
                                }
                                if (isset($parent_ticketfields['_users_id_assign'])
                                    && !empty($parent_ticketfields['_users_id_assign'])) {
                                    $parent_ticketfields['_itil_assign'] = [
                                        'users_id' => $parent_ticketfields['_users_id_assign'],
                                        '_type' => 'user',
                                    ];
                                }
                                if (isset($parent_ticketfields['_groups_id_assign'])
                                    && !empty($parent_ticketfields['_groups_id_assign'])) {
                                    $parent_ticketfields['_itil_assign'] = [
                                        'groups_id' => $parent_ticketfields['_groups_id_assign'],
                                        '_type' => 'group',
                                    ];
                                }

                                $update_input = self::mergeFields($parent_fields, $parent_ticketfields);
                                // Replayed at the write sink, where the identifier is finally used.
                                self::assertCanActOnTicket($update_input['id'] ?? 0, UPDATE);
                                $object->update($update_input);
                            }
                        }
                    } else {
                        $KO[] = 1;
                    }
                }
            }
        }

        // Message return
        $parent_metademands_name = $object->fields['name'];
        if (count($KO)) {
            $message = __('Demand add failed', 'metademands');
        } else {
            if ($object_class == 'Ticket') {
                if (!in_array(1, $ticket_exists_array)) {
                    $message = sprintf(
                        __('Demand "%s" added with success', 'metademands'),
                        "<a href='" . $object_class::getFormURL(
                        ) . "?id=" . (int) $parent_tickets_id . "'>" . htmlescape($parent_metademands_name) . "</a>",
                    );
                } else {
                    $message = sprintf(
                        __('Ticket "%s" successfully updated', 'metademands'),
                        "<a href='" . $object_class::getFormURL() . "?id=" . $object->getID() . "'>" . $object->getID(
                        ) . "</a>",
                    );
                }
            } else {
                $message = sprintf(
                    __('%1$s %2$s successfully created', 'metademands'),
                    $object_class::getTypeName(1),
                    "<a href='" . $object_class::getFormURL(
                    ) . "?id=" . $object->fields['id'] . "'>" . $object->fields['id'] . "</a>",
                );
            }
            // The request of a step form is created, its step form already deleted (deleteCreatedStepform()):
            // nothing of it stays in session, a child meta-demand being launched by a redirection before the
            // session of the forms is cleared below. Its step form id would refuse the form opened again.
            if ($from_stepform) {
                unset($_SESSION['plugin_metademands'][$metademands_id]);
            }

            //launch child meta if needed
            $childs_meta = MetademandTask::getChildMetademandsToCreate($metademands_id);
            if (count($childs_meta) > 0) {
                foreach ($childs_meta as $k => $child_meta) {
                    if (isset($_SESSION['childs_metademands_hide'])
                        && in_array($child_meta, $_SESSION['childs_metademands_hide'])) {
                        continue;
                    }
                    Html::redirect(
                        Wizard::getFormURL(
                        ) . "?ancestor_tickets_id=" . $parent_tickets_id . "&metademands_id=" . $child_meta . "&step=" . self::STEP_SHOW,
                    );
                }
            }

            if (isset($_SESSION['plugin_metademands'])) {
                unset($_SESSION['plugin_metademands']);
            }
        }

        return ['message' => $message, 'id' => $ancestor_tickets_id];
    }

    /**
     * @param $parent_fields
     * @param $parent_ticketfields
     *
     * @return mixed
     */
    /**
     * Link to the created ticket the tickets chosen in its "Ticket" fields used as linked
     * tickets (LINKED_TICKETS_OPTION)
     *
     * @param int[] $linked_tickets
     */
    private static function linkTickets(int $tickets_id, array $linked_tickets): void
    {
        $ticket = new \Ticket();
        $link   = new \Ticket_Ticket();
        foreach (array_unique($linked_tickets) as $linked_id) {
            // Posted identifier: only a ticket the user may read, never the created one
            if ($linked_id <= 0 || $linked_id === $tickets_id || !$ticket->can($linked_id, READ)) {
                continue;
            }
            $link->add([
                'tickets_id_1' => $tickets_id,
                'tickets_id_2' => $linked_id,
                'link'         => \CommonITILObject_CommonITILObject::LINK_TO,
            ]);
        }
    }

    /**
     * Link a son ticket, as its parent, to the tickets chosen in the "Ticket" fields used as linked tickets
     * (LINKED_TICKETS_OPTION). The values are saved on the ticket of the form: the parent, or the first ticket for
     * the sons of a later level (addSonTickets()), whose chain of sons is followed up, and so on up to the ticket of
     * the meta-demand that launched a sub meta-demand.
     *
     * @param bool $check_rights Only the tickets the session may read: a son created by its own submitter, who
     *                           chose its parent (the sons of the tasks are created by whoever closes a ticket)
     */
    public static function linkSonTickets(int $son_tickets_id, int $parent_tickets_id, bool $check_rights = false): void
    {
        if ($son_tickets_id <= 0) {
            return;
        }

        $linked_tickets = [];
        $visited        = [];
        $tickets_id     = $parent_tickets_id;
        while ($tickets_id > 0 && $tickets_id !== $son_tickets_id && !isset($visited[$tickets_id])) {
            $visited[$tickets_id] = true;
            $linked_tickets += self::getFormLinkedTickets($tickets_id);

            $rows = (new Ticket_Task())->find(['tickets_id' => $tickets_id], [], 1);
            if ($rows !== []) {
                $tickets_id = (int) reset($rows)['parent_tickets_id'];
            } elseif (countElementsInTable(Ticket_Metademand::getTable(), ['tickets_id' => $tickets_id]) > 0) {
                // The first ticket of a sub meta-demand: the ticket of the meta-demand that launched it
                $tickets_id = Interticketfollowup::getLaunchingTicket($tickets_id);
            } else {
                $tickets_id = 0;
            }
        }

        $ticket = new \Ticket();
        $link   = new \Ticket_Ticket();
        foreach (array_keys($linked_tickets) as $linked_id) {
            if ($linked_id === $son_tickets_id
                || self::areTicketsLinked($son_tickets_id, $linked_id)
                || ($check_rights && !$ticket->can($linked_id, READ))) {
                continue;
            }
            $link->add([
                'tickets_id_1' => $son_tickets_id,
                'tickets_id_2' => $linked_id,
                'link'         => \CommonITILObject_CommonITILObject::LINK_TO,
            ]);
        }
    }

    /**
     * Tickets chosen in the "Ticket" fields used as linked tickets of the form saved on a ticket, kept when that
     * ticket is linked to them: linkTickets() checked them when the form was sent (READ right of the requester),
     * and a link removed since is not given back
     *
     * @return array<int, true> keyed by ticket identifier
     */
    private static function getFormLinkedTickets(int $tickets_id): array
    {
        global $DB;

        $chosen   = [];
        $iterator = $DB->request([
            'SELECT'     => [Ticket_Field::getTable() . '.value'],
            'FROM'       => Ticket_Field::getTable(),
            'INNER JOIN' => [
                Field::getTable() => [
                    'ON' => [
                        Field::getTable()        => 'id',
                        Ticket_Field::getTable() => 'plugin_metademands_fields_id',
                    ],
                ],
                FieldParameter::getTable() => [
                    'ON' => [
                        FieldParameter::getTable() => 'plugin_metademands_fields_id',
                        Ticket_Field::getTable()   => 'plugin_metademands_fields_id',
                    ],
                ],
            ],
            'WHERE' => [
                Ticket_Field::getTable() . '.tickets_id'       => $tickets_id,
                Field::getTable() . '.type'                    => 'dropdown_object',
                Field::getTable() . '.item'                    => \Ticket::class,
                FieldParameter::getTable() . '.used_by_ticket' => self::LINKED_TICKETS_OPTION,
            ],
        ]);
        foreach ($iterator as $data) {
            // A ticket identifier, or the JSON list of the multiple field (Ticket_Field::setTicketFieldsValues())
            $value = json_decode((string) $data['value'], true) ?? $data['value'];
            foreach ((array) $value as $linked_id) {
                if (is_numeric($linked_id) && (int) $linked_id > 0 && (int) $linked_id !== $tickets_id) {
                    $chosen[(int) $linked_id] = true;
                }
            }
        }

        foreach (array_keys($chosen) as $linked_id) {
            if (!self::areTicketsLinked($tickets_id, $linked_id)) {
                unset($chosen[$linked_id]);
            }
        }

        return $chosen;
    }

    /**
     * Whether two tickets are linked, whatever the link and its direction
     */
    private static function areTicketsLinked(int $tickets_id_1, int $tickets_id_2): bool
    {
        return countElementsInTable(\Ticket_Ticket::getTable(), [
            'OR' => [
                ['tickets_id_1' => $tickets_id_1, 'tickets_id_2' => $tickets_id_2],
                ['tickets_id_1' => $tickets_id_2, 'tickets_id_2' => $tickets_id_1],
            ],
        ]) > 0;
    }

    public static function mergeFields($parent_fields, $parent_ticketfields)
    {
        foreach ($parent_ticketfields as $key => $val) {
            switch ($key) {
                //            case 'name' :
                //               $parent_fields[$key] .= ' ' . $val;
                //               break;c
                //            case 'content' :
                //               $parent_fields[$key] .= '\r\n' . $val;
                //               break;
                default:
                    $parent_fields[$key] = $val;
                    break;
            }
        }

        return $parent_fields;
    }

    /**
     * Keep only the fields belonging to the blocks configured on a task.
     *
     * The form is passed by value on purpose : it is shared by every task of the
     * metademand, so filtering it in place would also strip the blocks of the
     * tasks processed afterwards (each son ticket / mail would then only receive
     * the intersection of the selections made before it).
     *
     * @param array $form   fields of the form, indexed by field id
     * @param mixed $blocks block ranks to keep (already decoded from block_use)
     *
     * @return array a filtered copy of the form ; the whole form when no block is selected
     */
    public static function filterFormOnBlocks(array $form, $blocks): array
    {
        if (!is_array($blocks) || empty($blocks)) {
            return $form;
        }

        foreach ($form as $id => $field) {
            if (!isset($field['rank']) || !in_array($field['rank'], $blocks)) {
                unset($form[$id]);
            }
        }

        return $form;
    }

    /**
     * Render a section of a son ticket content: its own content, or the content
     * reported from its parent (§4.8 of docs/TWIG_MIGRATION.md).
     *
     * @param string $title       plain text, shown when framed
     * @param string $content     rich text, sanitized by the template
     * @param bool   $framed      in a titled table, or the content only
     * @param string $table_class 'tab_cadre' or 'tab_cadre_fixe'
     */
    public static function renderContentSection(
        string $title,
        string $content,
        bool $framed,
        string $table_class = 'tab_cadre'
    ): string {
        return TemplateRenderer::getInstance()->render('@metademands/ticket_content/section.html.twig', [
            'title'       => $title,
            'content'     => $content,
            'framed'      => $framed,
            'table_class' => $table_class,
        ]);
    }

    /**
     * @param array $parent_fields
     * @param       $metademands_id
     * @param       $values_form
     * @param array $options
     *
     * @return array
     */
    public static function formatFields(array $parent_fields, $metademands_id, $values_form, $options = [])
    {
        $config_data = Config::getInstance();
        $langTech = $config_data['languageTech'];
        $result = [];
        $result['content'] = "";
        $parent_fields_id = 0;
        $colors = [];

        $have_freetable = false;
        $fieldmeta = new Field();
        // Layout of the content: an inactive free table is not in it
        $allfields = $fieldmeta->find(["plugin_metademands_metademands_id" => $metademands_id, 'is_active' => 1]);
        foreach ($allfields as $allfield) {
            if ($allfield['type'] == 'freetable') {
                $have_freetable = true;
            }
        }
        $options['formatastable'] ??= true;

        // hoist metademand load outside both loops — same row, no need to reload per field
        $self_meta = new self();
        $self_meta->getFromDB($metademands_id);
        $hide_no_field = $self_meta->getField('hide_no_field') == 1;

        foreach ($values_form as $k => $values) {
            if (is_array($values) && $config_data['show_form_changes']) {
                foreach ($values as $key => $val) {
                    if (strpos($key, '#') > 0) {
                        $newKey = substr($key, 0, strpos($key, '#'));
                        $colors[$key] = $val;//substr($key,strpos($key,'#')+1);
                        unset($values_form[$k][$newKey]);
                    }
                }
            }
            if (empty($name = self::displayField($metademands_id, 'name', $langTech))) {
                $name = Dropdown::getDropdownName(self::getTable(), $metademands_id);
            }
            if (!isset($options['formatastable'])
                || (isset($options['formatastable'])
                    && $options['formatastable'] == true)) {
                $result['content'] .= "<table class='tab_cadre' style='width: 100%;border:0;background:none;word-break: unset;'>";
            }

            if (!empty($options['resources_id'])) {
                $resourceMeta = new Metademand_Resource();
                $result['content'] .= $resourceMeta::getTableResource($options);
            }
            //      $result['content'] .= "</table>";
            $resultTemp = [];
            $nb = 0;

            // Compute which block ranks are controlled (hidden_block option exists)
            // and which are shown (submitted value matches a check_value)
            $controlled_block_ranks = [];
            $shown_block_ranks = [];
            foreach ($parent_fields as $fid => $f) {
                foreach ($f['options'] ?? [] as $check_val => $option) {
                    foreach ($option['hidden_block'] ?? [] as $hb) {
                        $hb = (int) $hb;
                        if ($hb > 0) {
                            $controlled_block_ranks[$hb] = true;
                            $submitted = $values[$fid] ?? null;
                            if (is_object($submitted)) {
                                // A checkbox is stored as a JSON object ({"115":"115"}) : cast it to an
                                // array so the multi-value branch below can match it. Discarding it
                                // here silently hid every block it was supposed to reveal.
                                $submitted = (array) $submitted;
                            }
                            if ($submitted !== null && is_scalar($submitted) && (string) $submitted !== '0'
                                && ((string) $submitted === (string) $check_val
                                    || (int) $check_val === 0
                                    || (int) $check_val === -1)) {
                                $shown_block_ranks[$hb] = true;
                            } elseif (is_array($submitted) && !empty(array_filter($submitted))
                                && (in_array((string) $check_val, array_map('strval', $submitted))
                                    || (int) $check_val === 0
                                    || (int) $check_val === -1)) {
                                $shown_block_ranks[$hb] = true;
                            }
                        }
                    }
                }
            }

            foreach ($parent_fields as $fields_id => $field) {
                if (!isset($resultTemp[$field['rank']])) {
                    $resultTemp[$field['rank']]['content'] = "";
                    $resultTemp[$field['rank']]['display'] = false;
                    //boucle sur $resultTemp - si un champ est a afficher, display du bloc devient true et donc le titre du block aussi
                }
                $field['value'] = '';
                if (isset($values[$fields_id])) {
                    $field['value'] = $values[$fields_id];
                }
                $field['value2'] = '';
                if (($field['type'] == 'date_interval'
                        || $field['type'] == 'datetime_interval')
                    && isset($values[$fields_id . '-2'])) {
                    $field['value2'] = $values[$fields_id . '-2'];
                }

                // Skip all fields belonging to a controlled but hidden block
                $block_rank = (int) ($field['rank'] ?? 0);
                if ($block_rank > 0
                    && isset($controlled_block_ranks[$block_rank])
                    && !isset($shown_block_ranks[$block_rank])) {
                    continue;
                }

                // The information of the form presents it to the requester, it is not part of
                // the request (Fields/Forminformation.php), the contract information shows the
                // customer what Manageentities knows (Fields/Contractinformation.php)
                if ($field['type'] == 'forminformation' || $field['type'] == 'contractinformation') {
                    continue;
                }

                if ($hide_no_field) {
                    if ($field['type'] == 'radio'
                        && ($field['value'] == ""
                            || (is_array($field['value'])
                                && count($field['value']) == 0))
                    ) {
                        continue;
                    }
                    // 0 is the default value of a number, unless a mandatory number accepted it
                    if ($field['type'] == 'number'
                        && $field['value'] == "0"
                        && !Number::isZeroAnswered((int) $fields_id)) {
                        continue;
                    }
                    if ($field['type'] == 'range'
                        && $field['value'] == "0") {
                        continue;
                    }
                    if ($field['type'] == 'checkbox'
                        && ($field['value'] == "" || $field['value'] == "0"
                            || (is_array($field['value'])
                                && count($field['value']) == 0))
                    ) {
                        continue;
                    }
                    if ($field['type'] == 'yesno'
                        && $field['value'] != "2") {
                        continue;
                    }
                    if ($field['type'] == 'dropdown_meta'
                        && ($field['value'] == "" || $field['value'] == "0")) {
                        continue;
                    }
                    if ($field['type'] == 'informations') {
                        continue;
                    }
                    if ($field['type'] == 'link') {
                        continue;
                    }
                    if ($field['type'] == 'number'
                        && $field['value'] == "") {
                        continue;
                    }
                    if ($field['type'] == 'text'
                        && $field['value'] == "") {
                        continue;
                    }
                    if ($field['type'] == 'textarea'
                        && $field['value'] == "") {
                        continue;
                    }
                    if ($field['type'] == 'dropdown'
                        && ($field['value'] == "" || $field['value'] == "0")) {
                        continue;
                    }
                    if ($field['type'] == 'dropdown_object'
                        && ($field['value'] == "" || $field['value'] == "0")) {
                        continue;
                    }
                    if ($field['type'] == 'dropdown_ldap'
                        && ($field['value'] == "" || $field['value'] == "0")) {
                        continue;
                    }
                    if ($field['type'] == 'dropdown_multiple'
                        && $field['value'] == "") {
                        continue;
                    }
                    if ($field['type'] == 'date'
                        && $field['value'] == "") {
                        continue;
                    }
                    if ($field['type'] == 'datetime'
                        && $field['value'] == "") {
                        continue;
                    }
                }

                if ($field['type'] == "dropdown_meta"
                    && $field['item'] == Resource::class) {
                    $result['items_id'] = [Resource::class => [$field['value']]];
                }

                if (!isset($options['formatastable'])
                    || (isset($options['formatastable']) && $options['formatastable'] == true)) {
                    if ($nb % 2 == 0) {
                        $resultTemp[$field['rank']]['content'] .= "<tr class='even'>";
                    } else {
                        $resultTemp[$field['rank']]['content'] .= "<tr class='odd'>";
                    }
                }
                $nb++;

                if (isset($colors) && !empty($colors)) {
                    $i = 0;
                    foreach ($colors as $key => $val) {
                        $newKey = substr($key, 0, strpos($key, '#'));
                        if ($field['id'] == $newKey) {
                            if ($i > 0) {
                                $resultTemp[$field['rank']]['content'] .= "<tr>";
                            }
                            $i++;
                            $field['value'] = $val;
                            $color = substr($key, strpos($key, '#') + 1);
                            self::getContentWithField(
                                $parent_fields,
                                $newKey,
                                $field,
                                $resultTemp,
                                $parent_fields_id,
                                false,
                                $options['formatastable'],
                                $langTech,
                                $color,
                                $have_freetable,
                            );
                            unset($colors[$key]);
                            if (!isset($options['formatastable'])
                                || (isset($options['formatastable']) && $options['formatastable'] == true)) {
                                $resultTemp[$field['rank']]['content'] .= "</tr>";
                            }
                        }
                    }
                } else {
                    //all fields
                    self::getContentWithField(
                        $parent_fields,
                        $fields_id,
                        $field,
                        $resultTemp,
                        $parent_fields_id,
                        false,
                        $options['formatastable'],
                        $langTech,
                        '',
                        $have_freetable,
                    );

                    if (!isset($options['formatastable'])
                        || (isset($options['formatastable']) && $options['formatastable'] == true)) {
                        $resultTemp[$field['rank']]['content'] .= "</tr>";
                    }
                }
            }
            foreach ($resultTemp as $blockId => $tab) {
                if ($tab['display'] == true) {
                    $result['content'] .= $tab['content'];
                }
            }
            if (!isset($options['formatastable'])
                || (isset($options['formatastable']) && $options['formatastable'] == true)) {
                $result['content'] .= "</table>";
            }
        }
        return $result;
    }

    /**
     * Format fields to display on ticket content
     *
     * @param $parent_fields
     * @param $fields_id
     * @param $field
     * @param $result
     * @param $parent_fields_id
     * @param $return_value
     */
    public static function getContentWithField(
        $parent_fields,
        $fields_id,
        $field,
        &$result,
        &$parent_fields_id,
        $return_value = false,
        $formatAsTable = true,
        $lang = '',
        $color = '',
        $is_order = false
    ) {
        global $PLUGIN_HOOKS;

        $metafield = Field::getCachedField((int) $field["id"]);
        if ($metafield !== null) {
            $params = Field::getAllParamsFromField($metafield);
        }
        $field = array_merge($field, $params);

        // $color is the suffix of a "<field id>#<colour>" array key, and the only
        // code that ever built such a key is commented out above: in practice the
        // suffix comes from the posted field list, i.e. from the client, and lands
        // straight inside a style attribute below. Only a hexadecimal code or a
        // bare CSS colour name gets through -- the shapes the feature produces
        // (#orange, #green, #red); anything else falls back to the default styling.
        if ($color != "" && !preg_match('/^(?:#[0-9A-Fa-f]{3,8}|[A-Za-z]{3,20})$/', (string) $color)) {
            $color = "";
        }
        // Inline CSS of the title cell; the ticket content templates set the class themselves.
        $styles = [];
        if ($color != "") {
            $styles[] = "color:$color";
        }
        // The order follow-up layout lets the title cell take its natural width
        $is_order_layout = false;
        if (Plugin::isPluginActive('orderfollowup')) {
            $ordermaterialmeta = new OrderMetademand();
            $is_order_layout = $ordermaterialmeta->getFromDBByCrit(
                ['plugin_metademands_metademands_id' => $field['plugin_metademands_metademands_id']],
            );
        }
        if (!$is_order_layout) {
            $styles[] = 'width: 40%';
        }
        $title_style = $styles === [] ? '' : implode(';', $styles) . ';';

        // Plain text, stored unescaped by GLPI 10+. Every displayFieldItems() implementation
        // concatenates it into markup and escapes it at that sink rather than here, because
        // Radio::getFieldValue() hands $label straight back to the $return_value callers, which
        // render it through Twig and would display the entities.
        if (empty($label = Field::displayField($field['id'], 'name', $lang))) {
            $label = $field['name'];
        }

        //use plugin fields types
        $types = [];
        if (isset($PLUGIN_HOOKS['metademands'])) {
            foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                $new_fields = Field::getPluginFieldItemsType($plug);
                if (Plugin::isPluginActive($plug) && is_array($new_fields)) {
                    if (in_array($field['type'], array_keys($new_fields))) {
                        $types[] = $new_fields[$field['type']];
                    }
                }
            }
        }

        if ((!empty($field['value']) || $field['value'] == "0")
            && $field['value'] != 'NULL'
            || $field['type'] == 'title'
            || $field['type'] == 'title-block'
            || $field['type'] == 'informations'
            || $field['type'] == 'radio'
            || $field['type'] == 'signature'
            || $field['type'] == 'basket'
            || $field['type'] == 'freetable'
            || in_array($field['type'], $types)) {

            $class = Field::getClassFromType($field['type']);

            switch ($field['type']) {
                case 'title':
                case 'title-block':
                    $class::displayFieldItems(
                        $result,
                        $formatAsTable,
                        $title_style,
                        $label,
                        $field,
                        $return_value,
                        $lang,
                        $is_order,
                    );
                    break;
                case 'dropdown_object':
                case 'dropdown_ldap':
                case 'dropdown':
                    if ($field['value'] != 0) {
                        if ($return_value == true) {
                            return $class::getFieldValue($field);
                        } else {
                            $class::displayFieldItems(
                                $result,
                                $formatAsTable,
                                $title_style,
                                $label,
                                $field,
                                $return_value,
                                $lang,
                                $is_order,
                            );
                        }
                    }
                    break;
                case 'dropdown_multiple':
                case 'checkbox':
                case 'dropdown_meta':
                    if ($return_value == true) {
                        return $class::getFieldValue($field, $lang);
                    } else {
                        $class::displayFieldItems(
                            $result,
                            $formatAsTable,
                            $title_style,
                            $label,
                            $field,
                            $return_value,
                            $lang,
                            $is_order,
                        );
                    }
                    break;
                case 'radio':
                    if ($return_value == true) {
                        return $class::getFieldValue($field, $label, $lang);
                    } else {
                        $class::displayFieldItems(
                            $result,
                            $formatAsTable,
                            $title_style,
                            $label,
                            $field,
                            $return_value,
                            $lang,
                            $is_order,
                        );
                    }
                    break;
                case 'textarea':
                case 'text':
                case 'tel':
                case 'email':
                case 'url':
                case 'date':
                case 'time':
                case 'datetime':
                case 'date_interval':
                case 'datetime_interval':
                case 'number':
                case 'range':
                case 'freetable':
                case 'yesno':
                case 'basket':
                case 'signature':
                case 'link':
                    if ($return_value == true) {
                        return $class::getFieldValue($field);
                    } else {
                        $class::displayFieldItems(
                            $result,
                            $formatAsTable,
                            $title_style,
                            $label,
                            $field,
                            $return_value,
                            $lang,
                            $is_order,
                        );
                    }

                    break;
                case 'parent_field':
                    $metademand_field = new Field();
                    if (isset($field['parent_field_id']) && $metademand_field->getFromDB($field['parent_field_id'])) {
                        $parent_field = $field;
                        $custom_values = FieldParameter::_unserialize(
                            $metademand_field->fields['custom_values'],
                        );
                        foreach ($custom_values as $k => $val) {
                            if (!empty(
                                $ret = Field::displayField(
                                    $field["parent_field_id"],
                                    "custom" . $k,
                                    $lang,
                                )
                            )) {
                                $custom_values[$k] = $ret;
                            }
                        }
                        $parent_field['custom_values'] = $custom_values;
                        $parent_field['type'] = $metademand_field->fields['type'];
                        $parent_field['item'] = $metademand_field->fields['item'];

                        self::getContentWithField(
                            $parent_fields,
                            $fields_id,
                            $parent_field,
                            $result,
                            $parent_fields_id,
                            false,
                            false,
                            $lang,
                            $is_order,
                        );
                    }

                    break;
                default:

                    if (isset($PLUGIN_HOOKS['metademands'])) {
                        foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                            if ($return_value == true) {
                                return $field['value'];
                            } else {
                                $result[$field['rank']]['display'] = true;
                                // Third-party field types still receive the legacy attribute fragment
                                $content = self::displayPluginFieldItems(
                                    $plug,
                                    $formatAsTable,
                                    "class='title'" . ($title_style !== '' ? " style='$title_style'" : ''),
                                    $label,
                                    $field,
                                );
                                $result[$field['rank']]['content'] .= $content;
                            }
                        }
                    }

                    break;
            }
        }
        $parent_fields_id = $fields_id;
    }

    /**
     * Load fields from plugins
     *
     * @param $plug
     */
    public static function displayPluginFieldItems($plug, $formatAsTable, $style_title, $label, $field)
    {
        global $PLUGIN_HOOKS;

        $dbu = new DbUtils();
        if (isset($PLUGIN_HOOKS['metademands'][$plug])) {
            $pluginclasses = $PLUGIN_HOOKS['metademands'][$plug];

            foreach ($pluginclasses as $pluginclass) {
                if (!class_exists($pluginclass)) {
                    continue;
                }
                $form[$pluginclass] = [];
                $item = $dbu->getItemForItemtype($pluginclass);
                if ($item && is_callable([$item, 'displayFieldItems'])) {
                    return $item->displayFieldItems($formatAsTable, $style_title, $label, $field);
                }
            }
        }
        return false;
    }

    /**
     * @param $metademands_id
     * @param $itilcategory
     * @param $values
     * @param $users_id_requester
     *
     * @return array
     */
    public static function formatTicketFields(
        $metademands_id,
        $itilcategory,
        $values,
        $users_id_requester,
        $entities_id
    ) {
        $inputs = [];
        $ticket_field = new TicketField();
        $parent_ticketfields = $ticket_field->find(['plugin_metademands_metademands_id' => $metademands_id]);

        $meta = new Metademand();
        $meta->getFromDB($metademands_id);
        $object = $meta->fields['object_to_create'];

        $obj = new $object();

        $tt = $obj->getITILTemplateToUse(0, $meta->fields["type"], $itilcategory, $meta->fields['entities_id']);

        if (count($parent_ticketfields)) {
            $allowed_fields = $tt->getAllowedFields(true, true);
            foreach ($parent_ticketfields as $value) {
                if (isset($allowed_fields[$value['num']])
                    && (!in_array($allowed_fields[$value['num']], TicketField::$used_fields))) {
                    $value['item'] = $allowed_fields[$value['num']];

                    //Title of father ticket
                    if ($value['item'] == 'name'
                        || $value['item'] == 'impactcontent'
                        || $value['item'] == 'controlistcontent'
                        || $value['item'] == 'rolloutplancontent'
                        || $value['item'] == 'backoutplancontent'
                        || $value['item'] == 'checklistcontent') {
                        $value['value'] = self::resolvePlaceholders(
                            $value['value'],
                            $values,
                            $users_id_requester,
                            (int) $entities_id,
                        );

                        $inputs[$value['item']] = self::$PARENT_PREFIX . $value['value'];
                    } else {
                        if ($value['item'] == '_tasktemplates_id') {
                            $inputs[$value['item']] = array_merge(
                                $inputs[$value['item']] ?? [],
                                [json_decode($value['value'], true)],
                            );
                        } else {
                            $inputs[$value['item']] = json_decode($value['value'], true);
                        }
                    }
                }
            }
        }
        if (isset($inputs['_tasktemplates_id']) && is_array($inputs['_tasktemplates_id'])) {
            foreach ($inputs['_tasktemplates_id'] as $id => $valueTT) {
                if (is_null($valueTT)) {
                    unset($inputs['_tasktemplates_id'][$id]);
                }
            }
        }
        return $inputs;
    }

    /**
     * Hold the child tickets of the values whose option designates a validator field
     * (FieldOption.validation_fields_ids): they are not created with the others but kept by
     * FieldValidation, which requests the validation of the user chosen in that field on the
     * parent ticket and creates or drops them on its answer.
     *
     * Only the tasks of the level being created are held, with their sub-tasks: those are
     * only created once their parent child ticket is solved, so they follow it.
     *
     * When no validator can be determined, or the validation cannot be requested, the tasks
     * are kept in the list and created at once, as without this option.
     *
     * Called where the children are actually created: on submission (addObjects()), or once
     * the metademand is validated when it asks for it (MetademandValidation::validateMeta()).
     *
     * @param int   $metademands_id      metademand given to createSonsTickets()
     * @param int   $form_metademands_id metademand of the form holding the field options
     * @param int   $parent_tickets_id   parent ticket
     * @param array $tasks               tasks to create, as given to createSonsTickets()
     * @param int   $tasklevel           level of the tasks being created
     * @param array $form                fields of the form, by id
     * @param array $values              posted values of the fields, by field id
     * @param array $parent_fields       parent fields, as given to createSonsTickets()
     * @param array $input_field         values of the "fields" plugin for the children
     * @param array $input_field_main    values of the "fields" plugin for the children
     * @param bool  $as_tasks            the children are tasks of the parent ticket, as chosen by
     *                                   the validator of the metademand (MetademandValidation)
     *
     * @return array the tasks to create now
     */
    public static function holdTasksForFieldValidation(
        int $metademands_id,
        int $form_metademands_id,
        int $parent_tickets_id,
        array $tasks,
        int $tasklevel,
        array $form,
        array $values,
        array $parent_fields,
        array $input_field,
        array $input_field_main,
        bool $as_tasks = false,
    ): array {
        if ($tasks === []) {
            return $tasks;
        }

        $held_fields = FieldValidation::getHeldTaskFields($form_metademands_id, $parent_tickets_id);
        if ($held_fields === []) {
            return $tasks;
        }

        // Tasks of the level being created, skipped by createSonsTickets() when hidden
        $hidden  = $_SESSION['metademands_hide'] ?? [];
        $held_of = [];
        foreach ($tasks as $task) {
            $tasks_id = (int) $task['tasks_id'];
            if ((int) $task['level'] === $tasklevel
                && isset($held_fields[$tasks_id])
                && !in_array($task['tickettasks_id'], $hidden)) {
                $held_of[$tasks_id] = $held_fields[$tasks_id];
            }
        }
        if ($held_of === []) {
            return $tasks;
        }

        // Their sub-tasks, of any level
        do {
            $added = false;
            foreach ($tasks as $task) {
                $tasks_id  = (int) $task['tasks_id'];
                $parent_id = (int) ($task['parent_task'] ?? 0);
                if (!isset($held_of[$tasks_id]) && $parent_id > 0 && isset($held_of[$parent_id])) {
                    $held_of[$tasks_id] = $held_of[$parent_id];
                    $added = true;
                }
            }
        } while ($added);

        // One hold per set of validator fields, all of their users validating
        $groups = [];
        foreach ($tasks as $key => $task) {
            $tasks_id = (int) $task['tasks_id'];
            if (isset($held_of[$tasks_id])) {
                $groups[implode(',', $held_of[$tasks_id])][$key] = $task;
            }
        }

        foreach ($groups as $validation_fields_ids => $group_tasks) {
            // The values already submitted: their read-only presets were kept by addObjects() (stored as such
            // in Ticket_Field), not recomputed for whoever creates the children (the validator of the meta-demand)
            $validators = self::getAcceptedValidators(
                explode(',', (string) $validation_fields_ids),
                $values,
                $form,
                false,
            );

            // Never created before their validation: without any validator accepted (the
            // submitter decides that one), or when it cannot be requested, they are left out
            // and the parent ticket says so (FieldValidation::checkSubmittedValidators()
            // refuses such a submission beforehand)
            if ($validators === []
                || !FieldValidation::hold(
                    $parent_tickets_id,
                    $metademands_id,
                    $validators,
                    $group_tasks,
                    $parent_fields,
                    $tasklevel,
                    $input_field,
                    $input_field_main,
                    $as_tasks,
                )) {
                FieldValidation::recordNotCreated($parent_tickets_id, $group_tasks);
                Session::addMessageAfterRedirect(
                    __('The validation of some child tickets could not be requested: they have not been created.', 'metademands'),
                    false,
                    ERROR,
                );
            }

            $tasks = array_diff_key($tasks, $group_tasks);
        }

        return $tasks;
    }

    /**
     * Validators chosen in validator fields: actors of the ticket chosen by the submitter, with
     * the same revalidation as the approver of the parent ticket (used_by_ticket 59), the users
     * the pickers offered (filterActorValues()). A multiple user field gives several of them;
     * one user in two fields validates once.
     *
     * @param array<int|string> $validation_fields_ids
     * @param array<mixed>      $values                posted values, by field id
     * @param array<mixed>      $form                  fields of the form, by id
     * @param bool              $with_presets          the values are posted by the submitter: a read-only field
     *                                                 preset by the server holds that preset, never the submitter
     *                                                 himself as validator. Not for the values already submitted
     *                                                 (addObjects() kept the presets, Ticket_Field stores them),
     *                                                 nor for the locked fields of a step by step request.
     *
     * @return list<int>
     */
    public static function getAcceptedValidators(
        array $validation_fields_ids,
        array $values,
        array $form = [],
        bool $with_presets = true,
    ): array {
        $validators = [];
        foreach (array_map('intval', $validation_fields_ids) as $validation_fields_id) {
            $field_params = $form[$validation_fields_id] ?? [];
            $field        = Field::getCachedField($validation_fields_id);
            if ($field !== null) {
                $field_params = array_merge($field_params, Field::getAllParamsFromField($field));
            }
            // "Only users of my groups" is the one of who filled the field, not of whoever creates the children
            if (!$with_presets && is_array($field_params['custom_values'] ?? null)) {
                $field_params['custom_values']['user_group'] = 0;
            }
            $posted = $values[$validation_fields_id] ?? 0;
            if ($with_presets && self::isReadonlyPreset($field_params)) {
                // The preset of the server, whatever the browser posts; the submitter does not validate his own
                // demand through his supervisor's field. Not chosen in a list: "only users of my groups" is left
                // aside, as filterOfferedValue() keeps the supervisors.
                $posted = self::filterReadonlyPreset($field_params, $posted, $values);
                if (is_array($field_params['custom_values'] ?? null)) {
                    $field_params['custom_values']['user_group'] = 0;
                }
                $posted = array_values(array_diff(
                    array_map('intval', is_array($posted) ? $posted : [$posted]),
                    (int) ($field_params['default_use_id_requester'] ?? 0) === 1 ? [] : [(int) Session::getLoginUserID()],
                ));
                if ($posted === [] || $posted === [0]) {
                    continue;
                }
            }
            $validators = array_merge($validators, self::filterActorValues(
                $posted,
                User::class,
                $field_params,
            ));
        }

        return array_values(array_unique($validators));
    }

    /**
     * Whether a field is a read-only user field the server presets with the submitter (default_use_id_requester) or
     * his supervisor (default_use_id_requester_supervisor): the browser only disables its widget and posts a hidden
     * input (Fields\Dropdownobject::showWizardField())
     *
     * @param array<string, mixed> $field definition of the field with its parameters
     */
    public static function isReadonlyPreset(array $field): bool
    {
        return ($field['type'] ?? '') === 'dropdown_object'
            && ($field['item'] ?? '') === User::class
            && (int) ($field['readonly'] ?? 0) === 1
            && ((int) ($field['default_use_id_requester'] ?? 0) === 1
                || (int) ($field['default_use_id_requester_supervisor'] ?? 0) === 1);
    }

    /**
     * The value of a read-only user field the server presets (isReadonlyPreset()): one of the values the wizard fills
     * it with, kept as posted - the submitter, his supervisor, the supervisor of the user of its linked field
     * (ajax/umanagerUpdate.php) -, or else what the server presets (getReadonlyPresetValue()): another user posted, a
     * value saved for somebody else (a public model, a draft before the supervisor changed). Any other field: as
     * posted.
     *
     * @param array<string, mixed>     $field  definition of the field with its parameters
     * @param mixed                    $value  posted value
     * @param array<int|string, mixed> $values posted values, by field id (linked user field)
     *
     * @return mixed
     */
    public static function filterReadonlyPreset(array $field, $value, array $values)
    {
        if (!self::isReadonlyPreset($field)) {
            return $value;
        }

        $presets = (int) ($field['default_use_id_requester'] ?? 0) === 1 ? [(int) Session::getLoginUserID()] : [];
        if ((int) ($field['default_use_id_requester_supervisor'] ?? 0) === 1) {
            $presets = array_merge($presets, self::getPresetSupervisors($field, $values));
        }
        $kept = array_values(array_intersect(
            array_map('intval', array_filter(is_array($value) ? $value : [$value], 'is_scalar')),
            array_filter($presets, static fn(int $id) => $id > 0),
        ));
        if ($kept !== []) {
            return is_array($value) ? $kept : $kept[0];
        }

        $preset = self::getReadonlyPresetValue($field, $values);
        if (is_array($value)) {
            return $preset > 0 ? [$preset] : [];
        }

        return $preset > 0 ? $preset : '';
    }

    /**
     * The value the server presets in a read-only user field (isReadonlyPreset()), as the wizard fills it: the
     * submitter (default_use_id_requester), else the supervisor of the user of its linked field when the submitter
     * may designate that user (ajax/umanagerUpdate.php), else his own (default_use_id_requester_supervisor)
     *
     * @param array<string, mixed>     $field  definition of the field with its parameters
     * @param array<int|string, mixed> $values posted values, by field id (linked user field)
     *
     * @return int 0 when there is none
     */
    public static function getReadonlyPresetValue(array $field, array $values): int
    {
        if ((int) ($field['default_use_id_requester'] ?? 0) === 1) {
            return (int) Session::getLoginUserID();
        }
        if ((int) ($field['default_use_id_requester_supervisor'] ?? 0) !== 1) {
            return 0;
        }

        $user            = new User();
        $link_to_user    = (int) ($field['link_to_user'] ?? 0);
        $linked_users_id = $link_to_user > 0 && is_scalar($values[$link_to_user] ?? null)
            ? (int) $values[$link_to_user]
            : 0;
        if ($linked_users_id > 0
            && Config::canCurrentUserViewRequester($linked_users_id, $link_to_user)
            && $user->getFromDB($linked_users_id)) {
            return (int) $user->fields['users_id_supervisor'];
        }

        return $user->getFromDB((int) Session::getLoginUserID()) ? (int) $user->fields['users_id_supervisor'] : 0;
    }

    /**
     * The supervisors a user field preselects (default_use_id_requester_supervisor): the one of
     * the submitter, the one of the user of its linked field (the submitter himself when he fills
     * the form for one of his team)
     *
     * @param array<string, mixed>     $field_params
     * @param array<int|string, mixed> $values posted values, by field id
     *
     * @return list<int>
     */
    private static function getPresetSupervisors(array $field_params, array $values): array
    {
        $supervisors = [];
        $user        = new User();
        if ($user->getFromDB((int) Session::getLoginUserID())) {
            $supervisors[] = (int) $user->fields['users_id_supervisor'];
        }
        $link_to_user    = (int) ($field_params['link_to_user'] ?? 0);
        $linked_users_id = $link_to_user > 0 && is_scalar($values[$link_to_user] ?? null)
            ? (int) $values[$link_to_user]
            : 0;
        if ($linked_users_id > 0
            && Config::canCurrentUserViewRequester($linked_users_id, $link_to_user)
            && $user->getFromDB($linked_users_id)) {
            $supervisors[] = (int) $user->fields['users_id_supervisor'];
        }

        return array_values(array_filter($supervisors, static fn(int $id) => $id > 0));
    }

    /**
     * @param array $tickettasks_data
     * @param       $parent_tickets_id
     * @param int $tasklevel
     * @param       $parent_fields
     * @param       $ancestor_tickets_id
     *
     * @return bool
     * @throws \GlpitestSQLError
     */
    public static function createSonsTickets(
        $metademands_id,
        $parent_tickets_id,
        $parent_fields,
        $ancestor_tickets_id,
        $tickettasks_data = [],
        $tasklevel = 1,
        $inputField = [],
        $inputFieldMain = []
    ) {
        $meta = new Metademand();
        $meta->getFromDB($metademands_id);

        $ticket_ticket = new Ticket_Ticket();
        $ticket_task = new Ticket_Task();
        $task = new Task();
        $ticket = new \Ticket();
        $KO = [];
        $ticketParent = new \Ticket();
        if ($ticketParent->getFromDB($parent_tickets_id)) {
            if (isset($meta->fields['initial_requester_childs_tickets'])
                && $meta->fields['initial_requester_childs_tickets'] == 1) {
                $users = $ticketParent->getUsers(CommonITILActor::REQUESTER);
                if (count($users) > 0) {
                    $parent_fields['_users_id_requester'] = [];
                    foreach ($users as $user) {
                        $parent_fields['_users_id_requester'][] = $user['users_id'];
                        $parent_fields['_actors']['requester'][] = ['itemtype'          => 'User',
                            'items_id'          => $user['users_id'],
                            'use_notification'  => "1",
                            'alternative_email' => ""];
                    }
                }
                $users = $ticketParent->getUsers(CommonITILActor::OBSERVER);
                if (count($users) > 0) {
                    $parent_fields['_users_id_observer'] = [];
                    foreach ($users as $user) {
                        $parent_fields['_users_id_observer'][] = $user['users_id'];
                        $parent_fields['_actors']['observer'][] = ['itemtype'          => 'User',
                            'items_id'          => $user['users_id'],
                            'use_notification'  => "1",
                            'alternative_email' => ""];
                    }
                }
            }
            foreach ($tickettasks_data as $son_ticket_data) {
                if ($son_ticket_data['level'] == $tasklevel) {
                    if (isset($_SESSION['metademands_hide'])
                        && in_array($son_ticket_data['tickettasks_id'], $_SESSION['metademands_hide'])) {
                        continue;
                    }
                    // Skip ticket creation if not allowed by metademand form
                    if (!Ticket_Field::checkTicketCreation(
                        $son_ticket_data['tasks_id'],
                        $ancestor_tickets_id,
                    )) {
                        continue;
                    }

                    $tt = $ticket->getITILTemplateToUse(
                        0,
                        $ticketParent->fields['type'],
                        $son_ticket_data['itilcategories_id'],
                        $ticketParent->fields['entities_id'],
                    );
                    $predefined_fields = $tt->predefined;

                    unset($predefined_fields['content']);
                    $son_ticket_data = array_merge($son_ticket_data, $predefined_fields);

                    // Field format for ticket
                    foreach ($son_ticket_data as $field => $value) {
                        if (strstr($field, 'groups_id_')
                            || strstr($field, 'users_id_')) {
                            $son_ticket_data['_' . $field] = $son_ticket_data[$field];
                        }
                    }
                    foreach ($parent_fields as $field => $value) {
                        if (strstr($field, 'groups_id_')
                            || strstr($field, 'users_id_')) {
                            $parent_fields['_' . $field] = $parent_fields[$field];
                        }
                    }

                    if (!isset($meta->fields['id'])) {
                        $ticket_meta = new Ticket_Metademand();
                        $ticket_meta->getFromDBByCrit(['tickets_id' => $ancestor_tickets_id]);
                        $meta = new Metademand();
                        $meta->getFromDB($ticket_meta->fields['plugin_metademands_metademands_id']);
                    }

                    $values_form = [];
                    $ticket_field = new Ticket_Field();
                    $fields = $ticket_field->find(['tickets_id' => $ancestor_tickets_id]);

                    foreach ($fields as $f) {
                        $values_form[$f['plugin_metademands_fields_id']] = json_decode($f['value'], true);
                        if ($values_form[$f['plugin_metademands_fields_id']] === null) {
                            $values_form[$f['plugin_metademands_fields_id']] = $f['value'];
                        }
                        if (!empty($f['value2'])) {
                            $values_form[$f['plugin_metademands_fields_id'] . '-2'] = json_decode($f['value2'], true);
                            if ($values_form[$f['plugin_metademands_fields_id'] . '-2'] === null) {
                                $values_form[$f['plugin_metademands_fields_id'] . '-2'] = $f['value2'];
                            }
                        }
                    }
                    $metademands_data = self::constructMetademands($meta->getID());

                    // Reset on each son ticket : without it a task configured without block
                    // selection would inherit the content computed for the previous task.
                    $parent_fields_content = ['content' => ''];

                    $son_ticket_data['users_id_recipient'] = $parent_fields['users_id_recipient'] ?? 0;

                    if (!$son_ticket_data['_users_id_requester']
                        && isset($meta->fields['initial_requester_childs_tickets'])
                        && $meta->fields['initial_requester_childs_tickets'] == 1) {
                        $son_ticket_data['_users_id_requester'] = $parent_fields['_users_id_requester'] ?? 0;
                        $son_ticket_data['_users_id_observer'] = $parent_fields['_users_id_observer'] ?? 0;
                        //                        $son_ticket_data['_actors'] = isset($parent_fields['_actors']) ? $parent_fields['_actors'] : 0;
                    }

                    if (count($metademands_data)) {
                        //copy for use it after
                        $values = $values_form;
                        foreach ($metademands_data as $form_step => $data) {
                            foreach ($data as $form_metademands_id => $line) {
                                $list_fields = $line['form'];
                                $searchOption = Search::getOptions('Ticket');
                                if ($task->getFromDB($son_ticket_data['tasks_id'])) {
                                    if (isset($task->fields['useBlock']) && $task->fields['useBlock'] == 1) {
                                        $blocks = json_decode($task->fields["block_use"], true);
                                        if (!empty($blocks)) {
                                            // Filter a copy : $line['form'] and $values_form are reused for
                                            // the other tasks, filtering them in place would strip the blocks
                                            // of the tasks processed afterwards.
                                            $task_form   = self::filterFormOnBlocks($line['form'], $blocks);
                                            $task_values = $values_form;
                                            foreach ($line['form'] as $i => $l) {
                                                if (!isset($task_form[$i])) {
                                                    unset($task_values[$i]);
                                                }
                                            }
                                            $parent_fields_content = self::formatFields(
                                                $task_form,
                                                $meta->getID(),
                                                [$task_values],
                                                ['formatastable' => $task->fields['formatastable']],
                                            );
                                        } else {
                                            $parent_fields_content['content'] = $parent_fields['content'];
                                        }
                                    }

                                    foreach ($list_fields as $id => $fields_values) {
                                        $params = [];
                                        $field = Field::getCachedField((int) $id);
                                        if ($field !== null) {
                                            $params = Field::getAllParamsFromField($field);
                                        }
                                        // Stored answers (Ticket_Field), judged for their submitter: not "only
                                        // users of my groups" of whoever creates the children (a technician
                                        // solving a son, a validator)
                                        if (is_array($params['custom_values'] ?? null)) {
                                            $params['custom_values']['user_group'] = 0;
                                        }

                                        if ($params['used_by_ticket'] > 0 && $params['used_by_child'] == 1) {
                                            if (isset($values[$id])) {
                                                $name = $searchOption[$params['used_by_ticket']]['linkfield'];

                                                // Same mapping as the parent ticket above, so the same
                                                // revalidation applies: this duplicated block is exactly
                                                // where a divergence would reopen the hole.
                                                if ($values[$id] > 0 && $params['used_by_ticket'] == 4) {
                                                    $name = "_users_id_requester";
                                                    self::appendActorValues(
                                                        $son_ticket_data,
                                                        $name,
                                                        self::filterRequesterValues($values[$id], $params),
                                                        User::class,
                                                    );
                                                }
                                                if ($params['used_by_ticket'] == 71) {
                                                    $name = "_groups_id_requester";
                                                    self::appendActorValues($son_ticket_data, $name, $values[$id], \Group::class);
                                                }
                                                if ($params['used_by_ticket'] == 66) {
                                                    $name = "_users_id_observer";
                                                    self::appendActorValues($son_ticket_data, $name, $values[$id], User::class, $params);
                                                }
                                                if ($params['used_by_ticket'] == 65) {
                                                    $name = "_groups_id_observer";
                                                    self::appendActorValues($son_ticket_data, $name, $values[$id], \Group::class);
                                                }
                                                if ($params['used_by_ticket'] != 4
                                                    && $params['used_by_ticket'] != 71
                                                    && $params['used_by_ticket'] != 66
                                                    && $params['used_by_ticket'] != 65
                                                    // Linked tickets: links of the parent ticket only
                                                    && $params['used_by_ticket'] != self::LINKED_TICKETS_OPTION) {
                                                    $projected = self::filterProjectedValue($name, $values[$id]);
                                                    if ($projected !== null) {
                                                        $son_ticket_data[$name] = $projected;
                                                    }
                                                }
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    }

                    // Add son ticket
                    //                $son_ticket_data['_disablenotif']      = true;
                    $son_ticket_data['name'] = self::$SON_PREFIX . $son_ticket_data['tickettasks_name'];
                    $son_ticket_data['type'] = $parent_fields['type'];

                    $son_ticket_data['requesttypes_id'] = $parent_fields['requesttypes_id'];
                    $son_ticket_data['_auto_import'] = 1;
                    $son_ticket_data['status'] = \Ticket::INCOMING;
                    if (isset($parent_fields['locations_id'])) {
                        $son_ticket_data['locations_id'] = $parent_fields['locations_id'];
                    }
                    if (isset($parent_fields['urgency'])) {
                        $son_ticket_data['urgency'] = $parent_fields['urgency'];
                    }
                    if (isset($parent_fields['impact'])) {
                        $son_ticket_data['impact'] = $parent_fields['impact'];
                    }
                    if (isset($parent_fields['priority'])) {
                        $son_ticket_data['priority'] = $parent_fields['priority'];
                    }

                    $content = '';
                    $config = new Config();
                    $config->getFromDB(1);

                    // formatastable only drives the presentation : the configured blocks
                    // must be reported on the son ticket in both cases.
                    $format_as_table = isset($task->fields['formatastable'])
                        && $task->fields['formatastable'] == true;

                    if (!empty($son_ticket_data['content'])) {
                        $content .= self::renderContentSection(
                            __('Child Ticket', 'metademands'),
                            $son_ticket_data['content'],
                            $format_as_table,
                        );
                    }

                    if ($config->getField('childs_parent_content') == 1
                        && !empty($parent_fields_content['content'])) {
                        $content .= self::renderContentSection(
                            _n('Parent tickets', 'Parent tickets', 1, 'metademands'),
                            $parent_fields_content['content'],
                            $format_as_table,
                        );
                    }

                    $son_ticket_data['content'] = $content;

                    if (isset($meta->fields['initial_requester_childs_tickets'])
                        && $meta->fields['initial_requester_childs_tickets'] == 0) {
                        if (isset($parent_fields['_groups_id_assign'])) {
                            //affect by default precedent group
                            $son_ticket_data['_groups_id_requester'] = $parent_fields['_groups_id_assign'];
                        }
                    }
                    $son_ticket_data = self::mergeFields($son_ticket_data, $inputFieldMain);

                    if (!isset($son_ticket_data['users_id_recipient']) || empty($son_ticket_data['users_id_recipient'])) {
                        $son_ticket_data['users_id_recipient'] = Session::getLoginUserID();
                    }
                    if (!isset($son_ticket_data['locations_id']) || empty($son_ticket_data['locations_id'])) {
                        $son_ticket_data['locations_id'] = 0;
                    }
                    $ticket = new \Ticket();
                    // check if son ticket already exists in case we come from an update of the parent ticket
                    if ($ticket_task->getFromDBByCrit([
                        'parent_tickets_id' => $parent_tickets_id,
                        'level' => $son_ticket_data['level'],
                        'plugin_metademands_tasks_id' => $son_ticket_data['tasks_id'],
                    ])) {
                        $ticket->update($son_ticket_data + ['id' => $ticket_task->fields['tickets_id']]);
                    } elseif ($son_tickets_id = $ticket->add($son_ticket_data)) {
                        $ticket_metademand = new Ticket_Metademand();
                        if (!$ticket_metademand->getFromDBByCrit([
                            'tickets_id' => $son_tickets_id,
                            'parent_tickets_id' => $parent_tickets_id,
                            'plugin_metademands_metademands_id' => $meta->getID(),
                        ])) {
                            $ticket_metademand->add([
                                'tickets_id' => $son_tickets_id,
                                'parent_tickets_id' => $parent_tickets_id,
                                'plugin_metademands_metademands_id' => $meta->getID(),
                                'status' => Ticket_Metademand::RUNNING,
                            ]);
                        }

                        if (Plugin::isPluginActive('fields')) {
                            $cleaninput = [];
                            foreach ($inputField as $c_id => $c_vals) {
                                foreach ($c_vals as $c_name => $c_val) {
                                    if (!empty($c_val)) {
                                        $cleaninput[$c_id][$c_name] = $c_val;
                                    }
                                }
                            }
                            foreach ($cleaninput as $containers_id => $vals) {

                                $container = new PluginFieldsContainer();
                                $vals['plugin_fields_containers_id'] = $containers_id;
                                $vals['itemtype'] = "Ticket";
                                $vals['items_id'] = $son_tickets_id;
                                $container->updateFieldsValues($vals, "Ticket", false);
                            }
                        }
                        // Add son link to parent
                        $ticket_ticket->add([
                            'tickets_id_1' => $parent_tickets_id,
                            'tickets_id_2' => $son_tickets_id,
                            'link' => Ticket_Ticket::PARENT_OF,
                        ]);

                        // task - ticket relation
                        $ticket_task->add([
                            'tickets_id' => $son_tickets_id,
                            'parent_tickets_id' => $parent_tickets_id,
                            'level' => $son_ticket_data['level'],
                            'plugin_metademands_tasks_id' => $son_ticket_data['tasks_id'],
                        ]);
                    } else {
                        $KO[] = 1;
                    }
                } else {
                    if (isset($_SESSION['metademands_hide'])
                        && in_array($son_ticket_data['tickettasks_id'], $_SESSION['metademands_hide'])) {
                        continue;
                    }
                    // task - ticket relation for next tickets
                    if (!Ticket_Field::checkTicketCreation(
                        $son_ticket_data['tasks_id'],
                        $parent_tickets_id,
                    )) {
                        continue;
                    }
                    // TODO  check use of this if
                    if ($ticket_task->find([
                        'parent_tickets_id' => $parent_tickets_id,
                        'level' => $son_ticket_data['level'],
                        'plugin_metademands_tasks_id' => $son_ticket_data['tasks_id'],
                    ])) {
                        $ticket->update($son_ticket_data + ['id' => $ticket_task->fields['tickets_id']]);
                    } else {
                        $ticket_task->add([
                            'tickets_id' => 0,
                            'parent_tickets_id' => $parent_tickets_id,
                            'level' => $son_ticket_data['level'],
                            'plugin_metademands_tasks_id' => $son_ticket_data['tasks_id'],
                        ]);
                    }
                }
            }
        }
        if (count($KO)) {
            return false;
        }

        return true;
    }

    /**
     * @param $tickets_data
     *
     * @throws \GlpitestSQLError
     */
    public function addSonTickets($tickets_data, $ticket_metademand)
    {
        global $DB;

        $ticket_task = new Ticket_Task();
        $ticket = new \Ticket();
        $groups_tickets = new Group_Ticket();
        $users_tickets = new Ticket_User();

        // We can add task if one is not already present for ticket
        $search_ticket = $ticket_task->find(['parent_tickets_id' => $tickets_data['id']]);
        if (!count($search_ticket)) {
            $task = new Task();

            $iterator = $DB->request([
                'SELECT'    => [
                    'glpi_plugin_metademands_tickettasks.*',
                    'glpi_plugin_metademands_tasks.plugin_metademands_metademands_id',
                    'glpi_plugin_metademands_tasks.id AS tasks_id',
                    'glpi_plugin_metademands_tickets_tasks.level AS parent_level',
                ],
                'FROM'      => 'glpi_plugin_metademands_tickettasks',
                'LEFT JOIN'       => [
                    'glpi_plugin_metademands_tasks' => [
                        'ON' => [
                            'glpi_plugin_metademands_tasks' => 'id',
                            'glpi_plugin_metademands_tickettasks'          => 'plugin_metademands_tasks_id',
                        ],
                    ],
                    'glpi_plugin_metademands_tickets_tasks' => [
                        'ON' => [
                            'glpi_plugin_metademands_tasks' => 'id',
                            'glpi_plugin_metademands_tickets_tasks'          => 'plugin_metademands_tasks_id',
                        ],
                    ],
                ],
                'WHERE'     => [
                    'glpi_plugin_metademands_tickets_tasks.tickets_id'  => $tickets_data['id'],
                ],
            ]);

            if (count($iterator) > 0) {
                $values = [];
                $ticket_field = new Ticket_Field();
                $ticket_id = Ticket_Task::getFirstTicket($tickets_data['id']);
                $fields = $ticket_field->find(['tickets_id' => $ticket_id]);
                foreach ($fields as $f) {
                    $values['fields'][$f['plugin_metademands_fields_id']] = json_decode($f['value'], true);
                    if ($values['fields'][$f['plugin_metademands_fields_id']] === null) {
                        $values['fields'][$f['plugin_metademands_fields_id']] = $f['value'];
                    }
                }
                foreach ($iterator as $data) {
                    // If child task exists : son ticket creation
                    $child_tasks_data = $task->getChildrenForLevel($data['tasks_id'], $data['parent_level'] + 1);

                    if ($child_tasks_data) {
                        foreach ($child_tasks_data as $child_tasks_id) {
                            $tasks_data = $task->getTasks(
                                $data['plugin_metademands_metademands_id'],
                                ['condition' => ['glpi_plugin_metademands_tasks.id' => $child_tasks_id]],
                            );

                            // Get parent ticket data
                            $ticket->getFromDB($tickets_data['id']);

                            // Find parent metademand tickets_id and get its _groups_id_assign
                            $tickets_found = Ticket::getAncestorTickets($tickets_data['id'], true);
                            $parent_groups_tickets_data = $groups_tickets->find([
                                'tickets_id' => $tickets_found[0]['tickets_id'],
                                'type' => CommonITILActor::ASSIGN,
                            ]);

                            if (count($parent_groups_tickets_data)) {
                                $parent_groups_tickets_data = reset($parent_groups_tickets_data);
                                $ticket->fields['_groups_id_assign'] = $parent_groups_tickets_data['groups_id'];
                            }
                            $parent_groups_tickets_data = $users_tickets->find([
                                'tickets_id' => $tickets_found[0]['tickets_id'],
                                'type' => CommonITILActor::ASSIGN,
                            ]);
                            $requesters = $users_tickets->find([
                                'tickets_id' => $tickets_found[0]['tickets_id'],
                                'type' => CommonITILActor::REQUESTER,
                            ]);
                            if (!empty($requesters)) {
                                $requester = array_shift($requesters);
                                $parent_fields['_users_id_requester'] = $requester['users_id'];
                            } else {
                                $parent_fields['_users_id_requester'] = Session::getLoginUserID();
                            }

                            if (count($parent_groups_tickets_data)) {
                                $parent_groups_tickets_data = reset($parent_groups_tickets_data);
                                $ticket->fields['_users_id_assign'] = $parent_groups_tickets_data['users_id'];
                            }

                            $l = $tasks_data[$child_tasks_id];
                            $tasks_data[$child_tasks_id]['tickettasks_name'] = self::resolvePlaceholders(
                                $l['tickettasks_name'],
                                $values,
                                $parent_fields['_users_id_requester'],
                                (int) $_SESSION['glpiactive_entity'],
                            );

                            //replace #id# in content with the value
                            $tasks_data[$child_tasks_id]['content'] = self::resolvePlaceholders(
                                $l['content'],
                                $values,
                                $parent_fields['_users_id_requester'],
                                (int) $_SESSION['glpiactive_entity'],
                                true,
                                (int) ($l['formatastable'] ?? 1),
                            );
                            //childs sons
                            self::createSonsTickets(
                                $ticket_metademand->fields['plugin_metademands_metademands_id'],
                                $tickets_data['id'],
                                $ticket->fields,
                                $tickets_found[0]['tickets_id'],
                                $tasks_data,
                                $data['parent_level'] + 1,
                            );
                        }
                    }
                }
            } else {
                if (count($ticket_metademand->fields) > 0) {
                    $ticket_metademand->update([
                        'id' => $ticket_metademand->getID(),
                        'status' => Ticket_Metademand::CLOSED,
                    ]);
                }
            }
        }
    }

    /**
     * @param $ticket
     *
     * @return bool
     * @throws \GlpitestSQLError
     */
    public function showPluginForTicket($ticket)
    {
        if (!$this->canView()) {
            return false;
        }
        $tickets_id = $ticket->fields['id'];
        $is_central = Session::getCurrentInterface() == 'central';

        $tovalidate = 0;
        $metaValidation = new MetademandValidation();
        if ($metaValidation->getFromDBByCrit(['tickets_id' => $tickets_id])
            && ($metaValidation->fields['validate'] == MetademandValidation::TO_VALIDATE
                || $metaValidation->fields['validate'] == MetademandValidation::TO_VALIDATE_WITHOUTTASK)
            && Session::haveRight(Metademand::$rightname, READ)
            && $is_central) {
            $tovalidate = 1;

            $sons = json_decode($metaValidation->fields['tickets_to_create'], true);
            $sons_rows = [];
            if (is_array($sons)) {
                foreach ($sons as $son) {
                    if (!Ticket_Field::checkTicketCreation($son['tasks_id'], $tickets_id)) {
                        continue;
                    }

                    $is_metademand_task = !in_array($son['type'], [Task::TICKET_TYPE, Task::TASK_TYPE]);

                    $category = '';
                    if ($son['type'] == Task::TICKET_TYPE
                        && isset($son['itilcategories_id'])
                        && $son['itilcategories_id'] > 0) {
                        $category = Dropdown::getDropdownName("glpi_itilcategories", $son['itilcategories_id']);
                    }

                    $assigned = [];
                    if (!$is_metademand_task) {
                        if (isset($son['users_id_assign'])
                            && $son['users_id_assign'] > 0) {
                            $assigned[] = getUserName($son['users_id_assign'], 0, true);
                        }
                        if (isset($son['groups_id_assign'])
                            && $son['groups_id_assign'] > 0) {
                            $assigned[] = Dropdown::getDropdownName("glpi_groups", $son['groups_id_assign']);
                        }
                    }

                    $sons_rows[] = [
                        'name' => urldecode($son['tickettasks_name']),
                        'type_name' => Task::getTaskTypeName($son['type']),
                        'category' => $category,
                        'assigned' => $assigned,
                        'is_metademand_task' => $is_metademand_task,
                    ];
                }
            }

            echo TemplateRenderer::getInstance()->render('@metademands/forms/ticket_validation.html.twig', [
                'modal_url' => PLUGIN_METADEMANDS_WEBDIR . '/front/metademandvalidation.form.php?tickets_id=' . $tickets_id,
                'has_sons' => is_array($sons),
                'sons_rows' => $sons_rows,
            ]);
        }

        Ticket_Metademand::changeMetademandGlobalStatus($ticket);

        $ticket_metademand = new Ticket_Metademand();
        $ticket_metademand_data = $ticket_metademand->find(['parent_tickets_id' => $tickets_id]);
        $tickets_founded = [];

        // If ticket is Parent : Check if all sons ticket are closed
        if (count($ticket_metademand_data)) {
            $ticket_metademand_data = reset($ticket_metademand_data);
            $tickets_founded = Ticket::getSonTickets(
                $tickets_id,
                $ticket_metademand_data['plugin_metademands_metademands_id'],
                [],
                true,
                true,
            );
        } else {
            $ticket_task = new Ticket_Task();
            $ticket_task_data = $ticket_task->find(['tickets_id' => $tickets_id]);

            if (count($ticket_task_data)) {
                $tickets_founded = Ticket::getAncestorTickets($tickets_id, true);
            }
        }

        if ($tovalidate == 0) {
            $has_tickets = is_array($tickets_founded) && count($tickets_founded);

            $followup = null;
            $list_title = '';
            $list_rows = [];
            $next_rows = [];

            if ($has_tickets) {
                $parent_ticket = isset($tickets_founded[0]['parent_tickets_id'])
                    && $tickets_founded[0]['parent_tickets_id'] > 0;

                $list_title = $parent_ticket
                    ? __('Existing childs tickets', 'metademands')
                    : __('Parent ticket', 'metademands');

                if ($parent_ticket) {
                    $followup = ['has_status' => false,
                        'icon' => '',
                        'icon_color' => '',
                        'status_name' => '',
                    ];
                    $metaStatus = new Ticket_Metademand();
                    if ($metaStatus->getFromDBByCrit(['tickets_id' => $tickets_id])) {
                        $followup = ['has_status' => true,
                            'icon' => 'ti ti-clock',
                            'icon_color' => 'orange',
                            'status_name' => Ticket_Metademand::getStatusName($metaStatus->fields['status']),
                        ];
                        switch ($metaStatus->fields['status']) {
                            case Ticket_Metademand::TO_CLOSED:
                                $followup['icon'] = 'ti ti-circle-check';
                                $followup['icon_color'] = 'forestgreen';
                                break;
                            case Ticket_Metademand::CLOSED:
                                $followup['icon'] = 'ti ti-circle-check';
                                $followup['icon_color'] = 'black';
                                break;
                        }
                    }
                }

                $tickets_list = [];
                $tickets_next = [];
                foreach ($tickets_founded as $tickets) {
                    if (!empty($tickets['tickets_id'])) {
                        $tickets_list[] = $tickets;
                    } elseif (isset($tickets['tickets_id']) && $tickets['tickets_id'] == 0) {
                        $tickets_next[] = $tickets;
                    }
                }

                $solved_or_closed = [\Ticket::SOLVED, \Ticket::CLOSED];

                foreach ($tickets_list as $values) {
                    // Get ticket values if it exists
                    $childticket = new \Ticket();
                    $childticket->getFromDB($values['tickets_id']);

                    // SLA State
                    $sla_state = Dropdown::EMPTY_VALUE;
                    $color_class = '';
                    $is_late = false;
                    switch ($this->checkSlaState($values)) {
                        case self::SLA_FINISHED:
                            $sla_state = __('Task completed.');
                            break;
                        case self::SLA_LATE:
                            $is_late = true;
                            $color_class = "metademand_metademandfollowup_red";
                            $sla_state = __('Late');
                            break;
                        case self::SLA_PLANNED:
                            $sla_state = __('Processing');
                            break;
                        case self::SLA_TODO:
                            $sla_state = __('To do');
                            $color_class = "metademand_metademandfollowup_yellow";
                            break;
                    }

                    if (in_array($childticket->fields['status'], [\Ticket::SOLVED])) {
                        $status_icon = 'ti ti-circle-check';
                        $status_icon_color = 'forestgreen';
                    } elseif (in_array($childticket->fields['status'], [\Ticket::CLOSED])) {
                        $status_icon = 'ti ti-circle-check';
                        $status_icon_color = 'black';
                    } else {
                        $status_icon = 'ti ti-clock';
                        $status_icon_color = 'orange';
                    }

                    $list_rows[] = [
                        'is_closed' => in_array($childticket->fields['status'], [\Ticket::CLOSED]),
                        'indent_px' => self::getFollowupIndent($values),
                        'has_ticket' => !empty($values['tickets_id']),
                        'ticket_url' => Toolbox::getItemTypeFormURL('Ticket')
                            . "?id=" . $childticket->fields['id'] . '&glpi_tab=Ticket$main',
                        'ticket_name' => $childticket->fields['name'],
                        'task_name' => self::$SON_PREFIX . ($values['tasks_name'] ?? ''),
                        'entity' => Dropdown::getDropdownName("glpi_entities", $childticket->fields['entities_id']),
                        'date' => Html::convDateTime($childticket->fields['date']),
                        'assigned' => self::getAssignedActorNames($childticket),
                        'status_icon' => $status_icon,
                        'status_icon_color' => $status_icon_color,
                        'status_name' => \Ticket::getStatus($childticket->fields['status']),
                        'color_class' => $color_class,
                        'show_late_icon' => $is_late && !in_array($childticket->fields['status'], $solved_or_closed),
                        'time_to_resolve' => Html::convDateTime($childticket->fields['time_to_resolve']),
                        'sla_state' => $sla_state,
                    ];
                }

                if ($is_central) {
                    foreach ($tickets_next as $values) {
                        if (isset($values['tickets_id']) && $values['tickets_id'] > 0) {
                            continue;
                        }

                        // Those rows describe tickets that do not exist yet, so every ticket
                        // value they display comes from an empty ticket.
                        $childticket = new \Ticket();
                        $childticket->getEmpty();

                        $task = new Task();
                        $task->getFromDB($values['tasks_id']);

                        $next_rows[] = [
                            'indent_px' => self::getFollowupIndent($values),
                            'task_name' => self::$SON_PREFIX . $task->getName(),
                            'date' => Html::convDateTime($childticket->fields['date']),
                            'time_to_resolve' => Html::convDateTime($childticket->fields['time_to_resolve']),
                            'sla_state' => Dropdown::EMPTY_VALUE,
                        ];
                    }
                }
            }

            echo TemplateRenderer::getInstance()->render('@metademands/forms/ticket_followup.html.twig', [
                // Children waiting for the validation of a user chosen in the form
                'held_rows' => FieldValidation::getHeldRows((int) $tickets_id),
                'has_tickets' => $has_tickets,
                'is_central' => $is_central,
                'followup' => $followup,
                'list_title' => $list_title,
                'list_rows' => $list_rows,
                'next_rows' => $next_rows,
            ]);
        }
    }

    /**
     * Left indentation, in pixels, of a followup row nested under its parent ticket.
     *
     * @param array $values one entry of Ticket::getSonTickets() / getAncestorTickets()
     *
     * @return int
     */
    private static function getFollowupIndent($values)
    {
        if ($values['type'] == Task::TICKET_TYPE
            && ($values['level'] ?? 0) > 1) {
            return 20 * $values['level'];
        }
        return 0;
    }

    /**
     * Names of the users and groups assigned to a ticket, in display order.
     *
     * @param \Ticket $childticket
     *
     * @return array
     */
    private static function getAssignedActorNames($childticket)
    {
        $names = [];
        foreach ($childticket->getUsers(CommonITILActor::ASSIGN) as $user) {
            if ($user['users_id']) {
                $names[] = getUserName($user['users_id']);
            }
        }
        foreach ($childticket->getGroups(CommonITILActor::ASSIGN) as $group) {
            if ($group['groups_id']) {
                $names[] = Dropdown::getDropdownName("glpi_groups", $group['groups_id']);
            }
        }
        return $names;
    }

    /**
     * @param array $options
     *
     * @return bool
     * @throws \GlpitestSQLError
     */
    public function executeDuplicate($options = [])
    {
        if (isset($options['metademands_id'])) {
            $metademands_id = $options['metademands_id'];

            $fields = new Field();
            $fieldoptions = new FieldOption();
            $fieldparameters = new FieldParameter();
            $fieldcustoms = new FieldCustomvalue();
            $fieldfreetables = new Freetablefield();
            $fieldcondition = new Condition();
            $ticketfields = new TicketField();
            $tasks = new Task();
            $groups = new Group();
            $tickettasks = new TicketTask();
            $mailtasks = new MailTask();
            $metademandtasks = new MetademandTask();

            // Add the new metademand
            $this->getFromDB($metademands_id);
            unset($this->fields['id']);
            unset($this->fields['itilcategories_id']);

            // Every value duplicated below is read back from the database, where GLPI 10
            // stores it unescaped, and handed straight to add(), which parameterizes its
            // query. Escaping it here wrote the backslashes literally, and cumulatively:
            // each successive duplication doubled them in front of every quote.
            //TODO To translate ?

            if ($new_metademands_id = $this->add($this->fields)) {
                $translationMeta = new MetademandTranslation();
                $translationsMeta = $translationMeta->find(
                    ['itemtype' => Metademand::class, "items_id" => $metademands_id],
                );
                foreach ($translationsMeta as $tr) {
                    $translationMeta->getFromDB($tr['id']);
                    $translationMeta->clone(["items_id" => $new_metademands_id]);
                }
                // The copy keeps the inactive fields, inactive
                $metademands_data = self::constructMetademands($metademands_id, [], self::STEP_SHOW, true);

                if (count($metademands_data)) {
                    $associated_fields = [];
                    $associated_oldfields = [];
                    $associated_tasks = [];
                    foreach ($metademands_data as $form_step => $data) {
                        foreach ($data as $form_metademands_id => $line) {
                            if (count($line['form'])) {
                                if ($form_metademands_id == $metademands_id) {
                                    // Add metademand fields
                                    foreach ($line['form'] as $values) {
                                        $input = [];
                                        $id = $values['id'];
                                        unset($values['id']);
                                        $input['type'] = $values['type'];
                                        $input['item'] = $values['item'];
                                        $input['rank'] = $values['rank'];
                                        $input['order'] = $values['order'];
                                        $input['entities_id'] = $values['entities_id'];
                                        $input['is_recursive'] = $values['is_recursive'];
                                        $input['is_active'] = $values['is_active'] ?? 1;
                                        $input['plugin_metademands_metademands_id'] = $new_metademands_id;
                                        if (!empty($values['name'])) {
                                            $input['name'] = $values['name'];
                                        }
                                        if (!empty($values['label2'])) {
                                            $input['label2'] = $values['label2'];
                                        }
                                        if (!empty($values['comment'])) {
                                            $input['comment'] = $values['comment'];
                                        }

                                        $newID = $fields->add($input);
                                        $associated_oldfields[$id] = $newID;

                                        $associated_fields[$newID] = $id;

                                        $translation = new FieldTranslation();
                                        $translations = $translation->find(
                                            ['itemtype' => Field::class, "items_id" => $id],
                                        );
                                        foreach ($translations as $tr) {
                                            $translation->getFromDB($tr['id']);
                                            $translation->clone(["items_id" => $newID]);
                                        }
                                    }

                                    // Add metademand group
                                    $groups_data = $groups->find(
                                        ['plugin_metademands_metademands_id' => $metademands_id],
                                    );
                                    if (count($groups_data)) {
                                        foreach ($groups_data as $values) {
                                            unset($values['id']);
                                            $values['plugin_metademands_metademands_id'] = $new_metademands_id;
                                            $groups->add($values);
                                        }
                                    }
                                    // And its profiles and users
                                    $visibilities = new Visibility();
                                    foreach ($visibilities->find(['plugin_metademands_metademands_id' => $metademands_id]) as $values) {
                                        $visibilities->add([
                                            'plugin_metademands_metademands_id' => $new_metademands_id,
                                            'itemtype'                          => $values['itemtype'],
                                            'items_id'                          => $values['items_id'],
                                        ]);
                                    }
                                    // And whether they are the allowed ones or the excluded ones: left
                                    // out, the excluded ones of the copy became the only allowed ones
                                    $groupconfig = new GroupConfig();
                                    if ($groupconfig->getFromDBByCrit(['plugin_metademands_metademands_id' => $metademands_id])
                                        && !(new GroupConfig())->getFromDBByCrit(['plugin_metademands_metademands_id' => $new_metademands_id])) {
                                        (new GroupConfig())->add([
                                            'plugin_metademands_metademands_id' => $new_metademands_id,
                                            'visibility'                        => (int) $groupconfig->fields['visibility'],
                                        ]);
                                    }
                                }
                            }

                            // Add tasks
                            if (count($line['tasks']) && $form_metademands_id == $metademands_id) {
                                $parent_tasks = [];
                                foreach ($line['tasks'] as $values) {
                                    $tasks->getFromDB($values['tasks_id']);
                                    if (array_key_exists($values['parent_task'], $parent_tasks)) {
                                        $tasks->fields['plugin_metademands_tasks_id'] = $parent_tasks[$values['parent_task']];
                                    }
                                    $tasks->fields['plugin_metademands_metademands_id'] = $new_metademands_id;
                                    $tasks->fields['sons_cache'] = '';
                                    $tasks->fields['ancestors_cache'] = '';
                                    unset($tasks->fields['id']);
                                    // The tags of the title point at the fields of the copy
                                    foreach (['name', 'completename'] as $key) {
                                        if (is_string($tasks->fields[$key] ?? null)) {
                                            $tasks->fields[$key] = Export::remapFieldTags(
                                                $tasks->fields[$key],
                                                $associated_oldfields,
                                            );
                                        }
                                    }

                                    $new_tasks_id = $tasks->add($tasks->fields);
                                    $associated_tasks[$values['tasks_id']] = $new_tasks_id;
                                    $parent_tasks[$values['tasks_id']] = $new_tasks_id;

                                    // Content of a child ticket, or of a task of the parent ticket
                                    if ($values['type'] == Task::TICKET_TYPE || $values['type'] == Task::TASK_TYPE) {
                                        $tickettasks_data = $tickettasks->find(
                                            ['plugin_metademands_tasks_id' => $values['tasks_id']],
                                        );
                                        foreach ($tickettasks_data as $tickettask_data) {
                                            unset($tickettask_data['id']);
                                            $tickettask_data['plugin_metademands_tasks_id'] = $new_tasks_id;
                                            if (is_string($tickettask_data['content'])) {
                                                $tickettask_data['content'] = Export::remapFieldTags(
                                                    $tickettask_data['content'],
                                                    $associated_oldfields,
                                                );
                                            }
                                            $tickettasks->add($tickettask_data);
                                        }
                                    }
                                    if ($values['type'] == Task::MAIL_TYPE) {
                                        $mailtasks_data = $mailtasks->find(
                                            ['plugin_metademands_tasks_id' => $values['tasks_id']],
                                        );
                                        foreach ($mailtasks_data as $mailtask_data) {
                                            unset($mailtask_data['id']);
                                            $mailtask_data['plugin_metademands_tasks_id'] = $new_tasks_id;
                                            if (is_string($mailtask_data['content'])) {
                                                $mailtask_data['content'] = Export::remapFieldTags(
                                                    $mailtask_data['content'],
                                                    $associated_oldfields,
                                                );
                                            }
                                            $mailtasks->add($mailtask_data);
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
                $associated_fields[0] = 0;
                $associated_oldfields[0] = 0;
                $associated_tasks[0] = 0;

                $mapTableCheckValue = [];
                // Old custom value id => old id of its field: the value an option or a
                // condition checks is a custom value of its own field only (a yes / no "2"
                // used to be mapped to the custom value of another field holding the id 2)
                $customvalue_fields = [];
                // New option id => old custom value its checkbox field checks, mapped once the
                // custom values of every field are copied
                $checkbox_options = [];
                // New option id => field given a value by default (old and new id) and the old
                // value, a custom value of that field mapped as above
                $default_options = [];
                // duplicate metademand task
                $tasks_data = $tasks->find([
                    'plugin_metademands_metademands_id' => $metademands_id,
                    'type' => Task::METADEMAND_TYPE,
                ]);
                if (count($tasks_data)) {
                    foreach ($tasks_data as $values) {
                        $metademandtasks_data = $metademandtasks->find(
                            ['plugin_metademands_tasks_id' => $values['id']],
                        );
                        $id = $values['id'];
                        unset($values['id']);
                        $values['plugin_metademands_metademands_id'] = $new_metademands_id;
                        $new_tasks_id = $tasks->add($values);
                        $associated_tasks[$id] = $new_tasks_id;
                        if (count($metademandtasks_data)) {
                            foreach ($metademandtasks_data as $data) {
                                $metademandtasks->add([
                                    'plugin_metademands_metademands_id' => $data['plugin_metademands_metademands_id'],
                                    'plugin_metademands_tasks_id' => $new_tasks_id,
                                ]);
                            }
                        }
                    }
                }

                $newFields = $fields->find(['plugin_metademands_metademands_id' => $new_metademands_id]);
                foreach ($newFields as $newField) {
                    $old_field_id = $associated_fields[$newField["id"]];
                    $oldParams = $fieldparameters->find(['plugin_metademands_fields_id' => $old_field_id]);
                    foreach ($oldParams as $oldParam) {
                        $input = [];
                        $input['custom'] = $oldParam['custom'];
                        $input['default'] = $oldParam['default'];
                        $input['hide_title'] = $oldParam['hide_title'];
                        $input['is_mandatory'] = $oldParam['is_mandatory'];
                        $input['max_upload'] = $oldParam['max_upload'];
                        $input['regex'] = $oldParam['regex'];
                        $input['color'] = $oldParam['color'];
                        $input['row_display'] = $oldParam['row_display'];
                        $input['is_basket'] = $oldParam['is_basket'];
                        $input['display_type'] = $oldParam['display_type'];
                        $input['used_by_ticket'] = $oldParam['used_by_ticket'];
                        $input['used_by_child'] = $oldParam['used_by_child'];
                        // "Link this field to a user field": that field in the copy
                        $input['link_to_user'] = $associated_oldfields[$oldParam['link_to_user']] ?? 0;
                        $input['default_use_id_requester'] = $oldParam['default_use_id_requester'];
                        $input['default_use_id_requester_supervisor'] = $oldParam['default_use_id_requester_supervisor'];
                        $input['use_future_date'] = $oldParam['use_future_date'];
                        $input['use_date_now'] = $oldParam['use_date_now'];
                        $input['additional_number_day'] = $oldParam['additional_number_day'];
                        $input['informations_to_display'] = $oldParam['informations_to_display'];
                        $input['use_richtext'] = $oldParam['use_richtext'];
                        $input['icon'] = $oldParam['icon'];
                        $input['readonly'] = $oldParam['readonly'];
                        $input['hidden'] = $oldParam['hidden'];
                        $input['authldaps_id'] = $oldParam['authldaps_id'];
                        $input['ldap_attribute'] = $oldParam['ldap_attribute'];
                        $input['ldap_filter'] = $oldParam['ldap_filter'];
                        $input['show_location_card'] = $oldParam['show_location_card'] ?? 0;
                        // Points to a field of another meta-demand (the parent): kept as is
                        $input['parent_fields_id'] = $oldParam['parent_fields_id'] ?? 0;
                        // Date field of the same meta-demand: its copy
                        $input['date_compare_fields_id'] = $associated_oldfields[$oldParam['date_compare_fields_id'] ?? 0] ?? 0;
                        $input['date_compare_operator'] = $oldParam['date_compare_operator'] ?? Date::DEFAULT_COMPARE_OPERATOR;
                        $input['itilvalidationtemplates_id'] = $oldParam['itilvalidationtemplates_id'] ?? 0;
                        $input['level_comments'] = $oldParam['level_comments'] ?? null;
                        $input['regex_example'] = $oldParam['regex_example'] ?? '';
                        $input['plugin_metademands_fields_id'] = $newField['id'];
                        $fieldparameters->add($input);
                    }

                    $old_field_id = $associated_fields[$newField["id"]];
                    $oldCustoms = $fieldcustoms->find(['plugin_metademands_fields_id' => $old_field_id]);
                    foreach ($oldCustoms as $oldCustom) {
                        $inputc = [];
                        $inputc['name'] = $oldCustom['name'];
                        $inputc['is_default'] = $oldCustom['is_default'];
                        $inputc['comment'] = $oldCustom['comment'];
                        $inputc['rank'] = $oldCustom['rank'];
                        $inputc['plugin_metademands_fields_id'] = $newField['id'];

                        $newcustomfield = $fieldcustoms->add($inputc);
                        $mapTableCheckValue[$oldCustom["id"]] = $newcustomfield;
                        $customvalue_fields[$oldCustom["id"]] = (int) $old_field_id;
                    }

                    $old_field_id = $associated_fields[$newField["id"]];
                    $oldFreeTables = $fieldfreetables->find(['plugin_metademands_fields_id' => $old_field_id]);
                    foreach ($oldFreeTables as $oldFreeTable) {
                        $inputf = [];
                        $inputf['name'] = $oldFreeTable['name'];
                        $inputf['internal_name'] = $oldFreeTable['internal_name'];
                        $inputf['type'] = $oldFreeTable['type'];
                        $inputf['is_mandatory'] = $oldFreeTable['is_mandatory'];
                        $inputf['comment'] = $oldFreeTable['comment'];
                        $inputf['dropdown_values'] = $oldFreeTable['dropdown_values'];
                        $inputf['rank'] = $oldFreeTable['rank'];
                        $inputf['plugin_metademands_fields_id'] = $newField['id'];

                        // Not in $mapTableCheckValue: no option checks a column of a free table,
                        // and its old id overwrote the mapping of a custom value holding the same
                        $fieldfreetables->add($inputf);
                    }

                    $old_field_id = $associated_fields[$newField["id"]];
                    $oldOptions = $fieldoptions->find(['plugin_metademands_fields_id' => $old_field_id]);
                    foreach ($oldOptions as $oldOption) {
                        $inputo = [];
                        $inputo['plugin_metademands_tasks_id'] = $associated_tasks[$oldOption['plugin_metademands_tasks_id']] ?? 0;
                        $inputo['fields_link'] = $associated_oldfields[$oldOption['fields_link']] ?? 0;
                        $inputo['hidden_link'] = $associated_oldfields[$oldOption['hidden_link']] ?? 0;
                        $inputo['hidden_block'] = $oldOption['hidden_block'];
                        $inputo['users_id_validate'] = $oldOption['users_id_validate'];
                        $inputo['itilvalidationtemplates_id'] = $oldOption['itilvalidationtemplates_id'] ?? 0;
                        // Any value but the value to check, mapped like it below
                        $inputo['is_negated'] = $oldOption['is_negated'] ?? 0;
                        $inputo['validation_fields_ids'] = json_encode(array_values(array_filter(array_map(
                            static fn(int $id) => $associated_oldfields[$id] ?? 0,
                            FieldOption::getValidationFieldsIds($oldOption),
                        ))));
                        $inputo['childs_blocks'] = $oldOption['childs_blocks'];
                        // The checkbox field of the copy; its custom value is mapped below
                        $inputo['checkbox_value'] = $oldOption['checkbox_value'];
                        $inputo['checkbox_id'] = $associated_oldfields[$oldOption['checkbox_id']] ?? 0;
                        // The field of the copy given a value by default; a custom value of
                        // its own is mapped below, once every field has its custom values
                        $inputo['default_field_id'] = $associated_oldfields[$oldOption['default_field_id'] ?? 0] ?? 0;
                        $inputo['default_value'] = $oldOption['default_value'] ?? null;
                        $inputo['plugin_metademands_fields_id'] = $newField['id'];

                        $check_value = $oldOption["check_value"] ?? 0;
                        if ($check_value != 0
                            && isset($mapTableCheckValue[$check_value])
                            && ($customvalue_fields[$check_value] ?? null) === (int) $old_field_id) {
                            $inputo['check_value'] = $mapTableCheckValue[$check_value];
                        }

                        $new_options_id = $fieldoptions->add($inputo);
                        if ($new_options_id && $inputo['checkbox_id'] > 0 && $oldOption['checkbox_value'] > 0) {
                            $checkbox_options[$new_options_id] = [
                                'fields_id'   => (int) $oldOption['checkbox_id'],
                                'check_value' => (int) $oldOption['checkbox_value'],
                            ];
                        }
                        if ($new_options_id && $inputo['default_field_id'] > 0) {
                            $default_options[$new_options_id] = [
                                'fields_id'        => (int) $oldOption['default_field_id'],
                                'default_field_id' => (int) $inputo['default_field_id'],
                                'value'            => (string) ($oldOption['default_value'] ?? ''),
                            ];
                        }
                    }

                    $old_field_id = $associated_fields[$newField["id"]];
                    $oldConds = $fieldcondition->find(['plugin_metademands_fields_id' => $old_field_id]);

                    foreach ($oldConds as $oldCond) {
                        $input = [];
                        $input['type'] = $oldCond['type'];
                        $input['order'] = $oldCond['order'];
                        $input['show_condition'] = $oldCond['show_condition'];
                        $input['show_logic'] = $oldCond['show_logic'];
                        if (isset($oldCond["check_value"]) && is_numeric($oldCond["check_value"])) {
                            // A yes / no or a number stays as is; it used to be lost
                            $check_value = $oldCond["check_value"];
                            $input['check_value'] = $check_value;
                            if ($check_value != 0
                                && isset($mapTableCheckValue[$check_value])
                                && ($customvalue_fields[$check_value] ?? null) === (int) $old_field_id) {
                                $input['check_value'] = $mapTableCheckValue[$check_value];
                            }
                        } elseif (isset($oldCond["check_value"]) && is_string($oldCond["check_value"])) {
                            $input['check_value'] = $oldCond["check_value"];
                        } else {
                            $input['check_value'] = 0;
                        }
                        $input['item'] = $oldCond['item'];
                        $input['items_id'] = $oldCond['items_id'];
                        $input['plugin_metademands_metademands_id'] = $new_metademands_id;
                        $input['plugin_metademands_fields_id'] = $newField['id'];
                        $fieldcondition->add($input);
                    }
                }
                // The custom value the checkbox field of an option checks, now that the
                // custom values of every field are copied
                foreach ($checkbox_options as $new_options_id => $checkbox_option) {
                    $check_value = $checkbox_option['check_value'];
                    if (isset($mapTableCheckValue[$check_value])
                        && ($customvalue_fields[$check_value] ?? null) === $checkbox_option['fields_id']) {
                        $fieldoptions->update([
                            'id'             => $new_options_id,
                            'checkbox_value' => $mapTableCheckValue[$check_value],
                        ]);
                    }
                }
                foreach ($default_options as $new_options_id => $default_option) {
                    $value = (int) $default_option['value'];
                    if (isset($mapTableCheckValue[$value])
                        && ($customvalue_fields[$value] ?? null) === $default_option['fields_id']) {
                        $fieldoptions->update([
                            'id'               => $new_options_id,
                            'default_field_id' => $default_option['default_field_id'],
                            'default_value'    => $mapTableCheckValue[$value],
                        ]);
                    }
                }

                // Add ticket fields: the copy has no category, so none was created from a
                // ticket template; the tags of a text point at the fields of the copy
                $ticketfields_data = $ticketfields->find(['plugin_metademands_metademands_id' => $metademands_id]);
                foreach ($ticketfields_data as $ticketfield_data) {
                    unset($ticketfield_data['id']);
                    $ticketfield_data['plugin_metademands_metademands_id'] = $new_metademands_id;
                    if (is_string($ticketfield_data['value'])) {
                        $ticketfield_data['value'] = Export::remapFieldTags(
                            $ticketfield_data['value'],
                            $associated_oldfields,
                        );
                    }
                    TicketField::copyField((int) $new_metademands_id, $ticketfield_data);
                }

                // Redirect on finish
                if (isset($options['redirect'])) {
                    Html::redirect(PLUGIN_METADEMANDS_WEBDIR . "/front/metademand.form.php?id=" . $new_metademands_id);
                }
            }
            return true;
        }

        return false;
    }

    /**
     * @param $values
     *
     * @return int
     */
    public function checkSlaState($values)
    {
        $ticket = new \Ticket();
        $status = [\Ticket::SOLVED, \Ticket::CLOSED];

        $notcreated = false;
        // Get ticket values if it exists
        if (!empty($values['tickets_id'])) {
            $ticket->getFromDB($values['tickets_id']);
        } else {
            $notcreated = true;
            $ticket->getEmpty();
        }

        // SLA State
        if (!$notcreated) {
            if ((!empty($ticket->fields['time_to_resolve'])
                    && ($ticket->fields['solvedate'] > $ticket->fields['time_to_resolve'])
                    || (!empty($ticket->fields['time_to_resolve']) && (strtotime(
                        $ticket->fields['time_to_resolve'],
                    ) < time())))
                && !in_array($ticket->fields['status'], $status)
            ) {
                $sla_state = self::SLA_LATE;
            } else {
                if (!in_array($ticket->fields['status'], $status)
                    && $ticket->fields['time_to_resolve'] != null
                    && $ticket->fields['date'] != null) {
                    $total_time = (strtotime($ticket->fields['time_to_resolve']) - strtotime($ticket->fields['date']));
                    $current_time = $total_time - (strtotime($ticket->fields['time_to_resolve']) - time());

                    if ($total_time > 0) {
                        $time_percent = $current_time * 100 / $total_time;
                    } else {
                        $time_percent = 100;
                    }

                    if (!empty($ticket->fields['time_to_resolve']) && $time_percent > 75) {
                        $sla_state = self::SLA_TODO;
                    } else {
                        $sla_state = self::SLA_PLANNED;
                    }
                } else {
                    $sla_state = self::SLA_NOTCREATED;
                }
            }
        } else {
            $sla_state = self::SLA_NOTCREATED;
        }

        return $sla_state;
    }

    /**
     * Request the approvals of the "Approver" fields having a validation template: the approval
     * step of the template and its comment, rendered for the created object, as the core does
     * for a template chosen on the object (CommonITILObject::manageValidationAdd()). The users
     * of the template are not asked: the template only shapes the approval of the chosen user.
     *
     * @param CommonITILObject                                                      $object    created object
     * @param array<int, array{users_id: int, itilvalidationtemplates_id: int}> $approvals approvals to request
     */
    private static function addTemplateApprovals(CommonITILObject $object, array $approvals): void
    {
        if ($approvals === [] || $object->isNewItem()) {
            return;
        }

        $targets = [];
        foreach ($approvals as $approval) {
            $target = [
                'itemtype_target' => User::class,
                'items_id_target' => $approval['users_id'],
            ];
            $template = ITILValidationTemplate::getById($approval['itilvalidationtemplates_id']);
            if ($template) {
                // A template saved without approval step: the default step (the core throws on it)
                if ((new ValidationStep())->getFromDB((int) $template->fields['validationsteps_id'])) {
                    $target['validationsteps_id'] = (int) $template->fields['validationsteps_id'];
                }
                $comment = $template->getRenderedContent($object);
                if ($comment !== '') {
                    $target['comment_submission'] = $comment;
                }
            }
            $targets[] = $target;
        }

        $object->manageValidationAdd([
            '_add_validation'     => [],
            'entities_id'         => $object->fields['entities_id'],
            'type'                => $object->fields['type'] ?? null,
            '_validation_targets' => $targets,
        ]);
    }

    /**
     * Give the cloned date fields the copy of the date field they were compared with.
     *
     * @param array<int, int> $cloned_fields old field id => id of its copy
     */
    private static function cloneDateCompareFields(array $cloned_fields): void
    {
        foreach ($cloned_fields as $old_id => $new_id) {
            $old_parameter = new FieldParameter();
            $new_parameter = new FieldParameter();
            if (!$old_parameter->getFromDBByCrit(['plugin_metademands_fields_id' => $old_id])
                || !isset($cloned_fields[(int) $old_parameter->fields['date_compare_fields_id']])
                || !$new_parameter->getFromDBByCrit(['plugin_metademands_fields_id' => $new_id])) {
                continue;
            }
            $new_parameter->update([
                'id'                     => $new_parameter->getID(),
                'date_compare_fields_id' => $cloned_fields[(int) $old_parameter->fields['date_compare_fields_id']],
                'date_compare_operator'  => $old_parameter->fields['date_compare_operator'],
            ]);
        }
    }

    /**
     * Get the specific massive actions
     *
     * @param null $checkitem link item to check right   (default NULL)
     *
     * @return array array of massive actions
     * *@since version 0.84
     */
    public function getSpecificMassiveActions($checkitem = null)
    {
        $isadmin = static::canUpdate();
        $actions = parent::getSpecificMassiveActions($checkitem);
        if ($isadmin) {
            $actions[__CLASS__ . MassiveAction::CLASS_ACTION_SEPARATOR . 'duplicate'] = _sx('button', 'Duplicate');
            $actions[__CLASS__ . MassiveAction::CLASS_ACTION_SEPARATOR . 'exportXML'] = __('Export XML', 'metademands');
            $actions[__CLASS__ . MassiveAction::CLASS_ACTION_SEPARATOR . 'exportJSON'] = __(
                'Export JSON',
                'metademands',
            );
        }

        return $actions;
    }

    /**
     * @param MassiveAction $ma
     *
     * @return bool|false
     * @since version 0.85
     *
     * @see CommonDBTM::showMassiveActionsSubForm()
     *
     */
    public static function showMassiveActionsSubForm(MassiveAction $ma)
    {
        switch ($ma->getAction()) {
            case 'duplicate':
                TemplateRenderer::getInstance()->display(
                    '@metademands/forms/massiveaction_field.html.twig',
                    ['submit_label' => __('Validate')],
                );
                return true;
            case 'exportXML':
            case 'exportJSON':
                if (extension_loaded('zip')) {
                    $items = $_POST['items'][__CLASS__];

                    // The download is driven by public/scripts/metademands_export.js
                    echo TemplateRenderer::getInstance()->render(
                        '@metademands/forms/massiveaction_export_button.html.twig',
                        [
                            'label'   => __('Start the download', 'metademands'),
                            'warning' => __(
                                'This action may take some time depending on the number of selected metademands',
                                'metademands',
                            ),
                            'url'     => PLUGIN_METADEMANDS_WEBDIR . '/ajax/export_metademand.php',
                            'action'  => $ma->getAction(),
                            'items'   => array_values(array_map('intval', array_keys($items))),
                        ],
                    );
                    return true;
                }
                echo __('This action requires PHP extension zip', 'metademands');
                return false;
        }
        return parent::showMassiveActionsSubForm($ma);
    }

    /**
     * @param MassiveAction $ma
     * @param CommonDBTM $item
     * @param array $ids
     *
     * @return void
     * @since version 0.85
     *
     * @see CommonDBTM::processMassiveActionsForOneItemtype()
     *
     */
    public static function processMassiveActionsForOneItemtype(
        MassiveAction $ma,
        CommonDBTM $item,
        array $ids
    ) {
        switch ($ma->getAction()) {
            case 'duplicate':
                if (__CLASS__ == $item->getType()) {
                    foreach ($ids as $key) {
                        if ($item->can($key, UPDATE)) {
                            if ($item->executeDuplicate(['metademands_id' => $key])) {
                                $ma->itemDone($item->getType(), $key, MassiveAction::ACTION_OK);
                            } else {
                                $ma->itemDone($item->getType(), $key, MassiveAction::ACTION_KO);
                            }
                        } else {
                            $ma->itemDone($item->getType(), $key, MassiveAction::ACTION_NORIGHT);
                            $ma->addMessage($item->getErrorMessage(ERROR_RIGHT));
                        }
                    }
                }
                return;
        }
        parent::processMassiveActionsForOneItemtype($ma, $item, $ids);
    }

    /**
     * @return array
     */
    public function getForbiddenStandardMassiveAction()
    {
        $forbidden = parent::getForbiddenStandardMassiveAction();

        $forbidden[] = 'merge';
        $forbidden[] = 'clone';
        return $forbidden;
    }

    public function displayHeader()
    {
        Html::header(
            __('Configure demands', 'metademands'),
            '',
            "helpdesk",
            Metademand::class,
            "metademand",
        );
    }

    /**
     * Action after ticket creation with metademands
     *
     * @param $plug
     */
    public static function getPluginAfterCreateTicket($plug, $params)
    {
        global $PLUGIN_HOOKS;

        $dbu = new DbUtils();
        if (isset($PLUGIN_HOOKS['metademands'][$plug])) {
            if (Plugin::isPluginActive($plug)) {
                $pluginclasses = $PLUGIN_HOOKS['metademands'][$plug];

                foreach ($pluginclasses as $pluginclass) {
                    if (!class_exists($pluginclass)) {
                        continue;
                    }
                    $form[$pluginclass] = [];
                    $item = $dbu->getItemForItemtype($pluginclass);
                    if ($item && is_callable([$item, 'afterCreateTicket'])) {
                        $item->afterCreateTicket($params);
                    }
                }
            }
        }
    }

    /**
     * Returns the translation of the field
     *
     * @param $id
     * @param  $field
     * @param string $lang
     *
     * @return
     * @global  $DB
     */
    public static function displayField($id, $field, $lang = '')
    {
        $res = '';

        $tr = new MetademandTranslation();
        if ($tr->getFromDBByCrit([
            'items_id' => $id,
            'itemtype' => self::getType(),
            'key'      => $field,
            'language' => $_SESSION['glpilanguage'],
        ])) {
            $res = $tr->getTranslation() ?? '';
        }

        if ($lang !== '' && $lang !== $_SESSION['glpilanguage']) {
            $tr2 = new MetademandTranslation();
            if ($tr2->getFromDBByCrit([
                'items_id' => $id,
                'itemtype' => self::getType(),
                'key'      => $field,
                'language' => $lang,
            ])) {
                $val2 = $tr2->getTranslation() ?? '';
                if ($val2 !== '') {
                    $res .= ' / ' . $val2;
                }
            }
        }

        return $res;
    }

    public static function getRunningMetademands(array $params = []): array
    {
        $DB = DBConnection::getReadConnection();

        $default_params = [
            'label' => __("Running metademands", 'metademands'),
            'icon' => Menu::getIcon(),
            'apply_filters' => [],
        ];

        $get_running_parents_tickets_meta = [
            'SELECT' => ['COUNT' => 'glpi_plugin_metademands_tickets_metademands.id AS total_running'],
            'FROM' => 'glpi_plugin_metademands_tickets_metademands',
            'LEFT JOIN'       => [
                'glpi_tickets' => [
                    'ON' => [
                        'glpi_tickets' => 'id',
                        'glpi_plugin_metademands_tickets_metademands'          => 'tickets_id',
                    ],
                ],
            ],
            'WHERE' => [
                'glpi_tickets.is_deleted' => 0,
                'glpi_tickets.status' => ['NOT IN', [\Ticket::SOLVED, \Ticket::CLOSED]],
                'glpi_plugin_metademands_tickets_metademands.status' => Ticket_Metademand::RUNNING,
            ],
        ];
        $get_running_parents_tickets_meta['WHERE'] = $get_running_parents_tickets_meta['WHERE'] + getEntitiesRestrictCriteria(
            'glpi_tickets',
        );

        $total_running_parents_meta = $DB->request($get_running_parents_tickets_meta);

        $total_running = 0;
        foreach ($total_running_parents_meta as $row) {
            $total_running = $row['total_running'];
        }

        $s_criteria = [
            'criteria' => [
                [
                    'link' => 'AND',
                    'field' => 9500, // status
                    'searchtype' => 'equals',
                    'value' => Ticket_Metademand::RUNNING,
                ],
                [
                    'link'       => 'AND',
                    'field'      => 12, // status
                    'searchtype' => 'equals',
                    'value'      => 'notold',
                ],
            ],
            'reset' => 'reset',
        ];

        $url = \Ticket::getSearchURL() . "?" . Toolbox::append_params($s_criteria);

        return [
            'number' => $total_running,
            'url' => $url,
            'label' => $default_params['label'],
            'icon' => $default_params['icon'],
            's_criteria' => $s_criteria,
            'itemtype' => 'Ticket',
        ];
    }

    public static function getRunningMetademandsAndMygroups(array $params = []): array
    {
        $DB = DBConnection::getReadConnection();

        $default_params = [
            'label' => __("Running metademands with tickets of my groups", "metademands"),
            'icon' => Menu::getIcon(),
            'apply_filters' => [],
        ];

        $get_running_parents_tickets_meta  = [
            'SELECT' => ['COUNT' => 'glpi_plugin_metademands_tickets_metademands.id AS total_running'],
            'DISTINCT'        => true,
            'FROM' => 'glpi_tickets',
            'LEFT JOIN'       => [
                'glpi_plugin_metademands_tickets_metademands' => [
                    'ON' => [
                        'glpi_tickets' => 'id',
                        'glpi_plugin_metademands_tickets_metademands'          => 'tickets_id',
                    ],
                ],
                'glpi_plugin_metademands_tickets_tasks' => [
                    'ON' => [
                        'glpi_tickets' => 'id',
                        'glpi_plugin_metademands_tickets_tasks'          => 'parent_tickets_id',
                    ],
                ],
                'glpi_groups_tickets AS glpi_groups_tickets_metademands' => [
                    'ON' => [
                        'glpi_plugin_metademands_tickets_tasks' => 'tickets_id',
                        'glpi_groups_tickets_metademands'          => 'tickets_id',
                    ],
                ],
                'glpi_groups AS glpi_groups_metademands' => [
                    'ON' => [
                        'glpi_groups_tickets_metademands' => 'groups_id',
                        'glpi_groups_metademands'          => 'id',
                    ],
                ],
            ],
            'WHERE' => [
                'glpi_tickets.is_deleted' => 0,
                'glpi_plugin_metademands_tickets_metademands.status' => Ticket_Metademand::RUNNING,
                'glpi_groups_metademands.id' => $_SESSION['glpigroups'],
            ],
        ];
        $get_running_parents_tickets_meta['WHERE'] = $get_running_parents_tickets_meta['WHERE'] + getEntitiesRestrictCriteria(
            'glpi_tickets',
        );

        $total_running_parents_meta = $DB->request($get_running_parents_tickets_meta);

        $total_running = 0;
        foreach ($total_running_parents_meta as $row) {
            $total_running = $row['total_running'];
        }

        $s_criteria = [
            'criteria' => [
                [
                    'link' => 'AND',
                    'field' => 9500, // metademand status
                    'searchtype' => 'equals',
                    'value' => Ticket_Metademand::RUNNING,
                ],
                [
                    'link' => 'AND',
                    'field' => 9502, // group
                    'searchtype' => 'equals',
                    'value' => "mygroups",
                ],
                [
                    'link' => 'AND',
                    'field' => 12, // status
                    'searchtype' => 'equals',
                    'value' => "notold",
                ],
            ],
            'reset' => 'reset',
        ];

        $url = \Ticket::getSearchURL() . "?" . Toolbox::append_params($s_criteria);

        return [
            'number' => $total_running,
            'url' => $url,
            'label' => $default_params['label'],
            'icon' => $default_params['icon'],
            's_criteria' => $s_criteria,
            'itemtype' => 'Ticket',
        ];
    }

    public static function getMetademandsToBeClosed(array $params = []): array
    {
        $DB = DBConnection::getReadConnection();

        $default_params = [
            'label' => __("Metademands to be closed", 'metademands'),
            'icon' => Menu::getIcon(),
            'apply_filters' => [],
        ];

        $get_closed_parents_tickets_meta = [
            'SELECT' => ['COUNT' => 'glpi_plugin_metademands_tickets_metademands.id AS total_to_closed'],
            'FROM' => 'glpi_plugin_metademands_tickets_metademands',
            'LEFT JOIN'       => [
                'glpi_tickets' => [
                    'ON' => [
                        'glpi_tickets' => 'id',
                        'glpi_plugin_metademands_tickets_metademands'          => 'tickets_id',
                    ],
                ],
                'glpi_plugin_metademands_metademandvalidations' => [
                    'ON' => [
                        'glpi_tickets' => 'id',
                        'glpi_plugin_metademands_metademandvalidations'          => 'tickets_id',
                    ],
                ],
            ],
            'WHERE' => [
                'glpi_tickets.is_deleted' => 0,
                'glpi_tickets.status' => ['NOT IN', [\Ticket::SOLVED, \Ticket::CLOSED]],
                'glpi_plugin_metademands_tickets_metademands.status' => Ticket_Metademand::TO_CLOSED,
                'glpi_plugin_metademands_metademandvalidations.validate' => [MetademandValidation::TICKET_CREATION],
            ],
        ];
        $get_closed_parents_tickets_meta['WHERE'] = $get_closed_parents_tickets_meta['WHERE'] + getEntitiesRestrictCriteria(
            'glpi_tickets',
        );

        $results_closed_parents = $DB->request($get_closed_parents_tickets_meta);

        $total_closed = 0;
        foreach ($results_closed_parents as $row) {
            $total_closed = $row['total_to_closed'];
        }

        $s_criteria = [
            'criteria' => [
                [
                    'link' => 'AND',
                    'field' => 9500, // status
                    'searchtype' => 'equals',
                    'value' => Ticket_Metademand::TO_CLOSED,
                ],
                [
                    'link' => 'AND',
                    'field' => 12, // status
                    'searchtype' => 'equals',
                    'value' => "notold",
                ],
                [
                    'link' => 'AND',
                    'field' => 9501, // validation
                    'searchtype' => 'equals',
                    'value' => MetademandValidation::TICKET_CREATION,
                ],
            ],
            'reset' => 'reset',
        ];

        $url = \Ticket::getSearchURL() . "?" . Toolbox::append_params($s_criteria);

        return [
            'number' => $total_closed,
            'url' => $url,
            'label' => $default_params['label'],
            'icon' => $default_params['icon'],
            's_criteria' => $s_criteria,
            'itemtype' => 'Ticket',
        ];
    }

    public static function getMetademandsToBeValidated(array $params = []): array
    {
        $DB = DBConnection::getReadConnection();
        $dbu = new DbUtils();

        $default_params = [
            'label' => __("Metademands to be validated", 'metademands'),
            'icon' => Menu::getIcon(),
            'apply_filters' => [],
        ];

        $get_to_validated_meta = [
            'SELECT' => ['COUNT' => 'glpi_plugin_metademands_metademandvalidations.id AS total_to_validated'],
            'FROM' => 'glpi_plugin_metademands_metademandvalidations',
            'LEFT JOIN'       => [
                'glpi_tickets' => [
                    'ON' => [
                        'glpi_tickets' => 'id',
                        'glpi_plugin_metademands_metademandvalidations'          => 'tickets_id',
                    ],
                ],
            ],
            'WHERE' => [
                'glpi_tickets.is_deleted' => 0,
                'glpi_tickets.status' => ['NOT IN', [\Ticket::SOLVED, \Ticket::CLOSED]],
                'glpi_plugin_metademands_metademandvalidations.validate' => [MetademandValidation::TO_VALIDATE, MetademandValidation::TO_VALIDATE_WITHOUTTASK],
            ],
        ];
        $get_to_validated_meta['WHERE'] = $get_to_validated_meta['WHERE'] + getEntitiesRestrictCriteria(
            'glpi_tickets',
        );

        $results_meta_to_validated = $DB->request($get_to_validated_meta);

        $total_to_validated = 0;
        foreach ($results_meta_to_validated as $row) {
            $total_to_validated = $row['total_to_validated'];
        }

        $s_criteria = [
            'criteria' => [
                0 => [
                    'link' => 'AND',
                    'field' => 12, // status
                    'searchtype' => 'equals',
                    'value' => "notold",
                ],
                [
                    'link' => 'AND',
                    'criteria' => [
                        [
                            'link' => 'AND',
                            'field' => 9501, // validation status
                            'searchtype' => 'equals',
                            'value' => MetademandValidation::TO_VALIDATE,
                        ],
                        [
                            'link' => 'OR',
                            'field' => 9501, // validation status
                            'searchtype' => 'equals',
                            'value' => MetademandValidation::TO_VALIDATE_WITHOUTTASK,
                        ],
                    ],
                ],
            ],
            'reset' => 'reset',
        ];

        $url = \Ticket::getSearchURL() . "?" . Toolbox::append_params($s_criteria);

        return [
            'number' => $total_to_validated,
            'url' => $url,
            'label' => $default_params['label'],
            'icon' => $default_params['icon'],
            's_criteria' => $s_criteria,
            'itemtype' => 'Ticket',
        ];
    }

    /**
     * Actions done when item is deleted from the database
     *
     * @return void
     **/
    public function cleanDBonPurge()
    {
        $temp = new MetademandTask();
        $temp->deleteByCriteria(['plugin_metademands_metademands_id' => $this->fields['id']]);

        $temp = new Task();
        $temp->deleteByCriteria(['plugin_metademands_metademands_id' => $this->fields['id']]);

        $temp = new Field();
        $temp->deleteByCriteria(['plugin_metademands_metademands_id' => $this->fields['id']]);

        $temp = new TicketField();
        $temp->deleteByCriteria(['plugin_metademands_metademands_id' => $this->fields['id']]);

        $temp = new Ticket_Metademand();
        $temp->deleteByCriteria(['plugin_metademands_metademands_id' => $this->fields['id']]);

        $temp = new MetademandTask();
        $temp->deleteByCriteria(['plugin_metademands_metademands_id' => $this->fields['id']]);

        $temp = new Group();
        $temp->deleteByCriteria(['plugin_metademands_metademands_id' => $this->fields['id']]);

        $temp = new GroupConfig();
        $temp->deleteByCriteria(['plugin_metademands_metademands_id' => $this->fields['id']]);

        $temp = new Visibility();
        $temp->deleteByCriteria(['plugin_metademands_metademands_id' => $this->fields['id']]);

        $temp = new Metademand_Resource();
        $temp->deleteByCriteria(['plugin_metademands_metademands_id' => $this->fields['id']]);

        $temp = new Basketline();
        $temp->deleteByCriteria(['plugin_metademands_metademands_id' => $this->fields['id']]);

        $temp = new MetademandValidation();
        $temp->deleteByCriteria(['plugin_metademands_metademands_id' => $this->fields['id']]);

        $temp = new Draft();
        $temp->deleteByCriteria(['plugin_metademands_metademands_id' => $this->fields['id']]);

        $temp = new Pluginfields();
        $temp->deleteByCriteria(['plugin_metademands_metademands_id' => $this->fields['id']]);

        $temp = new Form();
        $temp->deleteByCriteria(['plugin_metademands_metademands_id' => $this->fields['id']]);

        $temp = new Stepform();
        $temp->deleteByCriteria(['plugin_metademands_metademands_id' => $this->fields['id']]);

        $temp = new Step();
        $temp->deleteByCriteria(['plugin_metademands_metademands_id' => $this->fields['id']]);

        $temp = new Configstep();
        $temp->deleteByCriteria(['plugin_metademands_metademands_id' => $this->fields['id']]);

        $temp = new Condition();
        $temp->deleteByCriteria(['plugin_metademands_metademands_id' => $this->fields['id']]);

    }

    /**
     * @param $id
     **/
    public static function showAvailableTags($id)
    {
        $self = new self();
        $tags = $self->getTags($id);

        // Render through Twig so the metademand names, stored raw in the database,
        // are auto-escaped instead of echoed into HTML verbatim (stored XSS defense).
        $rows = [];
        foreach ($tags as $tag => $values) {
            $rows[] = ['tag' => $tag, 'label' => $values];
        }

        // The requester and entity tags belong to the field tags, not to these ones.
        TemplateRenderer::getInstance()->display('@metademands/available_tags.html.twig', [
            'tags'                => $rows,
            'with_requester_tags' => false,
        ]);
    }

    /** Display Tags available for the metademand $id
     *
     * @param $id
     **/
    public function getTags($id)
    {
        $fields = $this->find(['id' => $id]);
        $res = [];
        foreach ($fields as $field) {
            $res[$field['id']] = $field['name'];
        }

        return $res;
    }

    /**
     * The text between the first $start and the $end that follows it, '' when there is none or
     * when it is empty. The rest of the text was returned without $end: the callers replace
     * "[" . $match . "]" until no match is left, the text never changed and they looped forever
     * ("[]", or a "[" never closed, typed in an answer).
     */
    public static function getBetween($string, $start = "", $end = "")
    {
        if ($string == null || !str_contains($string, $start)) { // required if $start not exist in $string
            return '';
        }
        $startCharCount = strpos($string, $start) + strlen($start);
        $firstSubStr = substr($string, $startCharCount);
        $endCharCount = strpos($firstSubStr, $end);
        if ($endCharCount === false || $endCharCount === 0) {
            return '';
        }

        return substr($firstSubStr, 0, $endCharCount);
    }

    /**
     * Characters of the placeholder syntax ([a|b] alternations, #id# tokens) in a value put
     * into a text being resolved: replaced by characters of a private use area until the text
     * is resolved, so that an answer is never read as a placeholder (a "#5.email#" answer gave
     * the email of the user of the field 5, a "[]" one looped forever).
     */
    private const PLACEHOLDER_PROTECTED = ['#' => "\u{E000}", '[' => "\u{E001}", ']' => "\u{E002}"];

    /** Passes over the alternations of a text, a bound against any text that would not shrink */
    public const PLACEHOLDER_MAX_PASSES = 100;

    /**
     * @param mixed $value
     *
     * @return mixed the value, its placeholder characters protected when a string
     */
    public static function protectPlaceholderValue($value)
    {
        return is_string($value) ? strtr($value, self::PLACEHOLDER_PROTECTED) : $value;
    }

    public static function restorePlaceholderValues(string $text): string
    {
        return strtr($text, array_flip(self::PLACEHOLDER_PROTECTED));
    }

    /**
     * @param       $field
     * @param       $users_id
     * @param       $title
     * @param       $line
     * @param false $bypass
     *
     * @return array|string|string[]
     */
    public static function getContentForUser($field, $users_id, $entities_id, $title, $line, $bypass = false, bool $protect = false)
    {
        if ($bypass === true && is_numeric($title)) {
            return str_replace("#" . $title . "#", "", $line);
        }
        if (!is_array($users_id)) {
            $users_id = [$users_id];
        }
        // The value of a user is typed by that user (name, first name...): protected from the
        // placeholder syntax when the text is being resolved (resolvePlaceholders())
        $replace = static fn($value) => str_replace(
            "#" . $title . "#",
            $protect ? self::protectPlaceholderValue((string) $value) : $value,
            $line,
        );

        switch ($field) {
            case "login":
            case "requester.login":
                foreach ($users_id as $usr) {
                    $user = new User();
                    $user->getFromDB($usr);
                    $value = $user->fields['name'];
                    if ($value != null) {
                        return $replace($value);
                    }
                }
                break;
            case "name":
            case "requester.name":
                foreach ($users_id as $usr) {
                    $user = new User();
                    $user->getFromDB($usr);
                    $value = $user->fields['realname'] ?? "";
                    if ($value != null) {
                        return $replace($value);
                    }
                }
                break;
            case "firstname":
            case "requester.firstname":
                foreach ($users_id as $usr) {
                    $user = new User();
                    $user->getFromDB($usr);
                    $value = $user->fields['firstname'] ?? "";
                    if ($value != null) {
                        return $replace($value);
                    }
                }
                break;
            case "email":
            case "requester.email":
                foreach ($users_id as $usr) {
                    $user = new UserEmail();
                    $user->getFromDBByCrit(['users_id' => $usr, 'is_default' => 1]);
                    $value = $user->fields['email'];
                    if ($value != null) {
                        return $replace($value);
                    }
                }
                break;
            case "entity":
                $value = Dropdown::getDropdownName("glpi_entities", $entities_id);
                if ($value != null) {
                    return $replace($value);
                }
                break;
        }
        return $line;
    }

    /**
     * Render a single metademands field value for placeholder substitution.
     *
     * Wraps getContentWithField() and applies the content-mode textarea
     * "\n" transform used by the placeholder engine.
     *
     * @param int|string $field_id      metademands field id (placeholder token)
     * @param array      $values        submitted values (reads $values['fields'][$field_id])
     * @param bool       $is_content    content mode (enables the textarea transform)
     * @param ?int       $formatastable task flag (0 => textarea "\n" becomes '","')
     *
     * @return string|null rendered value, or null when nothing was rendered
     */
    private static function renderFieldValue($field_id, array $values, bool $is_content, ?int $formatastable)
    {
        $field = Field::getCachedField((int) $field_id) ?? new Field();
        $fields = $field->fields;

        $fields['value'] = $values['fields'][$field_id];

        $fields['value2'] = '';
        if (($fields['type'] == 'date_interval' || $fields['type'] == 'datetime_interval')
            && isset($values['fields'][$field_id . '-2'])) {
            $fields['value2'] = $values['fields'][$field_id . '-2'];
        }

        $result = [];
        $result['content'] = "";
        $result[$fields['rank']]['content'] = "";
        $result[$fields['rank']]['display'] = false;
        $parent_fields_id = 0;

        $value = self::getContentWithField([], 0, $fields, $result, $parent_fields_id, true);

        if ($is_content && $fields['type'] == "textarea" && $formatastable == 0) {
            $value = str_replace("\\n", '","', $value);
        }

        return $value;
    }

    /**
     * Resolve every #id# / #id.attr# token found in $text (non-alternation pass).
     *
     * Tokens are enumerated from a plain-text copy (content mode strips HTML so
     * that '#' characters inside markup are not mistaken for tokens) while the
     * substitutions are applied to $text itself, preserving its markup.
     *
     * @param int|int[] $requester_users_id requester id(s) for the #requester.*# fallback
     */
    private static function resolveTokensPass(
        string $text,
        array $values,
        $requester_users_id,
        int $entities_id,
        bool $is_content,
        ?int $formatastable
    ): string {
        $tokenize = $is_content ? RichText::getTextFromHtml($text) : $text;
        foreach (explode("#", $tokenize) as $token) {
            if (isset($values['fields'][$token])) {
                $value = self::renderFieldValue($token, $values, $is_content, $formatastable);
                if ($value != null) {
                    // An answer is never read as a placeholder (restored by resolvePlaceholders())
                    $text = str_replace("#" . $token . "#", self::protectPlaceholderValue($value), $text);
                }
            } else {
                $sub = explode(".", $token);
                if (isset($values['fields'][$sub[0]])) {
                    $field_object = Field::getCachedField((int) $sub[0]);
                    if ($field_object !== null
                        && $field_object->fields['type'] == "dropdown_object"
                        && $field_object->fields['item'] == User::getType()) {
                        $text = self::getContentForUser(
                            $sub[1],
                            $values['fields'][$sub[0]],
                            $entities_id,
                            $token,
                            $text,
                            false,
                            true,
                        );
                    }
                }
                $text = self::getContentForUser($token, $requester_users_id, $entities_id, $token, $text, true, true);
            }
        }

        return $text;
    }

    /**
     * Canonical placeholder engine unifying the former inline do/while blocks.
     *
     * Resolves [a|b|c] alternations (first non-empty segment wins) and
     * #id# / #id.attr# tokens in a task title/content or ticket field value,
     * then runs a final resolution pass. Content mode additionally strips HTML
     * for tokenizing and applies the textarea "\n" transform.
     *
     * @param int|int[] $requester_users_id requester id(s) for the #requester.*# fallback
     * @param ?string   $text               null for a task title or content left empty (NULL in database)
     * @param ?int      $formatastable      task flag, content mode only (0 => textarea transform)
     */
    private static function resolvePlaceholders(
        ?string $text,
        array $values,
        $requester_users_id,
        int $entities_id,
        bool $is_content = false,
        ?int $formatastable = null
    ): string {
        $text ??= '';
        $passes = 0;
        do {
            $match = self::getBetween($text, '[', ']');
            if (empty($match)) {
                if ($text != null) {
                    $text = self::resolveTokensPass(
                        $text,
                        $values,
                        $requester_users_id,
                        $entities_id,
                        $is_content,
                        $formatastable,
                    );
                }
            } else {
                $find = false;
                $str = "";
                foreach (explode("|", $match) as $segment) {
                    $str = $segment;
                    foreach (explode("#", $segment) as $token) {
                        if (isset($values['fields'][$token])) {
                            $value = self::renderFieldValue($token, $values, $is_content, $formatastable);
                            $str = str_replace("#" . $token . "#", (string) self::protectPlaceholderValue($value), $str);
                            if (!is_null($value) && !empty($value)) {
                                $find = true;
                            }
                        } else {
                            $sub = explode(".", $token);
                            if (isset($values['fields'][$sub[0]])) {
                                $field_object = Field::getCachedField((int) $sub[0]);
                                if ($field_object !== null
                                    && $field_object->fields['type'] == "dropdown_object"
                                    && $field_object->fields['item'] == User::getType()) {
                                    $str = self::getContentForUser(
                                        $sub[1],
                                        $values['fields'][$sub[0]],
                                        $entities_id,
                                        $token,
                                        $str,
                                        false,
                                        true,
                                    );
                                }
                            }
                            $str = self::getContentForUser($token, $requester_users_id, $entities_id, $token, $str, true, true);
                        }
                    }
                    if ($find == true) {
                        break;
                    }
                }

                if (str_contains($match, "#")) {
                    $text = str_replace("[" . $match . "]", $str, $text);
                } else {
                    $text = str_replace("[" . $match . "]", "<@" . $str . "@>", $text);
                }
            }
        } while (!empty($match) && ++$passes < self::PLACEHOLDER_MAX_PASSES);

        if ($text != null) {
            $text = str_replace("<@", "[", $text);
            $text = str_replace("@>", "]", $text);
            $text = self::resolveTokensPass(
                $text,
                $values,
                $requester_users_id,
                $entities_id,
                $is_content,
                $formatastable,
            );
        }

        // The answers put into the text get their own characters back
        return self::restorePlaceholderValues($text);
    }

    /**
     * Show the progression chart of a demand: one step per son ticket, framed by the
     * creation date of the parent and by its completion date.
     *
     * @param $item the parent Ticket the tab is displayed for (typed CommonGLPI by the tab callback)
     *
     * @return void
     */
    public function showProgressionForm($item)
    {
        $tickets_found = [];

        $ticket_metademand = new Ticket_Metademand();
        $ticket_metademand_datas = $ticket_metademand->find(['tickets_id' => $item->fields['id']]);

        // If ticket is Parent : Check if all sons ticket are closed
        if (count($ticket_metademand_datas)) {
            $ticket_metademand_datas = reset($ticket_metademand_datas);
            $tickets_found = Ticket::getSonTickets(
                $item->fields['id'],
                $ticket_metademand_datas['plugin_metademands_metademands_id'],
                [],
                true,
                true,
            );
        }

        $steps = [];
        $ticket = new \Ticket();
        foreach ($tickets_found as $values) {
            // A step that carries no ticket yet is a demand still to come: the legacy
            // code gathered those in a $tickets_next array it never read afterwards.
            if (empty($values['tickets_id']) || !$ticket->getFromDB($values['tickets_id'])) {
                continue;
            }

            $icon = 'ti ti-list';
            if (Plugin::isPluginActive('servicecatalog')) {
                $icon = 'fas ti ' . ServicecatalogCategory::getUsedConfig(
                    'inherit_config',
                    $ticket->fields['itilcategories_id'],
                    'icon',
                );
            }

            $steps[] = [
                'url' => $ticket->getLinkURL(),
                // getName() returns the raw database value: the ticket title is set by
                // any requester, Twig escapes it on the way out.
                'name' => $ticket->getName(),
                'icon' => $icon,
                'is_closed' => in_array($ticket->fields['status'], [\Ticket::SOLVED, \Ticket::CLOSED]),
                'status_icon' => CommonITILObject::getStatusClass($ticket->fields['status']),
                'date' => !empty($ticket->fields['solvedate'])
                    ? __('Done on', 'metademands') . ' ' . Html::convDateTime($ticket->fields['solvedate'])
                    : __('In progress', 'metademands'),
            ];
        }

        TemplateRenderer::getInstance()->display('@metademands/forms/metademand_progression.html.twig', [
            'creation_date' => Html::convDateTime($item->fields['date']),
            'steps' => $steps,
            'end_icon' => !empty($item->fields['solvedate']) ? 'ti-check' : 'ti-hourglass',
            'end_date' => !empty($item->fields['solvedate'])
                ? Html::convDateTime($item->fields['solvedate'])
                : __('Not yet completed', 'metademands'),
        ]);
    }

    /**
     * Manage events from js/fuzzysearch.js
     *
     * @param string $action action to switch (should be actually 'getHtml' or 'getList')
     *
     * @return string
     * @since 9.2
     *
     */
    public static function fuzzySearch($action = '', $type = \Ticket::DEMAND_TYPE)
    {
        $title = __("Find a form", "metademands");

        switch ($action) {
            case 'getHtml':
                $placeholder = $title;
                $type_safe   = htmlspecialchars((string) (int) $type, ENT_QUOTES, 'UTF-8');
                $html = <<<HTML
               <div class="" tabindex="-1" id="mt-fuzzysearch">
                  <div class="">
                     <div class="modal-content">
                        <div class="modal-body" style="padding: 10px;">
                           <input type="text" class="mt-home-trigger-fuzzy form-control" placeholder="{$placeholder}">
                           <input type="hidden" name="meta_type" id="meta_type" value="{$type_safe}"/>
                           <ul class="results list-group mt-2" style="background: #FFF;"></ul>
                        </div>
                     </div>
                  </div>
               </div>

HTML;
                return $html;

            default:
                $metas = [];
                $metademands = Wizard::selectMetademands(false, "", $type);

                foreach ($metademands as $id => $values) {
                    $meta = new Metademand();
                    if ($meta->getFromDB($id)) {
                        // selectMetademands() restricts on the entity but not on the group
                        // visibility, so replay the check the wizard listing applies
                        // (Wizard::listMetademands()): a form reserved to groups the caller does
                        // not belong to must not surface through the search box either.
                        if (!$meta->canCreate() && !Group::isUserHaveRight($id)) {
                            continue;
                        }
                        // Its own icon, unless a Font Awesome one: then the one configured for its type
                        $icon = self::getDisplayIcon($meta->fields);
                        // The icon ends up in a class attribute on the client side and the
                        // column is stored raw since GLPI 10: anything outside the charset a
                        // class token may contain falls back to the default, so a crafted
                        // value cannot carry markup or extra attributes to the search box.
                        if (preg_match('/^[A-Za-z0-9_ -]+$/', $icon) !== 1) {
                            $icon = "ti-share";
                        }
                        if (str_contains($icon, 'fa-')) {
                            $icon = "fas " . $icon;
                        } else {
                            $icon = "ti " . $icon;
                        }
                        if (empty($n = self::displayField($meta->getID(), 'name'))) {
                            $name = $meta->getName();
                        } else {
                            $name = $n;
                        }
                        $comment_meta = "";
                        if (empty($comm = Metademand::displayField(
                            $meta->getID(),
                            'comment',
                        )) && !empty($meta->fields['comment'])) {
                            $comment_meta = $meta->fields['comment'];
                        } elseif (!empty(
                            $comm = Metademand::displayField(
                                $meta->getID(),
                                'comment',
                            ))) {
                            $comment_meta = $comm;
                        }

                        // title and comment stay unescaped on purpose: the search box builds
                        // its result nodes with the DOM API and assigns them through
                        // textContent (public/lib/md_fuzzysearch.js), so pre-escaping them
                        // here would only surface entities to the user.
                        $metas[] = [
                            'title' => $name,
                            'comment' => ($comment_meta != null) ? Html::resume_text(RichText::getTextFromHtml($comment_meta), "50") : "",
                            'icon' => $icon,
                            'url' => PLUGIN_METADEMANDS_WEBDIR . "/front/wizard.form.php?metademands_id=" . $id . "&step=2",
                        ];
                    }
                }

                // return the entries to ajax call, inert even if read as HTML
                return json_encode($metas, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

        }
    }

    /**
     * @param     $target
     * @param int $add
     */
    public function listOfTemplates($target, $add = 0)
    {
        $dbu = new DbUtils();

        $restrict = ["is_template" => 1]
            + $dbu->getEntitiesRestrictCriteria($this->getTable(), '', '', $this->maybeRecursive())
            + ["ORDER" => "name"];

        $templates = $dbu->getAllDataFromTable($this->getTable(), $restrict);

        $multi_entities = Session::isMultiEntitiesMode();

        // Render through Twig so the template name ($templname, from the raw
        // `template_name` column) is auto-escaped instead of concatenated into
        // an <a> verbatim (stored XSS defense). The delete form is a POST form,
        // mirroring Html::showSimpleForm().
        $rows = [];
        foreach ($templates as $template) {
            $templname = $template["template_name"];
            if ($_SESSION["glpiis_ids_visible"] || empty($template["template_name"])) {
                $templname .= "(" . $template["id"] . ")";
            }

            $rows[] = [
                'id'          => (int) $template["id"],
                'name'        => $templname,
                'entity_name' => $multi_entities
                    ? Dropdown::getDropdownName("glpi_entities", $template['entities_id'])
                    : '',
            ];
        }

        TemplateRenderer::getInstance()->display('@metademands/list_of_templates.html.twig', [
            'add'                => (bool) $add,
            'target'             => $target,
            'multi_entities'     => $multi_entities,
            'metademand_typename' => self::getTypeName(2),
            'templates'          => $rows,
        ]);
    }

    /**
     * Get the list of available categories for a given metademand
     * @param $id int metademand id
     * @return array id => completename
     */
    public static function getAvailableItilCategories($id)
    {
        global $PLUGIN_HOOKS;

        $metademand = new self();
        $metademand->getFromDB($id);

        $critMeta = [];
        $critCategory = [];

        if ($metademand->fields['object_to_create'] == 'Ticket') {
            if ($metademand->fields['type']) {
                switch ($metademand->fields['type']) {
                    case \Ticket::INCIDENT_TYPE:
                        $critCategory['is_incident'] = 1;
                        $critMeta['type'] = \Ticket::INCIDENT_TYPE;
                        break;

                    case \Ticket::DEMAND_TYPE:
                        $critCategory['is_request'] = 1;
                        $critMeta['type'] = \Ticket::DEMAND_TYPE;
                        break;
                }
            } else {
                $critCategory = ['is_incident' => 1];
                $critMeta = ['type' => \Ticket::INCIDENT_TYPE];
            }
        } elseif ($metademand->fields['object_to_create'] == 'Problem') {
            $critCategory = ['is_problem' => 1];
            $critMeta = ['object_to_create' => 'Problem'];
        } elseif ($metademand->fields['object_to_create'] == 'Change') {
            $critCategory = ['is_change' => 1];
            $critMeta = ['object_to_create' => 'Change'];
        }
        $critCategory += getEntitiesRestrictCriteria(
            ITILCategory::getTable(),
            'entities_id',
            $_SESSION['glpiactiveentities'],
            true,
        );
        if (isset($PLUGIN_HOOKS['metademands'])
            && $metademand->fields['type'] != 1
            && $metademand->fields['type'] != 2) {
            foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                $new_fields = self::addPluginObjectItems($plug);
                if (Plugin::isPluginActive($plug) && is_array($new_fields)) {
                    $critMeta = ['object_to_create' => $new_fields['object_to_create']];
                    $critCategory = $new_fields['critcategory'];
                }
            }
        }

        $dbu = new DbUtils();

        $critMeta["is_deleted"] = 0;
        $critMeta["is_template"] = 0;
        $critMeta["type"] = $metademand->fields['type'];
        $critMeta += [
            'NOT' => [
                'id' => $id,
            ],
        ];

        $metademands = $dbu->getAllDataFromTable(self::getTable(), $critMeta);

        $usedCategories = [];
        foreach ($metademands as $item) {
            $tempcats = json_decode($item['itilcategories_id'], true);
            if (is_array($tempcats)) {
                foreach ($tempcats as $tempcat) {
                    $usedCategories[] = $tempcat;
                }
            }
        }

        if (!isset($resultat['critcategory']['use_custom_cat'])) {
            $usedCategories = array_unique($usedCategories);
            if (count($usedCategories) > 0) {
                $critCategory += [
                    'NOT' => [
                        'id' => $usedCategories,
                    ],
                ];
            }
            $result = $dbu->getAllDataFromTable(ITILCategory::getTable(), $critCategory);
        }

        if (isset($PLUGIN_HOOKS['metademands'])
            && $critMeta["type"] != 1
            && $critMeta["type"] != 2) {
            foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                $new_categories = self::checkPluginUniqueItilcategory($plug, $dbu);
                if (Plugin::isPluginActive($plug) && $new_categories != null) {
                    $result = $new_categories;
                }
            }
        }

        $availableCategories = [];
        foreach ($result as $item) {
            $availableCategories[$item['id']] = html_entity_decode($item['completename']);
        }

        return $availableCategories;
    }

    public static function getPluginUniqueDropdown($plug)
    {
        global $PLUGIN_HOOKS;

        $dbu = new DbUtils();
        if (isset($PLUGIN_HOOKS['metademands'][$plug])) {
            $pluginclasses = $PLUGIN_HOOKS['metademands'][$plug];

            foreach ($pluginclasses as $pluginclass) {
                if (!class_exists($pluginclass)) {
                    continue;
                }
                $form[$pluginclass] = [];
                $item = $dbu->getItemForItemtype($pluginclass);
                if ($item && is_callable([$item, 'getUniqueDropdown'])) {
                    return $item->getUniqueDropdown();
                }
            }
        }
        return false;
    }

    public static function pluginPreItemAdd($plug)
    {
        global $PLUGIN_HOOKS;

        $dbu = new DbUtils();
        if (isset($PLUGIN_HOOKS['metademands'][$plug])) {
            $pluginclasses = $PLUGIN_HOOKS['metademands'][$plug];

            foreach ($pluginclasses as $pluginclass) {
                if (!class_exists($pluginclass)) {
                    continue;
                }
                $form[$pluginclass] = [];
                $item = $dbu->getItemForItemtype($pluginclass);
                if ($item && is_callable([$item, 'preItemAdd'])) {
                    return $item->preItemAdd();
                }
            }
        }
    }

    public static function checkPluginUniqueItilcategory($plug, $dbu)
    {
        global $PLUGIN_HOOKS;

        $dbu = new DbUtils();
        if (isset($PLUGIN_HOOKS['metademands'][$plug])) {
            $pluginclasses = $PLUGIN_HOOKS['metademands'][$plug];

            foreach ($pluginclasses as $pluginclass) {
                if (!class_exists($pluginclass)) {
                    continue;
                }
                $form[$pluginclass] = [];
                $item = $dbu->getItemForItemtype($pluginclass);
                if ($item && is_callable([$item, 'checkUniqueItilcategory'])) {
                    return $item->checkUniqueItilcategory($dbu);
                }
            }
        }
        return false;
    }

    public static function addPluginObjectItems($plug)
    {
        global $PLUGIN_HOOKS;

        $dbu = new DbUtils();
        if (isset($PLUGIN_HOOKS['metademands'][$plug])) {
            $pluginclasses = $PLUGIN_HOOKS['metademands'][$plug];

            foreach ($pluginclasses as $pluginclass) {
                if (!class_exists($pluginclass)) {
                    continue;
                }
                $form[$pluginclass] = [];
                $item = $dbu->getItemForItemtype($pluginclass);
                if ($item && is_callable([$item, 'objectItems'])) {
                    return $item->objectItems();
                }
            }
        }
        return false;
    }

    private static function getPluginObjectType($plug)
    {
        global $PLUGIN_HOOKS;

        $dbu = new DbUtils();
        if (isset($PLUGIN_HOOKS['metademands'][$plug])) {
            $pluginclasses = $PLUGIN_HOOKS['metademands'][$plug];

            foreach ($pluginclasses as $pluginclass) {
                if (!class_exists($pluginclass)) {
                    continue;
                }
                $form[$pluginclass] = [];
                $item = $dbu->getItemForItemtype($pluginclass);
                if ($item && is_callable([$item, 'getObjectType'])) {
                    return $item->getObjectType();
                }
            }
        }
        return false;
    }

    /**
     * Check if formValue == optionValue while taking into account the differences between field types
     * @param $optionValue int option -> check_value
     * @param $field array array representing a field created by Metademand::constructMetademands
     * @param $option array array representing an option of $field created by Metademand::constructMetademands
     * @param $formValue mixed value for $field sent to the form (null if no value passed)
     * @return boolean
     */
    private static function compareValueToOption($optionValue, $field, $option, $formValue)
    {
        switch ($field['type']) {
            case 'tel':
            case 'email':
            case 'url':
            case 'textarea':
            case 'text':
                // not empty is the only option
                if ($optionValue == 1 && $formValue) {
                    return !trim($formValue);
                }
                return false;
            case 'dropdown_meta':
            case 'radio':
                // not empty ($formValue != 0)
                if ($optionValue == -1) {
                    return $formValue;
                } else {
                    return $optionValue == $formValue;
                }
                // no break
            case 'checkbox':
                // not empty ($formValue != null)
                if ($optionValue == -1) {
                    return $formValue;
                } else {
                    return ($formValue && in_array($optionValue, $formValue));
                }
                // no break
            case 'dropdown':
            case 'dropdown_ldap':
            case 'dropdown_object':
            case 'yesno':
                return $optionValue == $formValue;
            case 'dropdown_multiple':
                return ($formValue && in_array($optionValue, $formValue));
        }
        return false;
    }

    #[Override]
    public function getServiceCatalogLink(): string
    {
        $id = $this->getID();
        return PLUGIN_METADEMANDS_WEBDIR . "/front/wizard.form.php?metademands_id=$id&step=2";
    }

    #[Override]
    public function getServiceCatalogItemTitle(): string
    {
        $name = "";
        if (empty($name = self::displayField($this->getID(), 'name'))) {
            $name =  $this->fields['name'];
        }
        return $name;
    }

    #[Override]
    public function getServiceCatalogItemDescription(): string
    {
        if (empty($comment = self::displayField($this->getID(), 'comment'))) {
            $comment =  $this->fields['comment'] ?? "";
        }
        if (empty($comment) && empty($description = self::displayField($this->getID(), 'description'))) {
            $description =  $this->fields['description'] ?? "";
        }
        return $comment ?? $description ?? "";
    }

    #[Override]
    public function getServiceCatalogItemIllustration(): string
    {
        if ($this->fields['illustration']) {
            return $this->fields['illustration'];
        }
        return $this->getInheritedServiceCatalogIllustration();
    }

    /**
     * Illustration of the metademand in the service catalog when it has none of its own: the
     * one of its category, or the default one.
     */
    public function getInheritedServiceCatalogIllustration(): string
    {
        $category = new Category();
        if ($this->fields['forms_categories_id'] && $category->getFromDB($this->fields['forms_categories_id'])) {
            return $category->fields['illustration'];
        }
        return IllustrationManager::DEFAULT_ILLUSTRATION;
    }

    #[Override]
    public function isServiceCatalogItemPinned(): bool
    {
        return $this->fields['is_pinned'] ?? 0;
    }

    public function getUsageCount(): int
    {
        return $this->fields['usage_count'] ?? 0;
    }

    protected static function incrementFormUsageCount(Metademand $form): void
    {
        global $DB;

        // Note: Using direct DB update prevents race conditions
        $DB->update(
            Metademand::getTable(),
            ['usage_count' => new QueryExpression('usage_count + 1')],
            ['id' => $form->getID()],
        );
    }

    /**
     * Cron Info
     *
     * @param $name of the cron task
     *
     * @return array
     **/
    public static function cronInfo($name)
    {
        switch ($name) {
            case 'MetademandsGlobalStatus':
                return [
                    'description' =>  _x('button', 'Verify metademands global status', 'metademands'),
                ]; // Optional
                break;
            case 'MetademandsAutoSolveParents':
                return [
                    'description' => __('Solve the parent tickets whose child tickets are all closed', 'metademands'),
                ];
        }
        return [];
    }

    /**
     * Solve the parent tickets whose child tickets are all closed, with the solution template
     * of the configuration (Config auto_solve_parent_ticket and solutiontemplates_id)
     *
     * @param \CronTask|null $task for log, if NULL display
     *
     * @return int
     */
    public static function cronMetademandsAutoSolveParents($task = null)
    {
        $config = Config::getInstance();
        if (!is_array($config) || empty($config['auto_solve_parent_ticket'])) {
            return 0;
        }

        $nb = 0;
        foreach (Ticket_Metademand::getOpenParentTicketIds() as $tickets_id) {
            $ticket = new \Ticket();
            if ($ticket->getFromDB($tickets_id)
                && Ticket_Metademand::autoSolveParentTicket($ticket, (int) ($config['solutiontemplates_id'] ?? 0))) {
                $nb++;
            }
        }

        if ($task !== null) {
            $task->addVolume($nb);
            if ($nb > 0) {
                $task->log(sprintf(_n('%d parent ticket solved', '%d parent tickets solved', $nb, 'metademands'), $nb));
            }
        }

        return $nb > 0 ? 1 : 0;
    }

    /**
     * Cron action on Metademands
     *
     * @param $task for log, if NULL display
     *
     * @return int
     **/
    public static function cronMetademandsGlobalStatus($task = null)
    {
        global $DB;

        $cron_status = 0;
        $nb = 0;
        $ticket_metademand = new Ticket_Metademand();
        if ($notclosedmetademands = $ticket_metademand->find(['NOT' => ['status' => Ticket_Metademand::CLOSED]])) {
            foreach ($notclosedmetademands as $notclosedmetademand) {
                $ticket = new \Ticket();
                if ($ticket->getFromDB($notclosedmetademand['parent_tickets_id'])) {
                    if ($ticket->fields['status'] != \Ticket::CLOSED) {
                        Ticket_Metademand::changeMetademandGlobalStatus($ticket);

                        $cron_status = 1;
                        $nb++;
                        $task->setVolume($nb);
                        if ($nb) {
                            $task->log(__('Metademands statuses updated', 'metademands'));
                        }
                    }
                }
            }
        }

        return $cron_status;
    }

    public function listTranslationsHandlers(): array
    {
        $meta_key = sprintf('%s_%d', static::getType(), $this->getID());
        $meta_category = __('Metademand', 'metademands') . ' : ' . ($this->fields['name'] ?? '');
        $handlers = [];

        $handlers[$meta_key][] = new TranslationHandler(
            item: $this,
            key: 'name',
            name: __('Name'),
            value: $this->fields['name'] ?? '',
            category: $meta_category,
        );

        $handlers[$meta_key][] = new TranslationHandler(
            item: $this,
            key: 'comment',
            name: __('Comments'),
            value: $this->fields['comment'] ?? '',
            category: $meta_category,
        );

        $field_obj = new Field();
        $field_records = $field_obj->find(
            ['plugin_metademands_metademands_id' => $this->getID()],
            'rank',
        );
        foreach ($field_records as $field_id => $field_data) {
            $field = new Field();
            if ($field->getFromDB($field_id)) {
                foreach ($field->listTranslationsHandlers() as $group_key => $group_handlers) {
                    $handlers[$group_key] = $group_handlers;
                }
            }
        }

        return $handlers;
    }
}
