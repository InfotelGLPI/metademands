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

use Ajax;
use Appliance;
use Budget;
use CartridgeItem;
use CommonDBChild;
use CommonDBTM;
use CommonGLPI;
use Computer;
use ConsumableItem;
use Contact;
use Contract;
use DBConnection;
use DbUtils;
use Document;
use Entity;
use Glpi\DBAL\QueryExpression;
use Glpi\DBAL\QuerySubQuery;
use Glpi\Application\View\TemplateRenderer;
use Glpi\Features\Clonable;
use Glpi\ItemTranslation\Context\ProvideTranslationsInterface;
use Glpi\ItemTranslation\Context\TranslationHandler;
use Glpi\RichText\RichText;
use GlpiPlugin\Metademands\Fields\Basket;
use GlpiPlugin\Metademands\Fields\Checkbox;
use GlpiPlugin\Metademands\Fields\Contractinformation;
use GlpiPlugin\Metademands\Fields\Date;
use GlpiPlugin\Metademands\Fields\Dateinterval;
use GlpiPlugin\Metademands\Fields\Datetime;
use GlpiPlugin\Metademands\Fields\Datetimeinterval;
use GlpiPlugin\Metademands\Fields\Dropdown;
use GlpiPlugin\Metademands\Fields\Dropdownmeta;
use GlpiPlugin\Metademands\Fields\Dropdownmultiple;
use GlpiPlugin\Metademands\Fields\Dropdownobject;
use GlpiPlugin\Metademands\Fields\Email;
use GlpiPlugin\Metademands\Fields\Forminformation;
use GlpiPlugin\Metademands\Fields\Freetable;
use GlpiPlugin\Metademands\Fields\Information;
use GlpiPlugin\Metademands\Fields\Ldapdropdown;
use GlpiPlugin\Metademands\Fields\Link;
use GlpiPlugin\Metademands\Fields\Number;
use GlpiPlugin\Metademands\Fields\Radio;
use GlpiPlugin\Metademands\Fields\Range;
use GlpiPlugin\Metademands\Fields\Signature;
use GlpiPlugin\Metademands\Fields\Tel;
use GlpiPlugin\Metademands\Fields\Text;
use GlpiPlugin\Metademands\Fields\Textarea;
use GlpiPlugin\Metademands\Fields\Time;
use GlpiPlugin\Metademands\Fields\Title;
use GlpiPlugin\Metademands\Fields\Titleblock;
use GlpiPlugin\Metademands\Fields\Upload;
use GlpiPlugin\Metademands\Fields\Url;
use GlpiPlugin\Metademands\Fields\Yesno;
use GlpiPlugin\Resources\Resource;
use Group_Item;
use Html;
use Line;
use MassiveAction;
use Migration;
use Monitor;
use NetworkEquipment;
use PassiveDCEquipment;
use Peripheral;
use Phone;
use Plugin;
use Printer;
use Problem;
use Profile_User;
use Project;
use Reminder;
use RSSFeed;
use Search;
use Session;
use Software;
use SoftwareLicense;
use SoftwareVersion;
use Supplier;
use TicketRecurrent;
use Toolbox;
use User;

/**
 * Class Field
 */
class Field extends CommonDBChild implements ProvideTranslationsInterface
{
    use Clonable;

    public static string $rightname = 'plugin_metademands';

    public static string $itemtype = Metademand::class;
    public static string $items_id = 'plugin_metademands_metademands_id';

    public bool $dohistory = true;
    // Request type
    public const MAX_FIELDS = 40;

    public static $field_types = [
        '',
        'dropdown',
        'dropdown_object',
        'dropdown_meta',
        'dropdown_multiple',
        'dropdown_ldap',
        'title',
        'title-block',
        'informations',
        'forminformation',
        'contractinformation',
        'text',
        'tel',
        'email',
        'url',
        'textarea',
        'yesno',
        'checkbox',
        'radio',
        'number',
        'range',
        'freetable',
        'basket',
        'date',
        'time',
        'datetime',
        'date_interval',
        'datetime_interval',
        'upload',
        'link',
        'signature',
        'parent_field',
    ];

    public static $field_title_types = [
        'title',
        'title-block',
        'informations',
        'forminformation',
    ];

    public static $field_customvalues_types = [
        'dropdown_meta',
        'dropdown_multiple',
        'checkbox',
        'radio',
    ];

    public static $field_dropdown_types = [
        'dropdown',
        //        'dropdown_ldap',
        'dropdown_object',
    ];

    public static $field_text_types = [
        'text',
        'tel',
        'email',
        'url',
        'textarea',
        'signature',
    ];

    public static $field_date_types = [
        'date',
        'time',
        'datetime',
        'date_interval',
        'datetime_interval',
    ];

    public static $field_specificobjects = [
        'urgency',
        'impact',
        'priority',
        'mydevices',
    ];

    public static $field_withobjects = [
        'dropdown',
        'dropdown_object',
        'dropdown_meta',
        'dropdown_multiple',
        'basket',
    ];

    public static $not_null = 'NOT_NULL';


    public static function getIcon()
    {
        return "ti ti-shape";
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
        return __('Wizard creation', 'metademands');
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

        $default_charset = DBConnection::getDefaultCharset();
        $default_collation = DBConnection::getDefaultCollation();
        $default_key_sign = DBConnection::getDefaultPrimaryKeySignOption();
        $table = self::getTable();

        if (!$DB->tableExists($table)) {
            $query = "CREATE TABLE `$table` (
                        `id` int {$default_key_sign} NOT NULL auto_increment,
                        `entities_id`                       int {$default_key_sign}         NOT NULL DEFAULT '0',
                        `is_recursive`                      int                             NOT NULL DEFAULT '0',
                        `comment`                           mediumtext COLLATE utf8mb4_unicode_ci NULL     DEFAULT NULL,
                        `rank`                              int                             NOT NULL DEFAULT '0',
                        `order`                             int                             NOT NULL DEFAULT '0',
                        `name`                              varchar(255)                             DEFAULT NULL,
                        `label2`                            mediumtext COLLATE utf8mb4_unicode_ci NULL     DEFAULT NULL,
                        `type`                              varchar(255)                             DEFAULT NULL,
                        `item`                              varchar(255)                             DEFAULT NULL,
                        `plugin_metademands_fields_id`      int {$default_key_sign}        NOT NULL DEFAULT '0',
                        `plugin_metademands_metademands_id` int {$default_key_sign}        NOT NULL DEFAULT '0',
                        `is_active`                         tinyint                         NOT NULL DEFAULT '1',
                        `date_creation`                     timestamp                       NULL     DEFAULT NULL,
                        `date_mod`                          timestamp                       NULL     DEFAULT NULL,
                        PRIMARY KEY (`id`),
                        KEY `plugin_metademands_fields_id` (`plugin_metademands_fields_id`),
                        KEY `plugin_metademands_metademands_id` (`plugin_metademands_metademands_id`),
                        KEY `is_active` (`is_active`)
               ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC;";

            $DB->doQuery($query);
        }

        if (!$DB->fieldExists($table, "comment")) {
            $migration->addField($table, "comment", "mediumtext COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL");
            $migration->migrationOneTable($table);
        }

        if (!$DB->fieldExists($table, "label2")) {
            $migration->addField($table, "label2", "mediumtext COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL");
            $migration->migrationOneTable($table);
        }

        $migration->changeField($table, 'comment', 'comment', "MEDIUMTEXT COLLATE utf8mb4_unicode_ci DEFAULT NULL");
        $migration->migrationOneTable($table);
        $migration->changeField($table, 'label2', 'label2', "MEDIUMTEXT COLLATE utf8mb4_unicode_ci DEFAULT NULL");
        $migration->migrationOneTable($table);

        if (!$DB->fieldExists($table, "order")) {
            $migration->addField($table, "order", "int NOT NULL DEFAULT '0'");
            $migration->migrationOneTable($table);
        }
        if (!$DB->fieldExists($table, "plugin_metademands_fields_id")) {
            $migration->addField(
                $table,
                "plugin_metademands_fields_id",
                "int {$default_key_sign} NOT NULL DEFAULT '0'",
            );
            if (!isIndex($table, "plugin_metademands_fields_id")) {
                $migration->addKey($table, "plugin_metademands_fields_id");
            }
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

        //version 3.7.2
        // An inactive field is left out of the wizard, the ticket and the PDF, and its
        // options have no effect: active by default, existing fields included
        if (!$DB->fieldExists($table, "is_active")) {
            $migration->addField($table, "is_active", "tinyint NOT NULL DEFAULT '1'", ['after' => 'plugin_metademands_metademands_id']);
            $migration->addKey($table, "is_active");
            $migration->migrationOneTable($table);
        }

        //Version 2.7.4
        $field = new Field();
        $fields = $field->find(['type' => "dropdown", "item" => "user"]);
        foreach ($fields as $f) {
            $f["item"] = "User";
            $f["type"] = "dropdown_object";
            $field->update($f);
        }
        $fields = $field->find(['type' => "dropdown", "item" => "usertitle"]);
        foreach ($fields as $f) {
            $f["item"] = "UserTitle";
            $field->update($f);
        }
        $fields = $field->find(['type' => "dropdown", "item" => "usercategory"]);
        foreach ($fields as $f) {
            $f["item"] = "UserCategory";
            $field->update($f);
        }
        $fields = $field->find(['type' => "dropdown", "item" => "group"]);
        foreach ($fields as $f) {
            $f["item"] = "Group";
            $f["type"] = "dropdown_object";
            $field->update($f);
        }
        $fields = $field->find(['type' => "dropdown", "item" => "location"]);
        foreach ($fields as $f) {
            $f["item"] = "Location";
            $field->update($f);
        }
        $fields = $field->find(['type' => "dropdown", "item" => "appliance"]);
        foreach ($fields as $f) {
            $f["item"] = "Appliance";
            $f["type"] = "dropdown_object";
            $field->update($f);
        }
        $fields = $field->find(['type' => "dropdown", "item" => "itilcategory"]);
        foreach ($fields as $f) {
            $f["item"] = "ITILCategory_Metademands";
            $f["type"] = "dropdown_meta";
            $field->update($f);
        }
        $fields = $field->find(['type' => "dropdown", "item" => "other"]);
        foreach ($fields as $f) {
            $f["item"] = "other";
            $f["type"] = "dropdown_meta";
            $field->update($f);
        }
        $fields = $field->find(['type' => "dropdown", "item" => Resource::class]);
        foreach ($fields as $f) {
            $f["type"] = "dropdown_object";
            $field->update($f);
        }
    }

    public static function uninstall()
    {
        global $DB;

        $DB->dropTable(self::getTable(), true);
    }

    public function getCloneRelations(): array
    {
        return [
            FieldParameter::class,
            FieldOption::class,
            FieldCustomvalue::class,
            FieldTranslation::class,
            Freetablefield::class,
        ];
    }

    /**
     * Get request criteria to search for an item
     *
     * @param string $itemtype Item type
     * @param integer $items_id Item ID
     *
     * @return array|null
     **@since 9.4
     *
     */
    public static function getSQLCriteriaToSearchForItem($itemtype, $items_id)
    {
        $table = static::getTable();

        $criteria = [
            'SELECT' => [
                static::getIndexName(),
                'plugin_metademands_metademands_id AS items_id',
            ],
            'FROM' => $table,
            'WHERE' => [
                $table . '.' . 'plugin_metademands_metademands_id' => $items_id,
            ],
        ];

        // Check item 1 type
        $request = false;
        if (preg_match('/^itemtype/', static::$itemtype)) {
            $criteria['SELECT'][] = static::$itemtype . ' AS itemtype';
            $criteria['WHERE'][$table . '.' . static::$itemtype] = $itemtype;
            $request = true;
        } else {
            $criteria['SELECT'][] = new QueryExpression("'" . static::$itemtype . "' AS itemtype");
            if (
                ($itemtype == static::$itemtype)
                || is_subclass_of($itemtype, static::$itemtype)
            ) {
                $request = true;
            }
        }
        if ($request === true) {
            return $criteria;
        }
        return null;
    }


    /**
     *
     * @param CommonGLPI $item
     * @param int $withtemplate
     *
     * @return array|string
     */
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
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
        return '';
    }

    /**
     *
     * @static
     *
     * @param CommonGLPI $item
     * @param int $tabnum
     * @param int $withtemplate
     *
     * @return bool|true
     */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        self::listFields($item);

        return true;
    }

    /**
     * @param array $options
     *
     * @return array
     * @see CommonGLPI::defineTabs()
     */
    public function defineTabs($options = [])
    {
        $ong = [];
        $this->addDefaultFormTab($ong);
        $this->addStandardTab(FieldParameter::class, $ong, $options);
        if ($this->fields['type'] == 'freetable') {
            $this->addStandardTab(Freetablefield::class, $ong, $options);
        } else {
            $this->addStandardTab(FieldCustomvalue::class, $ong, $options);
        }
        $this->addStandardTab(FieldOption::class, $ong, $options);
        if (Session::getCurrentInterface() == 'central') {
            $this->addStandardTab('Log', $ong, $options);
        }
        return $ong;
    }


    /**
     * Refill the form with the input of an add or update refused by checkMandatoryFields(),
     * once. A new field only takes back the input posted for its own metademand.
     *
     * @param int $ID
     *
     * @return void
     */
    private function restoreSavedInput(int $ID): void
    {
        $session_id = $ID > 0 ? $ID : 0;
        if (!isset($_SESSION['glpi_plugin_metademands_fields'][$session_id])) {
            return;
        }
        $saved = $_SESSION['glpi_plugin_metademands_fields'][$session_id];
        unset($_SESSION['glpi_plugin_metademands_fields']);

        if (!is_array($saved)
            || (int) ($saved['plugin_metademands_metademands_id'] ?? $this->fields['plugin_metademands_metademands_id'])
                !== (int) $this->fields['plugin_metademands_metademands_id']) {
            return;
        }
        foreach ($saved as $key => $value) {
            $this->fields[$key] = $value;
        }
    }

    public function showExistingForm($ID, $options = [])
    {
        global $PLUGIN_HOOKS;

        if (!$this->canview()) {
            return false;
        }

        if (!$this->cancreate()) {
            return false;
        }

        $metademand = new Metademand();

        if (isset($options['parent']) && !empty($options['parent'])) {
            $item = $options['parent'];
        }

        if ($ID > 0) {
            $this->check($ID, READ);
            $metademand->getFromDB($this->fields['plugin_metademands_metademands_id']);
        } else {
            // Create item
            if (!isset($item)) {
                return false;
            }
            $options['itemtype'] = get_class($item);
            $options['items_id'] = $item->getID();
            $options['plugin_metademands_metademands_id'] = $item->getID();
            $metademand->getFromDB($item->getID());
            // Create item
            $this->check(-1, CREATE, $options);
            $this->getEmpty();
            $this->fields["plugin_metademands_metademands_id"] = $item->fields['id'];
            $this->fields['color'] = '#000';
        }

        $this->restoreSavedInput((int) $ID);

        $blocks = self::getBlockChoices((int) $this->fields['plugin_metademands_metademands_id']);

        TemplateRenderer::getInstance()->display('@metademands/field_existing_form.html.twig', [
            'action'         => Toolbox::getItemTypeFormURL(Field::class),
            'metademand_id'  => $this->fields['plugin_metademands_metademands_id'],
            'field_id'       => $this->fields['id'] ?? 0,
            'prev_fields_id' => $this->fields['plugin_metademands_fields_id'] ?? 0,
            'type_options'   => self::getFieldTypesOptions(
                self::$field_types,
                $this->fields["plugin_metademands_metademands_id"],
            ),
            'type_rand'      => mt_rand(),
            'rank'           => $this->fields["rank"],
            'rank_choices'   => $blocks['choices'],
            'rank_rand'      => mt_rand(),
            // An existing block title is not added to a block that already has one
            'titled_blocks'  => $blocks['titled'],
            'order'          => $this->getOrderDropdownData($this->fields),
            'is_title_block' => ($this->fields['type'] ?? '') === 'title-block',
            'plugin_web_dir' => PLUGIN_METADEMANDS_WEBDIR,
        ]);

        return true;
    }

    /**
     * @param       $ID
     * @param array $options
     *
     * @return bool
     * @throws \GlpitestSQLError
     */
    public function showForm($ID, $options = [])
    {
        global $PLUGIN_HOOKS;

        if (!$this->canview()) {
            return false;
        }
        if (!$this->cancreate()) {
            return false;
        }
        Html::requireJs('tinymce');

        $metademand = new Metademand();

        if (isset($options['parent']) && !empty($options['parent'])) {
            $item = $options['parent'];
        }

        if ($ID > 0) {
            $this->check($ID, READ);
            $metademand->getFromDB($this->fields['plugin_metademands_metademands_id']);
        } else {
            // Create item
            if (!isset($item)) {
                return false;
            }
            $options['itemtype'] = get_class($item);
            $options['items_id'] = $item->getID();
            $options['plugin_metademands_metademands_id'] = $item->getID();
            $metademand->getFromDB($item->getID());
            // Create item
            $this->check(-1, CREATE, $options);
            $this->getEmpty();
            $this->fields["plugin_metademands_metademands_id"] = $item->fields['id'];
        }

        // Data saved in session
        $this->restoreSavedInput((int) $ID);

        // --- Warnings ---
        $metademand_fields = new self();
        $metafield_itil = false;
        if ($metafields = $metademand_fields->find([
            'plugin_metademands_metademands_id' => $this->fields['plugin_metademands_metademands_id'],
            'item' => 'ITILCategory_Metademands',
        ])) {
            if (count($metafields) > 0) {
                $metafield_itil = true;
            }
        }

        $categories = [];
        if (isset($metademand->fields['itilcategories_id'])) {
            if (is_array(json_decode($metademand->fields['itilcategories_id'], true))) {
                $categories = json_decode($metademand->fields['itilcategories_id'], true);
            }
        }
        $metafield_itil_warning = ($metafield_itil == false && count($categories) > 1);
        $basket_warning = ($metademand->fields['is_basket'] == 0
            && in_array($this->fields['type'] ?? '', ['basket', 'free_input']));

        $customvalues_warning = false;
        if ($ID > 0) {
            $allowed_customvalues_types = FieldCustomvalue::$allowed_customvalues_types;
            $allowed_customvalues_items = FieldCustomvalue::$allowed_customvalues_items;
            if ((in_array($this->fields['type'], $allowed_customvalues_types)
                    || in_array($this->fields['item'], $allowed_customvalues_items))
                && !in_array($this->fields["item"], self::$field_specificobjects)
                && $this->fields['item'] != "Appliance"
                && $this->fields['item'] != "Group") {
                $field_custom = new FieldCustomvalue();
                if (!$field_custom->find(["plugin_metademands_fields_id" => $this->getID()])) {
                    $customvalues_warning = true;
                }
            }
        }

        // --- Type dropdown ---
        // Types the field may switch to, or null when the type is fixed
        $type_list = null;
        $type_rand = null;
        $ajax_url  = PLUGIN_METADEMANDS_WEBDIR . "/ajax/viewtypefields.php?id=" . $this->fields['id'];
        $params_type = [
            'value'         => '__VALUE__',
            'type'          => '__VALUE__',
            'item'          => $this->fields['item'] ?? '',
            'metademands_id' => $this->fields["plugin_metademands_metademands_id"],
            'change_type'   => 1,
        ];

        if ($ID < 1) {
            $type_list = self::$field_types;
        } elseif (in_array($this->fields["type"], ['forminformation', Contractinformation::TYPE], true)) {
            // Fixed: alone in a block of its own, it would stay there as another type; the
            // contract information shows data of the Manageentities plugin, no text of its own
        } elseif (in_array($this->fields["type"], self::$field_title_types)) {
            // The information of the form is added as such (one per metademand, in its block)
            $type_list = array_values(array_diff(self::$field_title_types, ['forminformation']));
        } elseif (in_array($this->fields["type"], self::$field_customvalues_types)) {
            if (in_array($this->fields["item"], Dropdownmultiple::$dropdown_multiple_objects)) {
                $type_list = ["dropdown_multiple"];
            } elseif ($this->fields["item"] == "other" || $this->fields["type"] == "radio" || $this->fields["type"] == "checkbox") {
                $type_list = self::$field_customvalues_types;
            }
        } elseif (in_array($this->fields["type"], self::$field_text_types)) {
            $type_list = self::$field_text_types;
        } elseif (in_array($this->fields["type"], self::$field_date_types)) {
            $type_list = self::$field_date_types;
        } elseif (in_array($this->fields["type"], self::$field_dropdown_types)) {
            $type_list = self::$field_dropdown_types;
        } elseif ($this->fields["type"] == "dropdown_multiple") {
            if (in_array($this->fields["item"], Dropdownmultiple::$dropdown_multiple_objects)) {
                // Fixed type, but the object selector below still needs a rand to listen to
                $type_rand = mt_rand();
            } else {
                $type_list = ["dropdown_multiple"];
            }
        }

        $type_options = null;
        if ($type_list !== null) {
            $type_rand    = mt_rand();
            $type_options = self::getFieldTypesOptions(
                $type_list,
                $this->fields["plugin_metademands_metademands_id"],
            );
        }

        // --- Item/Objet ---
        $params_item = [
            'value'          => '__VALUE__',
            'type'           => '__VALUE__',
            'item'           => $this->fields['item'] ?? '',
            'step'           => 'object',
            'metademands_id' => $this->fields["plugin_metademands_metademands_id"],
            'change_type'    => 1,
        ];
        if ($type_rand) {
            $params_item['rand'] = $type_rand;
        }

        // Either the options of the object selector, or the fixed object, or nothing
        $item_selector = null;
        $item_fixed    = null;
        if ($ID < 1) {
            $item_selector = ['value' => $this->fields["item"] ?? ''];
        } elseif ($this->fields["type"] == "dropdown_meta") {
            $metademand_custom = new FieldCustomvalue();
            if ($metademand_custom->find(["plugin_metademands_fields_id" => $this->fields['id']])) {
                $item_fixed = 'other';
            } else {
                $item_fixed = $this->fields['item'];
            }
        } elseif (in_array($this->fields["type"], self::$field_dropdown_types)) {
            $item_selector = ['value' => $this->fields["item"]];
        } elseif ($this->fields["type"] == "basket") {
            // The type of objects of a basket stays editable after creation: the objects
            // offered in the basket follow it
            $item_selector = ['value' => $this->fields["item"]];
        } elseif ($this->fields["type"] == "dropdown_multiple" && $this->fields["item"] != "other") {
            $item_selector = [
                'value'    => $this->fields["item"],
                'criteria' => Dropdownmultiple::$dropdown_multiple_items,
            ];
        } else {
            $item_fixed = $this->fields['item'] ?? '';
        }

        // --- Entités ---
        if ($ID < 1 && isset($item)) {
            $entities_id  = $item->fields["entities_id"];
            $is_recursive = $item->fields["is_recursive"];
        } else {
            $entities_id  = $this->fields["entities_id"] ?? 0;
            $is_recursive = $this->fields["is_recursive"] ?? 0;
        }

        $blocks = self::getBlockChoices((int) $this->fields['plugin_metademands_metademands_id']);

        TemplateRenderer::getInstance()->display('@metademands/field_form.html.twig', [
            'action'                 => Toolbox::getItemTypeFormURL(Field::class),
            'metademand_id'          => $this->fields['plugin_metademands_metademands_id'],
            'field_id'               => $this->fields['id'] ?? 0,
            'is_new'                 => $ID < 1,
            // Active by default, also for a new field
            'is_active'              => (int) ($this->fields['is_active'] ?? 1) === 1,
            'entities_id'            => $entities_id,
            'is_recursive'           => $is_recursive,
            'item_name'              => $this->fields['name'] ?? '',
            'label2'                 => $this->fields['label2'] ?? '',
            'comment'                => $this->fields['comment'] ?? '',
            'show_label2_required'   => $ID > 0 && in_array($this->fields['type'] ?? '', ['datetime_interval', 'date_interval']),
            'metafield_itil_warning' => $metafield_itil_warning,
            'type'                   => $this->fields['type'] ?? '',
            'type_options'           => $type_options,
            'type_name'              => $type_options === null ? self::getFieldTypesName($this->fields['type'] ?? '') : '',
            // Type picker of a new field (the type is chosen first, then the settings)
            'type_groups'            => $ID < 1 && $type_options !== null ? self::getFieldTypePickerGroups($type_options) : [],
            'type_icon'              => self::getFieldTypeIcon((string) ($this->fields['type'] ?? '')),
            'type_family'            => self::getFieldTypeFamily((string) ($this->fields['type'] ?? '')),
            'type_chosen_name'       => ($this->fields['type'] ?? '') !== '' ? self::getFieldTypesName($this->fields['type']) : '',
            // "Mandatory" of a new field, given back after a refused add (restoreSavedInput())
            'is_mandatory_new'       => !empty($this->fields['_is_mandatory']),
            // Custom values typed in the new field form, given back the same way
            'new_custom_values'      => array_values(array_filter(
                is_array($this->fields['_custom_values'] ?? null) ? $this->fields['_custom_values'] : [],
                'is_array',
            )),
            'new_values_shown'       => $ID < 1 && FieldCustomvalue::hasInitialValues(
                (string) ($this->fields['type'] ?? ''),
                $this->fields['item'] ?? '',
            ),
            'type_rand'              => $type_rand,
            'ajax_url'               => $ajax_url,
            'params_type'            => $params_type,
            'basket_warning'         => $basket_warning,
            'rank'                   => $this->fields["rank"],
            'rank_choices'           => $blocks['choices'],
            'rank_rand'              => mt_rand(),
            'item_selector'          => $item_selector,
            'item_fixed'             => $item_fixed,
            'item_fixed_name'        => $item_fixed === null ? '' : self::getFieldItemsName($this->fields['type'], $item_fixed),
            'params_item'            => $params_item,
            'is_title_block'         => ($this->fields['type'] ?? '') === 'title-block',
            // Neither block nor order: alone in a block of its own, before the others
            'is_form_information'    => ($this->fields['type'] ?? '') === 'forminformation',
            // One per metademand: its card is not offered once there is one
            'has_form_information'   => $ID < 1 && countElementsInTable(self::getTable(), [
                'plugin_metademands_metademands_id' => $this->fields['plugin_metademands_metademands_id'],
                'type'                              => 'forminformation',
            ]) > 0,
            // The blocks that already have a title: a new field cannot be a second one
            'titled_blocks'          => $ID < 1 ? $blocks['titled'] : [],
            'text_hints'             => self::getTextHints(),
            'order'                  => $this->getOrderDropdownData($this->fields),
            'customvalues_warning'   => $customvalues_warning,
            'prev_fields_id'         => $this->fields['plugin_metademands_fields_id'] ?? 0,
            'plugin_web_dir'         => PLUGIN_METADEMANDS_WEBDIR,
            'can_delete'             => $ID > 0 && $this->can($ID, UPDATE),
        ]);

        return true;
    }
    /**
     * Show the field list of a metademand, grouped in one tab per block.
     *
     * @param $item the Metademand the tab is displayed for (typed CommonGLPI by the tab callback)
     *
     * @throws \GlpitestSQLError
     */
    private static function listFields($item)
    {
        global $CFG_GLPI, $PLUGIN_HOOKS;

        $rand = mt_rand();
        $meta_id = $item->getID();
        $canedit = $item->can($meta_id, UPDATE);
        $webdir = PLUGIN_METADEMANDS_WEBDIR;

        $add = null;
        if ($canedit) {
            $add = [
                'modal_new_id' => "metaFieldNewModal{$rand}",
                'modal_existing_id' => "metaFieldExistingModal{$rand}",
                'url_new' => $CFG_GLPI["root_doc"] . "/ajax/viewsubitem.php",
                'url_existing' => $webdir . "/ajax/viewexistingsubitem.php",
                'params' => [
                    'type' => __CLASS__,
                    'parenttype' => get_class($item),
                    $item->getForeignKeyField() => $meta_id,
                    'id' => -1,
                ],
            ];
        }

        // Every field is listed: the search and the type filter of the list run in the browser
        // (field_list.js). The former server-side filter, kept in the session, is no longer
        // applied, as the list offers no way to clear it any more.
        $cond = ['plugin_metademands_metademands_id' => $meta_id];

        $self = new self();
        $data = $self->find($cond, ['rank', 'order']);

        $fieldparameter = new FieldParameter();
        $field_custom = new FieldCustomvalue();

        // Batch-load all related data for this metademand's fields (avoids N+1 per field)
        $all_ids_for_preload = array_column(is_array($data) ? $data : [], 'id');
        FieldParameter::preloadForFields($all_ids_for_preload);
        FieldCustomvalue::preloadForFields($all_ids_for_preload);
        FieldOption::preloadForFields($all_ids_for_preload);
        Freetablefield::preloadForFields($all_ids_for_preload);

        $allowed_customvalues_types = FieldCustomvalue::$allowed_customvalues_types;
        $allowed_customvalues_items = FieldCustomvalue::$allowed_customvalues_items;

        $new_types = [];
        if (isset($PLUGIN_HOOKS['metademands'])) {
            foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                $new_fields = self::addPluginDropdownFieldItems($plug);
                if (Plugin::isPluginActive($plug) && is_array($new_fields)) {
                    foreach ($new_fields as $plugin) {
                        foreach ($plugin as $k => $field) {
                            $new_types[] = $k;
                        }
                    }
                }
            }
        }

        $blocks = [];
        $databyblocks = [];
        foreach ($data as $id => $value) {
            $databyblocks[$value['rank']][] = $data[$id];
        }

        foreach ($databyblocks as $blockid => $blockfields) {
            $i = 0;
            foreach ($blockfields as $value) {
                if ($value['type'] == 'title-block' && $value['rank'] == $blockid) {
                    $i++;
                    if ($i > 0) {
                        // The number of the block is shown before its name (templates/field_list.html.twig)
                        $blocks[$blockid] = $value['name'];
                    }
                }
                if ($i == 0) {
                    $blocks[$blockid] = __('Block', 'metademands') . " " . $value['rank'];
                }
            }
        }

        $block_fields = [];
        foreach ($blocks as $idblock => $block) {
            foreach ($data as $value) {
                if ($idblock == $value['rank']) {
                    $block_fields[$idblock][] = $value;
                }
            }
        }

        $searchOption = Search::getOptions('Ticket');
        $debug = isset($_SESSION['glpi_use_mode']) && $_SESSION['glpi_use_mode'] == Session::DEBUG_MODE;
        $is_order = $item->fields['is_order'] == 1;
        $form_url = self::getFormURL();

        $panels = [];
        // Blocks a field shows depending on its value (FieldOption::hidden_block)
        $conditional_blocks = [];
        // Fields an active field shows depending on its value (FieldOption::hidden_link)
        $conditional_fields = [];
        foreach ($block_fields as $idblock => $blockdata) {
            // Orders with gaps, or a block title that is not first (fixBlockOrders())
            $fix_orders = self::needsOrderFix($blockdata);

            $rows = [];
            if (is_array($blockdata) && count($blockdata) > 0) {
                // Init navigation list for field items
                Session::initNavigateListItems($self->getType(), self::getTypeName(1));

                foreach ($blockdata as $value) {
                    Session::addToNavigateListItems($self->getType(), $value['id']);

                    // N+1 fix: load per-field data from static cache (preloaded before this loop)
                    $fp_cur = FieldParameter::getFromStaticCache((int) $value['id']);
                    if ($fp_cur === false) {
                        $fp_cur = $fieldparameter->getFromDBByCrit(['plugin_metademands_fields_id' => $value['id']])
                            ? $fieldparameter->fields
                            : null;
                    }
                    $fc_cur = FieldCustomvalue::getFromStaticCache((int) $value['id']);
                    if ($fc_cur === false) {
                        $fc_cur = $field_custom->find(["plugin_metademands_fields_id" => $value['id']]) ?: [];
                    }
                    $fo_cur = FieldOption::getFromStaticCache((int) $value['id']);
                    if ($fo_cur === false) {
                        $fo_cur = (new FieldOption())->find(["plugin_metademands_fields_id" => $value['id']]) ?: [];
                    }

                    $needs_custom = self::needsCustomValues($value, $allowed_customvalues_types, $allowed_customvalues_items, $new_types);

                    // Label
                    $name = $value['name'] ?? '';
                    $label = empty(trim($name)) ? __('ID') . " - " . $value['id'] : $name;

                    // Type / object
                    $type_label = self::getFieldTypesName($value['type']);
                    if ($value['type'] == 'parent_field') {
                        $parent_opt = count($fo_cur) > 0 ? reset($fo_cur) : null;
                        if ($parent_opt) {
                            $parent_field = new self();
                            if ($parent_field->getFromDB($parent_opt['parent_field_id'])) {
                                $type_label .= empty(trim($parent_field->fields['name']))
                                    ? " ( ID - " . ($value['parent_field_id'] ?? '') . ")"
                                    : " (" . $parent_field->fields['name'] . ")";
                            }
                        }
                    }
                    $itemtypename = self::getFieldItemsName($value['type'], $value['item']);
                    if ($itemtypename != \Dropdown::EMPTY_VALUE) {
                        $type_label .= " (" . $itemtypename . ")";
                    }

                    // Value to check, as plain text
                    $value_to_check_label = '';
                    if (count($fo_cur) > 1) {
                        $value_to_check_label = __('Multiples', 'metademands');
                    } elseif (count($fo_cur) === 0) {
                        $value_to_check_label = \Dropdown::EMPTY_VALUE;
                    } else {
                        foreach ($fo_cur as $opt) {
                            $datao = [
                                'item' => $value['item'],
                                'type' => $value['type'],
                                'id' => $value['id'],
                                'check_value' => $opt['check_value'],
                                'parent_field_id' => $opt['parent_field_id'],
                                'check_type_value' => $opt['check_type_value'],
                                'check_value_regex' => $opt['check_value_regex'],
                                'custom_values' => $value['custom_values'] ?? [],
                            ];
                            if (isset($value['type'])
                                && in_array($value['type'], $allowed_customvalues_types)
                                || in_array($value['item'], $allowed_customvalues_items)) {
                                $datao['custom_values'] = count($fc_cur) > 0 ? $fc_cur : [];
                            }
                            $value_to_check_label .= FieldOption::getValueToCheck($datao);
                        }
                    }

                    // Object field
                    $object_field_label = \Dropdown::EMPTY_VALUE;
                    if ($fp_cur
                        && $fp_cur['used_by_ticket']
                        && !in_array($value['type'], ['text', 'email', 'tel', 'url'], true)) {
                        $object_field_label = $searchOption[$fp_cur['used_by_ticket']]['name'];
                    }

                    // Field of the parent meta-demand the field is prefilled with
                    $prefill_label = '';
                    if ((int) ($fp_cur['parent_fields_id'] ?? 0) > 0) {
                        $prefill_field = new self();
                        if ($prefill_field->getFromDB((int) $fp_cur['parent_fields_id'])) {
                            $prefill_label = \Dropdown::getDropdownName(
                                'glpi_plugin_metademands_metademands',
                                $prefill_field->fields['plugin_metademands_metademands_id'],
                            ) . ' - ' . (empty(trim($prefill_field->fields['name']))
                                ? __('ID') . ' ' . $prefill_field->getID()
                                : $prefill_field->fields['name']);
                        }
                    }
                    // Date field compared with another one
                    $date_compare_label = '';
                    if (in_array($value['type'], Date::COMPARABLE_TYPES, true)
                        && (int) ($fp_cur['date_compare_fields_id'] ?? 0) > 0) {
                        $date_compare_label = Date::getCompareLabel(
                            (string) ($fp_cur['date_compare_operator'] ?? Date::DEFAULT_COMPARE_OPERATOR),
                            (int) $fp_cur['date_compare_fields_id'],
                        );
                    }
                    // Tasks launched by the field
                    $task_names = [];
                    foreach ($fo_cur as $opt) {
                        if (empty($opt['plugin_metademands_tasks_id'])) {
                            continue;
                        }
                        $metatask = new Task();
                        if (!$metatask->getFromDB($opt['plugin_metademands_tasks_id'])) {
                            continue;
                        }
                        if ($metatask->fields['type'] == Task::METADEMAND_TYPE) {
                            $metachildtask = new MetademandTask();
                            if ($metachildtask->getFromDBByCrit(
                                ["plugin_metademands_tasks_id" => $opt['plugin_metademands_tasks_id']],
                            )) {
                                $task_names[] = \Dropdown::getDropdownName(
                                    'glpi_plugin_metademands_metademands',
                                    $metachildtask->fields['plugin_metademands_metademands_id'],
                                );
                            }
                        } else {
                            $task_names[] = $metatask->getName();
                        }
                    }

                    // What the field is missing, named so that the list points at it
                    $warnings = [];
                    if (!$fp_cur) {
                        $warnings[] = __('Missing parameters', 'metademands');
                    }
                    if ($needs_custom && !$fc_cur) {
                        $warnings[] = __('Missing values', 'metademands');
                    }

                    // Blocks this field shows depending on its value
                    $shown_blocks = [];
                    foreach ($fo_cur as $opt) {
                        if ((int) $opt['hidden_block'] > 0) {
                            $shown_blocks[] = (int) $opt['hidden_block'];
                            // The field the block depends on, named in the header of that block
                            $conditional_blocks[(int) $opt['hidden_block']][(int) $value['id']] = $label;
                        }
                    }
                    $shown_blocks = array_values(array_unique($shown_blocks));

                    // Fields this field shows depending on its value (FieldOption::hidden_link): the
                    // wizard hides them at first, unless this field is inactive (no option applies)
                    if ((int) ($value['is_active'] ?? 1) === 1) {
                        foreach ($fo_cur as $opt) {
                            if ((int) $opt['hidden_link'] > 0) {
                                $conditional_fields[(int) $opt['hidden_link']][(int) $value['id']] = $label;
                            }
                        }
                    }

                    $rows[] = [
                        'order' => $value['order'],
                        'id' => $value['id'],
                        'rank' => (int) $value['rank'],
                        'type' => $value['type'],
                        'icon' => self::getFieldTypeIcon((string) $value['type']),
                        'has_warning' => $warnings !== [],
                        'warnings' => $warnings,
                        'label' => $label,
                        'url' => Toolbox::getItemTypeFormURL(__CLASS__) . "?id=" . $value['id'],
                        'type_label' => $type_label,
                        'base_type_label' => self::getFieldTypesName($value['type']),
                        // Switched from the list itself (ajax/fieldactive.php)
                        'is_active' => (int) ($value['is_active'] ?? 1) === 1,
                        'is_mandatory' => $fp_cur ? $fp_cur['is_mandatory'] == 1 : false,
                        // Switched from the list itself (ajax/fieldmandatory.php), as its form offers it
                        'can_be_mandatory' => $fp_cur
                            && !in_array($value['type'], FieldParameter::NOT_MANDATORY_TYPES, true),
                        'is_basket' => $is_order && ($fp_cur['is_basket'] ?? 0) == 1,
                        'value_to_check_label' => $value_to_check_label === \Dropdown::EMPTY_VALUE ? '' : $value_to_check_label,
                        'shown_blocks' => $shown_blocks,
                        'object_field_label' => $object_field_label === \Dropdown::EMPTY_VALUE ? '' : $object_field_label,
                        'parent_prefill_label' => $prefill_label,
                        'date_compare_label' => $date_compare_label,
                        'task_names' => $task_names,
                        'debug_order' => $debug ? $value['order'] : null,
                    ];
                }
            }

            // The block of the information of the form: nothing is added, moved in or out
            $is_form_information = (int) $idblock === Forminformation::BLOCK
                && in_array('forminformation', array_column($blockdata, 'type'), true);

            $panels[] = [
                'id' => $idblock,
                'name' => $is_form_information
                    ? Forminformation::getTypeName(1)
                    : ($blocks[$idblock] ?? (__('Block', 'metademands') . ' ' . $idblock)),
                'is_form_information' => $is_form_information,
                'fix_orders' => $fix_orders,
                'warning_count' => count(array_filter($rows, static fn(array $row): bool => $row['has_warning'])),
                'rows' => $rows,
            ];
        }

        // A block another field shows depending on its value is hidden at first: the fields
        // it depends on are listed with it
        foreach ($panels as &$panel) {
            $panel['is_conditional']    = isset($conditional_blocks[$panel['id']]);
            $panel['condition_sources'] = [];
            foreach ($conditional_blocks[$panel['id']] ?? [] as $source_id => $source_label) {
                $panel['condition_sources'][] = ['id' => $source_id, 'label' => $source_label];
            }
            // Likewise a field: hidden until one of these fields shows it
            foreach ($panel['rows'] as $index => $row) {
                $panel['rows'][$index]['shown_by'] = [];
                foreach ($conditional_fields[$row['id']] ?? [] as $source_id => $source_label) {
                    $panel['rows'][$index]['shown_by'][] = ['id' => $source_id, 'label' => $source_label];
                }
            }
        }
        unset($panel);

        // Every field to complete, named, for the alert above the list
        $to_complete = [];
        $type_filter = [];
        foreach ($panels as $panel) {
            foreach ($panel['rows'] as $row) {
                if ($row['has_warning']) {
                    $to_complete[] = ['id' => $row['id'], 'label' => $row['label'], 'warnings' => $row['warnings']];
                }
                $type_filter[$row['type']] = $row['base_type_label'];
            }
        }
        asort($type_filter);

        TemplateRenderer::getInstance()->display('@metademands/field_list.html.twig', [
            'meta_id' => $meta_id,
            'preview_url' => $webdir . '/ajax/previewMetademand.php',
            'move_url' => $webdir . '/ajax/movefield.php',
            'mandatory_url' => $webdir . '/ajax/fieldmandatory.php',
            'active_url' => $webdir . '/ajax/fieldactive.php',
            // Edited in place under the line of a field: its parameters, then its label
            'parameters_url' => $webdir . '/ajax/fieldparameters.php',
            // "Preview" button: the form as the requesters fill it, in a new browser tab
            'render_url' => $webdir . '/front/wizard.form.php?metademands_id=' . (int) $meta_id
                . '&step=' . Metademand::STEP_SHOW . '&render=1',
            'rename_url' => $webdir . '/ajax/fieldname.php',
            'form_url' => $form_url,
            'itemtype' => __CLASS__,
            'canedit' => $canedit,
            'add' => $add,
            'massive_container' => 'massMetaFields' . $rand,
            'purge_form_id' => 'purgeMetaField' . $rand,
            'panels' => $panels,
            // Highest number of a block, for the "Change the block number" of each block
            'max_block' => self::MAX_FIELDS,
            'to_complete' => $to_complete,
            'type_filter' => $type_filter,
        ]);
    }

    /**
     * The "Block" dropdown of the field forms: every block of the page, named by its title,
     * and the blocks that already have an active one (a new block title is not offered them,
     * see field_type_picker.js and prepareInputForAdd(); an inactive title does not count,
     * its block has no title in the wizard).
     *
     * @param int $metademands_id
     *
     * @return array{choices: array<int, string>, titled: list<array{rank: int, title: string}>}
     */
    private static function getBlockChoices(int $metademands_id): array
    {
        $titles  = FieldOption::getBlockTitles($metademands_id);
        $choices = [];
        for ($rank = 1; $rank <= self::MAX_FIELDS; $rank++) {
            $choices[$rank] = FieldOption::getBlockLabel($rank, $titles);
        }
        $titled = [];
        foreach (FieldOption::getBlockTitles($metademands_id, true) as $rank => $title) {
            $titled[] = ['rank' => $rank, 'title' => $title];
        }

        return ['choices' => $choices, 'titled' => $titled];
    }

    /**
     * What the additional label and the comments of a field become in the wizard, by type,
     * shown under them in the field form ('' for the other types). See displayFieldByType(),
     * Information::showWizardField(), Link::showWizardField(), the intervals and the titles.
     *
     * @return array<string, array{label2: string, comment: string}>
     */
    public static function getTextHints(): array
    {
        $default = [
            'label2'  => __('Shown under the field, as a help text', 'metademands'),
            'comment' => __('Shown in a tooltip next to the label', 'metademands'),
        ];
        $placeholder = __('Placeholder: the text shown in the field while it is empty', 'metademands');
        $title = [
            'label2'  => __('Shown in a tooltip next to the title', 'metademands'),
            'comment' => __('Shown under the title', 'metademands'),
        ];
        $interval = [
            'label2'  => __('Label of the end date', 'metademands'),
            'comment' => $default['comment'],
        ];

        return [
            ''                  => $default,
            'text'              => ['comment' => $placeholder] + $default,
            'tel'               => ['comment' => $placeholder] + $default,
            'email'             => ['comment' => $placeholder] + $default,
            'url'               => ['comment' => $placeholder] + $default,
            'textarea'          => ['comment' => $placeholder] + $default,
            'informations'      => [
                'label2'  => __('Content of the information block, after the comments', 'metademands'),
                'comment' => __('Content of the information block', 'metademands'),
            ],
            'forminformation'   => [
                'label2'  => __('Content of the information block, after the comments', 'metademands'),
                'comment' => __('Content of the information block', 'metademands'),
            ],
            // The card of the customer is drawn by Manageentities: no text of the field shows
            Contractinformation::TYPE => [
                'label2'  => __('Not shown', 'metademands'),
                'comment' => __('Not shown', 'metademands'),
            ],
            'date_interval'     => $interval,
            'datetime_interval' => $interval,
            'link'              => ['label2' => __('Text of the button, when the link is shown as a button', 'metademands')] + $default,
            'title'             => $title,
            'title-block'       => $title,
        ];
    }

    /**
     * Tabler icon of a field type, for the field list of the "Wizard creation" tab and the
     * type picker of the new field form
     */
    public static function getFieldTypeIcon(string $type): string
    {
        return match ($type) {
            'title' => 'ti-heading',
            'title-block' => 'ti-layout-navbar',
            'informations' => 'ti-info-circle',
            'forminformation' => 'ti-info-square-rounded',
            Contractinformation::TYPE => 'ti-file-certificate',
            'text' => 'ti-cursor-text',
            'tel' => 'ti-phone',
            'email' => 'ti-mail',
            'url', 'link' => 'ti-link',
            'textarea' => 'ti-align-left',
            'dropdown', 'dropdown_meta' => 'ti-list',
            'dropdown_multiple' => 'ti-list-check',
            'dropdown_object' => 'ti-database',
            'dropdown_ldap' => 'ti-address-book',
            'checkbox' => 'ti-checkbox',
            'radio' => 'ti-circle-dot',
            'yesno' => 'ti-toggle-right',
            'number' => 'ti-123',
            'range' => 'ti-adjustments-horizontal',
            'freetable' => 'ti-table',
            'date' => 'ti-calendar',
            'time' => 'ti-clock',
            'datetime' => 'ti-calendar-time',
            'date_interval', 'datetime_interval' => 'ti-calendar-event',
            'upload' => 'ti-paperclip',
            'basket' => 'ti-basket',
            'signature' => 'ti-signature',
            'parent_field' => 'ti-arrow-back-up',
            default => 'ti-forms',
        };
    }

    /**
     * Families of the type picker of the new field form, in display order: the types of
     * other plugins go to the last one
     */
    private const FIELD_TYPE_FAMILIES = [
        'layout'   => ['forminformation', 'title-block', 'title', 'informations', 'contractinformation'],
        'text'     => ['text', 'textarea', 'email', 'tel', 'url', 'signature'],
        'choice'   => ['yesno', 'radio', 'checkbox', 'dropdown_meta', 'dropdown_multiple'],
        'glpi'     => ['dropdown', 'dropdown_object', 'dropdown_ldap'],
        'date'     => ['number', 'range', 'date', 'time', 'datetime', 'date_interval', 'datetime_interval'],
        'advanced' => ['upload', 'link', 'freetable', 'basket', 'parent_field'],
    ];

    /**
     * Family of a field type in the type picker
     */
    public static function getFieldTypeFamily(string $type): string
    {
        foreach (self::FIELD_TYPE_FAMILIES as $family => $types) {
            if (in_array($type, $types, true)) {
                return $family;
            }
        }

        return 'advanced';
    }

    /**
     * One line explaining a field type, in the type picker of the new field form
     */
    public static function getFieldTypeDescription(string $type): string
    {
        return match ($type) {
            'title-block'       => __('Starts a new block of the form', 'metademands'),
            'title'             => __('Heading of a section in a block', 'metademands'),
            'informations'      => __('Help or warning shown to the requester', 'metademands'),
            'forminformation'   => __('Presentation of the form, above its first block (first tab when the blocks are tabs)', 'metademands'),
            Contractinformation::TYPE => __('Contract of the customer (Manageentities), shown only when there is one', 'metademands'),
            'text'              => __('Short answer on one line', 'metademands'),
            'textarea'          => __('Long answer, rich text possible', 'metademands'),
            'email'             => __('Checked email address', 'metademands'),
            'tel'               => __('Checked phone number', 'metademands'),
            'url'               => __('Address of a web page', 'metademands'),
            'signature'         => __('Signature drawn with the mouse or a finger', 'metademands'),
            'yesno'             => __('Two-way choice, buttons or switch', 'metademands'),
            'radio'             => __('One choice among your values', 'metademands'),
            'checkbox'          => __('Several choices among your values', 'metademands'),
            'dropdown_meta'     => __('Your values, or urgency, impact, priority…', 'metademands'),
            'dropdown_multiple' => __('Several choices in a list', 'metademands'),
            'dropdown'          => __('A GLPI dropdown: location, category…', 'metademands'),
            'dropdown_object'   => __('User, group, asset, ticket…', 'metademands'),
            'dropdown_ldap'     => __('Value read from an LDAP directory', 'metademands'),
            'number'            => __('Numeric value, with bounds', 'metademands'),
            'range'             => __('Slider between two bounds', 'metademands'),
            'date'              => __('A day', 'metademands'),
            'time'              => __('A time', 'metademands'),
            'datetime'          => __('A day and a time', 'metademands'),
            'date_interval'     => __('From… to…', 'metademands'),
            'datetime_interval' => __('From… to…, with the times', 'metademands'),
            'upload'            => __('Files attached to the ticket', 'metademands'),
            'link'              => __('Button or link to a page', 'metademands'),
            'freetable'         => __('Lines typed by the requester', 'metademands'),
            'basket'            => __('Items with quantities', 'metademands'),
            'parent_field'      => __('Value of a field of the parent form', 'metademands'),
            default             => '',
        };
    }

    /**
     * Types offered by the type picker of the new field form, grouped by family
     *
     * @param array<string, string> $type_options type => name, see getFieldTypesOptions()
     *
     * @return list<array{key: string, label: string, types: list<array{type: string, name: string, icon: string, description: string}>}>
     */
    public static function getFieldTypePickerGroups(array $type_options): array
    {
        $labels = [
            'layout'   => __('Layout', 'metademands'),
            'text'     => __('Text input', 'metademands'),
            'choice'   => __('Choices', 'metademands'),
            'glpi'     => __('GLPI data', 'metademands'),
            'date'     => __('Numbers and dates', 'metademands'),
            'advanced' => __('Files and advanced', 'metademands'),
        ];

        $types_by_family = array_fill_keys(array_keys($labels), []);
        // Known types in the order of their family, then the types of other plugins
        $ordered = array_merge(...array_values(self::FIELD_TYPE_FAMILIES));
        $keys = array_keys($type_options);
        usort($keys, static function ($a, $b) use ($ordered) {
            $rank_a = array_search($a, $ordered, true);
            $rank_b = array_search($b, $ordered, true);
            return ($rank_a === false ? PHP_INT_MAX : $rank_a) <=> ($rank_b === false ? PHP_INT_MAX : $rank_b);
        });
        foreach ($keys as $type) {
            $type = (string) $type;
            if ($type === '' || $type === '0') {
                continue;
            }
            $types_by_family[self::getFieldTypeFamily($type)][] = [
                'type'        => $type,
                'name'        => (string) $type_options[$type],
                'icon'        => self::getFieldTypeIcon($type),
                'description' => self::getFieldTypeDescription($type),
            ];
        }

        $groups = [];
        foreach ($types_by_family as $key => $types) {
            if ($types !== []) {
                $groups[] = ['key' => $key, 'label' => $labels[$key], 'types' => $types];
            }
        }

        return $groups;
    }

    /**
     * Does this field require custom values to be configured?
     *
     * Extracted verbatim from the condition the field list used to repeat three times.
     *
     * @param array $value  field row
     * @param array $allowed_types
     * @param array $allowed_items
     * @param array $new_types itemtypes contributed by other plugins
     *
     * @return bool
     */
    private static function needsCustomValues($value, $allowed_types, $allowed_items, $new_types)
    {
        return (isset($value['type'])
                && in_array($value['type'], $allowed_types)
                && $value['item'] != "ITILCategory_Metademands"
                && !in_array($value["item"], self::$field_specificobjects)
                && !in_array($value['item'], $new_types))
            || (in_array($value['item'], $allowed_items)
                && $value['item'] != 'Appliance'
                && $value['item'] != 'Group');
    }

    /**
     * Show field types dropdown
     *
     * @param  $name
     * @param array $param
     *
     * @return integer|string dropdown id/rand as returned by \Dropdown::showFromArray()
     * @throws \GlpitestSQLError
     */
    public static function dropdownFieldTypes($type_fields, $param = [])
    {
        return \Dropdown::showFromArray(
            'type',
            self::getFieldTypesOptions($type_fields, $param['metademands_id'] ?? 0),
            $param,
        );
    }

    /**
     * Choices of the field types dropdown, completed with the types of the plugins
     * and without "parent field" when the metademand has no parent field to offer.
     *
     * @param array $type_fields    types to offer
     * @param int   $metademands_id metademand the field belongs to
     *
     * @return array<int|string, string> type => name
     */
    public static function getFieldTypesOptions($type_fields, $metademands_id): array
    {
        global $PLUGIN_HOOKS;

        if (isset($PLUGIN_HOOKS['metademands'])) {
            foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                $new_fields = self::addPluginTextFieldItems($plug);
                if (Plugin::isPluginActive($plug) && is_array($new_fields)) {
                    $type_fields = array_merge($type_fields, $new_fields);
                }
            }
        }

        $options = [];
        foreach ($type_fields as $key => $types) {
            // The contract information is read from the Manageentities plugin
            if ($types === Contractinformation::TYPE && !Contractinformation::isAvailable()) {
                continue;
            }
            //delete type parent_field if no parent metademand & not field
            if ($types == 'parent_field') {
                $metademands_parent = MetademandTask::getAncestorOfMetademandTask($metademands_id);
                $list_fields = [];
                $field = new self();
                foreach ($metademands_parent as $parent_id) {
                    $condition = [
                        'plugin_metademands_metademands_id' => $parent_id,
                        ['NOT' => ['type' => ['parent_field', 'upload']]],
                    ];
                    $datas_fields = $field->find($condition, ['rank', 'order']);
                    foreach ($datas_fields as $data_field) {
                        $list_fields[$data_field['id']] = $data_field['name'];
                    }
                }

                if (count($metademands_parent) == 0) {
                    continue;
                } elseif (count($list_fields) == 0) {
                    continue;
                }
            }
            if (empty($types)) {
                $options[$key] = self::getFieldTypesName($types);
            } else {
                $options[$types] = self::getFieldTypesName($types);
            }
        }

        return $options;
    }

    /**
     * get field types name
     *
     * @param string $value
     *
     * @return string types
     */
    public static function getFieldTypesName($value = '')
    {
        global $PLUGIN_HOOKS;

        $class = self::getClassFromType($value);

        switch ($value) {
            case 'title':
            case 'title-block':
            case 'informations':
            case 'forminformation':
            case Contractinformation::TYPE:
            case 'text':
            case 'tel':
            case 'email':
            case 'url':
            case 'textarea':
            case 'dropdown_meta':
            case 'dropdown_object':
            case 'dropdown':
            case 'dropdown_multiple':
            case 'dropdown_ldap':
            case 'checkbox':
            case 'radio':
            case 'yesno':
            case 'number':
            case 'range':
            case 'freetable':
            case 'date':
            case 'time':
            case 'datetime':
            case 'date_interval':
            case 'datetime_interval':
            case 'upload':
            case 'link':
            case 'basket':
            case 'signature':
                return $class::getTypeName();
            case 'parent_field':
                return __('Father\'s field', 'metademands');
            default:
                if (isset($PLUGIN_HOOKS['metademands'])) {
                    foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                        $new_fields = self::getPluginFieldTypesName($plug);

                        if (Plugin::isPluginActive($plug)
                            && is_array($new_fields)) {
                            if (isset($new_fields[$value])) {
                                return $new_fields[$value];
                            } else {
                                continue;
                            }
                            return \Dropdown::EMPTY_VALUE;
                        }
                    }
                }
                return \Dropdown::EMPTY_VALUE;
        }
    }


    /**
     * Load fields from plugins
     *
     * @param $plug
     */
    public static function addPluginCaseCustomFields($plug, $name, $p)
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
                if ($item && is_callable([$item, 'addCaseCustomFields'])) {
                    return $item->addCaseCustomFields($name, $p);
                }
            }
        }
    }

    /**
     * Load fields from plugins
     *
     * @param $plug
     */
    public static function showPluginFieldCase(
        $plug,
        $metademands_data,
        $data,
        $on_order = false,
        $itilcategories_id = 0,
        $idline = 0
    ) {
        global $PLUGIN_HOOKS;

        $dbu = new DbUtils();

        if (isset($PLUGIN_HOOKS['metademands'][$plug])) {
            $pluginclasses = $PLUGIN_HOOKS['metademands'][$plug];

            foreach ($pluginclasses as $pluginclass) {
                if (!class_exists($pluginclass)) {
                    continue;
                }

                $item = $dbu->getItemForItemtype($pluginclass);
                if ($item && is_callable([$item, 'showFieldCase'])) {
                    echo $item->showFieldCase(
                        $metademands_data,
                        $data,
                        $on_order = false,
                        $itilcategories_id = 0,
                        $idline = 0,
                    );
                }
            }
        }
    }


    /**
     * Load fields from plugins
     *
     * @param $plug
     */
    public static function addPluginFieldItems($plug)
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
                if ($item && is_callable([$item, 'addFieldItems'])) {
                    return $item->addFieldItems();
                }
            }
        }
    }

    /**
     * Load fields from plugins
     *
     * @param $plug
     */
    public static function addPluginDropdownFieldItems($plug)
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
                if ($item && is_callable([$item, 'addDropdownFieldItems'])) {
                    return $item->addDropdownFieldItems();
                }
            }
        }
    }

    /**
     * Load fields from plugins
     *
     * @param $plug
     */
    public static function addPluginDropdownMultipleFieldItems($plug)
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
                if ($item && is_callable([$item, 'addDropdownMultipleFieldItems'])) {
                    return $item->addDropdownMultipleFieldItems();
                }
            }
        }
    }


    /**
     * Load fields from plugins
     *
     * @param $plug
     *
     * @return void
     */
    public static function addPluginTextFieldItems($plug)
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
                if ($item && is_callable([$item, 'addTextFieldItems'])) {
                    return $item->addTextFieldItems();
                }
            }
        }
    }

    /**
     * Load fields from plugins
     *
     * @param $plug
     */
    public static function getPluginFieldTypesName($plug)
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
                if ($item && is_callable([$item, 'getFieldTypesName'])) {
                    return $item->getFieldTypesName();
                }
            }
        }
    }

    /**
     * Load fields from plugins
     *
     * @param $plug
     */
    public static function getPluginFieldItemsName($plug)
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
                if ($item && is_callable([$item, 'getFieldItemsName'])) {
                    return $item->getFieldItemsName();
                }
            }
        }
    }


    /**
     * saves data fields option from plugins
     *
     * @param $plug
     */
    public static function getPluginSaveOptions($plug, $params)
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
                    if ($item && is_callable([$item, 'saveOptions'])) {
                        return $item->saveOptions($params);
                    }
                }
            }
        }
    }

    /**
     * Show field item dropdown
     *
     * @param  $name
     * @param array $param
     *
     * @return false|int|string of items
     */
    public static function dropdownFieldItems($typefield, $param = [])
    {
        global $PLUGIN_HOOKS;

        $p = [];
        foreach ($param as $key => $val) {
            $p[$key] = $val;
        }

        $name = "item";

        $type_fields = Dropdownmeta::$dropdown_meta_items;
        $type_fields_multiple = Dropdownmultiple::$dropdown_multiple_items;
        if (isset($p["criteria"])) {
            $type_fields_multiple = $p["criteria"];
        }

        switch ($typefield) {
            case "dropdown_multiple":
                if (isset($p["with_empty_value"])
                    && $p["with_empty_value"] == true) {
                    $options[0] = \Dropdown::EMPTY_VALUE;
                }

                foreach ($type_fields_multiple as $key => $items) {
                    if (empty($items)) {
                        $options[$key] = self::getFieldItemsName("dropdown_multiple", $items);
                    } else {
                        $options[$items] = self::getFieldItemsName("dropdown_multiple", $items);
                    }
                }
                if (isset($PLUGIN_HOOKS['metademands'])) {
                    foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                        $new_fields = self::addPluginDropdownMultipleFieldItems($plug);
                        if (Plugin::isPluginActive($plug) && is_array($new_fields)) {
                            $options = array_merge_recursive($options, $new_fields);
                        }
                    }
                }
                return \Dropdown::showFromArray($name, $options, $p);
            case "dropdown":
                $options = \Dropdown::getStandardDropdownItemTypes();
                if (isset($p["with_empty_value"])
                    && $p["with_empty_value"] == true) {
                    $allowedDropdownValues[0] = \Dropdown::EMPTY_VALUE;
                    $options = array_merge($allowedDropdownValues, $options);
                }

                return \Dropdown::showFromArray($name, $options, $p);
            case "dropdown_meta":
                if (isset($p["with_empty_value"])
                    && $p["with_empty_value"] == true) {
                    $options[0] = \Dropdown::EMPTY_VALUE;
                }
                foreach ($type_fields as $key => $items) {
                    if (empty($items)) {
                        $options[$key] = self::getFieldItemsName("dropdown_meta", $items);
                    } else {
                        $options[$items] = self::getFieldItemsName("dropdown_meta", $items);
                    }
                }
                if (isset($PLUGIN_HOOKS['metademands'])) {
                    foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                        $new_fields = self::addPluginDropdownFieldItems($plug);
                        if (Plugin::isPluginActive($plug) && is_array($new_fields)) {
                            $options = array_merge_recursive($options, $new_fields);
                        }
                    }
                }
                return \Dropdown::showFromArray($name, $options, $p);
            case "dropdown_object":
                $options = self::getGlpiObject();
                if (isset($p["with_empty_value"])
                    && $p["with_empty_value"] == true) {
                    $allowedDropdownValues[0] = \Dropdown::EMPTY_VALUE;
                    $options = array_merge($allowedDropdownValues, $options);
                }
                return \Dropdown::showFromArray($name, $options, $p);
            case "basket":
                $options = new Basketobjecttype();
                return $options->Dropdown(["name" => $name, 'value' => $p['value']]);
            default:

                if (isset($PLUGIN_HOOKS['metademands'])) {
                    foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                        $newcase = self::addPluginCaseCustomFields($plug, $name, $p);
                    }
                    return $newcase;
                }
                break;
        }
    }

    /**
     * get field items name
     *
     * @param string $value
     *
     * @return string item
     */
    public static function getFieldItemsName($type = '', $value = '')
    {
        global $PLUGIN_HOOKS;

        // The `item` column is NULL for fields bound to no object, and null is not a valid
        // array offset any more (PHP 8.5)
        $value ??= '';

        switch ($type) {
            case 'basket':
                $basketobject = new Basketobjecttype();
                $name = \Dropdown::EMPTY_VALUE;
                if ($basketobject->getFromDB($value)) {
                    $name = $basketobject->getName();
                }
                return $name;
        }

        switch ($value) {
            case 'other':
                return __('My values', 'metademands');
            case 'ITILCategory_Metademands':
                return __('Category of the metademand', 'metademands');
            case 'mydevices':
                return __('My devices');
            case 'urgency':
                return __('Urgency');
            case 'impact':
                return __('Impact');
            case 'priority':
                return __('Priority');
            case 'user':
                return __('User');
            case 'appliance':
                return __('Appliance');
            default:
                if (isset($PLUGIN_HOOKS['metademands'])) {
                    foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                        $new_fields = self::getPluginFieldItemsName($plug);
                        if (Plugin::isPluginActive($plug)
                            && is_array($new_fields)) {
                            if (isset($new_fields[$value])) {
                                return $new_fields[$value];
                            } else {
                                continue;
                            }
                            return \Dropdown::EMPTY_VALUE;
                        }
                    }
                }
                $dbu = new DbUtils();
                if (!is_numeric($value)) {
                    if ($value != null && $item = $dbu->getItemForItemtype($value)) {
                        if (is_callable([$item, 'getTypeName'])) {
                            return $item::getTypeName();
                        }
                    }
                }
                return \Dropdown::EMPTY_VALUE;
        }
    }


    /**
     * Load fields from plugins
     *
     * @param $plug
     */
    public static function getPluginFieldItemsType($plug)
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
                if ($item && is_callable([$item, 'getFieldItemsType'])) {
                    return $item->getFieldItemsType();
                }
            }
        }
    }


    /**
     * Render the label / value cells of a field for the ticket content (§4.8 of
     * docs/TWIG_MIGRATION.md), to be appended to $result[rank]['content'] by the
     * displayFieldItems() implementations.
     *
     * $title_style is the inline CSS of the title cell computed by
     * Metademand::getContentWithField(); the template sets the class itself.
     *
     * @param array<int, array{label?: string, value?: string, rows?: array<int, array<int, string>>, colspan: int, new_row?: bool, link?: bool, image?: bool, heading?: bool, value_only?: bool}> $cells plain text
     */
    public static function renderContentCells(bool $formatAsTable, string $title_style, array $cells): string
    {
        return TemplateRenderer::getInstance()->render('@metademands/ticket_content/field_cells.html.twig', [
            'cells'           => $cells,
            'format_as_table' => $formatAsTable,
            'title_style'     => $title_style,
        ]);
    }

    /**
     * Render a full-width field for the ticket content: a title row, then a row
     * holding a rich-text value (§4.8 of docs/TWIG_MIGRATION.md). The value row is
     * left open, Metademand::formatFields() closes it.
     *
     * @param string $label plain text
     * @param string $value rich text, sanitized by the template
     */
    public static function renderContentBlock(
        bool $formatAsTable,
        string $title_style,
        string $label,
        bool $show_title,
        string $value,
        int $colspan
    ): string {
        return TemplateRenderer::getInstance()->render('@metademands/ticket_content/field_block.html.twig', [
            'label'           => $label,
            'show_title'      => $show_title,
            'value'           => $value,
            'colspan'         => $colspan,
            'format_as_table' => $formatAsTable,
            'title_style'     => $title_style,
        ]);
    }

    /**
     * Render the rows of a field shown as a table in the ticket content, basket or
     * free table (§4.8 of docs/TWIG_MIGRATION.md), to be appended to
     * $result[rank]['content'] by the displayFieldItems() implementations.
     *
     * @param array<int, array<int, array{text: string, colspan?: int, heading?: bool, title?: bool, table_only?: bool}>> $rows plain text
     * @param string $cell_style inline CSS of the plain and heading cells
     */
    /**
     * @param int $line_colspan columns of the line of the field in the content: 2 (label,
     *                          value), 12 for a metademand in basket mode
     */
    public static function renderContentRows(bool $formatAsTable, string $title_style, string $cell_style, array $rows, int $line_colspan = 2): string
    {
        // A table of its own, in a cell spanning the line of the field: its columns (those
        // of a basket, a free table) are not the label and the value of the content, which
        // its rows, written inside that line, used to break. A title alone on its row spans
        // the whole table.
        if ($formatAsTable) {
            $width = 1;
            foreach ($rows as $row) {
                if (!self::isTitleRow($row)) {
                    $width = max($width, array_sum(array_map(static fn($cell) => (int) ($cell['colspan'] ?? 1), $row)));
                }
            }
            foreach ($rows as $index => $row) {
                if (self::isTitleRow($row)) {
                    $rows[$index][array_key_first($row)]['colspan'] = $width;
                }
            }
        }

        return TemplateRenderer::getInstance()->render('@metademands/ticket_content/table_rows.html.twig', [
            'rows'            => $rows,
            'format_as_table' => $formatAsTable,
            'cell_style'      => $cell_style,
            'title_style'     => $title_style,
            'line_colspan'    => $line_colspan,
        ]);
    }

    /**
     * Whether a row of renderContentRows() is a title alone (the label of the field).
     *
     * @param array<int, array<string, mixed>> $row
     */
    private static function isTitleRow(array $row): bool
    {
        return count($row) === 1 && !empty($row[array_key_first($row)]['title']);
    }

    /**
     * Return a Field object for the given ID, memoised for the duration of the request.
     * Avoids repeated DB hits when the same field ID is referenced in multiple loops.
     */
    public static function getCachedField(int $id): ?self
    {
        static $cache = [];
        if (!isset($cache[$id])) {
            $f = new self();
            $cache[$id] = $f->getFromDB($id) ? $f : null;
        }
        return $cache[$id];
    }

    /**
     * Initial value of a field of a child meta-demand: the one of the field of the parent
     * meta-demand it is prefilled with (parameter "parent_fields_id"), read in session only.
     *
     * @param array<string, mixed> $data definition of the child field, with its parameters
     *
     * @return array<string, mixed>|null ['value' => ..., 'value-2' => ...] or null (nothing to prefill)
     */
    public static function getParentPrefillValue(array $data): ?array
    {
        $parent_id = (int) ($data['parent_fields_id'] ?? 0);
        if ($parent_id <= 0 || in_array($data['type'] ?? '', FieldParameter::NOT_PREFILLABLE_TYPES, true)) {
            return null;
        }

        $parent = new self();
        if (!$parent->getFromDB($parent_id)
            || $parent->fields['type'] !== $data['type']
            || (in_array($data['type'], FieldParameter::PREFILL_ITEM_TYPES, true)
                && (string) $parent->fields['item'] !== (string) ($data['item'] ?? ''))) {
            return null;
        }

        $meta_parent_id = (int) $parent->fields['plugin_metademands_metademands_id'];
        $session_values = $_SESSION['plugin_metademands'][$meta_parent_id]['fields'] ?? null;
        if (!is_array($session_values) || !array_key_exists($parent_id, $session_values)) {
            return null;
        }

        // What the parent form offered, as parent_field does
        $value = Metademand::filterOfferedValue(
            self::getAllParamsFromField($parent),
            $session_values[$parent_id],
            $session_values,
        );
        if ($value === null || $value === '' || $value === []) {
            return null;
        }

        // Custom values: ids of the parent field to ids of the child field, by label
        if (in_array($data['type'], ['radio', 'checkbox'], true) || ($data['item'] ?? '') === 'other') {
            $customvalue = new FieldCustomvalue();
            $names = [];
            foreach ($customvalue->find(['plugin_metademands_fields_id' => $parent_id]) as $row) {
                $names[(int) $row['id']] = (string) $row['name'];
            }
            $child_ids = [];
            foreach ($customvalue->find(['plugin_metademands_fields_id' => (int) $data['id']]) as $row) {
                $child_ids[(string) $row['name']] ??= (int) $row['id'];
            }
            $map = static function ($id) use ($names, $child_ids) {
                $name = $names[(int) $id] ?? null;

                return $name !== null ? ($child_ids[$name] ?? null) : null;
            };
            if (is_array($value)) {
                $mapped = [];
                foreach ($value as $key => $id) {
                    $new_id = $map($id);
                    if ($new_id !== null) {
                        $mapped[$key] = $new_id;
                    }
                }
                $value = array_values($mapped);
            } else {
                $value = $map($value);
            }
            if ($value === null || $value === []) {
                return null;
            }
        }

        $result = ['value' => $value];
        if (isset($session_values[$parent_id . '-2'])) {
            $result['value-2'] = $session_values[$parent_id . '-2'];
        }

        return $result;
    }
    public static function getAllParamsFromField($field)
    {
        static $metademand_cache = [];

        $metademand = new Metademand();
        $metademand_params = new FieldParameter();
        $field_custom = new FieldCustomvalue();
        $freetablefield = new Freetablefield();

        $params = [];

        $id = $field->getID();
        if (isset($id) && $id > 0) {

            // FieldParameter — use static cache (preloadForFields() may have warmed it)
            $fp_cached = FieldParameter::getFromStaticCache($id);
            if ($fp_cached === false) {
                $metademand_params->getFromDBByCrit(["plugin_metademands_fields_id" => $id]);
            } else {
                $metademand_params->fields = $fp_cached ?? [];
            }

            // Parent metademand — static cache keyed by metademand ID
            $meta_id = $field->fields['plugin_metademands_metademands_id'] ?? 0;
            if ($meta_id > 0) {
                if (!isset($metademand_cache[$meta_id])) {
                    $metademand->getFromDB($meta_id);
                    $metademand_cache[$meta_id] = $metademand->fields;
                } else {
                    $metademand->fields = $metademand_cache[$meta_id];
                }
            }

            $default_values = [];
            if (isset($metademand_params->fields['default'])) {
                $default_values = FieldParameter::_unserialize($metademand_params->fields['default']);
            }

            $custom_values = [];
            if (isset($metademand_params->fields['custom'])) {
                $custom_values = FieldParameter::_unserialize($metademand_params->fields['custom']);
            }

            $allowed_customvalues_types = FieldCustomvalue::$allowed_customvalues_types;
            $allowed_customvalues_items = FieldCustomvalue::$allowed_customvalues_items;

            if (isset($field->fields['type'])
                && (in_array($field->fields['type'], $allowed_customvalues_types)
                    || in_array($field->fields['item'], $allowed_customvalues_items))
                && !in_array($field->fields["item"], self::$field_specificobjects)
                && $field->fields['item'] != "Appliance"
                && $field->fields['item'] != "Group") {
                $custom_values = [];
                // FieldCustomvalue — use static cache (preloadForFields() may have warmed it)
                $fc_cached = FieldCustomvalue::getFromStaticCache($id);
                if ($fc_cached === false) {
                    $customs = $field_custom->find(["plugin_metademands_fields_id" => $id], "rank");
                } else {
                    $customs = $fc_cached;
                }
                if ($customs && count($customs) > 0) {
                    $custom_values = $customs;
                    $default_values = [];
                }
            }

            if (isset($field->fields['type'])
                && $field->fields['type'] == "freetable") {
                $custom_values = [];
                $ft_cached = Freetablefield::getFromStaticCache($id);
                $customs = ($ft_cached !== false) ? $ft_cached : $freetablefield->find(["plugin_metademands_fields_id" => $field->getID()], "rank");
                if (!empty($customs)) {
                    $custom_values = $customs;
                    $default_values = [];
                }
            }

            $params = [
                'id' => $field->fields['id'],
                'object_to_create' => $metademand->fields['object_to_create'] ?? 0,
                'is_order' => $metademand->fields['is_order'] ?? 0,
                'name' => $field->fields['name'],
                'comment' => $field->fields['comment'],
                'label2' => $field->fields['label2'],
                'rank' => $field->fields['rank'],
                'order' => $field->fields['order'],
                'plugin_metademands_metademands_id' => $field->fields["plugin_metademands_metademands_id"],
                'plugin_metademands_fields_id' => $field->getID(),
                'item' => $field->fields['item'],
                'type' => $field->fields['type'],
                'row_display' => $metademand_params->fields['row_display'] ?? 0,
                'display_type' => $metademand_params->fields['display_type'] ?? 0,
                'hide_title' => $metademand_params->fields['hide_title'] ?? 0,
                'is_basket' => $metademand_params->fields['is_basket'] ?? 0,
                'color' => $metademand_params->fields['color'] ?? "",
                'icon' => $metademand_params->fields['icon'] ?? "",
                'is_mandatory' => $metademand_params->fields['is_mandatory'] ?? 0,
                'used_by_ticket' => $metademand_params->fields['used_by_ticket'] ?? 0,
                'used_by_child' => $metademand_params->fields['used_by_child'] ?? 0,
                'use_richtext' => $metademand_params->fields['use_richtext'] ?? 0,
                'default_use_id_requester' => $metademand_params->fields['default_use_id_requester'] ?? 0,
                'default_use_id_requester_supervisor' => $metademand_params->fields['default_use_id_requester_supervisor'] ?? 0,
                'readonly' => $metademand_params->fields['readonly'] ?? 0,
                'max_upload' => $metademand_params->fields['max_upload'] ?? 0,
                'regex' => $metademand_params->fields['regex'] ?? 0,
                'use_future_date' => $metademand_params->fields['use_future_date'] ?? 0,
                'use_date_now' => $metademand_params->fields['use_date_now'] ?? 0,
                'additional_number_day' => $metademand_params->fields['additional_number_day'] ?? 0,
                'display_type' => $metademand_params->fields['display_type'] ?? 0,
                'informations_to_display' => $metademand_params->fields['informations_to_display'] ?? ['fullname'],
                'link_to_user' => $metademand_params->fields["link_to_user"] ?? 0,
                'hidden' => $metademand_params->fields["hidden"] ?? 0,
                'authldaps_id' => $metademand_params->fields["authldaps_id"] ?? 0,
                'ldap_filter' => $metademand_params->fields["ldap_filter"] ?? "",
                'ldap_attribute' => $metademand_params->fields["ldap_attribute"] ?? 0,
                'root_items_id' => (int) ($metademand_params->fields["root_items_id"] ?? 0),
                'location_depth' => (int) ($metademand_params->fields["location_depth"] ?? 0),
                'show_location_card' => (int) ($metademand_params->fields["show_location_card"] ?? 0),
                'parent_fields_id' => (int) ($metademand_params->fields["parent_fields_id"] ?? 0),
                'date_compare_fields_id' => (int) ($metademand_params->fields["date_compare_fields_id"] ?? 0),
                'date_compare_operator' => (string) ($metademand_params->fields["date_compare_operator"] ?? Date::DEFAULT_COMPARE_OPERATOR),
                'itilvalidationtemplates_id' => (int) ($metademand_params->fields["itilvalidationtemplates_id"] ?? 0),
                'level_comments' => $metademand_params->fields["level_comments"] ?? null,
                'regex_example' => (string) ($metademand_params->fields["regex_example"] ?? ''),
                'custom_values' => $custom_values,
                'default_values' => $default_values,
            ];
        }
        return $params;
    }

    /**
     * @param        $data
     * @param        $metademands_data
     * @param bool $preview
     * @param int $itilcategories_id
     */
    public static function displayFieldByType(
        $metademands,
        $metademands_data,
        $data,
        $preview = false,
        $itilcategories_id = 0,
        $count = 0
    ) {
        global $PLUGIN_HOOKS;

        $fieldparameter = new FieldParameter();
        if ($fieldparameter->getFromDBByCrit(['plugin_metademands_fields_id' => $data['id']])) {
            unset($fieldparameter->fields['plugin_metademands_fields_id']);
            unset($fieldparameter->fields['id']);

            $params = $fieldparameter->fields;
            $data = array_merge($data, $params);

            if (isset($fieldparameter->fields['default'])) {
                $data['default_values'] = FieldParameter::_unserialize(
                    $fieldparameter->fields['default'],
                );
            }

            if (isset($fieldparameter->fields['custom'])) {
                $data['custom_values'] = FieldParameter::_unserialize(
                    $fieldparameter->fields['custom'],
                );
            }
        }

        // The contract information takes no room when the customer has no contract to show:
        // its wrapper would leave an empty column in the block
        if ($data['type'] === Contractinformation::TYPE) {
            $data['_contract_entities_id'] = Contractinformation::getDisplayableEntity();
            if ($data['_contract_entities_id'] === null && !$preview) {
                return;
            }
        }

        $allowed_customvalues_types = FieldCustomvalue::$allowed_customvalues_types;
        $allowed_customvalues_items = FieldCustomvalue::$allowed_customvalues_items;

        if (isset($data['type'])
            && (in_array($data['type'], $allowed_customvalues_types)
                || in_array($data['item'], $allowed_customvalues_items))
            && $data['item'] != "urgency"
            && $data['item'] != "priority"
            && $data['item'] != "impact") {
            $field_custom = new FieldCustomvalue();
            if ($customs = $field_custom->find(["plugin_metademands_fields_id" => $data['id']], "rank")) {
                if (count($customs) > 0) {
                    $data['custom_values'] = $customs;
                }
            }
        }
        // If values are saved in session we retrieve it
        if (isset($_SESSION['plugin_metademands'][$metademands->getID()]['fields'])) {
            $session_values = $_SESSION['plugin_metademands'][$metademands->getID()]['fields'];
            foreach ($session_values as $id => $value) {
                if (strval($data['id']) === strval($id)) {
                    if (!empty($data['md_step_locked'])) {
                        // A block a previous actor of the step form filled
                        // (Wizard::displayBlockFields()): the value he stored, which the wizard put in
                        // session, as the server keeps it. Filtered for the reader instead, it could
                        // show empty and the triggers of the browser would judge the blocks after it
                        // otherwise than the server does.
                        $data['value'] = $value;
                        continue;
                    }
                    // Any value posted before for the field (a draft, a step), displayed by its
                    // name: one its dropdown offers only
                    $data['value'] = Metademand::filterOfferedValue(
                        $data,
                        $value,
                        is_array($session_values) ? $session_values : [],
                    );
                    // The widgets of the field read the session too (Fields\Dropdownobject...)
                    if ($data['value'] !== $value) {
                        $_SESSION['plugin_metademands'][$metademands->getID()]['fields'][$id] = $data['value'];
                    }
                } elseif ($data['id'] . '-2' === $id) {
                    $data['value-2'] = $value;
                }
            }
        }

        // start wrapper div classes
        if ($data['type'] == 'title' || $data['type'] == 'forminformation' || $data['type'] == Contractinformation::TYPE) {
            $data['row_display'] = 1;
            $data['is_mandatory'] = 0;
        }
        $class = "";
        if (isset($data['row_display'])
            && $data['row_display'] == 1 && $data['type'] == "link") {
            $class = "center";
        }
        //Add possibility to hide field
        if ($data['type'] == 'dropdown_meta'
            && $data['item'] == "ITILCategory_Metademands"
            && Session::getCurrentInterface() != 'central') {
            $class .= " itilmeta";
        }
        if (!in_array($data['type'], ['informations', 'forminformation', 'contractinformation'], true)) {
            $class = "form-group ";
        }
        $bottomclass = "";

        if ($data['type'] != 'title-block'
            && $data['type'] != 'title') {
            if (isset($data['row_display'])
                && $data['row_display'] == 1) {
                $bottomclass = "col-md-12 md-bottom";
            } else {
                $bottomclass = "col-md-6 md-bottom";
            }
        }

        $is_basket = ($data['type'] == 'basket');
        if (isset($data['row_display']) && $data['row_display'] == 1) {
            $wrapper_class = "$bottomclass $class";
            $count++;
        } elseif ($data['type'] != 'title-block' && $data['type'] != 'title') {
            $wrapper_class = "$bottomclass $class";
        } else {
            $wrapper_class = "col-md-12 $bottomclass $class";
        }

        $config_url = '';
        if (Session::getCurrentInterface() == 'central' && $preview) {
            $config_url = Toolbox::getItemTypeFormURL(Field::class) . '?id=' . $data['id'];
        }
        $debug = (isset($_SESSION['glpi_use_mode'])
        && $_SESSION['glpi_use_mode'] == Session::DEBUG_MODE ? true : false);

        $upload = "";
        if ($data['type'] == "upload") {
            $max = "";
            if ($data["max_upload"] > 0) {
                $max = "( " . sprintf(
                    __("Maximum number of documents : %s ", "metademands"),
                    $data["max_upload"],
                ) . ")";
            }

            $upload = "$max (" . Document::getMaxUploadSize() . ")";
        }

        if (empty($label = self::displayField($data['id'], 'name'))) {
            $label = "";
            if (isset($data['name'])) {
                $label = $data['name'];
            }
        }

        $hidden = $data['hidden'] ?? 0;
        if ($hidden == 1 && isset($_SESSION['glpiactiveprofile']['interface'])
            && $_SESSION['glpiactiveprofile']['interface'] == 'central') {
            $hidden = 0;
        }

        // Label block: rendered only for non-title/title-block/informations types.
        // render_label is computed on the pre-mutation type; the PLUGIN_HOOKS mutation
        // below only remaps to plugin field types, never to those display types, so the
        // same flag stays valid for the closing branch further down.
        $render_label = ($data['type'] != "title"
            && $data['type'] != "title-block"
            && $data['type'] != "informations"
            && $data['type'] != "forminformation"
            && $data['type'] != Contractinformation::TYPE);
        $hide_title_zero = (isset($data['hide_title']) && $data['hide_title'] == 0);
        $hidden_zero = ($hidden == 0);

        $has_icon = false;
        $icon = "";
        $show_comment_tooltip = false;
        $comment_tooltip = "";
        $is_mandatory_star = false;

        if ($render_label && $hide_title_zero && $hidden_zero) {
            // Icon/label/mandatory + comment tooltip are all evaluated on the pre-mutation
            // type, exactly as in the original label block.
            if ($data['icon']) {
                $has_icon = true;
                $icon = (string) $data['icon'];
            }

            if (empty($comment = self::displayField($data['id'], 'comment'))) {
                $comment = $data['comment'];
            }
            // The comment is shown in a tooltip next to the label (getTextHints()), but in the
            // text inputs, whose placeholder it is. A textarea shows it in a tooltip too when its
            // editor is a rich one only: "use_richtext" is a parameter of the textareas, unset
            // (0) for the other types, whose tooltip it hid.
            if ($data['type'] != "text"
                && $data['type'] != "tel"
                && $data['type'] != "email"
                && $data['type'] != "url"
                && !empty($comment)) {
                if ($data['type'] != 'textarea' || $data['use_richtext'] != 0) {
                    $show_comment_tooltip = true;
                    $comment_tooltip = RichText::getSafeHtml($comment);
                }
            }

            $is_mandatory_star = ($data['is_mandatory'] == 1 && $data['type'] != 'parent_field');

            //use plugin fields types (mutates $data['type'] before the widget is rendered)
            if (isset($PLUGIN_HOOKS['metademands'])) {
                foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                    $new_fields = self::getPluginFieldItemsType($plug);
                    if (Plugin::isPluginActive($plug) && is_array($new_fields)) {
                        if (in_array($data['type'], array_keys($new_fields))) {
                            $data['type'] = $new_fields[$data['type']];
                        }
                    }
                }
            }
        }

        // Label 2: shared by the alert block and the date-interval block. All type checks
        // below use the (possibly mutated) type, exactly as in the original.
        $has_label2 = (!empty($data['label2'])
            && $data['type'] != 'link'
            && $data['type'] != "title-block"
            && $data['type'] != "title");

        $label2 = '';
        if ($has_label2) {
            if (empty($label2 = self::displayField($data['id'], 'label2'))) {
                $label2 = htmlspecialchars_decode($data['label2']);
            }
        }

        $show_label2_alert = ($has_label2
            && $data['type'] != 'informations'
            && $data['type'] != 'forminformation'
            && $data['type'] != Contractinformation::TYPE
            && $data['type'] != 'datetime_interval'
            && $data['type'] != 'date_interval');
        // Widget: getFieldInput() echoes the widget internally but the parent_field case
        // returns a string, so capture both the buffered output and the return value.
        ob_start();
        $field_ret = self::getFieldInput($metademands_data, $data, false, $itilcategories_id, 0, $preview, $config_url);
        $field_html = ob_get_clean();
        if (is_string($field_ret)) {
            $field_html .= $field_ret;
        }

        $close_hidetitle_div = ($render_label
            && isset($data['hide_title']) && $data['hide_title'] == 1);

        // Date-interval second widget.
        $is_interval = false;
        $interval_label_html = "";
        $interval_required = false;
        $interval_html = "";
        if ($has_label2) {
            $interval_required = (bool) $data['is_mandatory'];
            if ($data['type'] == 'datetime_interval' || $data['type'] == 'date_interval') {
                $is_interval = true;
                // Plain text extracted from the stored HTML, escaped by Twig on render:
                // getTextFromHtml() decodes entities and does not encode its output, so it
                // must never reach a |raw filter. Escaping it there is not a double
                // encoding, precisely because the entities have already been decoded here.
                $interval_label_html = RichText::getTextFromHtml($label2);
                $value2 = '';
                if (isset($data['value-2'])) {
                    $value2 = $data['value-2'];
                }
                $namefield = "field[" . $data['id'] . "-2]";
                $end = true;
                ob_start();
                switch ($data['type']) {
                    case 'date_interval':
                        Dateinterval::showWizardField($data, $namefield, $value2, $end);
                        $count++;
                        break;
                    case 'datetime_interval':
                        Datetimeinterval::showWizardField($data, $namefield, $value2, $end);
                        $count++;
                        break;
                }
                $interval_html = ob_get_clean();
            }
        }

        echo TemplateRenderer::getInstance()->render('@metademands/fields/field_wrapper.html.twig', [
            'id'                      => $data['id'],
            'wrapper_class'           => $wrapper_class,
            'is_basket'               => $is_basket,
            'render_label'            => $render_label,
            'hide_title_zero'         => $hide_title_zero,
            'hidden_zero'             => $hidden_zero,
            'has_icon'                => $has_icon,
            'icon'                    => $icon,
            'label'                   => $label,
            'upload'                  => $upload,
            'debug'                   => $debug,
            'preview'                 => (bool) $preview,
            'config_url'              => $config_url,
            'show_comment_tooltip'    => $show_comment_tooltip,
            'comment_html'            => $comment_tooltip,
            'is_mandatory_star'       => $is_mandatory_star,
            'show_label2_alert'       => $show_label2_alert,
            'label2'                  => $show_label2_alert ? (string) $label2 : '',
            'field_html'              => $field_html,
            'close_hidetitle_div'     => $close_hidetitle_div,
            'is_interval'             => $is_interval,
            'interval_label_html'     => $interval_label_html,
            'interval_required'       => $interval_required,
            'interval_html'           => $interval_html,
        ]);
    }

    public static function getClassFromType($type)
    {
        switch ($type) {
            case 'title':
                return Title::class;
            case 'title-block':
                return Titleblock::class;
            case 'informations':
                return Information::class;
            case 'forminformation':
                return Forminformation::class;
            case Contractinformation::TYPE:
                return Contractinformation::class;
            case 'text':
                return Text::class;
            case 'tel':
                return Tel::class;
            case 'email':
                return Email::class;
            case 'url':
                return Url::class;
            case 'textarea':
                return Textarea::class;
            case 'dropdown_meta':
                return Dropdownmeta::class;
            case 'dropdown_object':
                return Dropdownobject::class;
            case 'dropdown_ldap':
                return Ldapdropdown::class;
            case 'dropdown':
                return Dropdown::class;
            case 'dropdown_multiple':
                return Dropdownmultiple::class;
            case 'checkbox':
                return Checkbox::class;
            case 'radio':
                return Radio::class;
            case 'yesno':
                return Yesno::class;
            case 'number':
                return Number::class;
            case 'range':
                return Range::class;
            case 'freetable':
                return Freetable::class;
            case 'date':
                return Date::class;
            case 'time':
                return Time::class;
            case 'datetime':
                return Datetime::class;
            case 'date_interval':
                return Dateinterval::class;
            case 'datetime_interval':
                return Datetimeinterval::class;
            case 'upload':
                return Upload::class;
            case 'link':
                return Link::class;
            case 'basket':
                return Basket::class;
            case 'signature':
                return Signature::class;
            default:
                break;
        }
    }

    /**
     * Generate the HTML to display a field
     * @param      $metademands_data
     * @param array $data row from DB with associated options, see Metademand->constructForm() for details
     * @param bool $on_order
     * @param int $itilcategories_id
     *
     * @param int $idline
     *
     * @return int|mixed|String
     */
    public static function getFieldInput(
        $metademands_data,
        $data,
        $on_order = false,
        $itilcategories_id = 0,
        $idline = 0,
        $preview = false,
        $config_url = ''
    ) {
        global $PLUGIN_HOOKS;

        $metademand = new Metademand();
        $metademand->getFromDB($data['plugin_metademands_metademands_id']);

        $field = '';
        $value = '';
        if (isset($data['value'])) {
            $value = $data['value'];
        }

        if ($on_order == false) {
            $namefield = 'field';
        } else {
            $namefield = 'field_basket_' . $idline;
        }

        $class = self::getClassFromType($data['type']);

        switch ($data['type']) {
            case 'title-block':
            case 'informations':
            case 'forminformation':
            case Contractinformation::TYPE:
            case 'title':
                $class::showWizardField($data, $namefield, $value, $on_order, $preview, $config_url);
                break;
            case 'tel':
            case 'email':
            case 'textarea':
            case 'url':
            case 'dropdown_multiple':
            case 'checkbox':
            case 'radio':
            case 'yesno':
            case 'range':
            case 'number':
            case 'freetable':
            case 'date':
            case 'time':
            case 'datetime':
            case 'link':
            case 'signature':
            case 'text':
                $class::showWizardField($data, $namefield, $value, $on_order);
                break;
            case 'dropdown_object':
            case 'dropdown_ldap':
            case 'dropdown':
            case 'dropdown_meta':
                $class::showWizardField(
                    $data,
                    $namefield,
                    $value,
                    $on_order,
                    $itilcategories_id,
                );
                break;
            case 'datetime_interval':
            case 'date_interval':
                $class::showWizardField($data, $namefield, $value, false);
                break;
            case 'upload':
                $class::showWizardField($data, $namefield, $value, $on_order, $idline);
                break;
            case 'basket':
                $class::showWizardField($data, $on_order, $itilcategories_id, $idline);
                break;
            case 'parent_field':
                foreach ($metademands_data as $metademands_data_steps) {
                    foreach ($metademands_data_steps as $line_data) {
                        foreach ($line_data['form'] as $field_id => $field_value) {
                            if (isset($data['options'])) {
                                $opts = $data['options'];

                                if (isset($opts[0]['parent_field_id'])) {
                                    // Rendering data for the Twig template used at the end of this
                                    // block. This branch used to concatenate HTML: the hidden input
                                    // attributes were escaped, but the displayed value was not --
                                    // custom value labels, user names and LDAP attributes are all
                                    // stored raw in the database since GLPI 10, which made this the
                                    // last stored XSS sink of the field renderer. Twig now escapes
                                    // everything, and only the two field types whose getFieldValue()
                                    // returns markup by contract are flagged as HTML.
                                    $parent_inputs   = [];
                                    $parent_values   = [];
                                    $parent_is_html  = false;
                                    $parent_field_id = $opts[0]['parent_field_id'];

                                    $field_parentmeta = new Field();
                                    $field_parentmeta->getFromDB($parent_field_id);
                                    $parameters     = Field::getAllParamsFromField($field_parentmeta);
                                    $meta_parent_id = $field_parentmeta->fields['plugin_metademands_metademands_id'];

                                    if (isset($_SESSION['plugin_metademands'][$meta_parent_id]['fields'][$parent_field_id])) {
                                        // Saved raw by the endpoints of the parent form (ajax/addform.php...):
                                        // only what its list offers to the session is named, as at the creation
                                        // of its ticket (Metademand::addObjects())
                                        $value      = Metademand::filterOfferedValue(
                                            $parameters,
                                            $_SESSION['plugin_metademands'][$meta_parent_id]['fields'][$parent_field_id],
                                            $_SESSION['plugin_metademands'][$meta_parent_id]['fields'],
                                        );
                                        $input_name = $namefield . "[" . $data['id'] . "]";

                                        switch ($field_parentmeta->fields['type']) {
                                            case 'dropdown_multiple':
                                                if (!empty($parameters['custom_values'])) {
                                                    $parent_values[] = $parameters['custom_values'][$parent_field_id];
                                                }
                                                break;
                                            case 'dropdown':
                                            case 'dropdown_ldap':
                                            case 'dropdown_object':
                                            case 'dropdown_meta':
                                                // Not offered, or not answered: neither its name nor its identifier
                                                if ($value === null || $value === '' || $value === []
                                                    || (($value === 0 || $value === '0') && $parameters['item'] !== \Entity::class)) {
                                                    break;
                                                }
                                                // The definition of the parent field and its value, not what the
                                                // previous lines left in $params (the item of a User field was not
                                                // given)
                                                $field_value = ['value' => $value] + $parameters;
                                                $lang        = $_SESSION['glpilanguage'] ?? '';
                                                if (!empty($parameters['custom_values'])
                                                    && $parameters['item'] == 'other') {
                                                    // The label of the chosen custom value
                                                    $parent_values[] = Dropdownmeta::getFieldValue($field_value, $lang);
                                                } else {
                                                    $parent_inputs[] = ['name' => $input_name, 'value' => $value];
                                                    $class_parent    = self::getClassFromType($field_parentmeta->fields['type']);
                                                    // Dropdownmeta::getFieldValue() also takes the language
                                                    $parent_values[] = $class_parent::getFieldValue($field_value, $lang);
                                                }
                                                break;
                                            case 'checkbox':
                                                if (!empty($parameters['custom_values'])) {
                                                    $parameters['custom_values'] = FieldParameter::_unserialize(
                                                        $parameters['custom_values'],
                                                    );
                                                    foreach ($parameters['custom_values'] as $k => $val) {
                                                        if (!empty(
                                                            $ret = self::displayField(
                                                                $parameters["id"],
                                                                "custom" . $k,
                                                            )
                                                        )) {
                                                            $parameters['custom_values'][$k] = $ret;
                                                        }
                                                    }
                                                    $checkboxes = FieldParameter::_unserialize($value);

                                                    foreach ($parameters['custom_values'] as $key => $label) {
                                                        if (isset($checkboxes[$key])) {
                                                            $parent_values[] = $label;
                                                            $parent_inputs[] = [
                                                                'name'  => $namefield . "[" . $data['id'] . "][" . $key . "]",
                                                                'value' => 'checkbox',
                                                            ];
                                                        }
                                                    }
                                                }
                                                break;

                                            case 'radio':
                                                if (!empty($parameters['custom_values'])) {
                                                    $parameters['custom_values'] = FieldParameter::_unserialize(
                                                        $parameters['custom_values'],
                                                    );
                                                    foreach ($parameters['custom_values'] as $k => $val) {
                                                        if (!empty(
                                                            $ret = self::displayField(
                                                                $parameters["id"],
                                                                "custom" . $k,
                                                            )
                                                        )) {
                                                            $parameters['custom_values'][$k] = $ret;
                                                        }
                                                    }
                                                    foreach ($parameters['custom_values'] as $key => $label) {
                                                        if ($value == $key) {
                                                            $parent_inputs[] = ['name' => $input_name, 'value' => $key];
                                                            $parent_values[] = $label;
                                                            break;
                                                        }
                                                    }
                                                }
                                                break;

                                            case 'time':
                                            case 'datetime':
                                            case 'yesno':
                                            case 'date':
                                                $parent_inputs[] = ['name' => $input_name, 'value' => $value];
                                                $params['value'] = $value;
                                                $class_parent    = self::getClassFromType($field_parentmeta->fields['type']);
                                                $parent_values[] = $class_parent::getFieldValue($params);
                                                break;
                                            case 'datetime_interval':
                                            case 'date_interval':
                                                $parent_inputs[] = ['name' => $input_name, 'value' => $value];
                                                if (isset($_SESSION['plugin_metademands'][$meta_parent_id]['fields'][$data['parent_field_id'] . "-2"])) {
                                                    $value2          = $_SESSION['plugin_metademands'][$meta_parent_id]['fields'][$parent_field_id . "-2"];
                                                    $parent_inputs[] = [
                                                        'name'  => $namefield . "[" . $data['id'] . "-2]",
                                                        'value' => $value2,
                                                    ];
                                                } else {
                                                    $value2 = 0;
                                                }
                                                $params['value']  = $value;
                                                $params['value2'] = $value2;
                                                $class_parent     = self::getClassFromType($field_parentmeta->fields['type']);
                                                $parent_values[]  = $class_parent::getFieldValue($params);
                                                break;

                                            case 'basket':

                                                break;
                                            default:
                                                $parent_inputs[] = ['name' => $input_name, 'value' => $value];
                                                $params['value'] = $value;
                                                $class_parent    = self::getClassFromType($field_parentmeta->fields['type']);
                                                $parent_values[] = $class_parent::getFieldValue($params);
                                                // Signature returns an <img> tag and Textarea returns
                                                // RichText::getSafeHtml() output: both are markup by
                                                // contract and already sanitised. Every other type
                                                // returns plain text and must stay escaped.
                                                $parent_is_html = in_array(
                                                    $field_parentmeta->fields['type'],
                                                    ['signature', 'textarea'],
                                                    true,
                                                );
                                        }
                                    }

                                    if ($parent_inputs !== [] || $parent_values !== []) {
                                        $field .= TemplateRenderer::getInstance()->render(
                                            '@metademands/fields/field_parent_value.html.twig',
                                            [
                                                'inputs'  => $parent_inputs,
                                                'values'  => $parent_values,
                                                'is_html' => $parent_is_html,
                                            ],
                                        );
                                    }
                                    break;
                                }
                            }
                        }
                    }
                }
                break;
            default:
                //plugin case
                if (isset($PLUGIN_HOOKS['metademands'])) {
                    $hooks_plugins = $PLUGIN_HOOKS['metademands'];
                    foreach ($hooks_plugins as $plug => $pluginclass) {
                        if (Plugin::isPluginActive($plug)) {
                            echo self::showPluginFieldCase(
                                $plug,
                                $metademands_data,
                                $data,
                                $on_order = false,
                                $itilcategories_id = 0,
                                $idline = 0,
                            );
                        }
                    }
                }
                break;
        }
        //        if ($on_order == false) {
        echo $field;
        //        } else {
        //            return $field;
        //        }
    }


    /**
     * @param        $entity
     * @param        $userid
     * @param string $filter
     * @param bool $first
     *
     * @return array|int|mixed
     */
    public static function getUserGroup($entity, $userid, $cond = '', $first = true)
    {
        global $DB;

        $dbu = new DbUtils();

        $where = [];
        if ($cond) {
            $where = $cond;
        }

        $query = [
            'SELECT' => ['glpi_groups.id'],
            'FROM' => 'glpi_groups_users',
            'INNER JOIN' => [
                'glpi_groups' => [
                    'FKEY' => [
                        'glpi_groups' => 'id',
                        'glpi_groups_users' => 'groups_id',
                    ],
                ],
            ],
            'WHERE' => [
                'users_id' => $userid,
                $dbu->getEntitiesRestrictCriteria('glpi_groups', '', $entity, true),
            ] + $where,
        ];

        $rep = [];
        foreach ($DB->request($query) as $data) {
            if ($first) {
                return $data['id'];
            }
            $rep[] = $data['id'];
        }
        return ($first ? 0 : $rep);
    }


    /**
     * @param $input
     *
     * @return mixed
     */
    public static function _unserialize($input)
    {
        if (!empty($input)) {
            if (!is_array($input)) {
                $input = json_decode($input, true);
            }
            if (is_array($input) && !empty($input)) {
                foreach ($input as &$value) {
                    if ($value != null) {
                        $value = urldecode($value);
                    }
                }
            }
        }

        return $input;
    }

    /**
     * @param $metademands_id
     *
     * @return array
     */
    public function listMetademandsfields($metademands_id)
    {
        $field = new self();
        $listMetademandsFields = $field->find(['plugin_metademands_metademands_id' => $metademands_id]);

        return $listMetademandsFields;
    }


    /**
     * A new field is active: getEmpty() leaves every column empty, whatever its default
     * in the table (the switch of the form, Field::showForm(), reads it).
     */
    public function post_getEmpty()
    {
        $this->fields['is_active'] = 1;
    }

    /**
     * @param array $input
     *
     * @return array|bool
     */
    public function prepareInputForAdd($input)
    {
        // A new field always relies on the AUTO_INCREMENT primary key. Forms post
        // an empty 'id', which MySQL rejects as "Incorrect integer value: ''"
        // (and fails hard in strict mode); drop it so the key is auto-generated.
        if (isset($input['id']) && !is_numeric($input['id'])) {
            unset($input['id']);
        }

        // legacy support
        if (isset($input['existing_field_id']) && isset($input['item']) && $input['item'] == 'User') {
            if (isset($input['informations_to_display']) && $input['informations_to_display'] == '[]') {
                $input['informations_to_display'] = '["full_name"]';
            }
        }

        if (!$this->checkMandatoryFields($input)) {
            return false;
        }

        // One active title per block, from the new and existing field forms (_unique_block_title,
        // whose block lists leave out the titled blocks, see field_type_picker.js); an inactive
        // title is not in the wizard. The duplication and the import copy the fields as they are.
        if (!empty($input['_unique_block_title'])
            && ($input['type'] ?? '') === 'title-block'
            && (int) ($input['is_active'] ?? 1) === 1) {
            $rank   = (int) ($input['rank'] ?? 0);
            $titles = FieldOption::getBlockTitles((int) ($input['plugin_metademands_metademands_id'] ?? 0), true);
            if (isset($titles[$rank])) {
                // Given back to the form displayed after the redirect (restoreSavedInput())
                $_SESSION['glpi_plugin_metademands_fields'][0] = $input;
                Session::addMessageAfterRedirect(
                    sprintf(__s('Block %1$s already has a block title: %2$s', 'metademands'), (int) $rank, htmlescape((string) $titles[$rank])),
                    false,
                    ERROR,
                );
                return false;
            }
        }

        if (($input['type'] ?? '') === 'forminformation') {
            $input = $this->prepareFormInformationInput($input, (int) ($input['plugin_metademands_metademands_id'] ?? 0));
            if ($input === false) {
                return false;
            }
        }

        //      $meta = new Metademand();

        //      if ($meta->getFromDB($input['plugin_metademands_metademands_id'])
        //          && $meta->fields['is_order'] == 1) {
        //         $input['is_basket'] = 1;
        //      }

        if (isset($input["type"]) && $input["type"] == "checkbox") {
            $input["item"] = "checkbox";
        }
        if (isset($input["type"]) && $input["type"] == "radio") {
            $input["item"] = "radio";
        }
        // A specific dropdown posts no item, which the controller replaces by the type:
        // store "other" right away, as the update does, so that its custom values can be added
        if (isset($input["type"], $input["item"])
            && $input["type"] == $input["item"]
            && in_array($input["item"], ["dropdown_meta", "dropdown_multiple"])) {
            $input["item"] = "other";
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
        if (!$this->checkMandatoryFields($input)) {
            return false;
        }
        if (isset($input["type"]) && $input["type"] == "checkbox") {
            $input["item"] = "checkbox";
        }
        if (isset($input["type"]) && $input["type"] == "radio") {
            $input["item"] = "radio";
        }
        if (($input['type'] ?? $this->fields['type'] ?? '') === 'forminformation') {
            $input = $this->prepareFormInformationInput(
                $input,
                (int) ($input['plugin_metademands_metademands_id'] ?? $this->fields['plugin_metademands_metademands_id'] ?? 0),
            );
            if ($input === false) {
                return false;
            }
        }

        // The parent runs checkAttachedItemChangesAllowed(): moving the row to another
        // parent requires CREATE on the new one and PURGE on the old one.
        return parent::prepareInputForUpdate($input);
    }

    /**
     * The information of the form goes in its block, before the others, and there is one per
     * metademand.
     *
     * @param array $input
     * @param int   $metademands_id
     *
     * @return array|false
     */
    private function prepareFormInformationInput(array $input, int $metademands_id)
    {
        global $DB;

        $criteria = [
            'plugin_metademands_metademands_id' => $metademands_id,
            'type'                              => 'forminformation',
        ];
        if (!$this->isNewItem()) {
            $criteria['NOT'] = ['id' => $this->getID()];
        }
        $existing = $DB->request([
            'SELECT' => ['name'],
            'FROM'   => self::getTable(),
            'WHERE'  => $criteria,
            'LIMIT'  => 1,
        ])->current();
        if ($existing !== null) {
            // Given back to the form displayed after the redirect (restoreSavedInput())
            $_SESSION['glpi_plugin_metademands_fields'][$this->isNewItem() ? 0 : $this->getID()] = $input;
            Session::addMessageAfterRedirect(
                sprintf(__s('This form already has its form information: %s', 'metademands'), htmlescape((string) $existing['name'])),
                false,
                ERROR,
            );
            return false;
        }

        // Its block is its own: fields left in a block 0 (imports of GLPI forms before their
        // sections were numbered from 1) are moved to another block first
        $others = countElementsInTable(self::getTable(), [
            'plugin_metademands_metademands_id' => $metademands_id,
            'rank'                              => Forminformation::BLOCK,
            'NOT'                               => ['type' => 'forminformation'],
        ]);
        if ($others > 0) {
            $_SESSION['glpi_plugin_metademands_fields'][$this->isNewItem() ? 0 : $this->getID()] = $input;
            Session::addMessageAfterRedirect(
                sprintf(
                    _n(
                        'Block %1$s has %2$d field: move it to another block before adding the form information',
                        'Block %1$s has %2$d fields: move them to another block before adding the form information',
                        $others,
                        'metademands',
                    ),
                    Forminformation::BLOCK,
                    $others,
                ),
                false,
                ERROR,
            );
            return false;
        }

        $input['rank']  = Forminformation::BLOCK;
        $input['order'] = 1;

        return $input;
    }

    public function cleanDBonPurge()
    {
        global $DB;

        $temp = new FieldParameter();
        $temp->deleteByCriteria(['plugin_metademands_fields_id' => $this->fields['id']], false, false);

        $temp = new FieldCustomvalue();
        $temp->deleteByCriteria(['plugin_metademands_fields_id' => $this->fields['id']], false, false);

        $temp = new Freetablefield();
        $temp->deleteByCriteria(['plugin_metademands_fields_id' => $this->fields['id']], false, false);

        $temp = new FieldOption();
        $temp->deleteByCriteria(['plugin_metademands_fields_id' => $this->fields['id']], false, false);

        $temp = new Ticket_Field();
        $temp->deleteByCriteria(['plugin_metademands_fields_id' => $this->fields['id']], false, false);

        $temp = new Basketline();
        $temp->deleteByCriteria(['plugin_metademands_fields_id' => $this->fields['id']], false, false);

        $temp = new Draft_Value();
        $temp->deleteByCriteria(['plugin_metademands_fields_id' => $this->fields['id']], false, false);

        $temp = new Pluginfields();
        $temp->deleteByCriteria(['plugin_metademands_fields_id' => $this->fields['id']]);

        $temp = new Form_Value();
        $temp->deleteByCriteria(['plugin_metademands_fields_id' => $this->fields['id']], false, false);

        $temp = new Stepform_Value();
        $temp->deleteByCriteria(['plugin_metademands_fields_id' => $this->fields['id']], false, false);

        $temp = new Condition();
        $temp->deleteByCriteria(['plugin_metademands_fields_id' => $this->fields['id']], false, false);

        // Options of other fields giving this field a value by default
        $purged_id = (int) $this->fields['id'];
        // Date fields compared with this one
        $DB->update(
            FieldParameter::getTable(),
            ['date_compare_fields_id' => 0],
            ['date_compare_fields_id' => $purged_id],
        );
        $DB->update(
            FieldOption::getTable(),
            ['default_field_id' => 0, 'default_value' => null],
            ['default_field_id' => $purged_id],
        );

        // Options of other fields whose validators were chosen in this field among others
        foreach ($DB->request([
            'SELECT' => ['id', 'validation_fields_ids'],
            'FROM'   => FieldOption::getTable(),
            'WHERE'  => ['validation_fields_ids' => ['LIKE', '%' . $purged_id . '%']],
        ]) as $option) {
            $ids  = FieldOption::getValidationFieldsIds($option);
            $kept = array_values(array_filter($ids, static fn(int $id) => $id !== $purged_id));
            if ($kept !== $ids) {
                $DB->update(
                    FieldOption::getTable(),
                    ['validation_fields_ids' => json_encode($kept)],
                    ['id' => $option['id']],
                );
            }
        }
    }

    /**
     * @param $value
     *
     * @return bool|string
     */
    public static function setColor($value)
    {
        return substr(
            substr(dechex(($value * 298)), 0, 2)
            . substr(dechex(($value * 7777)), 0, 3)
            . substr(dechex(($value * 1)), 0, 1)
            . substr(dechex(($value * 64)), 0, 1)
            . substr(dechex(($value * 13)), 0, 1)
            . substr(dechex(($value * 1)), 0, 1),
            0,
            6,
        );
    }

    /**
     * @param $input
     *
     * @return bool
     */
    public function checkMandatoryFields($input)
    {
        $msg = [];
        $checkKo = false;

        $mandatory_fields = [
            'name' => __('Label'),
            'label2' => __('Additional label', 'metademands'),
            'type' => __('Type'),
            'item' => __('Object', 'metademands'),
        ];
        $id = $input['id'] ?? 0;
        foreach ($input as $key => $value) {
            if (array_key_exists($key, $mandatory_fields)) {
                if (empty($value)) {
                    if (($key == 'item' && ($input['type'] == 'dropdown'
                                || $input['type'] == 'dropdown_object'
                                || $input['type'] == 'dropdown_meta'))
                        || ($key == 'label2' && ($input['type'] == 'date_interval' || $input['type'] == 'datetime_interval'))) {
                        $msg[] = $mandatory_fields[$key];
                        $checkKo = true;
                    } elseif ($key != 'item' && $key != 'label2') {
                        $msg[] = $mandatory_fields[$key];
                        $checkKo = true;
                    }
                }
            }
        }

        if ($checkKo) {
            // Given back to the form displayed after the redirect (restoreSavedInput()). Only on
            // failure: every add and update used to leave its input there, so the next "new
            // field" form opened with the data of the last field imported, duplicated...
            $_SESSION['glpi_plugin_metademands_fields'][$id] = $input;
            Session::addMessageAfterRedirect(
                sprintf(__("Mandatory fields are not filled. Please correct: %s"), implode(', ', $msg)),
                false,
                ERROR,
            );
            return false;
        }
        return true;
    }

    /**
     * @return array
     */
    public function rawSearchOptions()
    {
        $tab = [];

        $tab[] = [
            'id' => 'common',
            'name' => self::getTypeName(1),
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
            'id' => '30',
            'table' => $this->getTable(),
            'field' => 'id',
            'name' => __('ID'),
            'datatype' => 'number',
        ];

        $tab[] = [
            'id' => '814',
            'table' => $this->getTable(),
            'field' => 'rank',
            'name' => __('Block', 'metademands'),
            'datatype' => 'specific',
            'massiveaction' => true,
        ];

        $tab[] = [
            'id' => '815',
            'table' => $this->getTable(),
            'field' => 'order',
            'name' => __('Order', 'metademands'),
            'datatype' => 'specific',
            'massiveaction' => false,
        ];

        $tab[] = [
            'id' => '817',
            'table' => $this->getTable(),
            'field' => 'label2',
            'name' => __('Additional label', 'metademands'),
            'datatype' => 'text',
        ];

        $tab[] = [
            'id' => '818',
            'table' => $this->getTable(),
            'field' => 'comment',
            'name' => __('Comments'),
            'datatype' => 'text',
        ];

        //        $tab[] = [
        //            'id' => '819',
        //            'table' => $this->getTable(),
        //            'field' => 'is_mandatory',
        //            'name' => __('Mandatory field'),
        //            'datatype' => 'bool'
        //        ];
        //
        //        $tab[] = [
        //            'id' => '820',
        //            'table' => $this->getTable(),
        //            'field' => 'is_basket',
        //            'name' => __('Display into the basket', 'metademands'),
        //            'datatype' => 'bool'
        //        ];

        $tab[] = [
            'id' => '880',
            'table' => 'glpi_entities',
            'field' => 'completename',
            'name' => __('Entity'),
            'datatype' => 'dropdown',
        ];

        $tab[] = [
            'id' => '886',
            'table' => $this->getTable(),
            'field' => 'is_recursive',
            'name' => __('Child entities'),
            'datatype' => 'bool',
        ];

        // Massive action of the list: (de)activate several fields at once
        $tab[] = [
            'id' => '887',
            'table' => $this->getTable(),
            'field' => 'is_active',
            'name' => __('Active'),
            'datatype' => 'bool',
            'massiveaction' => true,
        ];

        return $tab;
    }


    /**
     * @since version 0.85
     *
     * @see CommonDBTM::showMassiveActionsSubForm()
     **/
    public static function showMassiveActionsSubForm(MassiveAction $ma)
    {
        switch ($ma->getAction()) {
            case 'change_color':
                TemplateRenderer::getInstance()->display(
                    '@metademands/forms/massiveaction_field.html.twig',
                    [
                        'widget'       => 'color',
                        'submit_label' => _x('button', 'Post'),
                        'stacked'      => true,
                    ],
                );
                return true;
            case 'change_icon':
                TemplateRenderer::getInstance()->display(
                    '@metademands/forms/massiveaction_field.html.twig',
                    [
                        'widget'       => 'icon',
                        'submit_label' => _x('button', 'Post'),
                    ],
                );
                return true;
            case 'change_yesno_display':
                TemplateRenderer::getInstance()->display(
                    '@metademands/forms/massiveaction_field.html.twig',
                    [
                        'widget'       => 'array',
                        'name'         => 'display_type',
                        'value'        => Yesno::BUTTONS_DISPLAY,
                        'elements'     => [
                            Yesno::CLASSIC_DISPLAY => __("Classic display", "metademands"),
                            Yesno::SWITCH_DISPLAY  => __("Switch display", "metademands"),
                            Yesno::BUTTONS_DISPLAY => __("Buttons display", "metademands"),
                        ],
                        'submit_label' => _x('button', 'Post'),
                    ],
                );
                return true;
            case 'change_yesno_default':
                TemplateRenderer::getInstance()->display(
                    '@metademands/forms/massiveaction_field.html.twig',
                    [
                        'widget'       => 'array',
                        'name'         => 'custom',
                        'value'        => 2,
                        'elements'     => [
                            0 => \Dropdown::EMPTY_VALUE,
                            1 => __('No'),
                            2 => __('Yes'),
                        ],
                        'submit_label' => _x('button', 'Post'),
                    ],
                );
                return true;
            case 'change_mandatory':
                TemplateRenderer::getInstance()->display(
                    '@metademands/forms/massiveaction_field.html.twig',
                    [
                        'widget'       => 'array',
                        'name'         => 'is_mandatory',
                        'value'        => 1,
                        'elements'     => [
                            1 => __('Mandatory', 'metademands'),
                            0 => __('Optional', 'metademands'),
                        ],
                        'submit_label' => _x('button', 'Post'),
                    ],
                );
                return true;
        }
        return false;
    }

    public function getSpecificMassiveActions($checkitem = null)
    {
        $isadmin = static::canUpdate();
        $actions = parent::getSpecificMassiveActions($checkitem);

        if ($isadmin) {
            $actions['GlpiPlugin\Metademands\Field:change_icon'] = __("Modify icon", "metademands");
            $actions['GlpiPlugin\Metademands\Field:change_color'] = __("Modify color", "metademands");
            $actions['GlpiPlugin\Metademands\Field:change_yesno_display'] = __("Modify the display of the yes / no", "metademands");
            $actions['GlpiPlugin\Metademands\Field:change_yesno_default'] = __("Modify the default value of the yes / no", "metademands");
            $actions['GlpiPlugin\Metademands\Field:change_mandatory'] = __("Make mandatory or optional", "metademands");
        }

        return $actions;
    }

    /**
     * @since version 0.85
     *
     * @see CommonDBTM::processMassiveActionsForOneItemtype()
     **/
    public static function processMassiveActionsForOneItemtype(MassiveAction $ma, CommonDBTM $item, array $ids)
    {
        switch ($ma->getAction()) {
            case "change_icon":
                $input = $ma->getInput();

                // Defense in depth against stored XSS: the icon is later injected
                // into a class attribute at render time. Reject anything that is not
                // a plain icon class token (letters, digits, spaces, dashes,
                // underscores) so a payload can never be persisted in the first place.
                if (isset($input['icon'])
                    && $input['icon'] !== ''
                    && !preg_match('/^[a-zA-Z0-9 _-]+$/', (string) $input['icon'])) {
                    $ma->addMessage(__('You cannot do this for this field', 'metademands'));
                    foreach ($ids as $id) {
                        $ma->itemDone($item->getType(), $id, MassiveAction::ACTION_KO);
                    }
                    return;
                }

                foreach ($ids as $id) {
                    // The core forwards the posted ids verbatim to a plugin handler
                    // (MassiveAction::processForSeveralItemtypes filters no right), so the
                    // per-item check is what ties each field back to its parent metademand
                    // and applies its entity boundary.
                    if (!$item->can($id, UPDATE)) {
                        $ma->itemDone($item->getType(), $id, MassiveAction::ACTION_NORIGHT);
                        $ma->addMessage($item->getErrorMessage(ERROR_RIGHT));
                        continue;
                    }

                    $field = new Field();
                    $param = new FieldParameter();
                    $msg = MassiveAction::ACTION_OK;
                    if ($param->getFromDBByCrit(["plugin_metademands_fields_id" => $id])) {
                        $field->getFromDB($id);
                        if ($field->fields['type'] == 'title-block'
                            || $field->fields['type'] == 'title') {
                            $param->update(['id' => $param->fields['id'], 'icon' => $input['icon']]);
                        } else {
                            $ma->addMessage(__('You cannot do this for this field', 'metademands'));
                            $msg = MassiveAction::ACTION_KO;
                        }
                    }
                    $item->getFromDB($id);
                    $ma->itemDone($item->getType(), $id, $msg);
                }
                return;
            case "change_color":
                $input = $ma->getInput();

                // Same allow-list reflex as change_icon: the color ends up in a style
                // attribute, so only a plain hexadecimal color may be persisted.
                if (isset($input['color'])
                    && $input['color'] !== ''
                    && !preg_match('/^#[0-9A-Fa-f]{3,8}$/', (string) $input['color'])) {
                    $ma->addMessage(__('You cannot do this for this field', 'metademands'));
                    foreach ($ids as $id) {
                        $ma->itemDone($item->getType(), $id, MassiveAction::ACTION_KO);
                    }
                    return;
                }

                foreach ($ids as $id) {
                    if (!$item->can($id, UPDATE)) {
                        $ma->itemDone($item->getType(), $id, MassiveAction::ACTION_NORIGHT);
                        $ma->addMessage($item->getErrorMessage(ERROR_RIGHT));
                        continue;
                    }

                    $field = new Field();
                    $param = new FieldParameter();
                    $msg = MassiveAction::ACTION_OK;
                    if ($param->getFromDBByCrit(["plugin_metademands_fields_id" => $id])) {
                        $field->getFromDB($id);
                        if ($field->fields['type'] == 'title-block'
                            || $field->fields['type'] == 'title') {
                            $param->update(['id' => $param->fields['id'], 'color' => $input['color']]);
                        } else {
                            $ma->addMessage(__('You cannot do this for this field', 'metademands'));
                            $msg = MassiveAction::ACTION_KO;
                        }
                    }
                    $item->getFromDB($id);
                    $ma->itemDone($item->getType(), $id, $msg);
                }
                return;
            case "change_yesno_display":
            case "change_yesno_default":
            case "change_mandatory":
                $input = $ma->getInput();
                // Per action: the posted input, its allowed values and the parameter it sets
                [$key, $allowed, $column] = match ($ma->getAction()) {
                    'change_yesno_display' => [
                        'display_type',
                        [Yesno::CLASSIC_DISPLAY, Yesno::SWITCH_DISPLAY, Yesno::BUTTONS_DISPLAY],
                        'display_type',
                    ],
                    // Default value of a yes / no, stored raw in "custom" as its form does
                    // (0: none, 1: no, 2: yes)
                    'change_yesno_default' => ['custom', [0, 1, 2], 'custom'],
                    default                => ['is_mandatory', [0, 1], 'is_mandatory'],
                };
                $yesno = $ma->getAction() !== 'change_mandatory';
                $value = (int) ($input[$key] ?? -1);
                if (!in_array($value, $allowed, true)) {
                    foreach ($ids as $id) {
                        $ma->itemDone($item->getType(), $id, MassiveAction::ACTION_KO);
                    }
                    return;
                }

                foreach ($ids as $id) {
                    // The per-item check ties each field to its metademand and its entity
                    if (!$item->can($id, UPDATE)) {
                        $ma->itemDone($item->getType(), $id, MassiveAction::ACTION_NORIGHT);
                        $ma->addMessage($item->getErrorMessage(ERROR_RIGHT));
                        continue;
                    }
                    $field = new Field();
                    $param = new FieldParameter();
                    $applies = $field->getFromDB($id)
                        && $param->getFromDBByCrit(['plugin_metademands_fields_id' => $id])
                        && ($yesno
                            ? $field->fields['type'] === 'yesno'
                            : !in_array($field->fields['type'], FieldParameter::NOT_MANDATORY_TYPES, true));
                    if (!$applies) {
                        // Not a yes / no, or a field that cannot be mandatory (title, information...)
                        $ma->addMessage(sprintf(
                            __('%1$s: %2$s', 'metademands'),
                            htmlescape((string) ($field->fields['name'] ?? $id)),
                            __s('You cannot do this for this field', 'metademands'),
                        ));
                        $ma->itemDone($item->getType(), $id, MassiveAction::ACTION_KO);
                        continue;
                    }
                    $updated = $param->update([
                        'id'    => $param->getID(),
                        $column => $column === 'custom' ? (string) $value : $value,
                    ]);
                    $ma->itemDone($item->getType(), $id, $updated ? MassiveAction::ACTION_OK : MassiveAction::ACTION_KO);
                }
                return;
        }
        return;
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
        switch ($field) {
            case 'rank':
                $options['min'] = 1;
                $options['max'] = self::MAX_FIELDS;

                return \Dropdown::showNumber($name, $options);
                break;
            case 'order':
                return \Dropdown::showNumber($name, $options);
                break;
        }

        return parent::getSpecificValueToSelect($field, $name, $values, $options);
    }

    /**
     * @param $rank
     * @param $fields_id
     * @param $previous_fields_id
     * @param $metademands_id
     */
    public function showOrderDropdown($params)
    {
        $order = $this->getOrderDropdownData($params);
        \Dropdown::showFromArray('plugin_metademands_fields_id', $order['select'], ['value' => $order['value']]);
    }

    /**
     * Choices of the "Display field after" dropdown: the other active fields of the block.
     *
     * @param array $params rank, id, order, plugin_metademands_fields_id and
     *                      plugin_metademands_metademands_id of the field
     *
     * @return array{select: array<int, string>, value: mixed} choices and selected field
     */
    public function getOrderDropdownData($params): array
    {
        if (empty($params['rank'])) {
            $params['rank'] = 1;
        }
        $restrict = [
            'rank' => $params['rank'],
            'plugin_metademands_metademands_id' => $params['plugin_metademands_metademands_id'],
        ];
        if (!empty($params['id'])) {
            $restrict += ['NOT' => ['id' => $params['id']]];
        }

        $previous_fields_id = $params['plugin_metademands_fields_id'];
        $select = [\Dropdown::EMPTY_VALUE];
        // Field => active field displayed before it in the block (0: none)
        $active_before = [];
        $last_active = 0;

        foreach ($this->find($restrict, ['order']) as $id => $values) {
            $active_before[$id] = $last_active;
            // Not in the wizard: no field is displayed after an inactive field
            if ((int) $values['is_active'] !== 1) {
                continue;
            }
            $last_active = $id;
            $select[$id] = $values['name'] ?: $id;
            if (empty(trim($select[$id]))) {
                $select[$id] = __('ID') . " - " . $id;
            }
        }
        if (isset($params['order'])
            && $params['order'] > 0) {
            $previous_order = $params['order'] - 1;
            $field = new Field();
            if ($field->getFromDBByCrit([
                'rank' => $params['rank'],
                'order' => $previous_order,
                'plugin_metademands_metademands_id' => $params['plugin_metademands_metademands_id'],
            ])) {
                $previous_fields_id = $field->fields['id'];
            }
        }
        // After an inactive field: after the active field displayed before it, which keeps
        // its place in the wizard
        if (isset($active_before[$previous_fields_id]) && !isset($select[$previous_fields_id])) {
            $previous_fields_id = $active_before[$previous_fields_id];
        }

        // A new field goes after the last active field of its block by default, a field taken to
        // another block too (its previous field stayed in the former one)
        if ((empty($params['id']) && empty($previous_fields_id))
            || (!empty($previous_fields_id) && !isset($select[$previous_fields_id]))) {
            $fields_ids = array_keys($select);
            $previous_fields_id = end($fields_ids) ?: 0;
        }

        return ['select' => $select, 'value' => $previous_fields_id];
    }

    /**
     * @param $input
     */
    public function recalculateOrder($input)
    {
        $previousfield = new self();
        $new_order = [];

        // The wizard shows the title of a block only when it is its first field
        // (Wizard::displayBlockContent()): a block title saved by a form always goes first
        if (($input['type'] ?? '') === 'title-block') {
            $input['plugin_metademands_fields_id'] = 0;
        }
        // Alone in its block, whatever block the form posted (prepareFormInformationInput())
        if (($input['type'] ?? '') === 'forminformation') {
            $input['rank']                         = Forminformation::BLOCK;
            $input['plugin_metademands_fields_id'] = 0;
        }

        // Set current field after selected field
        if (!empty($input['plugin_metademands_fields_id'])) {
            $previousfield->getFromDB($input['plugin_metademands_fields_id']);
            $input['order'] = $previousfield->fields['order'] + 1;
        } else {
            $input['order'] = 1;
        }

        // Calculate order
        foreach (
            $this->find(
                [
                    'rank' => $input['rank'],
                    'plugin_metademands_metademands_id' => $input["plugin_metademands_metademands_id"],
                ],
                ['order'],
            ) as $fields_id => $values
        ) {
            if ($fields_id == $input['id']) {
                $values['order'] = $input['order'];
            }
            if ($values['order'] >= $input['order'] && $values['id'] != $input['id']) {
                $new_order[$fields_id] = $values['order'] + 1;
            } else {
                $new_order[$fields_id] = $values['order'];
            }
        }
        asort($new_order);// sort by value

        // Update the new order on each fields of the rank
        $count = 1;// reinit orders with a counter
        $previous = [];
        foreach ($new_order as $fields_id => $order) {
            $previous[$count] = $fields_id;
            $myfield = new self();
            $myfield->getFromDB($fields_id);
            // Update order
            $myfield->fields['order'] = $count;
            // Update previous fields_id
            if (isset($previous[$count - 1])) {
                $myfield->fields['plugin_metademands_fields_id'] = $previous[$count - 1];
            } else {
                $myfield->fields['plugin_metademands_fields_id'] = 0;
            }
            $myfield->updateInDB(['order', 'plugin_metademands_fields_id']);
            $count++;
        }
    }


    /**
     * Returns the translation of the field
     *
     * @param  $item
     * @param  $field
     *
     * @return
     * @global  $DB
     *
     */
    public static function displayField($id, $field, $lang = '')
    {
        $res = '';

        $tr = new FieldTranslation();
        if ($tr->getFromDBByCrit([
            'items_id' => $id,
            'itemtype' => self::getType(),
            'key'      => $field,
            'language' => $_SESSION['glpilanguage'],
        ])) {
            $res = $tr->getTranslation() ?? '';
        }

        if ($lang !== '' && $lang !== $_SESSION['glpilanguage']) {
            $tr2 = new FieldTranslation();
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


    /**
     * Returns the translation of the field
     *
     * @param  $item
     * @param  $field
     *
     * @return
     * @global  $DB
     *
     */
    public static function displayCustomvaluesField($id, $field, $type = "name", $lang = '')
    {
        $field_custom = new FieldCustomvalue();
        $field_custom->getFromDB($field);
        if ($type === "name") {
            $key = "custom" . $field_custom->fields['rank'];
        } elseif ($type === "comment") {
            $key = "commentcustom" . $field_custom->fields['rank'];
        } else {
            $key = $field;
        }

        return self::displayField($id, $key, $lang);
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

        $forbidden[] = 'merge';
        $forbidden[] = 'add_transfer_list';
        $forbidden[] = 'amend_comment';

        return $forbidden;
    }

    /**
     * @return array[]
     */
    public static function getGlpiObject()
    {
        $optgroup = [
            __("Assets") => [
                Computer::class => Computer::getTypeName(2),
                Monitor::class => Monitor::getTypeName(2),
                Software::class => Software::getTypeName(2),
                SoftwareVersion::class => SoftwareVersion::getTypeName(2),
                NetworkEquipment::class => NetworkEquipment::getTypeName(2),
                Peripheral::class => Peripheral::getTypeName(2),
                Printer::class => Printer::getTypeName(2),
                CartridgeItem::class => CartridgeItem::getTypeName(2),
                ConsumableItem::class => ConsumableItem::getTypeName(2),
                Phone::class => Phone::getTypeName(2),
                Line::class => Line::getTypeName(2),
            ],
            __("Assistance") => [
                \Ticket::class => \Ticket::getTypeName(2),
                Problem::class => Problem::getTypeName(2),
                TicketRecurrent::class => TicketRecurrent::getTypeName(2),
            ],
            __("Management") => [
                Budget::class => Budget::getTypeName(2),
                Supplier::class => Supplier::getTypeName(2),
                Contact::class => Contact::getTypeName(2),
                Contract::class => Contract::getTypeName(2),
                Document::class => Document::getTypeName(2),
                SoftwareLicense::class => SoftwareLicense::getTypeName(2),
                Project::class => Project::getTypeName(2),
                Appliance::class => Appliance::getTypeName(2),
            ],
            __("Tools") => [
                Reminder::class => __("Notes"),
                RSSFeed::class => __("RSS feed"),
            ],
            __("Administration") => [
                User::class => User::getTypeName(2),
                \Group::class => \Group::getTypeName(2),
                Entity::class => Entity::getTypeName(2),
                Profile::class => Profile::getTypeName(2),
            ],
        ];
        if (class_exists(PassiveDCEquipment::class)) {
            // Does not exists in GLPI 9.4
            $optgroup[__("Assets")][PassiveDCEquipment::class] = PassiveDCEquipment::getTypeName(2);
        }
        //TODO replace by GLPI
        //        $plugin = new Plugin();
        //        if ($plugin->isActivated("genericobject")) {
        //            foreach (PluginGenericobjectType::getTypes() as $id => $objecttype) {
        //                $itemtype = $objecttype['itemtype'];
        //                if (class_exists($itemtype)) {
        //                    $item = new $itemtype();
        //                    $optgroup[__("Assets")][$item::class] = $item::getTypeName(2);
        //                }
        //            }
        //        }

        return $optgroup;
    }

    public static function getDeviceName($value)
    {
        global $DB, $CFG_GLPI;
        $userID = Session::getLoginUserID();
        $entity_restrict = $_SESSION['glpiactiveentities'];

        if ($_SESSION["glpiactiveprofile"]["helpdesk_hardware"]
            & pow(2, \Ticket::HELPDESK_MY_HARDWARE)) {
            $my_devices = ['' => \Dropdown::EMPTY_VALUE];
            $devices = [];

            // My items
            foreach ($CFG_GLPI["assignable_types"] as $itemtype) {
                if (($item = getItemForItemtype($itemtype))
                    && \Ticket::isPossibleToAssignType($itemtype)) {
                    $itemtable = getTableForItemType($itemtype);

                    $criteria = [
                        'FROM' => $itemtable,
                        'WHERE' => [
                            'users_id' => $userID,
                        ] + getEntitiesRestrictCriteria($itemtable, '', $entity_restrict, $item->maybeRecursive()),
                        'ORDER' => $item->getNameField(),
                    ];

                    if ($item->maybeDeleted()) {
                        $criteria['WHERE']['is_deleted'] = 0;
                    }
                    if ($item->maybeTemplate()) {
                        $criteria['WHERE']['is_template'] = 0;
                    }
                    if (in_array($itemtype, $CFG_GLPI["helpdesk_visible_types"])) {
                        $criteria['WHERE']['is_helpdesk_visible'] = 1;
                    }

                    $iterator = $DB->request($criteria);
                    $nb = count($iterator);
                    if ($nb > 0) {
                        $type_name = $item->getTypeName($nb);

                        foreach ($iterator as $data) {
                            if (!isset($already_add[$itemtype]) || !in_array($data["id"], $already_add[$itemtype])) {
                                $output = $data[$item->getNameField()];
                                if (empty($output) || $_SESSION["glpiis_ids_visible"]) {
                                    $output = sprintf(__('%1$s (%2$s)'), $output, $data['id']);
                                }
                                $output = sprintf(__('%1$s - %2$s'), $type_name, $output);
                                if ($itemtype != 'Software') {
                                    if (!empty($data['serial'])) {
                                        $output = sprintf(__('%1$s - %2$s'), $output, $data['serial']);
                                    }
                                    if (!empty($data['otherserial'])) {
                                        $output = sprintf(__('%1$s - %2$s'), $output, $data['otherserial']);
                                    }
                                }
                                $devices[$itemtype . "_" . $data["id"]] = $output;

                                $already_add[$itemtype][] = $data["id"];
                            }
                        }
                    }
                }
            }

            if (count($devices)) {
                $my_devices[__('My devices')] = $devices;
            }
            // My group items
            if (Session::haveRight(\Profile::HELPDESK_RIGHT_SHOW_GROUP_HARDWARE, 1)) {
                $iterator = $DB->request([
                    'SELECT' => [
                        'glpi_groups_users.groups_id',
                        'glpi_groups.name',
                    ],
                    'FROM' => 'glpi_groups_users',
                    'LEFT JOIN' => [
                        'glpi_groups' => [
                            'ON' => [
                                'glpi_groups_users' => 'groups_id',
                                'glpi_groups' => 'id',
                            ],
                        ],
                    ],
                    'WHERE' => [
                        'glpi_groups_users.users_id' => $userID,
                    ] + getEntitiesRestrictCriteria('glpi_groups', '', $entity_restrict, true),
                ]);

                $devices = [];
                $groups = [];
                if (count($iterator)) {
                    foreach ($iterator as $data) {
                        $a_groups = getAncestorsOf("glpi_groups", $data["groups_id"]);
                        $a_groups[$data["groups_id"]] = $data["groups_id"];
                        $groups = array_merge($groups, $a_groups);
                    }

                    $itemtypes = $CFG_GLPI["linkgroup_types"];
                    //                    if (count($limit) > 0) {
                    //                        $itemtypes = $limit;
                    //                    }
                    foreach ($itemtypes as $itemtype) {
                        if (($item = getItemForItemtype($itemtype))
                            && \Ticket::isPossibleToAssignType($itemtype)) {
                            $itemtable = getTableForItemType($itemtype);
                            $criteria = [
                                'FROM' => $itemtable,
                                'WHERE' => [
                                    'groups_id' => $groups,
                                ] + getEntitiesRestrictCriteria(
                                    $itemtable,
                                    '',
                                    $entity_restrict,
                                    $item->maybeRecursive(),
                                ),
                                'ORDER' => 'name',
                            ];

                            if ($item->maybeDeleted()) {
                                $criteria['WHERE']['is_deleted'] = 0;
                            }
                            if ($item->maybeTemplate()) {
                                $criteria['WHERE']['is_template'] = 0;
                            }

                            $iterator = $DB->request($criteria);
                            if (count($iterator)) {
                                $type_name = $item->getTypeName();
                                if (!isset($already_add[$itemtype])) {
                                    $already_add[$itemtype] = [];
                                }
                                foreach ($iterator as $data) {
                                    if (!in_array($data["id"], $already_add[$itemtype])) {
                                        $output = '';
                                        if (isset($data["name"])) {
                                            $output = $data["name"];
                                        }
                                        if (empty($output) || $_SESSION["glpiis_ids_visible"]) {
                                            $output = sprintf(__('%1$s (%2$s)'), $output, $data['id']);
                                        }
                                        $output = sprintf(__('%1$s - %2$s'), $type_name, $output);
                                        if (isset($data['serial'])) {
                                            $output = sprintf(__('%1$s - %2$s'), $output, $data['serial']);
                                        }
                                        if (isset($data['otherserial'])) {
                                            $output = sprintf(__('%1$s - %2$s'), $output, $data['otherserial']);
                                        }
                                        $devices[$itemtype . "_" . $data["id"]] = $output;

                                        $already_add[$itemtype][] = $data["id"];
                                    }
                                }
                            }
                        }
                    }
                    if (count($devices)) {
                        $my_devices[__('Devices own by my groups', 'metademands')] = $devices;
                    }
                }
            }
            // Get software linked to all owned items
            if (in_array('Software', $_SESSION["glpiactiveprofile"]["helpdesk_item_type"])) {
                $software_helpdesk_types = array_intersect(
                    $CFG_GLPI['software_types'],
                    $_SESSION["glpiactiveprofile"]["helpdesk_item_type"],
                );
                foreach ($software_helpdesk_types as $itemtype) {
                    if (isset($already_add[$itemtype]) && count($already_add[$itemtype])) {
                        $iterator = $DB->request([
                            'SELECT' => [
                                'glpi_softwareversions.name AS version',
                                'glpi_softwares.name AS name',
                                'glpi_softwares.id',
                            ],
                            'DISTINCT' => true,
                            'FROM' => 'glpi_items_softwareversions',
                            'LEFT JOIN' => [
                                'glpi_softwareversions' => [
                                    'ON' => [
                                        'glpi_items_softwareversions' => 'softwareversions_id',
                                        'glpi_softwareversions' => 'id',
                                    ],
                                ],
                                'glpi_softwares' => [
                                    'ON' => [
                                        'glpi_softwareversions' => 'softwares_id',
                                        'glpi_softwares' => 'id',
                                    ],
                                ],
                            ],
                            'WHERE' => [
                                'glpi_items_softwareversions.items_id' => $already_add[$itemtype],
                                'glpi_items_softwareversions.itemtype' => $itemtype,
                                'glpi_softwares.is_helpdesk_visible' => 1,
                            ] + getEntitiesRestrictCriteria('glpi_softwares', '', $entity_restrict),
                            'ORDERBY' => 'glpi_softwares.name',
                        ]);

                        $devices = [];
                        if (count($iterator)) {
                            $item = new Software();
                            $type_name = $item->getTypeName();
                            if (!isset($already_add['Software'])) {
                                $already_add['Software'] = [];
                            }
                            foreach ($iterator as $data) {
                                if (!in_array($data["id"], $already_add['Software'])) {
                                    $output = sprintf(__('%1$s - %2$s'), $type_name, $data["name"]);
                                    $output = sprintf(
                                        __('%1$s (%2$s)'),
                                        $output,
                                        sprintf(
                                            __('%1$s: %2$s'),
                                            __('version'),
                                            $data["version"],
                                        ),
                                    );
                                    if ($_SESSION["glpiis_ids_visible"]) {
                                        $output = sprintf(__('%1$s (%2$s)'), $output, $data["id"]);
                                    }
                                    $devices["Software_" . $data["id"]] = $output;

                                    $already_add['Software'][] = $data["id"];
                                }
                            }
                            if (count($devices)) {
                                $my_devices[__('Installed software')] = $devices;
                            }
                        }
                    }
                }
            }
            // Get linked items to computers
            if (isset($already_add['Computer'])
                && count($already_add['Computer'])) {
                $devices = [];

                // Direct Connection
                $types = ['Monitor', 'Peripheral', 'Phone', 'Printer'];
                foreach ($types as $itemtype) {
                    if (in_array($itemtype, $_SESSION["glpiactiveprofile"]["helpdesk_item_type"])
                        && ($item = getItemForItemtype($itemtype))) {
                        $itemtable = getTableForItemType($itemtype);
                        if (!isset($already_add[$itemtype])) {
                            $already_add[$itemtype] = [];
                        }
                        $criteria = [
                            'SELECT' => "$itemtable.*",
                            'DISTINCT' => true,
                            'FROM' => 'glpi_assets_assets_peripheralassets',
                            'LEFT JOIN' => [
                                $itemtable => [
                                    'ON' => [
                                        'glpi_assets_assets_peripheralassets' => 'itemtype_peripheral',
                                        $itemtable => 'id',
                                    ],
                                ],
                            ],
                            'WHERE' => [
                                'glpi_assets_assets_peripheralassets.itemtype_asset' => $itemtype,
                                'glpi_assets_assets_peripheralassets.items_id_asset' => $already_add['Computer'],
                            ] + getEntitiesRestrictCriteria($itemtable, '', $entity_restrict),
                            'ORDERBY' => "$itemtable.name",
                        ];

                        if ($item->maybeDeleted()) {
                            $criteria['WHERE']["$itemtable.is_deleted"] = 0;
                        }
                        if ($item->maybeTemplate()) {
                            $criteria['WHERE']["$itemtable.is_template"] = 0;
                        }

                        $iterator = $DB->request($criteria);
                        if (count($iterator)) {
                            $type_name = $item->getTypeName();
                            foreach ($iterator as $data) {
                                if (!in_array($data["id"], $already_add[$itemtype])) {
                                    $output = $data["name"];
                                    if (empty($output) || $_SESSION["glpiis_ids_visible"]) {
                                        $output = sprintf(__('%1$s (%2$s)'), $output, $data['id']);
                                    }
                                    $output = sprintf(__('%1$s - %2$s'), $type_name, $output);
                                    if ($itemtype != 'Software') {
                                        $output = sprintf(__('%1$s - %2$s'), $output, $data['otherserial']);
                                    }
                                    $devices[$itemtype . "_" . $data["id"]] = $output;

                                    $already_add[$itemtype][] = $data["id"];
                                }
                            }
                        }
                    }
                }
                if (count($devices)) {
                    $my_devices[__('Connected devices')] = $devices;
                }
            }
        }
        $array = explode('_', $value);
        $itemType = $array[0];
        $item_id = $array[1] ?? 0;

        $return = "";
        if (getItemForItemtype($itemType)) {
            $item = new $itemType();
            $item->getFromDB($item_id);
            $return = $itemType . " - " . $item->fields['name'] . " (" . $item_id . ")";
        }
    }

    /**
     * Make a select box for Ticket my devices
     *
     * @param integer $userID User ID for my device section (default 0)
     * @param integer $entity_restrict restrict to a specific entity (default -1)
     * @param int $itemtype of selected item (default 0)
     * @param integer $items_id of selected item (default 0)
     * @param array $options array of possible options:
     *    - used     : ID of the requester user
     *    - multiple : allow multiple choice
     *
     * @return int|string|void the dropdown random number when displayed, its HTML otherwise
     */
    public static function dropdownMyDevices(
        $userID = 0,
        $entity_restrict = -1,
        $itemtype = 0,
        $items_id = 0,
        $options = [],
        $limit = [],
        $display = true
    ) {
        global $DB, $CFG_GLPI;

        $params = [
            'tickets_id' => 0,
            'used' => [],
            'multiple' => false,
            'name' => 'my_items',
            'value' => 0,
            'rand' => mt_rand(),
        ];

        foreach ($options as $key => $val) {
            $params[$key] = $val;
        }

        if ($userID == 0) {
            $userID = Session::getLoginUserID();
        }

        $rand = $params['rand'];
        $already_add = $params['used'];

        if ($_SESSION["glpiactiveprofile"]["helpdesk_hardware"] & pow(2, \Ticket::HELPDESK_MY_HARDWARE)) {
            $my_devices = ['' => \Dropdown::EMPTY_VALUE];
            $devices = [];

            $itemtypes = $CFG_GLPI["assignable_types"];
            if (count($limit) > 0) {
                $itemtypes = $limit;
            }

            // My items
            foreach ($itemtypes as $itemtype) {
                if (($item = getItemForItemtype($itemtype))
                    && \Ticket::isPossibleToAssignType($itemtype)) {
                    $itemtable = getTableForItemType($itemtype);

                    $criteria = [
                        'FROM' => $itemtable,
                        'WHERE' => [
                            'users_id' => $userID,
                        ] + getEntitiesRestrictCriteria($itemtable, '', $entity_restrict, $item->maybeRecursive()),
                        'ORDER' => $item->getNameField(),
                    ];

                    if ($item->maybeDeleted()) {
                        $criteria['WHERE']['is_deleted'] = 0;
                    }
                    if ($item->maybeTemplate()) {
                        $criteria['WHERE']['is_template'] = 0;
                    }
                    if (in_array($itemtype, $CFG_GLPI["helpdesk_visible_types"])) {
                        $criteria['WHERE']['is_helpdesk_visible'] = 1;
                    }

                    $iterator = $DB->request($criteria);
                    $nb = count($iterator);
                    if ($nb > 0) {
                        $type_name = $item->getTypeName($nb);

                        foreach ($iterator as $data) {
                            if (!isset($already_add[$itemtype]) || !in_array($data["id"], $already_add[$itemtype])) {
                                $output = $data[$item->getNameField()];
                                if (empty($output) || $_SESSION["glpiis_ids_visible"]) {
                                    $output = sprintf(__('%1$s (%2$s)'), $output, $data['id']);
                                }
                                $output = sprintf(__('%1$s - %2$s'), $type_name, $output);
                                if ($itemtype != 'Software') {
                                    if (!empty($data['serial'])) {
                                        $output = sprintf(__('%1$s - %2$s'), $output, $data['serial']);
                                    }
                                    if (!empty($data['otherserial'])) {
                                        $output = sprintf(__('%1$s - %2$s'), $output, $data['otherserial']);
                                    }
                                }
                                $devices[$itemtype . "_" . $data["id"]] = $output;

                                $already_add[$itemtype][] = $data["id"];
                            }
                        }
                    }
                }
            }

            if (count($devices)) {
                $my_devices[__('My devices')] = $devices;
            }
            // My group items
            if (Session::haveRight(\Profile::HELPDESK_RIGHT_SHOW_GROUP_HARDWARE, 1)) {
                $iterator = $DB->request([
                    'SELECT' => [
                        'glpi_groups_users.groups_id',
                        'glpi_groups.name',
                    ],
                    'FROM' => 'glpi_groups_users',
                    'LEFT JOIN' => [
                        'glpi_groups' => [
                            'ON' => [
                                'glpi_groups_users' => 'groups_id',
                                'glpi_groups' => 'id',
                            ],
                        ],
                    ],
                    'WHERE' => [
                        'glpi_groups_users.users_id' => $userID,
                    ] + getEntitiesRestrictCriteria('glpi_groups', '', $entity_restrict, true),
                ]);

                $devices = [];
                $groups = [];
                if (count($iterator)) {
                    foreach ($iterator as $data) {
                        $a_groups = getAncestorsOf("glpi_groups", $data["groups_id"]);
                        $a_groups[$data["groups_id"]] = $data["groups_id"];
                        $groups = array_merge($groups, $a_groups);
                    }

                    foreach ($CFG_GLPI["linkgroup_types"] as $itemtype) {
                        if (($item = getItemForItemtype($itemtype))
                            && \Ticket::isPossibleToAssignType($itemtype)) {
                            $itemtable = getTableForItemType($itemtype);
                            $criteria = [
                                'FROM' => $itemtable,
                                'LEFT JOIN' => [
                                    'glpi_groups_items' => [
                                        'ON' => [
                                            'glpi_groups_items' => 'items_id',
                                            $itemtable => 'id',
                                            [
                                                'AND' => [
                                                    'glpi_groups_items.itemtype' => $itemtype,
                                                    'glpi_groups_items.type' => Group_Item::GROUP_TYPE_NORMAL,
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                                'WHERE' => [
                                    'glpi_groups_items.groups_id' => $groups,
                                ] + getEntitiesRestrictCriteria(
                                    $itemtable,
                                    '',
                                    $entity_restrict,
                                    $item->maybeRecursive(),
                                ),
                                'ORDER' => 'name',
                            ];

                            if ($item->maybeDeleted()) {
                                $criteria['WHERE']['is_deleted'] = 0;
                            }
                            if ($item->maybeTemplate()) {
                                $criteria['WHERE']['is_template'] = 0;
                            }

                            $iterator = $DB->request($criteria);
                            if (count($iterator)) {
                                $type_name = $item->getTypeName();
                                if (!isset($already_add[$itemtype])) {
                                    $already_add[$itemtype] = [];
                                }
                                foreach ($iterator as $data) {
                                    if (!in_array($data["id"], $already_add[$itemtype])) {
                                        $output = '';
                                        if (isset($data["name"])) {
                                            $output = $data["name"];
                                        }
                                        if (empty($output) || $_SESSION["glpiis_ids_visible"]) {
                                            $output = sprintf(__('%1$s (%2$s)'), $output, $data['id']);
                                        }
                                        $output = sprintf(__('%1$s - %2$s'), $type_name, $output);
                                        if (isset($data['serial'])) {
                                            $output = sprintf(__('%1$s - %2$s'), $output, $data['serial']);
                                        }
                                        if (isset($data['otherserial'])) {
                                            $output = sprintf(__('%1$s - %2$s'), $output, $data['otherserial']);
                                        }
                                        $devices[$itemtype . "_" . $data["id"]] = $output;

                                        $already_add[$itemtype][] = $data["id"];
                                    }
                                }
                            }
                        }
                    }
                    if (count($devices)) {
                        $my_devices[__('Devices own by my groups')] = $devices;
                    }
                }
            }
            // Get software linked to all owned items
            if (in_array('Software', $itemtypes)
                && in_array('Software', $_SESSION["glpiactiveprofile"]["helpdesk_item_type"])) {
                $software_helpdesk_types = array_intersect(
                    $CFG_GLPI['software_types'],
                    $_SESSION["glpiactiveprofile"]["helpdesk_item_type"],
                );
                foreach ($software_helpdesk_types as $itemtype) {
                    if (isset($already_add[$itemtype]) && count($already_add[$itemtype])) {
                        $iterator = $DB->request([
                            'SELECT' => [
                                'glpi_softwareversions.name AS version',
                                'glpi_softwares.name AS name',
                                'glpi_softwares.id',
                            ],
                            'DISTINCT' => true,
                            'FROM' => 'glpi_items_softwareversions',
                            'LEFT JOIN' => [
                                'glpi_softwareversions' => [
                                    'ON' => [
                                        'glpi_items_softwareversions' => 'softwareversions_id',
                                        'glpi_softwareversions' => 'id',
                                    ],
                                ],
                                'glpi_softwares' => [
                                    'ON' => [
                                        'glpi_softwareversions' => 'softwares_id',
                                        'glpi_softwares' => 'id',
                                    ],
                                ],
                            ],
                            'WHERE' => [
                                'glpi_items_softwareversions.items_id' => $already_add[$itemtype],
                                'glpi_items_softwareversions.itemtype' => $itemtype,
                                'glpi_softwares.is_helpdesk_visible' => 1,
                            ] + getEntitiesRestrictCriteria('glpi_softwares', '', $entity_restrict),
                            'ORDERBY' => 'glpi_softwares.name',
                        ]);

                        $devices = [];
                        if (count($iterator)) {
                            $item = new Software();
                            $type_name = $item->getTypeName();
                            if (!isset($already_add['Software'])) {
                                $already_add['Software'] = [];
                            }
                            foreach ($iterator as $data) {
                                if (!in_array($data["id"], $already_add['Software'])) {
                                    $output = sprintf(__('%1$s - %2$s'), $type_name, $data["name"]);
                                    $output = sprintf(
                                        __('%1$s (%2$s)'),
                                        $output,
                                        sprintf(
                                            __('%1$s: %2$s'),
                                            __('version'),
                                            $data["version"],
                                        ),
                                    );
                                    if ($_SESSION["glpiis_ids_visible"]) {
                                        $output = sprintf(__('%1$s (%2$s)'), $output, $data["id"]);
                                    }
                                    $devices["Software_" . $data["id"]] = $output;

                                    $already_add['Software'][] = $data["id"];
                                }
                            }
                            if (count($devices)) {
                                $my_devices[__('Installed software')] = $devices;
                            }
                        }
                    }
                }
            }
            // Get linked items to computers
            if (isset($already_add['Computer']) && count($already_add['Computer'])) {
                $devices = [];

                // Direct Connection
                $types = ['Monitor', 'Peripheral', 'Phone', 'Printer'];
                foreach ($types as $itemtype) {
                    if (count($limit) > 0) {
                        if (!in_array($itemtype, $limit)) {
                            continue;
                        }
                    }

                    if (in_array($itemtype, $_SESSION["glpiactiveprofile"]["helpdesk_item_type"])
                        && ($item = getItemForItemtype($itemtype))) {
                        $itemtable = getTableForItemType($itemtype);
                        if (!isset($already_add[$itemtype])) {
                            $already_add[$itemtype] = [];
                        }
                        $criteria = [
                            'SELECT' => "$itemtable.*",
                            'DISTINCT' => true,
                            'FROM' => 'glpi_assets_assets_peripheralassets',
                            'LEFT JOIN' => [
                                $itemtable => [
                                    'ON' => [
                                        'glpi_assets_assets_peripheralassets' => 'itemtype_peripheral',
                                        $itemtable => 'id',
                                    ],
                                ],
                            ],
                            'WHERE' => [
                                'glpi_assets_assets_peripheralassets.itemtype_asset' => $itemtype,
                                'glpi_assets_assets_peripheralassets.items_id_asset' => $already_add['Computer'],
                            ] + getEntitiesRestrictCriteria($itemtable, '', $entity_restrict),
                            'ORDERBY' => "$itemtable.name",
                        ];

                        if ($item->maybeDeleted()) {
                            $criteria['WHERE']["$itemtable.is_deleted"] = 0;
                        }
                        if ($item->maybeTemplate()) {
                            $criteria['WHERE']["$itemtable.is_template"] = 0;
                        }

                        $iterator = $DB->request($criteria);
                        if (count($iterator)) {
                            $type_name = $item->getTypeName();
                            foreach ($iterator as $data) {
                                if (!in_array($data["id"], $already_add[$itemtype])) {
                                    $output = $data["name"];
                                    if (empty($output) || $_SESSION["glpiis_ids_visible"]) {
                                        $output = sprintf(__('%1$s (%2$s)'), $output, $data['id']);
                                    }
                                    $output = sprintf(__('%1$s - %2$s'), $type_name, $output);
                                    if ($itemtype != 'Software') {
                                        $output = sprintf(__('%1$s - %2$s'), $output, $data['otherserial']);
                                    }
                                    $devices[$itemtype . "_" . $data["id"]] = $output;

                                    $already_add[$itemtype][] = $data["id"];
                                }
                            }
                        }
                    }
                }
                if (count($devices)) {
                    $my_devices[__('Connected devices')] = $devices;
                }
            }

            $required = $params['required'] ?? 0;
            $return = \Dropdown::showFromArray(
                $params['name'],
                $my_devices,
                ['rand' => $rand, 'display' => false, 'value' => $params['value'], 'required' => $required],
            );

            if ($display) {
                echo $return;
            } else {
                return $return;
            }
            // Auto update summary of active or just solved tickets
            //         $params = ['my_items' => '__VALUE__'];
            //
            //         Ajax::updateItemOnSelectEvent("dropdown_my_items$rand", "item_ticket_selection_information$rand",
            //                                       $CFG_GLPI["root_doc"] . "/ajax/ticketiteminformation.php",
            //                                       $params);
        }
    }

    public function getProfileJoinCriteria()
    {
        return [
            'INNER JOIN' => [
                Profile_User::getTable() => [
                    'ON' => [
                        Profile_User::getTable() => 'users_id',
                        User::getTable() => 'id',
                    ],
                ],
            ],
            'WHERE' => getEntitiesRestrictCriteria(
                Profile_User::getTable(),
                'entities_id',
                $_SESSION['glpiactiveentities'],
                true,
            ),
        ];
    }

    /**
     * Get request criteria to select uniques users
     *
     * @return array
     * @since 9.4
     *
     */
    final public function getDistinctUserCriteria()
    {
        return [
            'SELECT' => [
                User::getTable() . '.id AS users_id',
                User::getTable() . '.language AS language',
            ],
            'DISTINCT' => true,
        ];
    }


    public function post_addItem()
    {
        $pluginField = new Pluginfields();
        $input = [];
        if (isset($this->input['plugin_fields_fields_id'])) {
            $input['plugin_fields_fields_id'] = $this->input['plugin_fields_fields_id'];
            $input['plugin_metademands_fields_id'] = $this->fields['id'];
            $input['plugin_metademands_metademands_id'] = $this->fields['plugin_metademands_metademands_id'];
            $pluginField->add($input);
        }
    }

    public function post_updateItem($history = 1)
    {
        $pluginField = new Pluginfields();
        if (isset($this->input['plugin_fields_fields_id'])) {
            if ($pluginField->getFromDBByCrit(['plugin_metademands_fields_id' => $this->fields['id']])) {
                $input = [];
                $input['plugin_fields_fields_id'] = $this->input['plugin_fields_fields_id'];
                $input['plugin_metademands_fields_id'] = $this->fields['id'];
                $input['id'] = $pluginField->fields['id'];
                $pluginField->update($input);
            } else {
                $input = [];
                $input['plugin_fields_fields_id'] = $this->input['plugin_fields_fields_id'];
                $input['plugin_metademands_fields_id'] = $this->fields['id'];
                $input['plugin_metademands_metademands_id'] = $this->fields['plugin_metademands_metademands_id'];
                $pluginField->add($input);
            }
        }
    }

    public static function searchForm($item, $cond)
    {
        TemplateRenderer::getInstance()->display(
            '@metademands/field_search_form.html.twig',
            self::getSearchFormContext($item, $cond),
        );
    }

    /**
     * Context of the filter form shown above the field list (field_search_form.html.twig).
     *
     * @param       $item the Metademand the tab is displayed for
     * @param array $cond current filter, as stored in the session
     *
     * @return array<string, mixed>
     */
    private static function getSearchFormContext($item, $cond): array
    {
        global $DB;

        $params = $cond ?? [];

        $p['type'] = '';
        $p['item'] = '';
        $p['rank'] = 0;
        foreach ($params as $key => $val) {
            $p[$key] = $val;
        }

        $iterator = $DB->request([
            'SELECT' => ['MAX' => 'rank AS maxrank'],
            'FROM' => 'glpi_plugin_metademands_fields',
            'WHERE' => [
                'plugin_metademands_metademands_id' => $item->getID(),
            ],
        ]);

        $max = Field::MAX_FIELDS;
        if (count($iterator) > 0) {
            foreach ($iterator as $data) {
                $max = $data['maxrank'];
            }
        }

        return [
            'form_action' => PLUGIN_METADEMANDS_WEBDIR . '/front/field.php',
            'metademands_id' => $item->getID(),
            'block_options' => [
                'value' => $p['rank'],
                'min' => 1,
                'max' => $max,
                'toadd' => [0 => \Dropdown::EMPTY_VALUE],
            ],
            'type' => $p['type'],
            'type_options' => self::getFieldTypesOptions(self::$field_types, $item->getID()),
            'show_item' => in_array($p['type'], self::$field_withobjects),
            'item' => $p['item'],
            // Read by public/scripts/metademands_reload.js: a new type reloads the object dropdown
            'type_reload' => [[
                'target' => 'plugin_metademands_item',
                'url' => PLUGIN_METADEMANDS_WEBDIR . '/ajax/reloaditem.php',
                'params' => ['action' => 'reloaditem', 'type' => '__VALUE__'],
            ]],
        ];
    }


    /**
     * Move the loaded field right after another field of a block, or at its top, the block
     * being the same or another one (drag and drop of the "Wizard creation" tab).
     *
     * The field is placed by recalculateOrder(), as the "Display field after" setting of its
     * form does, and the block it leaves is renumbered, so that both stay sequential.
     *
     * @param int $rank               target block
     * @param int $previous_fields_id field of the target block to place it after, 0 for its top
     *
     * @return bool false when the field could not be moved
     */
    public function moveTo(int $rank, int $previous_fields_id): bool
    {
        // The information of the form stays alone in its block, before the others
        if ($this->isNewItem() || $rank < 1 || $this->fields['type'] === 'forminformation') {
            return false;
        }

        $id       = (int) $this->getID();
        $meta_id  = (int) $this->fields['plugin_metademands_metademands_id'];
        $old_rank = (int) $this->fields['rank'];

        // The previous field must sit in the target block of the same metademand
        if ($previous_fields_id > 0) {
            $previous = new self();
            if (
                $previous_fields_id === $id
                || !$previous->getFromDB($previous_fields_id)
                || (int) $previous->fields['plugin_metademands_metademands_id'] !== $meta_id
                || (int) $previous->fields['rank'] !== $rank
            ) {
                return false;
            }
        }

        if ($old_rank !== $rank && !$this->update(['id' => $id, 'rank' => $rank])) {
            return false;
        }

        $this->recalculateOrder([
            'id'                                => $id,
            'rank'                              => $rank,
            'plugin_metademands_metademands_id' => $meta_id,
            'plugin_metademands_fields_id'      => $previous_fields_id,
        ]);

        // The block left behind keeps a gap otherwise: renumber it from 1, each field
        // following the previous one, as recalculateOrder() leaves a block
        if ($old_rank !== $rank) {
            $count       = 1;
            $previous_id = 0;
            foreach (
                $this->find(
                    ['plugin_metademands_metademands_id' => $meta_id, 'rank' => $old_rank],
                    ['order'],
                ) as $left_id => $left_field
            ) {
                if ((int) $left_field['order'] !== $count
                    || (int) $left_field['plugin_metademands_fields_id'] !== $previous_id) {
                    $renumbered = new self();
                    $renumbered->getFromDB($left_id);
                    $renumbered->fields['order']                        = $count;
                    $renumbered->fields['plugin_metademands_fields_id'] = $previous_id;
                    $renumbered->updateInDB(['order', 'plugin_metademands_fields_id']);
                }
                $previous_id = (int) $left_id;
                $count++;
            }
        }

        return true;
    }

    /**
     * Give a block another number, its fields at once, and everything that names the block
     * by its number: the options showing it or opening it as child blocks, the blocks used by
     * the child objects, the steps of the step-by-step mode and the step forms in progress.
     * Only a free number is accepted (no field in it); the block of the information of the
     * form keeps its own (Forminformation::BLOCK).
     *
     * @param int $metademands_id
     * @param int $from           number of the block
     * @param int $to             its new number
     *
     * @return bool false when refused (message in session)
     */
    public static function renumberBlock(int $metademands_id, int $from, int $to): bool
    {
        global $DB;

        $error = static function (string $message): bool {
            Session::addMessageAfterRedirect($message, false, ERROR);

            return false;
        };

        if ($to < 1 || $to > self::MAX_FIELDS) {
            return $error(sprintf(__('The number of a block goes from 1 to %d', 'metademands'), self::MAX_FIELDS));
        }
        if ($from === $to) {
            return true;
        }

        $fields = (new self())->find(['plugin_metademands_metademands_id' => $metademands_id, 'rank' => $from]);
        if ($fields === []) {
            return $error(sprintf(__('Block %d has no field', 'metademands'), $from));
        }
        if (in_array('forminformation', array_column($fields, 'type'), true)) {
            return $error(__('The block of the form information keeps its number', 'metademands'));
        }
        if (countElementsInTable(self::getTable(), ['plugin_metademands_metademands_id' => $metademands_id, 'rank' => $to]) > 0) {
            return $error(sprintf(__('Block %d already has fields: choose a free block number', 'metademands'), $to));
        }

        $DB->beginTransaction();
        try {
            foreach (array_keys($fields) as $fields_id) {
                $field = new self();
                if (!$field->update(['id' => $fields_id, 'rank' => $to])) {
                    throw new \RuntimeException('Field ' . $fields_id . ' not moved');
                }
            }

            // Options of the fields of the metademand: the block they show, their child blocks
            foreach ($DB->request([
                'SELECT' => ['id', 'hidden_block', 'childs_blocks'],
                'FROM'   => FieldOption::getTable(),
                'WHERE'  => ['plugin_metademands_fields_id' => new QuerySubQuery([
                    'SELECT' => 'id',
                    'FROM'   => self::getTable(),
                    'WHERE'  => ['plugin_metademands_metademands_id' => $metademands_id],
                ])],
            ]) as $option) {
                $changes = [];
                if ((int) $option['hidden_block'] === $from) {
                    $changes['hidden_block'] = $to;
                }
                $childs_blocks = self::renumberBlockInJson((string) $option['childs_blocks'], $from, $to);
                if ($childs_blocks !== null) {
                    $changes['childs_blocks'] = $childs_blocks;
                }
                if ($changes !== []) {
                    $DB->update(FieldOption::getTable(), $changes, ['id' => $option['id']]);
                }
            }

            // Blocks whose fields the child objects use
            foreach ($DB->request([
                'SELECT' => ['id', 'block_use'],
                'FROM'   => Task::getTable(),
                'WHERE'  => ['plugin_metademands_metademands_id' => $metademands_id],
            ]) as $task) {
                $block_use = self::renumberBlockInJson((string) $task['block_use'], $from, $to);
                if ($block_use !== null) {
                    $DB->update(Task::getTable(), ['block_use' => $block_use], ['id' => $task['id']]);
                }
            }

            // Steps of the step-by-step mode, and the step forms waiting for that block
            foreach ([Step::getTable(), Stepform::getTable()] as $table) {
                $DB->update(
                    $table,
                    ['block_id' => $to],
                    ['plugin_metademands_metademands_id' => $metademands_id, 'block_id' => $from],
                );
            }

            $DB->commit();
        } catch (\Throwable $e) {
            $DB->rollBack();
            trigger_error(sprintf(
                'metademands: block %d of metademand %d could not be renumbered %d: %s',
                $from,
                $metademands_id,
                $to,
                $e->getMessage(),
            ), E_USER_WARNING);

            return $error(sprintf(__('Block %1$d could not be renumbered %2$d', 'metademands'), $from, $to));
        }

        Session::addMessageAfterRedirect(sprintf(__('Block %1$d is now block %2$d', 'metademands'), $from, $to));

        return true;
    }

    /**
     * A JSON list of block numbers (possibly nested, numbers or strings) with one renumbered,
     * keeping the type of each value.
     *
     * @return string|null the new JSON, null when unchanged
     */
    private static function renumberBlockInJson(string $json, int $from, int $to): ?string
    {
        $value = json_decode($json, true);
        if (!is_array($value)) {
            return null;
        }
        $changed = false;
        $walk = static function (mixed $item) use (&$walk, &$changed, $from, $to): mixed {
            if (is_array($item)) {
                return array_map($walk, $item);
            }
            if (is_int($item) && $item === $from) {
                $changed = true;
                return $to;
            }
            if (is_string($item) && ctype_digit($item) && (int) $item === $from) {
                $changed = true;
                return (string) $to;
            }

            return $item;
        };
        $renumbered = $walk($value);

        return $changed ? (string) json_encode($renumbered) : null;
    }

    /**
     * @param array $params
     */
    public function reorder(array $params)
    {
        if (isset($params['old_order'])
            && isset($params['new_order'])) {
            $crit = [
                'order' => $params['old_order'],
                'rank' => $params['rank'],
                'plugin_metademands_metademands_id' => $params['plugin_metademands_metademands_id'],
            ];

            $itemMove = new self();
            $itemMove->getFromDBByCrit($crit);

            if (isset($itemMove->fields["id"])) {
                // Reorganization of all fields
                if ($params['old_order'] < $params['new_order']) {
                    $toUpdateList = $this->find([
                        '`order`' => ['>', $params['old_order']],
                        'order' => ['<=', $params['new_order']],
                        'rank' => $params['rank'],
                        'plugin_metademands_metademands_id' => $params['plugin_metademands_metademands_id'],
                    ]);

                    foreach ($toUpdateList as $toUpdate) {
                        $this->update([
                            'id' => $toUpdate['id'],
                            'order' => $toUpdate['order'] - 1,
                        ]);
                    }
                } else {
                    $toUpdateList = $this->find([
                        '`order`' => ['<', $params['old_order']],
                        'order' => ['>=', $params['new_order']],
                        'rank' => $params['rank'],
                        'plugin_metademands_metademands_id' => $params['plugin_metademands_metademands_id'],
                    ]);

                    foreach ($toUpdateList as $toUpdate) {
                        $this->update([
                            'id' => $toUpdate['id'],
                            'order' => $toUpdate['order'] + 1,
                        ]);
                    }
                }

                if (isset($itemMove->fields["id"])
                    && $itemMove->fields['id'] > 0) {
                    $this->update([
                        'id' => $itemMove->fields['id'],
                        'order' => $params['new_order'],
                    ]);
                }
            }
        }
    }

    public static function isSequentialFromOne(array $arr)
    {
        if (empty($arr) || $arr[0] !== 1) {
            return false; // Vérifie que le tableau n'est pas vide et commence bien par 0
        }

        for ($i = 1; $i < count($arr); $i++) {
            if ($arr[$i] - $arr[$i - 1] !== 1) {
                return false; // Vérifie que la progression est bien de +1
            }
        }
        return true;
    }

    /**
     * Number the fields of a block from 1 in their current order, each one following the
     * previous one ("Display field after"), its title first: the wizard shows the title of a
     * block only as its first field (Wizard::displayBlockContent()).
     *
     * @param int $metademands_id
     * @param int $rank           the block
     */
    public static function fixBlockOrders(int $metademands_id, int $rank): void
    {
        $fields = (new self())->find(
            ['plugin_metademands_metademands_id' => $metademands_id, 'rank' => $rank],
            ['order', 'id'],
        );
        $is_title = static fn(array $field): bool => $field['type'] === 'title-block';
        // Keyed by id: the titles, then the other fields, each in their current order
        $ordered = array_filter($fields, $is_title) + array_filter($fields, static fn(array $field): bool => !$is_title($field));

        $count       = 1;
        $previous_id = 0;
        foreach ($ordered as $id => $values) {
            if ((int) $values['order'] !== $count || (int) $values['plugin_metademands_fields_id'] !== $previous_id) {
                $field = new self();
                $field->getFromDB($id);
                $field->fields['order']                        = $count;
                $field->fields['plugin_metademands_fields_id'] = $previous_id;
                $field->updateInDB(['order', 'plugin_metademands_fields_id']);
            }
            $previous_id = (int) $id;
            $count++;
        }
    }

    /**
     * Whether a block needs fixBlockOrders(): its orders do not follow each other from 1, or its
     * title is not its first field.
     *
     * @param array $fields the fields of the block, in their order
     */
    public static function needsOrderFix(array $fields): bool
    {
        $fields = array_values($fields);
        if (!self::isSequentialFromOne(array_map(static fn(array $field): int => (int) $field['order'], $fields))) {
            return true;
        }
        $titles = array_keys(array_column($fields, 'type'), 'title-block', true);

        return $titles !== [] && $titles !== range(0, count($titles) - 1);
    }

    public static function fixOrders(array $data)
    {
        // Extraire les clés du tableau
        $keys = array_keys($data);

        // Réinitialiser le rank à partir de 0
        foreach ($keys as $index => $key) {
            $data[$key]['order'] = $index + 1;
        }

        return $data;
    }

    public function listTranslationsHandlers(): array
    {
        $key = sprintf('%s_%d', static::getType(), $this->getID());
        $category = $this->fields['name'] ?? '';
        $handlers = [];

        $handlers[$key][] = new TranslationHandler(
            item: $this,
            key: 'name',
            name: __('Name'),
            value: $this->fields['name'] ?? '',
            category: $category,
        );

        $handlers[$key][] = new TranslationHandler(
            item: $this,
            key: 'label2',
            name: __('Additional label', 'metademands'),
            value: $this->fields['label2'] ?? '',
            is_rich_text: true,
            category: $category,
        );

        $handlers[$key][] = new TranslationHandler(
            item: $this,
            key: 'comment',
            name: __('Comments'),
            value: $this->fields['comment'] ?? '',
            is_rich_text: true,
            category: $category,
        );

        $allowed_customvalues_types = FieldCustomvalue::$allowed_customvalues_types;
        $allowed_customvalues_items = FieldCustomvalue::$allowed_customvalues_items;
        $item_field = $this->fields['item'] ?? '';

        if (
            isset($this->fields['type'])
            && (
                in_array($this->fields['type'], $allowed_customvalues_types)
                || in_array($item_field, $allowed_customvalues_items)
            )
            && !in_array($item_field, ['urgency', 'priority', 'impact'])
        ) {
            $customs = (new FieldCustomvalue())->find(
                ['plugin_metademands_fields_id' => $this->getID()],
                'rank',
            );
            foreach ($customs as $custom) {
                $rank = $custom['rank'];
                $handlers[$key][] = new TranslationHandler(
                    item: $this,
                    key: 'custom' . $rank,
                    name: $custom['name'],
                    value: $custom['name'] ?? '',
                    category: $category,
                );
                $handlers[$key][] = new TranslationHandler(
                    item: $this,
                    key: 'commentcustom' . $rank,
                    name: __('Comment') . ' ' . $custom['name'],
                    value: $custom['comment'] ?? '',
                    category: $category,
                );
            }
        }

        if (isset($this->fields['type']) && $this->fields['type'] === 'freetable') {
            $cols = (new Freetablefield())->find(
                ['plugin_metademands_fields_id' => $this->getID()],
                'rank',
            );
            foreach ($cols as $col) {
                $handlers[$key][] = new TranslationHandler(
                    item: $this,
                    key: 'freetablecol' . $col['rank'],
                    name: $col['name'],
                    value: $col['name'] ?? '',
                    category: $category,
                );
            }
        }

        return $handlers;
    }
}
