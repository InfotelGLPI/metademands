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
use CommonDBChild;
use CommonDBTM;
use CommonGLPI;
use DBConnection;
use DbUtils;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Metademands\Fields\Basket;
use GlpiPlugin\Metademands\Fields\Dropdownmultiple;
use Html;
use ITILCategory;
use ITILValidationTemplate;
use Migration;
use Plugin;
use Session;
use Ticket;
use User;

/**
 * FieldOption Class
 *
 **/
class FieldOption extends CommonDBChild
{
    public static string $itemtype = Field::class;
    public static string $items_id = 'plugin_metademands_fields_id';
    public bool $dohistory = true;

    public static string $rightname = 'plugin_metademands';

    public static $allowed_options_types = [
        'yesno',
        'checkbox',
        'radio',
        'dropdown_multiple',
        'dropdown',
        'dropdown_object',
        //        'dropdown_ldap',
        'parent_field',
        'text',
        'tel',
        'email',
        'url',
        'textarea',
        'basket',
    ];
    public static $allowed_options_items = ['other', 'ITILCategory_Metademands', 'urgency'];

    /**
     * The types whose fields show or hide blocks (blocksHiddenScript()): the other core types show no
     * block, whatever their options.
     */
    private const BLOCK_TRIGGER_TYPES = [
        'text',
        'tel',
        'email',
        'url',
        'textarea',
        'dropdown',
        'dropdown_object',
        'dropdown_meta',
        'dropdown_multiple',
        'checkbox',
        'radio',
        'yesno',
        'basket',
    ];

    /**
     * Return the localized name of the current Type
     * Should be overloaded in each new class
     *
     * @param integer $nb Number of items
     *
     * @return string
     **/
    /** @var array<int, array[]|null> Rows grouped by plugin_metademands_fields_id */
    private static array $rows_cache = [];

    /**
     * Batch-load FieldOption rows for the given field IDs into the static cache.
     */
    public static function preloadForFields(array $field_ids): void
    {
        global $DB;

        if (empty($field_ids)) {
            return;
        }
        $uncached = array_diff(array_map('intval', $field_ids), array_keys(self::$rows_cache));
        if (empty($uncached)) {
            return;
        }
        foreach ($uncached as $id) {
            self::$rows_cache[$id] = [];
        }
        foreach ($DB->request([
            'FROM'  => 'glpi_plugin_metademands_fieldoptions',
            'WHERE' => ['plugin_metademands_fields_id' => $uncached],
        ]) as $row) {
            self::$rows_cache[(int) $row['plugin_metademands_fields_id']][$row['id']] = $row;
        }
    }

    /**
     * Return all cached option rows for this field (empty array = none, false = not preloaded).
     *
     * @return array[]|false
     */
    public static function getFromStaticCache(int $field_id)
    {
        return array_key_exists($field_id, self::$rows_cache) ? self::$rows_cache[$field_id] : false;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Option', 'Options', $nb, 'metademands');
    }


    public static function getIcon()
    {
        return "ti ti-device-ipad-horizontal-cog";
    }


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
                        `plugin_metademands_fields_id` int {$default_key_sign} NOT NULL DEFAULT '0',
                        `check_value`                  int          NOT NULL DEFAULT '0',
                        `plugin_metademands_tasks_id`  int {$default_key_sign} NOT NULL DEFAULT '0',
                        `fields_link`                  int {$default_key_sign} NOT NULL DEFAULT '0',
                        `hidden_link`                  int {$default_key_sign} NOT NULL DEFAULT '0',
                        `hidden_block`                 int {$default_key_sign} NOT NULL DEFAULT '0',
                        `hidden_block_same_block`      tinyint      NOT NULL DEFAULT '0',
                        `users_id_validate`            int {$default_key_sign} NOT NULL DEFAULT '0',
                        `validation_fields_ids`        varchar(255) NOT NULL DEFAULT '[]',
                        `childs_blocks`                varchar(255) NOT NULL DEFAULT '[]',
                        `checkbox_value`               int {$default_key_sign} NOT NULL DEFAULT '0',
                        `checkbox_id`                  int {$default_key_sign} NOT NULL DEFAULT '0',
                        `parent_field_id`              int {$default_key_sign} NOT NULL DEFAULT '0',
                        PRIMARY KEY (`id`),
                        KEY `plugin_metademands_fields_id` (`plugin_metademands_fields_id`),
                        KEY `plugin_metademands_tasks_id` (`plugin_metademands_tasks_id`)
               ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC;";

            $DB->doQuery($query);
        }

        //version 3.3.3
        $migration->changeField($table, 'check_value', 'check_value', "int NOT NULL DEFAULT '0'");
        $migration->migrationOneTable($table);

        //version 3.3.24
        if (!$DB->fieldExists($table, "hidden_block_same_block")) {
            $migration->addField($table, "hidden_block_same_block", " tinyint NOT NULL DEFAULT '0'");
            $migration->migrationOneTable($table);
        }

        //version 3.4.5
        if (!$DB->fieldExists($table, "check_type_value")) {
            $migration->addField($table, "check_type_value", " int {$default_key_sign} NOT NULL DEFAULT '1'");
            $migration->addField($table, "check_value_regex", " TEXT COLLATE utf8mb4_unicode_ci DEFAULT NULL");
            $migration->migrationOneTable($table);
        }

        //version 3.6.0
        if (!$DB->fieldExists($table, "assign_tech_group")) {
            $migration->addField($table, "assign_tech_group", " varchar(255) NOT NULL DEFAULT '[]'");
            $migration->migrationOneTable($table);
        }

        //version 3.7.2
        // User fields of the form whose users are the validators of the held child tickets
        // (FieldValidation), as a JSON list of field ids
        if (!$DB->fieldExists($table, "validation_fields_ids")) {
            $migration->addField($table, "validation_fields_ids", " varchar(255) NOT NULL DEFAULT '[]'", ['after' => 'users_id_validate']);
            $migration->migrationOneTable($table);
        }
        // The single validator field of the first version joins the list
        if ($DB->fieldExists($table, "validation_fields_id")) {
            foreach ($DB->request([
                'SELECT' => ['id', 'validation_fields_id'],
                'FROM'   => $table,
                'WHERE'  => ['validation_fields_id' => ['>', 0]],
            ]) as $row) {
                $DB->update(
                    $table,
                    ['validation_fields_ids' => json_encode([(int) $row['validation_fields_id']])],
                    ['id' => $row['id']],
                );
            }
            $migration->dropField($table, "validation_fields_id");
            $migration->migrationOneTable($table);
        }

        // An option on any value but its value to check (unfolded by expandNegated()), and the
        // validation template of the validation it launches
        if (!$DB->fieldExists($table, "is_negated")) {
            $migration->addField($table, "is_negated", "tinyint NOT NULL DEFAULT '0'", ['after' => 'check_value']);
        }
        if (!$DB->fieldExists($table, "itilvalidationtemplates_id")) {
            $migration->addField(
                $table,
                "itilvalidationtemplates_id",
                sprintf("int %s NOT NULL DEFAULT '0'", $default_key_sign),
                ['after' => 'users_id_validate'],
            );
            $migration->addKey($table, "itilvalidationtemplates_id");
        }
        // The value an option gives by default to another field of the form
        // (displayDefaultValueTrigger())
        if (!$DB->fieldExists($table, "default_field_id")) {
            $migration->addField(
                $table,
                "default_field_id",
                sprintf("int %s NOT NULL DEFAULT '0'", $default_key_sign),
                ['after' => 'assign_tech_group'],
            );
            $migration->addField(
                $table,
                "default_value",
                "TEXT COLLATE utf8mb4_unicode_ci DEFAULT NULL",
                ['after' => 'default_field_id'],
            );
        }
        $migration->migrationOneTable($table);
    }

    /**
     * Values a field may take, for the options on "any value but this one" (is_negated): its
     * custom values, yes / no, or the levels of urgency, impact, priority. Empty when they are
     * not known in advance (GLPI objects, texts…): such a field offers no negation.
     *
     * @param int $fields_id
     *
     * @return list<int>
     */
    public static function getFieldValues(int $fields_id): array
    {
        $field = Field::getCachedField($fields_id);
        if ($field === null) {
            return [];
        }
        $type = (string) $field->fields['type'];
        $item = (string) ($field->fields['item'] ?? '');

        if (in_array($type, ['radio', 'checkbox'], true)
            || (in_array($type, ['dropdown_meta', 'dropdown_multiple'], true) && $item === 'other')) {
            $values = FieldCustomvalue::getFromStaticCache($fields_id);
            if ($values === false) {
                $values = (new FieldCustomvalue())->find(['plugin_metademands_fields_id' => $fields_id]);
            }
            return array_values(array_map(static fn($row) => (int) $row['id'], $values));
        }
        if ($type === 'yesno') {
            return [1, 2];
        }
        if ($type === 'dropdown_meta' && in_array($item, ['urgency', 'impact', 'priority'], true)) {
            return [1, 2, 3, 4, 5];
        }

        return [];
    }

    /**
     * Options as the wizard and the objects created apply them: an option on "any value but
     * X" becomes one option per other value of its field, so that every rule (tasks, fields
     * and blocks shown, mandatory fields, validations…) keeps comparing a single value. On a
     * checkbox, it is met as soon as another value is checked. The settings screens read the
     * options as saved.
     *
     * @param array<array-key, array<string, mixed>> $rows options of fields, as found
     *
     * @return array<array-key, array<string, mixed>>
     */
    public static function expandNegated(array $rows): array
    {
        $expanded = [];
        foreach ($rows as $key => $row) {
            if (empty($row['is_negated'])) {
                $expanded[$key] = $row;
                continue;
            }
            foreach (self::getFieldValues((int) $row['plugin_metademands_fields_id']) as $value) {
                if ($value === (int) $row['check_value']) {
                    continue;
                }
                $row_for_value = $row;
                $row_for_value['check_value'] = $value;
                $row_for_value['is_negated'] = 0;
                $row_for_value['_negated_option'] = (int) ($row['id'] ?? 0);
                $expanded[$key . '_' . $value] = $row_for_value;
            }
        }

        return $expanded;
    }

    /**
     * Options of fields as the wizard and the objects created apply them (expandNegated())
     *
     * @param array<string, mixed> $criteria of FieldOption::find()
     *
     * @return array<array-key, array<string, mixed>>
     */
    public static function findApplied(array $criteria): array
    {
        return self::expandNegated((new self())->find($criteria));
    }

    /**
     * "is / is not" choice of the option form (fields/field_params_value_to_check.html.twig):
     * offered on a plain value of a field whose values are known (getFieldValues())
     *
     * @param array<string, mixed> $params option values, as built by showForm()
     *
     * @return array{available: bool, value: int}
     */
    public static function getNegationContext(array $params): array
    {
        return [
            'available' => (int) ($params['check_type_value'] ?? 1) !== 2
                && self::getFieldValues((int) ($params['plugin_metademands_fields_id'] ?? 0)) !== [],
            'value'     => (int) ($params['is_negated'] ?? 0),
        ];
    }

    /**
     * Whether the value saved for a field meets an option read as saved (an option on any
     * value but one is met by the other values)
     *
     * @param mixed $field_value
     * @param array{plugin_metademands_fields_id: int, check_value: mixed, is_negated?: int} $option
     * @param string $type type of the field
     *
     * @return bool
     */
    public static function isMetBy($field_value, array $option, string $type): bool
    {
        foreach (self::expandNegated([$option]) as $applied) {
            if (Ticket_Field::isCheckValueOKFieldsLinks($field_value, $applied['check_value'], $type)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Validator fields of an option (validation_fields_ids), as field ids.
     *
     * @param array $data row of the option
     *
     * @return int[]
     */
    public static function getValidationFieldsIds(array $data): array
    {
        $ids = json_decode((string) ($data['validation_fields_ids'] ?? '[]'), true);
        if (!is_array($ids)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id) => $id > 0)));
    }

    public static function uninstall()
    {
        global $DB;

        $DB->dropTable(self::getTable(), true);
    }

    /**
     * Get the standard massive actions which are forbidden
     *
     * @return array an array of massive actions
     **@since version 0.84
     *
     * This should be overloaded in Class
     *
     */
    public function getForbiddenStandardMassiveAction()
    {
        $forbidden = parent::getForbiddenStandardMassiveAction();
        //        $forbidden[] = 'update';
        return $forbidden;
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
            'id' => '814',
            'table' => $this->getTable(),
            'field' => 'fields_link',
            'name' => __('Make this field mandatory', 'metademands'),
            'datatype' => 'specific',
            'massiveaction' => true,
        ];

        $tab[] = [
            'id' => '815',
            'table' => $this->getTable(),
            'field' => 'hidden_link',
            'name' => __('Display this hidden field', 'metademands'),
            'datatype' => 'specific',
            'massiveaction' => true,
        ];

        return $tab;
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
            case 'fields_link':
            case 'hidden_link':
                if (isset($_POST['initial_items'])) {
                    $items = reset($_POST['initial_items']);
                    $item = array_key_last($items);
                    $fieldoption = new self();
                    if ($fieldoption->getFromDB($item)) {
                        $fields = new Field();
                        $fields_data = $fields->find(['plugin_metademands_fields_id' => $fieldoption->fields['plugin_metademands_fields_id']]);
                        $metademands_id = 0;
                        foreach ($fields_data as $id => $value) {
                            $metademands_id = $value['plugin_metademands_metademands_id'];
                        }
                        if ($metademands_id > 0) {
                            $fields_data = $fields->find(['plugin_metademands_metademands_id' => $metademands_id]);
                            $data = [Dropdown::EMPTY_VALUE];
                            foreach ($fields_data as $id => $value) {
                                if ($value['item'] != "ITILCategory_Metademands"
                                    && $value['item'] != "informations"
                                    && $value['item'] != "forminformation"
                                    && $value['type'] != "contractinformation") {
                                    $data[$id] = $value['rank'] . " - " . urldecode(
                                        html_entity_decode($value['name']),
                                    );
                                }
                            }
                            return Dropdown::showFromArray($name, $data, $options);
                        }
                    }
                }
                return "";
        }

        return parent::getSpecificValueToSelect($field, $name, $values, $options);
    }

    /**
     * @param CommonGLPI $item
     * @param int $withtemplate
     *
     * @return array|string
     * @see CommonGLPI::getTabNameForItem()
     */
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        $nb = self::getNumberOfOptionsForItem($item);
        return self::createTabEntry(self::getTypeName(Session::getPluralNumber()), $nb);
    }


    /**
     * Return the number of translations for an item
     *
     * @param item
     *
     * @return int number of translations for this item
     */
    public static function getNumberOfOptionsForItem($item)
    {
        $dbu = new DbUtils();
        return $dbu->countElementsInTable(
            $dbu->getTableForItemType(FieldOption::class),
            ["plugin_metademands_fields_id" => $item->getID()],
        );
    }


    /**
     * @param $item            CommonGLPI object
     * @param $tabnum (default 1)
     * @param $withtemplate (default 0)
     **
     *
     * @return bool
     */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        self::showOptions($item);

        return true;
    }


    /**
     * Display all options of a field
     *
     * @param $item a Dropdown item
     *
     * @return true;
     **/
    public static function showOptions($item)
    {
        global $CFG_GLPI, $PLUGIN_HOOKS;

        $rand = mt_rand();
        $canedit = $item->can($item->getID(), UPDATE);

        $allowed_options_types = self::$allowed_options_types;
        $allowed_options_items = self::$allowed_options_items;

        if (isset($PLUGIN_HOOKS['metademands'])) {
            foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                if (Plugin::isPluginActive($plug)) {
                    $new_fields = Field::addPluginFieldItems($plug);
                    if (is_array($new_fields) && count($new_fields) > 0) {
                        $allowed_options_items = array_merge($allowed_options_items, $new_fields);
                    }
                }
            }
        }

        $allowed = in_array($item->fields['type'], $allowed_options_types)
            || in_array($item->fields['item'], $allowed_options_items);

        $link_to_user = false;
        if ($allowed) {
            $fieldparameter = new FieldParameter();
            if ($fieldparameter->getFromDBByCrit(['plugin_metademands_fields_id' => $item->fields['id']])) {
                $link_to_user = (bool) $fieldparameter->fields['link_to_user'];
            }
        }

        $modal_id        = "modal_fieldoption_" . $item->getID() . $rand;
        $modal_title_id  = "modal_title_" . $item->getID() . $rand;
        $viewoption_id   = "viewoption" . $item->getID() . $rand;
        $mass_container  = 'massfieldoption' . $rand;
        $is_parent_field = ($item->fields['type'] == "parent_field");
        $viewsubitem_url = $CFG_GLPI["root_doc"] . "/ajax/viewsubitem.php";

        // The add / edit links and the reload of the option form are handled by
        // public/scripts/fieldoption_valuetocheck.js from the data-md-option-* attributes
        // of the template.
        $entries        = [];
        $missing_values = [];
        $load_params    = [];
        $reload_params  = [];

        if ($allowed && !$link_to_user) {
            if ($canedit) {
                $load_params = [
                    'type'                      => self::class,
                    'parenttype'                => get_class($item),
                    $item->getForeignKeyField() => $item->getID(),
                ];
                // The option form posted back by a "value to check" change is a field option
                $reload_params = ['parenttype' => Field::class] + $load_params;
            }

            $self    = new self();
            $options = $self->find(['plugin_metademands_fields_id' => $item->getID()], ['check_value', 'id']);

            // The values of the field, as the options name them
            $value_params = self::getValueToCheckParams($item);
            $block_titles = self::getBlockTitles((int) $item->fields['plugin_metademands_metademands_id']);

            $fields = new Field();
            $field_name = static function ($fields_id) use ($fields): string {
                if ($fields_id > 0 && $fields->getFromDB($fields_id)) {
                    return trim((string) $fields->fields['name']) !== ''
                        ? (string) $fields->fields['name']
                        : (string) $fields_id;
                }
                return '';
            };
            $action = static fn(string $icon, string $color, string $title, string $text): array => [
                'icon'  => $icon,
                'color' => $color,
                'title' => $title,
                'text'  => $text,
            ];

            foreach ($options as $data) {
                $data += $value_params;
                $data['item'] = $item->fields['item'];
                $data['type'] = $item->fields['type'];

                $actions = [];

                $tasks = new Task();
                if ($tasks->getFromDB($data['plugin_metademands_tasks_id'])) {
                    $task_name = $tasks->getName();
                    if ($tasks->fields['type'] == Task::METADEMAND_TYPE) {
                        $metatask = new MetademandTask();
                        if ($metatask->getFromDBByCrit(
                            ["plugin_metademands_tasks_id" => $data['plugin_metademands_tasks_id']],
                        )) {
                            $task_name = Dropdown::getDropdownName(
                                'glpi_plugin_metademands_metademands',
                                $metatask->fields['plugin_metademands_metademands_id'],
                            );
                        }
                    }
                    $actions[] = $action('ti-subtask', 'green', __('Launch a task with the field', 'metademands'), $task_name);
                }

                $assign_tech_groups = [];
                $assigntechgroups   = json_decode($data["assign_tech_group"] ?? '', true);
                if (is_array($assigntechgroups)) {
                    foreach ($assigntechgroups as $assigntechgroup) {
                        $assign_tech_groups[] = Dropdown::getDropdownName('glpi_groups', $assigntechgroup);
                    }
                }
                if ($assign_tech_groups !== []) {
                    $actions[] = $action(
                        'ti-users-group',
                        'blue',
                        __('Assign the ticket to these technicians groups', 'metademands'),
                        implode(', ', $assign_tech_groups),
                    );
                }

                if (($name = $field_name($data['fields_link'])) !== '') {
                    $actions[] = $action('ti-asterisk', 'red', __('Make this field mandatory', 'metademands'), $name);
                }
                if (($name = $field_name($data['hidden_link'])) !== '') {
                    $actions[] = $action('ti-eye', 'azure', __('Display this hidden field', 'metademands'), $name);
                }

                if ($data['hidden_block'] > 0) {
                    $same_block = $data['hidden_block_same_block'] == 1;
                    $actions[] = $action(
                        $same_block ? 'ti-arrows-minimize' : 'ti-layout-rows',
                        'purple',
                        __('Display this hidden block', 'metademands')
                            . ($same_block ? ' — ' . __('Display this hidden block in the same block', 'metademands') : ''),
                        self::getBlockLabel((int) $data['hidden_block'], $block_titles),
                    );
                }

                $childs_blocks = [];
                $blocks        = json_decode($data["childs_blocks"] ?? '', true);
                if (is_array($blocks)) {
                    foreach ($blocks as $block) {
                        if (is_array($block)) {
                            foreach ($block as $block_number) {
                                $childs_blocks[] = self::getBlockLabel((int) $block_number, $block_titles);
                            }
                        }
                    }
                }
                if ($childs_blocks !== []) {
                    $actions[] = $action('ti-hierarchy', 'indigo', __('Childs blocks', 'metademands'), implode(', ', $childs_blocks));
                }

                if ($data['users_id_validate'] > 0) {
                    $actions[] = $action(
                        'ti-user-check',
                        'orange',
                        __('Launch a validation', 'metademands'),
                        getUserName((int) $data["users_id_validate"]),
                    );
                }
                if (($data['itilvalidationtemplates_id'] ?? 0) > 0) {
                    $actions[] = $action(
                        'ti-checklist',
                        'orange',
                        __('Launch a validation', 'metademands') . ' — ' . ITILValidationTemplate::getTypeName(1),
                        Dropdown::getDropdownName(
                            ITILValidationTemplate::getTable(),
                            (int) $data['itilvalidationtemplates_id'],
                        ),
                    );
                }

                // Validator fields of the held child tickets, each of their users validates
                $validation_names = [];
                foreach (self::getValidationFieldsIds($data) as $validation_fields_id) {
                    if (($name = $field_name($validation_fields_id)) !== '') {
                        $validation_names[] = $name;
                    }
                }
                if ($validation_names !== []) {
                    $actions[] = $action(
                        'ti-user-question',
                        'orange',
                        __('Validation of the child tickets by the user of a field', 'metademands'),
                        implode(', ', $validation_names),
                    );
                }

                $checkbox_field = new Field();
                if ($checkbox_field->getFromDB($data['checkbox_id'])) {
                    $checkbox_text = $checkbox_field->getName();
                    $field_custom  = new FieldCustomvalue();
                    if ($field_custom->getFromDB($data['checkbox_value'])) {
                        $checkbox_text .= ' : ' . $field_custom->getName();
                    }
                    $actions[] = $action('ti-checkbox', 'teal', __('Bind to the value of this checkbox', 'metademands'), $checkbox_text);
                }

                $default_field = new Field();
                if (($data['default_field_id'] ?? 0) > 0 && $default_field->getFromDB((int) $data['default_field_id'])) {
                    $actions[] = $action(
                        'ti-forms',
                        'cyan',
                        __('Set a default value', 'metademands'),
                        $field_name($default_field->getID()) . ' : '
                            . self::getDefaultValueLabel($default_field->fields, (string) ($data['default_value'] ?? '')),
                    );
                }

                $entries[] = [
                    'id'             => $data['id'],
                    'is_regex'       => $data['check_type_value'] == 2,
                    'is_negated'     => !empty($data['is_negated']),
                    'type_of_value'  => self::getTypeOValueToCheck($data),
                    'value_to_check' => self::getValueToCheck($data),
                    'actions'        => $actions,
                ];
            }

            // The values no option applies to, offered to receive one
            if (!$is_parent_field) {
                $applied = array_map(
                    static fn($row) => (string) $row['check_value'],
                    array_filter(
                        self::expandNegated($options),
                        static fn($row) => $row['check_type_value'] != 2,
                    ),
                );
                foreach (self::getFieldValues($item->getID()) as $value) {
                    if (!in_array((string) $value, $applied, true)) {
                        $missing_values[(string) $value] = self::getValueToCheck(
                            ['check_value' => $value, 'check_type_value' => 1] + $value_params,
                        );
                    }
                }
                // In the order of the values of the field
                $custom_values = $value_params['custom_values'];
                $order = is_array($custom_values) ? array_map('strval', array_keys($custom_values)) : [];
                if ($order !== []) {
                    uksort($missing_values, static fn($a, $b) => array_search((string) $a, $order, true) <=> array_search((string) $b, $order, true));
                }
            }
        }

        TemplateRenderer::getInstance()->display('@metademands/field_option_options.html.twig', [
            'allowed'         => $allowed,
            'link_to_user'    => $link_to_user,
            'canedit'         => $canedit,
            'itemtype'        => self::class,
            'mass_container'  => $mass_container,
            'modal_id'        => $modal_id,
            'modal_title_id'  => $modal_title_id,
            'viewoption_id'   => $viewoption_id,
            'viewsubitem_url' => $viewsubitem_url,
            'load_params'     => $load_params,
            'reload_params'   => $reload_params,
            'is_parent_field' => $is_parent_field,
            'entries'         => $entries,
            'missing_values'  => $missing_values,
            'add_title'       => __('Add a new option', 'metademands'),
        ]);
        return true;
    }

    /**
     * Display field option form
     *
     * @param int $ID field (default -1)
     * @param     $options   array
     *
     * @return bool
     */
    public function showForm($ID = -1, $options = [])
    {
        global $PLUGIN_HOOKS;

        if (isset($options['parent']) && !empty($options['parent'])) {
            $item = $options['parent'];
        }
        if ($ID > 0) {
            $this->check($ID, UPDATE);
            // The field of the option, not the posted parent (ajax/viewsubitem.php loads it
            // unchecked): the form displays its labels, values and conditions
            $item = new Field();
            if (!$item->getFromDB((int) $this->fields['plugin_metademands_fields_id'])) {
                return false;
            }
        } else {
            $options['plugin_metademands_fields_id'] = $options['parent']->getField('id');
            // Create item
            $this->check(-1, CREATE, $options);
        }

        $metademand_custom = new FieldCustomvalue();
        $allowed_customvalues_types = FieldCustomvalue::$allowed_customvalues_types;
        $allowed_customvalues_items = FieldCustomvalue::$allowed_customvalues_items;

        if (isset($item->fields['type'])
            && (in_array($item->fields['type'], $allowed_customvalues_types)
                || (in_array($item->fields['item'], $allowed_customvalues_items) && $item->fields['item'] != 'Appliance'))
            && $item->fields['item'] != "urgency"
            && $item->fields['item'] != "priority"
            && $item->fields['item'] != "impact") {
            $custom_values = [];
            if ($customs = $metademand_custom->find(["plugin_metademands_fields_id" => $item->getID()], "rank")) {
                if (count($customs) > 0) {
                    $custom_values = $customs;
                }
            }
            $metademand_params = new FieldParameter();
            $metademand_params->getFromDBByCrit(
                ["plugin_metademands_fields_id" => $item->getID()],
            );
        } else {
            $metademand_params = new FieldParameter();
            $metademand_params->getFromDBByCrit(
                ["plugin_metademands_fields_id" => $item->getID()],
            );
            $custom_values = $metademand_params->fields['custom'] ?? [];
        }

        $params = [
            'item' => $item->fields['item'],
            'type' => $item->fields['type'],
            'plugin_metademands_metademands_id' => $item->fields['plugin_metademands_metademands_id'],
            'plugin_metademands_fields_id' => $item->getID(),
            'plugin_metademands_tasks_id' => $this->fields['plugin_metademands_tasks_id'] ?? 0,
            'fields_link' => $this->fields['fields_link'] ?? 0,
            'hidden_link' => $this->fields['hidden_link'] ?? 0,
            'hidden_block' => $this->fields['hidden_block'] ?? 0,
            'hidden_block_same_block' => $this->fields['hidden_block_same_block'] ?? 0,
            'custom_values' => $custom_values,
            'use_richtext' => $metademand_params->fields['use_richtext'] ?? 0,
            'display_type' => ($item->fields['type'] == 'dropdown_multiple') ?? $metademand_params->fields['display_type'] ?? 0,
            'check_value' => $this->fields['check_value'] ?? 0,
            'is_negated' => $this->fields['is_negated'] ?? 0,
            'users_id_validate' => $this->fields['users_id_validate'] ?? 0,
            'itilvalidationtemplates_id' => $this->fields['itilvalidationtemplates_id'] ?? 0,
            'validation_fields_ids' => self::getValidationFieldsIds($this->fields),
            'checkbox_id' => $this->fields['checkbox_id'] ?? 0,
            'checkbox_value' => $this->fields['checkbox_value'] ?? 0,
            'check_type_value' => $this->fields['check_type_value'] ?? 0,
            'check_value_regex' => $this->fields['check_value_regex'] ?? '',
            'default_field_id' => (int) ($this->fields['default_field_id'] ?? 0),
            'default_value' => (string) ($this->fields['default_value'] ?? ''),
        ];


        if ($this->fields['childs_blocks'] != null) {
            $params['childs_blocks'] = json_decode($this->fields['childs_blocks'], true);
        } else {
            $params['childs_blocks'] = [];
        }

        // Only keep an actual array of group ids: a scalar json_decode result
        // would break Dropdown::showFromArray() 'values'.
        $assign_tech_group = json_decode($this->fields['assign_tech_group'] ?? '[]', true);
        $params['assign_tech_group'] = is_array($assign_tech_group) ? $assign_tech_group : [];

        //Hook to get values saves from plugin
        if (isset($PLUGIN_HOOKS['metademands'])) {
            foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                $p = [];
                $p["plugin_metademands_fields_id"] = $item->getID();
                $p["plugin_metademands_metademands_id"] = $item->fields["plugin_metademands_metademands_id"];
                $p["nbOpt"] = $this->fields['id'];

                $new_params = self::getPluginParamsOptions($plug, $p);

                if (Plugin::isPluginActive($plug)
                    && is_array($new_params)) {
                    $params = array_merge($params, $new_params);
                }
            }
        }

        $params['ID'] = $ID;

        if (isset($_POST['check_value'])) {
            $params['check_value'] = $_POST['check_value'];
            // Not posted by the "Add" shortcut of a value without option: that value is a
            // value to check (1), not a regex; left at 0, the lists offering both (dropdown,
            // dropdown_meta…) showed no value selector and the shortcut lost its value
            $params['check_type_value'] = $_POST['check_type_value'] ?? ($params['check_type_value'] ?: 1);
            if (isset($_POST['is_negated'])) {
                $params['is_negated'] = (int) $_POST['is_negated'];
            }
            // Actions switched on before the reload, even without a value yet (JSON list)
            $active_actions = json_decode((string) ($_POST['active_actions'] ?? ''), true);
            $params['active_actions'] = is_array($active_actions)
                ? array_values(array_filter($active_actions, 'is_string'))
                : [];

            if ($ID == -1) {
                if (isset($_POST['plugin_metademands_tasks_id']) && empty($params['plugin_metademands_tasks_id'])) {
                    $params['plugin_metademands_tasks_id'] = $_POST['plugin_metademands_tasks_id'];
                }
                if (isset($_POST['fields_link']) && empty($params['fields_link'])) {
                    $params['fields_link'] = $_POST['fields_link'];
                }
                if (isset($_POST['hidden_link']) && empty($params['hidden_link'])) {
                    $params['hidden_link'] = $_POST['hidden_link'];
                }
                if (isset($_POST['hidden_block']) && empty($params['hidden_block'])) {
                    $params['hidden_block'] = $_POST['hidden_block'];
                }
                if (isset($_POST['childs_blocks']) && empty($params['childs_blocks'])) {
                    $params['childs_blocks'] = json_decode($_POST['childs_blocks']);
                }
                if (isset($_POST['users_id_validate']) && empty($params['users_id_validate'])) {
                    $params['users_id_validate'] = $_POST['users_id_validate'];
                }
                if (isset($_POST['itilvalidationtemplates_id']) && empty($params['itilvalidationtemplates_id'])) {
                    $params['itilvalidationtemplates_id'] = (int) $_POST['itilvalidationtemplates_id'];
                }
                if (isset($_POST['hidden_block_same_block']) && empty($params['hidden_block_same_block'])) {
                    $params['hidden_block_same_block'] = (int) $_POST['hidden_block_same_block'];
                }
                // JSON list posted by fieldoption_valuetocheck.js when the value to check changes
                if (isset($_POST['validation_fields_ids']) && empty($params['validation_fields_ids'])) {
                    $params['validation_fields_ids'] = self::getValidationFieldsIds([
                        'validation_fields_ids' => (string) $_POST['validation_fields_ids'],
                    ]);
                }
                if (isset($_POST['checkbox_id']) && empty($params['checkbox_id'])) {
                    $params['checkbox_id'] = $_POST['checkbox_id'];
                }
                if (isset($_POST['check_type_value']) && empty($params['check_type_value'])) {
                    $params['check_type_value'] = $_POST['check_type_value'];
                }
                if (isset($_POST['check_value_regex']) && empty($params['check_value_regex'])) {
                    $params['check_value_regex'] = $_POST['check_value_regex'];
                }
                if (isset($_POST['assign_tech_group']) && empty($params['assign_tech_group'])) {
                    $assign_tech_group = json_decode($_POST['assign_tech_group'], true);
                    $params['assign_tech_group'] = is_array($assign_tech_group) ? $assign_tech_group : [];
                }
                if (isset($_POST['default_field_id']) && empty($params['default_field_id'])) {
                    $params['default_field_id'] = (int) $_POST['default_field_id'];
                    $params['default_value']    = is_scalar($_POST['default_value'] ?? null)
                        ? (string) $_POST['default_value']
                        : '';
                }
            }
            if ($params['check_type_value'] == 2) {
                $params['check_value_regex'] = $params['check_value'];
            }
        }

        $show_submit = !($params['type'] === 'textarea' && !empty($params['use_richtext']));

        TemplateRenderer::getInstance()->display('@metademands/field_option_form.html.twig', [
            'form_action'     => \Toolbox::getItemTypeFormURL(FieldOption::class),
            'field_parent_id' => $item->getID(),
            'field_id'        => $ID > 0 ? $ID : 0,
            'is_new'          => $ID <= 0,
            'option'          => $this,
            'field'           => $item,
            'params'          => $params,
            'show_submit'     => $show_submit,
        ]);
        return true;
    }

    /**
     * Print the rows of the option form matching the type of the field: the field
     * classes and the plugins print their own rows (field_option_form.html.twig).
     *
     * @param Field $item   field the option belongs to
     * @param array $params option values, as built by showForm()
     *
     * @return void
     */
    public function showOptionRows($item, $params)
    {
        global $PLUGIN_HOOKS;

        $class = Field::getClassFromType($params['type']);

        switch ($params['type']) {
            case 'title-block':
            case 'informations':
            case 'forminformation':
            case 'contractinformation':
            case 'number':
            case 'range':
            case 'freetable':
            case 'time':
            case 'date':
            case 'datetime':
            case 'date_interval':
            case 'upload':
            case 'link':
            case 'datetime_interval':
            case 'title':
                break;
            case 'text':
            case 'tel':
            case 'email':
            case 'url':
            case 'textarea':
            case 'dropdown_meta':
            case 'dropdown_object':
            case 'dropdown_ldap':
            case 'dropdown':
            case 'dropdown_multiple':
            case 'checkbox':
            case 'radio':
            case 'yesno':
            case 'basket':
                $class::getParamsValueToCheck($this, $item, $params);
                break;
            case 'parent_field':
                TemplateRenderer::getInstance()->display(
                    '@metademands/forms/field_option_parent_field_row.html.twig',
                    ['parent_fields' => self::getParentFieldChoices($params["plugin_metademands_metademands_id"])],
                );
                break;
            default:
                if (isset($PLUGIN_HOOKS['metademands'])) {
                    // The plugins print table rows
                    ob_start();
                    foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                        self::getPluginParamsValueToCheck($plug, $this, $item->getID(), $params);
                    }
                    $rows = (string) ob_get_clean();
                    if (trim($rows) !== '') {
                        TemplateRenderer::getInstance()->display(
                            '@metademands/forms/field_option_plugin_rows.html.twig',
                            ['rows' => $rows],
                        );
                    }
                }
                break;
        }
    }

    /**
     * Load data options saves from plugins
     *
     * @param $plug
     */
    public static function getPluginParamsOptions($plug, $params)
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
                if ($item && is_callable([$item, 'getParamsOptions'])) {
                    return $item->getParamsOptions($params);
                }
            }
        }
    }

    /**
     * Load data options saves from plugins
     *
     * @param $plug
     */
    public static function getPluginParamsValueToCheck($plug, $fieldoption, $id, $params)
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
                if ($item && is_callable([$item, 'getParamsValueToCheck'])) {
                    return $item->getParamsValueToCheck($fieldoption, $id, $params);
                }
            }
        }
    }

    /**
     * Value to check of a field type provided by another plugin.
     *
     * @param $plug
     * @param $params
     *
     * @return string HTML fragment, already escaped by the plugin
     */
    public static function showPluginParamsValueToCheck($plug, $params): string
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
                if ($item && is_callable([$item, 'showParamsValueToCheck'])) {
                    return (string) $item->showParamsValueToCheck($params);
                }
            }
        }
        return '';
    }

    /**
     * @param $item
     * @param $params
     * @return void
     */
    public static function showValueToCheck($item, $params)
    {
        $field = new self();
        $existing_options = $field->find(["plugin_metademands_fields_id" => $params["plugin_metademands_fields_id"]]);
        $already_used = [];
        if ($item->getID() == 0) {
            foreach ($existing_options as $existing_option) {
                $already_used[$existing_option["check_value"]] = $existing_option["check_value"];
            }
        }

        $class = Field::getClassFromType($params['type']);

        switch ($params['type']) {
            case 'title-block':
            case 'informations':
            case 'forminformation':
            case 'contractinformation':
            case 'basket':
            case 'link':
            case 'upload':
            case 'datetime_interval':
            case 'date_interval':
            case 'datetime':
            case 'time':
            case 'date':
            case 'freetable':
            case 'range':
            case 'number':
            case 'title':
                break;
            case 'yesno':
            case 'radio':
            case 'checkbox':
            case 'dropdown_multiple':
            case 'dropdown':
            case 'dropdown_object':
            case 'dropdown_ldap':
            case 'dropdown_meta':
            case 'textarea':
            case 'url':
            case 'email':
            case 'tel':
            case 'text':
                $class::showValueToCheck($item, $params);
                break;
            case 'parent_field':
                Dropdown::showFromArray(
                    'parent_field_id',
                    self::getParentFieldChoices($params["plugin_metademands_metademands_id"]),
                );
                echo Html::hidden('check_value', ['value' => 0]);
                break;
        }
    }

    /**
     * Fields of the parent metademands a "father's field" may copy, labelled
     * "Name of metademand - Father's Field Label - type".
     *
     * @param int $metademands_id metademand of the field
     *
     * @return array<int, string> field id => label
     */
    public static function getParentFieldChoices($metademands_id, ?string $type = null, ?string $item = null): array
    {
        $fields = [];
        $metademand_parent = new Metademand();
        // list of parents
        $metademands_parent = MetademandTask::getAncestorOfMetademandTask($metademands_id);
        $fieldclass = new Field();
        foreach ($metademands_parent as $parent_id) {
            if ($metademand_parent->getFromDB($parent_id)) {
                $name_metademand = $metademand_parent->getName();

                $condition = [
                    'plugin_metademands_metademands_id' => $parent_id,
                    ['NOT' => ['type' => ['parent_field', 'upload']]],
                ];
                // Same type and same object only (prefill of a field by one of the parent)
                if ($type !== null) {
                    $condition['type'] = $type;
                }
                // The object only means something for the lists; NULL and '' are the same "none"
                if ($item !== null && $type !== null && in_array($type, FieldParameter::PREFILL_ITEM_TYPES, true)) {
                    $condition[] = $item === ''
                        ? ['OR' => [['item' => ''], ['item' => null]]]
                        : ['item' => $item];
                }
                $datas_fields = $fieldclass->find($condition, ['rank', 'order']);
                foreach ($datas_fields as $data_field) {
                    $fields[$data_field['id']] = $name_metademand . " - " . $data_field['name'] . " - " . Field::getFieldTypesName(
                        $data_field['type'],
                    );
                }
            }
        }

        return $fields;
    }

    /**
     * The field as getValueToCheck() reads it to name its values: its type, its object, and
     * its custom values or the values of its parameters.
     *
     * @param Field $item
     *
     * @return array{item: mixed, type: mixed, custom_values: mixed}
     */
    public static function getValueToCheckParams(Field $item): array
    {
        if (isset($item->fields['type'])
            && (in_array($item->fields['type'], FieldCustomvalue::$allowed_customvalues_types)
                || in_array($item->fields['item'], FieldCustomvalue::$allowed_customvalues_items))
            && $item->fields['item'] != "urgency"
            && $item->fields['item'] != "priority"
            && $item->fields['item'] != "impact") {
            $custom_values = (new FieldCustomvalue())->find(
                ["plugin_metademands_fields_id" => $item->getID()],
                "rank",
            );
        } else {
            $metademand_params = new FieldParameter();
            $metademand_params->getFromDBByCrit(
                ["plugin_metademands_fields_id" => $item->getID()],
            );
            $custom_values = $metademand_params->fields['custom'] ?? [];
        }

        return [
            'item'          => $item->fields['item'],
            'type'          => $item->fields['type'],
            'custom_values' => $custom_values,
        ];
    }

    /**
     * Value to check of a field option, as plain text: the templates escape it.
     *
     * @param array $params
     *
     * @return string
     */
    public static function getValueToCheck($params): string
    {
        global $PLUGIN_HOOKS;

        $class = Field::getClassFromType($params['type']);

        if ($params['check_type_value'] == 2) {
            return (string) $params['check_value_regex'];
        } else {
            switch ($params['type']) {
                case 'title-block':
                case 'informations':
                case 'forminformation':
                case 'contractinformation':
                case 'range':
                case 'number':
                case 'freetable':
                case 'date':
                case 'time':
                case 'datetime':
                case 'datetime_interval':
                case 'date_interval':
                case 'upload':
                case 'link':
                case 'title':
                    return '';
                case 'yesno':
                case 'radio':
                case 'checkbox':
                case 'dropdown_multiple':
                case 'dropdown':
                case 'dropdown_object':
                case 'dropdown_ldap':
                case 'dropdown_meta':
                case 'textarea':
                case 'url':
                case 'email':
                case 'tel':
                case 'text':
                    return $class::showParamsValueToCheck($params);
                case 'basket':
                    return Basket::showParamsValueToCheck($params);
                case 'parent_field':
                    $field = new Field();
                    if ($field->getFromDB($params['parent_field_id'])) {
                        if (empty(trim($field->fields['name']))) {
                            return "ID - " . $params['parent_field_id'];
                        }
                        return (string) $field->fields['name'];
                    }
                    return '';
                default:
                    $value = '';
                    if (isset($PLUGIN_HOOKS['metademands'])) {
                        foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                            $value .= self::showPluginParamsValueToCheck($plug, $params);
                        }
                    }
                    return $value;
            }
        }
    }

    public static function getTypeOValueToCheck($params)
    {
        switch ($params['check_type_value']) {
            case 2:
                return  __('Regex', 'metademands');
                break;
            default:
                return  __('Value', 'metademands');
        }
    }

    public static function showRegexDropdown($value, $paramID)
    {
        // The inline <script> moved to public/scripts/fieldoption_valuetocheck.js, which
        // reads the value from whichever widget the sibling cell currently shows.
        TemplateRenderer::getInstance()->display(
            '@metademands/fields/field_check_type_value_cell.html.twig',
            [
                'option_id' => $paramID,
                'choices'   => [Dropdown::EMPTY_VALUE, __('Value', 'metademands'), __('Regex', 'metademands')],
                'value'     => $value,
            ],
        );
    }

    public static function showRegexInput($value)
    {
        TemplateRenderer::getInstance()->display(
            '@metademands/forms/field_option_regex_input.html.twig',
            ['value' => $value],
        );
    }

    /**
     * Build the option rows of a field link: task, mandatory field, technicians group,
     * hidden field / block, childs blocks, validation and checkbox binding.
     *
     * Returns <tr> rows only, to be rendered inside an already open <table>.
     *
     * @param int   $id     id of the field being configured, excluded from the "mandatory field" list
     * @param array $params current option values
     *
     * @return string
     * @throws \GlpitestSQLError
     */
    public static function showLinkHtml($id, $params)
    {
        global $PLUGIN_HOOKS, $CFG_GLPI;

        $task = 1;
        $field = 1;
        $hidden = 1;
        $assignGroupTech = 1;

        if ($params['type'] == "textarea"
        && isset($params['use_richtext'])
            && $params['use_richtext'] == 1) {
            $task = 0;
            $field = 0;
            $hidden = 0;
        }

        // Kept verbatim: "!$params['type'] == 'radio'" parses as "(!$params['type']) == 'radio'",
        // which is always false, so in practice only check_type_value == 2 hides this block.
        // Rewriting the test would change which field types offer it, so it is left untouched.
        if ($params['check_type_value'] == 2 ||
            !$params['type'] == "radio"
            && !$params['type'] == "checkbox"
            && !$params['type'] == "dropdown_multiple"
            && !$params['type'] == "dropdown"
            && !$params['type'] == "dropdown_meta"
            && !$params['type'] == "dropdown_object") {
            $assignGroupTech = 0;
        }


        $field_id = $params['plugin_metademands_fields_id'];
        $metademands_id = $params["plugin_metademands_metademands_id"];

        $field_class = new Field();
        $field_class->getFromDB($field_id);
        $fieldoptions = new self();

        $hasdifference = false;
        if (isset($params['ID'])) {
            foreach ($fieldoptions->find(['id' => $params['ID']]) as $option) {
                if (!$hasdifference && $option['check_value'] != $params['check_value']) {
                    $hasdifference = true;
                }
            }
        }

        $check_value_field = $params['check_type_value'] == 2 ? 'check_value_regex' : 'check_value';
        $blocks = [];

        // Show task link
        if ($task) {
            $tasksusedarray = [];
            if ($params['check_value'] != "") {
                foreach ($fieldoptions->find(['plugin_metademands_fields_id' => $field_id,
                    $check_value_field => $params['check_value'],
                ]) as $tasksused) {
                    if ($tasksused['plugin_metademands_tasks_id'] > 0) {
                        $tasksusedarray[] = $tasksused['plugin_metademands_tasks_id'];
                    }
                }
            }

            $blocks[] = self::getLinkBlock(
                __('Launch a task with the field', 'metademands'),
                __('If the value selected equals the value to check, the task is created', 'metademands'),
                [self::linkWidget([Task::class, 'showAllTasksDropdown'], [
                    $metademands_id,
                    $params['plugin_metademands_tasks_id'],
                    true,
                    $tasksusedarray,
                ])],
                [
                    'key'    => 'task',
                    'icon'   => 'ti-subtask',
                    'color'  => 'green',
                    'active' => self::isActionActive($params, 'task', !empty($params['plugin_metademands_tasks_id'])),
                    'resets' => ['plugin_metademands_tasks_id' => 0],
                ],
            );
        }

        // Show field link
        if ($field) {
            $fields = new Field();
            $fields_data = $fields->find(['plugin_metademands_metademands_id' => $metademands_id]);
            unset($fields_data[$id]);

            $data = [Dropdown::EMPTY_VALUE];
            foreach ($fields_data as $fields_id => $value) {
                if ($value['item'] != "ITILCategory_Metademands"
                    && $value['item'] != "informations"
                    && $value['item'] != "forminformation"
                    && $value['type'] != "contractinformation") {
                    $data[$fields_id] = $value['rank'] . " - " . urldecode(
                        html_entity_decode($value['name']),
                    );
                }
            }

            $blocks[] = self::getLinkBlock(
                __('Make this field mandatory', 'metademands'),
                __('If the value selected equals the value to check, the field becomes mandatory', 'metademands'),
                [self::linkWidget('Dropdown::showFromArray', ['fields_link', $data, ['value' => $params['fields_link']]])],
                [
                    'key'    => 'mandatory',
                    'icon'   => 'ti-asterisk',
                    'color'  => 'red',
                    'active' => self::isActionActive($params, 'mandatory', !empty($params['fields_link'])),
                    'resets' => ['fields_link' => 0],
                ],
            );
        }

        if ($assignGroupTech) {
            $alert_lines = [__('With this option, some assignment rules will not be respected.', 'metademands')];
            if ((new Plugin())->isActivated('escalade')) {
                $alert_lines[] = __('The rules of the escalade plugin will not be taken into account.', 'metademands');
            }

            $group = new \Group();
            $groupdata = [];
            foreach ($group->find(['is_assign' => 1]) as $groups_id => $value) {
                $groupdata[$groups_id] = $value['name'];
            }

            $blocks[] = self::getLinkBlock(
                __('Assign the ticket to these technicians groups', 'metademands'),
                __(
                    'If the selected value matches the value to be checked, a technical group will be automatically assigned',
                    'metademands',
                ),
                [self::linkWidget('Dropdown::showFromArray', ['assign_tech_group', $groupdata, [
                    'multiple' => true,
                    'values' => $params['assign_tech_group'],
                ]])],
                [
                    'alert_lines' => $alert_lines,
                    'key'         => 'groups',
                    'icon'        => 'ti-users-group',
                    'color'       => 'blue',
                    // Not posted when switched off: fieldoption.form.php then saves no group
                    'active'      => self::isActionActive($params, 'groups', !empty($params['assign_tech_group'])),
                ],
            );
        }

        if ($hidden) {
            $fields = new Field();
            $fields_data = $fields->find(['plugin_metademands_metademands_id' => $metademands_id]);

            $data = [Dropdown::EMPTY_VALUE];
            foreach ($fields_data as $fields_id => $value) {
                if ($value['item'] != "ITILCategory_Metademands") {
                    $data[$fields_id] = $value['rank'] . " - " . urldecode(
                        html_entity_decode($value['name']),
                    );
                }
            }

            $blocks[] = self::getLinkBlock(
                __('Display this hidden field', 'metademands'),
                __('If the value selected equals the value to check, the field becomes visible', 'metademands'),
                [self::linkWidget('Dropdown::showFromArray', ['hidden_link', $data, ['value' => $params['hidden_link']]])],
                [
                    'key'    => 'field',
                    'icon'   => 'ti-eye',
                    'color'  => 'azure',
                    'active' => self::isActionActive($params, 'field', !empty($params['hidden_link'])),
                    'resets' => ['hidden_link' => 0],
                ],
            );

            $hiddenblockarray = [];
            if ($params['check_value'] != "") {
                foreach ($fieldoptions->find([
                    'plugin_metademands_fields_id' => $field_id,
                    $check_value_field => $params['check_value'],
                ]) as $hiddenblock) {
                    if ($hiddenblock['hidden_block'] > 0) {
                        $hiddenblockarray[] = $hiddenblock['hidden_block'];
                    }
                }
            }

            if (empty($params['hidden_block'])) {
                $params['hidden_block'] = 0;
            }
            $block_warning = '';
            if (!empty($params['hidden_block'])) {
                $hidden_blocks = [];
                $block_fields = new Field();
                foreach ($block_fields->find(['plugin_metademands_metademands_id' => $metademands_id]) as $block_field) {
                    $fieldscheck = $fieldoptions->find(
                        ['plugin_metademands_fields_id' => $block_field['id'],
                            'hidden_block' => $params['hidden_block'],
                        ],
                    );
                    foreach ($fieldscheck as $fieldschec) {
                        $hidden_blocks[] = $block_field['id'];
                    }
                }
                if (count($hidden_blocks) > 1) {
                    $block_warning = __(
                        'This block is already used by another field. You can have some problems if the save value to check is used',
                        'metademands',
                    );
                }
            }

            $hiddenblockarray[] = $field_class->getField('rank');

            if (empty($params['hidden_block_same_block'])) {
                $params['hidden_block_same_block'] = 0;
            }

            // The blocks by number, named by their title
            $block_titles  = self::getBlockTitles((int) $metademands_id);
            $block_choices = [0 => Dropdown::EMPTY_VALUE];
            for ($number = 1; $number <= Field::MAX_FIELDS; $number++) {
                $block_choices[$number] = self::getBlockLabel($number, $block_titles);
            }

            $blocks[] = self::getLinkBlock(
                __('Display this hidden block', 'metademands'),
                __('If the value selected equals the value to check, the block becomes visible', 'metademands'),
                [
                    self::linkWidget('Dropdown::showFromArray', ['hidden_block', $block_choices, [
                        'value' => $params['hidden_block'],
                        'used'  => array_diff($hiddenblockarray, [(int) $params['hidden_block']]),
                    ]], __('Block', 'metademands')),
                    self::linkWidget('Dropdown::showYesNo', [
                        'hidden_block_same_block',
                        $params['hidden_block_same_block'],
                    ], __('Display this hidden block in the same block', 'metademands')),
                ],
                [
                    'widget_alert' => $block_warning,
                    'key'          => 'block',
                    'icon'         => 'ti-layout-rows',
                    'color'        => 'purple',
                    'active'       => self::isActionActive($params, 'block', !empty($params['hidden_block'])),
                    'resets'       => ['hidden_block' => 0, 'hidden_block_same_block' => 0],
                ],
            );

            $childsblockarray = [];
            if ($params['check_value'] != "") {
                foreach ($fieldoptions->find([
                    'plugin_metademands_fields_id' => $field_id,
                    'check_value' => $field_id,
                ]) as $childsblock) {
                    if ($childsblock['childs_blocks'] != "[]") {
                        $childsblockarray[] = $childsblock['childs_blocks'];
                    }
                }
            }
            if (($field_class->getField("type") == "checkbox"
                || $field_class->getField("type") == "radio"
                || $field_class->getField("type") == "text"
                || $field_class->getField("type") == "textarea"
                || $field_class->getField("type") == "group"
                || $field_class->getField("type") == "dropdown"
                || $field_class->getField("type") == "dropdown_object"
                || $field_class->getField("type") == "dropdown_meta"
                || $field_class->getField("type") == "yesno")
                && ($params['check_value'] == "" || count($childsblockarray) == 0
                    || (!empty($params['childs_blocks']) && !$hasdifference && isset($params['ID']) && $params['ID'] > 0))
            ) {
                $blocks[] = self::getLinkBlock(
                    __('Childs blocks', 'metademands'),
                    __(
                        'If child blocks exist, these blocks are hidden when you deselect the option configured',
                        'metademands',
                    ),
                    [self::linkWidget([self::class, 'showChildsBlocksDropdown'], [
                        $metademands_id,
                        $params['hidden_block'],
                        $params['childs_blocks'],
                        true,
                    ])],
                    [
                        'key'    => 'childs',
                        'icon'   => 'ti-hierarchy',
                        'color'  => 'indigo',
                        // Not posted when switched off: fieldoption.form.php then saves no block
                        'active' => self::isActionActive(
                            $params,
                            'childs',
                            self::normalizeChildsBlocks($params['childs_blocks'] ?? []) !== '[]',
                        ),
                    ],
                );
            }

            $uservalidatearray = [];
            if ($params['check_value'] != "") {
                foreach ($fieldoptions->find([
                    'plugin_metademands_fields_id' => $field_id,
                    'check_value' => $field_id,
                ]) as $uservalidate) {
                    if ($uservalidate['users_id_validate'] > 0) {
                        $uservalidatearray[] = $uservalidate['users_id_validate'];
                    }
                }
            }
            $show_validation = false;
            if ($params['check_value'] == "" || count($uservalidatearray) == 0
                || (!empty($params['users_id_validate']) && !$hasdifference && isset($params['ID']) && $params['ID'] > 0)) {
                $show_validation = $field_class->getField("type") == "checkbox"
                    || $field_class->getField("type") == "radio"
                    || $field_class->getField("type") == "dropdown_meta"
                    || ($field_class->getField("type") == "dropdown_multiple"
                        && $field_class->getField("item") == "Group");
            }

            if ($show_validation) {
                $right = '';
                $metademand = new Metademand();
                $metademand->getFromDB($metademands_id);
                if ($metademand->getField('type') == \Ticket::INCIDENT_TYPE) {
                    $right = 'validate_incident';
                } elseif ($metademand->getField('type') == \Ticket::DEMAND_TYPE) {
                    $right = 'validate_request';
                }

                $blocks[] = self::getLinkBlock(
                    __('Launch a validation', 'metademands'),
                    __('If the value selected equals the value to check, the validation is sent to the user', 'metademands'),
                    [
                        self::linkWidget([User::class, 'dropdown'], [[
                            'name' => 'users_id_validate',
                            'value' => $params['users_id_validate'],
                            'right' => $right,
                        ]], __('Approver')),
                        // Its validators, approval step and comment (CommonITILObject "_template_id")
                        self::linkWidget([ITILValidationTemplate::class, 'dropdown'], [[
                            'name'   => 'itilvalidationtemplates_id',
                            'value'  => $params['itilvalidationtemplates_id'] ?? 0,
                            'entity' => $metademand->getEntityID(),
                        ]], ITILValidationTemplate::getTypeName(1)),
                    ],
                    [
                        'key'    => 'validation',
                        'icon'   => 'ti-user-check',
                        'color'  => 'orange',
                        'active' => self::isActionActive(
                            $params,
                            'validation',
                            !empty($params['users_id_validate']) || !empty($params['itilvalidationtemplates_id']),
                        ),
                        'resets' => ['users_id_validate' => 0, 'itilvalidationtemplates_id' => 0],
                    ],
                );
            } else {
                $blocks[] = ['kind' => 'hidden', 'name' => 'users_id_validate', 'value' => 0];
                $blocks[] = ['kind' => 'hidden', 'name' => 'itilvalidationtemplates_id', 'value' => 0];
            }

            // Validators chosen in the form: the child tickets of the tasks of this value wait
            // for the answers of the users selected in User fields, single or multiple
            // (FieldValidation). Several fields: every user of each of them validates.
            if ($task) {
                // Posted when no field is selected, so that the list can be emptied
                $blocks[] = ['kind' => 'hidden', 'name' => 'validation_fields_ids', 'value' => ''];
                $blocks[] = self::getLinkBlock(
                    __('Validation of the child tickets by the user of a field', 'metademands'),
                    __(
                        'If the value selected equals the value to check, the child tickets of the tasks of this value are only created once every user chosen in these fields approves them',
                        'metademands',
                    ),
                    [self::linkWidget('Dropdown::showFromArray', [
                        'validation_fields_ids',
                        FieldValidation::getValidatorFieldChoices((int) $metademands_id),
                        [
                            'multiple' => true,
                            'values'   => $params['validation_fields_ids'] ?? [],
                            'width'    => '100%',
                        ],
                    ])],
                    [
                        'key'    => 'childvalidation',
                        'icon'   => 'ti-user-question',
                        'color'  => 'orange',
                        // Switched off, the select is not posted: the hidden input above empties the list
                        'active' => self::isActionActive(
                            $params,
                            'childvalidation',
                            !empty($params['validation_fields_ids']),
                        ),
                    ],
                );
            }

            $checkboxarray = [];
            if ($params['check_value'] != "") {
                foreach ($fieldoptions->find([
                    'plugin_metademands_fields_id' => $field_id,
                    'check_value' => $field_id,
                ]) as $checkbox) {
                    if ($checkbox['checkbox_id'] > 0) {
                        $checkboxarray[] = $checkbox['checkbox_id'];
                    }
                }
            }
            if ($field_class->getField("type") == "dropdown_multiple"
            &&  $field_class->getField("item") == "Appliance"
                && ($params['check_value'] == "" || count($checkboxarray) == 0
                    || (!empty($params['checkbox_id']) && !$hasdifference && isset($params['ID']) && $params['ID'] > 0))) {
                $checkbox_fields = new Field();
                $dropdown_values = [];
                foreach ($checkbox_fields->find([
                    'plugin_metademands_metademands_id' => $metademands_id,
                    'type' => 'checkbox',
                ]) as $checkbox) {
                    $dropdown_values[$checkbox['id']] = $checkbox['name'];
                }

                $randcheck = mt_rand();
                $checkbox_widgets = [
                    self::linkWidget('Dropdown::showFromArray', ['checkbox_id', $dropdown_values, [
                        'display_emptychoice' => true,
                        'value' => $params['checkbox_id'],
                        'rand' => $randcheck,
                    ]]),
                    self::linkWidget('Ajax::updateItemOnSelectEvent', [
                        'dropdown_checkbox_id' . $randcheck,
                        "checkbox_value",
                        $CFG_GLPI["root_doc"] . PLUGIN_METADEMANDS_WEBDIR . "/ajax/checkboxValues.php",
                        ['checkbox_id_val' => '__VALUE__',
                            'metademands_id' => $metademands_id,
                        ],
                    ]),
                ];

                $arrayValues = [0 => Dropdown::EMPTY_VALUE];
                if (!empty($params['checkbox_id'])) {
                    $field_custom = new FieldCustomvalue();
                    foreach ($field_custom->find(
                        ["plugin_metademands_fields_id" => $params['checkbox_id']],
                        "rank",
                    ) as $custom) {
                        $arrayValues[$custom['id']] = $custom['name'];
                    }
                }

                $blocks[] = self::getLinkBlock(
                    __('Bind to the value of this checkbox', 'metademands'),
                    __('If the selected value is equal to the value to check, the checkbox value is set', 'metademands'),
                    $checkbox_widgets,
                    [
                        'widget_span' => ['id' => 'checkbox_value',
                            'widget' => self::linkWidget('Dropdown::showFromArray', ['checkbox_value', $arrayValues, [
                                'display_emptychoice' => false,
                                'value' => $params['checkbox_value'],
                            ]]),
                        ],
                        'key'    => 'checkbox',
                        'icon'   => 'ti-checkbox',
                        'color'  => 'teal',
                        'active' => self::isActionActive($params, 'checkbox', !empty($params['checkbox_id'])),
                        'resets' => ['checkbox_id' => 0, 'checkbox_value' => 0],
                    ],
                );
            }

            // A value given by default to another field of the form, compared as the blocks
            // shown (displayDefaultValueTrigger()); the value widget follows the field chosen
            if (in_array($params['type'], self::BLOCK_TRIGGER_TYPES, true)) {
                $default_rand = mt_rand();
                $blocks[] = self::getLinkBlock(
                    __('Set a default value', 'metademands'),
                    __('If the value selected equals the value to check, the field takes this value by default', 'metademands'),
                    [
                        self::linkWidget('Dropdown::showFromArray', [
                            'default_field_id',
                            self::getDefaultValueTargets((int) $metademands_id, (int) $field_id),
                            ['value' => $params['default_field_id'] ?? 0, 'rand' => $default_rand],
                        ], __('Field')),
                        self::linkWidget('Ajax::updateItemOnSelectEvent', [
                            'dropdown_default_field_id' . $default_rand,
                            'md_default_value' . $default_rand,
                            $CFG_GLPI['root_doc'] . PLUGIN_METADEMANDS_WEBDIR . '/ajax/defaultvalue.php',
                            ['default_field_id' => '__VALUE__'],
                        ]),
                    ],
                    [
                        'widget_span' => [
                            'id'     => 'md_default_value' . $default_rand,
                            'widget' => self::linkWidget([self::class, 'showDefaultValueWidget'], [
                                (int) ($params['default_field_id'] ?? 0),
                                (string) ($params['default_value'] ?? ''),
                            ]),
                        ],
                        'key'    => 'default',
                        'icon'   => 'ti-forms',
                        'color'  => 'cyan',
                        'active' => self::isActionActive($params, 'default', !empty($params['default_field_id'])),
                        'resets' => ['default_field_id' => 0, 'default_value' => ''],
                    ],
                );
            }
        }

        //Hook to print new options from plugins
        if (isset($PLUGIN_HOOKS['metademands'])) {
            foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                $p = $params;
                $p["plugin_metademands_fields_id"] = $field_id;
                $p["plugin_metademands_metademands_id"] = $metademands_id;
                $p["hidden"] = $hidden;

                $new_res = self::getPluginShowOptions($plug, $p);
                if (Plugin::isPluginActive($plug)
                    && !empty($new_res)) {
                    // Markup printed by the plugin, see field_option_link.html.twig
                    $blocks[] = ['kind' => 'raw', 'html' => $new_res];
                }
            }
        }

        return TemplateRenderer::getInstance()->render('@metademands/field_option_link.html.twig', [
            'blocks' => $blocks,
        ]);
    }

    /**
     * Build one option row of the field link table: a label and its explanation on the left,
     * the widget that configures it on the right.
     *
     * @param string $label
     * @param string $comment
     * @param array  $widgets     widgets printed by the template, built by linkWidget()
     * @param array  $options     alert_lines: extra warning lines below the comment;
     *                            widget_alert: warning shown above the widget;
     *                            widget_span: ['id' => …, 'widget' => …] appended after the widget
     *
     * @return array
     */
    private static function getLinkBlock($label, $comment, $widgets, $options = [])
    {
        return ['kind' => 'row',
            'key' => $options['key'] ?? '',
            'icon' => $options['icon'] ?? 'ti-bolt',
            'color' => $options['color'] ?? 'secondary',
            'active' => (bool) ($options['active'] ?? false),
            'resets' => $options['resets'] ?? [],
            'label' => $label,
            'comment' => $comment,
            'widgets' => $widgets,
            'alert_lines' => $options['alert_lines'] ?? [],
            'widget_alert' => $options['widget_alert'] ?? '',
            'widget_span' => $options['widget_span'] ?? null,
        ];
    }

    /**
     * A widget of the field link table, printed by the template through `call()`.
     *
     * @param callable-string|array{class-string, string} $callable GLPI helper printing the widget
     * @param array                                        $args     its arguments
     * @param string                                       $label    shown next to it when the action has several
     *
     * @return array{callable: callable-string|array{class-string, string}, args: array, label: string}
     */
    private static function linkWidget($callable, array $args, string $label = ''): array
    {
        return ['callable' => $callable, 'args' => $args, 'label' => $label];
    }

    /**
     * Whether an action of the option form starts switched on: it holds a value, or it was
     * switched on before the form was reloaded (fieldoption_valuetocheck.js, "active_actions").
     *
     * @param array  $params option values, as built by showForm()
     * @param string $key    key of the action
     * @param bool   $filled the action holds a value
     *
     * @return bool
     */
    private static function isActionActive(array $params, string $key, bool $filled): bool
    {
        return $filled || in_array($key, $params['active_actions'] ?? [], true);
    }

    /**
     * Titles of the blocks of a metademand, from their "title-block" fields: the active one
     * of a block first.
     *
     * @param int  $metademands_id
     * @param bool $active_only    only the active titles: an inactive field is left out of
     *                             the wizard, its block has no title there (one title per
     *                             block, see Field::prepareInputForAdd())
     *
     * @return array<int, string> block number => title
     */
    public static function getBlockTitles(int $metademands_id, bool $active_only = false): array
    {
        $criteria = [
            'plugin_metademands_metademands_id' => $metademands_id,
            'type'                              => 'title-block',
        ];
        if ($active_only) {
            $criteria['is_active'] = 1;
        }
        $titles = [];
        foreach ((new Field())->find($criteria, ['is_active DESC', 'rank', 'order']) as $block_field) {
            $titles[(int) $block_field['rank']] ??= (string) $block_field['name'];
        }

        return $titles;
    }

    /**
     * Name of a block: its number, followed by its title when it has one.
     *
     * @param int                $number
     * @param array<int, string> $titles  see getBlockTitles()
     *
     * @return string
     */
    public static function getBlockLabel(int $number, array $titles): string
    {
        $label = sprintf(__('Block %s', 'metademands'), $number);
        if (!empty($titles[$number])) {
            $label .= ' · ' . $titles[$number];
        }

        return $label;
    }


    /**
     * show options fields from plugins
     *
     * @param $plug
     */
    public static function getPluginShowOptions($plug, $params)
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
                if ($item && is_callable([$item, 'showOptions'])) {
                    return $item->showOptions($params);
                }
            }
        }
    }


    /**
     * @param       $metademands_id
     * @param       $hidden_block    block excluded from the list
     * @param array $selected_values
     *
     * @return string
     */
    public static function showChildsBlocksDropdown($metademands_id, $hidden_block, $selected_values, $display = false)
    {
        $fields = new Field();
        $fields = $fields->find(["plugin_metademands_metademands_id" => $metademands_id]);
        $blocks = [];
        foreach ($fields as $f) {
            if (!isset($blocks[$f['rank']])) {
                $blocks[intval($f['rank'])] = sprintf(__("Block %s", 'metademands'), $f["rank"]);
            }
        }
        ksort($blocks);

        unset($blocks[$hidden_block]);
        $values = [];
        if (!is_array($selected_values)) {
            $selected_values = [];
        }
        if (is_array($selected_values)) {
            foreach ($selected_values as $k => $v) {
                if (is_array($v)) {
                    foreach ($v as $selected_value) {
                        $values[] = $selected_value;
                    }
                } else {
                    $values[] = $v;
                }
            }
        }


        $name = "childs_blocks[]";
        return Dropdown::showFromArray(
            $name,
            $blocks,
            [
                'values' => $values,
                'width' => '100%',
                'multiple' => true,
                'entity' => $_SESSION['glpiactiveentities'],
                'display' => $display,
            ],
        );
    }

    public static function taskScript($data, $itilcategories_id = 0)
    {
        global $PLUGIN_HOOKS;

        $class = Field::getClassFromType($data['type']);

        switch ($data['type']) {
            case 'title-block':
            case 'informations':
            case 'forminformation':
            case 'contractinformation':
            case 'link':
            case 'upload':
            case 'datetime_interval':
            case 'date_interval':
            case 'datetime':
            case 'time':
            case 'date':
            case 'freetable':
            case 'range':
            case 'number':
            case 'title':
                break;
            case 'yesno':
            case 'basket':
            case 'radio':
            case 'tel':
            case 'email':
            case 'url':
            case 'textarea':
            case 'dropdown_object':
            case 'dropdown_ldap':
            case 'dropdown':
            case 'dropdown_multiple':
            case 'checkbox':
                $class::taskScript($data);
                break;
            case 'dropdown_meta':
                $class::taskScript($data, $itilcategories_id);
                break;
                //            case 'parent_field':
                //                break;
                //            default:
                //                //plugin case
                //                if (isset($PLUGIN_HOOKS['metademands'])) {
                //                    foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                //                        if (Plugin::isPluginActive($plug)) {
                //                            $case = self::addPluginFieldHiddenLink($plug, $data);
                //                            return $case;
                //                        }
                //                    }
                //                }
                //                break;
        }
    }

    public static function fieldsMandatoryScript($data, $itilcategories_id = 0)
    {
        global $PLUGIN_HOOKS;

        $class = Field::getClassFromType($data['type']);

        switch ($data['type']) {
            case 'title-block':
            case 'informations':
            case 'forminformation':
            case 'contractinformation':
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
            case 'title':
                break;
            case 'yesno':
            case 'basket':
            case 'radio':
            case 'checkbox':
            case 'dropdown_multiple':
            case 'dropdown_object':
            case 'dropdown_ldap':
            case 'dropdown':
            case 'textarea':
            case 'url':
            case 'email':
            case 'tel':
            case 'text':
                $class::fieldsMandatoryScript($data);
                break;
            case 'dropdown_meta':
                $class::fieldsMandatoryScript($data, $itilcategories_id);
                break;
            case 'parent_field':
                break;
            default:
                //plugin case
                if (isset($PLUGIN_HOOKS['metademands'])) {
                    foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                        if (Plugin::isPluginActive($plug)) {
                            $case = self::addPluginFieldMandatoryLink($plug, $data);
                            return $case;
                        }
                    }
                }
                break;
        }
    }

    /**
     * Make the fields linked to the values of a field mandatory or not when the
     * field changes.
     *
     * Replaces the script the Fields classes generated: a marker read by
     * public/scripts/wizard_form.js (initMandatoryTrigger) binds the change handler.
     * A linked field gets its red star and required inputs as soon as one of its
     * values matches, otherwise it loses them, as well as the invalid state of its
     * inputs.
     *
     * Modes are those of MetademandTask::displayTaskTrigger(), plus:
     * - options: a selected option has the checked value, or any value when `any` (or a regex on its label)
     * - listed:  the checked value is in the list (right side of a multiselect)
     *
     * @param array  $data    the field, with its options
     * @param array  $source  what the handler listens to: ['name' => ..., 'match' => 'exact'|'prefix'] or ['id' => ...]
     * @param string $mode    see above
     * @param array  $options
     *  - any:           checked values meaning "any value"
     *  - negate:        checked values making the linked fields mandatory when they do NOT match
     *  - regex_literal: the regex of the checked values is a JS literal (/pattern/flags)
     *  - target_match:  'contains' to flag every input whose name contains field[<id>]
     *  - restore:       ['val' => ...], ['check' => [...]] or ['refresh' => true], value kept in session
     *  - current:       values of the field kept in session, whose linked upload fields are required at once
     *  - show_current:  also show the fields linked to the current values
     *
     * @return void
     */
    public static function displayMandatoryTrigger(array $data, array $source, string $mode, array $options = []): void
    {
        $check_values = $data['options'] ?? [];
        if (count($check_values) == 0) {
            return;
        }

        $any     = $options['any'] ?? [];
        $negate  = $options['negate'] ?? [];
        $current = $options['current'] ?? [];

        $rules   = [];
        $inner   = [];
        $uploads = [];
        $show    = [];
        // Basket fields made mandatory: their inputs are named after the reference they
        // hold, field[<id>][<reference>] or quantity[<id>][<reference>], none field[<id>]
        $baskets = [];
        $field   = new Field();
        foreach ($check_values as $idc => $check_value) {
            $targets = [];
            foreach ($check_value['fields_link'] ?? [] as $fields_link) {
                $fields_link = (int) $fields_link;
                if ($fields_link <= 0) {
                    continue;
                }
                $targets[] = $fields_link;
                if (!$field->getFromDB($fields_link)) {
                    continue;
                }
                // The first input of file and checkbox fields carries the required state
                if (in_array($field->fields['type'], ['file', 'checkbox'])) {
                    $inner[] = $fields_link;
                }
                if ($field->fields['type'] == 'basket') {
                    $parameter = new FieldParameter();
                    $custom    = $parameter->getFromDBByCrit(['plugin_metademands_fields_id' => $fields_link])
                        ? FieldParameter::_unserialize($parameter->fields['custom'])
                        : [];
                    // "With quantity" (custom index 0): a quantity above zero, otherwise a box checked
                    $baskets[$fields_link] = (is_array($custom) && ($custom[0] ?? 0) == 1) ? 'quantity' : 'checked';
                }
                if (in_array($idc, $current)) {
                    if (!empty($options['show_current'])) {
                        $show[] = $fields_link;
                    }
                    if ($field->fields['type'] == 'upload'
                        && countElementsInTable(self::getTable(), [
                            'plugin_metademands_fields_id' => $data['id'],
                            'hidden_link'                  => $fields_link,
                        ]) > 0) {
                        $uploads[] = $fields_link;
                    }
                }
            }
            if (count($targets) == 0) {
                continue;
            }
            $rules[] = [
                'value'   => (string) $idc,
                'any'     => in_array($idc, $any),
                'negate'  => in_array($idc, $negate),
                'regex'   => ($check_value['check_type_value'] ?? 0) == 2,
                'literal' => !empty($options['regex_literal']),
                'targets' => $targets,
            ];
        }
        if (count($rules) == 0) {
            return;
        }

        $config = [
            'source'       => $source,
            'mode'         => $mode,
            'rules'        => $rules,
            'target_match' => $options['target_match'] ?? 'exact',
            'inner'        => array_values(array_unique($inner)),
            'uploads'      => array_values(array_unique($uploads)),
            'show'         => array_values(array_unique($show)),
            'baskets'      => (object) $baskets,
        ];
        if (isset($options['restore'])) {
            $config['restore'] = $options['restore'];
        }

        TemplateRenderer::getInstance()->display('@metademands/wizard/mandatory_trigger.html.twig', [
            'config' => $config,
        ]);
    }

    /**
     * Show or hide the fields linked to the values of a field when the field changes.
     *
     * Replaces the script the Fields classes generated: a marker read by
     * public/scripts/wizard_form.js (initHiddenTrigger) binds the change handler.
     * The linked fields are hidden at first. A linked field is shown as soon as one
     * of its values matches, otherwise it is hidden and its inputs are emptied, and
     * the child blocks of the values which no longer match are hidden. When the form
     * is displayed, the fields linked to the current state are shown, nothing is emptied.
     *
     * Modes are those of displayMandatoryTrigger().
     *
     * @param array  $data    the field, with its options
     * @param array  $source  what the handler listens to: ['name' => ..., 'match' => 'exact'|'prefix'] or ['id' => ...]
     * @param string $mode    see above
     * @param array  $options
     *  - any:           checked values meaning "any value"
     *  - negate:        checked values showing the linked fields when they do NOT match
     *  - regex_literal: the regex of the checked values is a JS literal (/pattern/flags)
     *  - restore:       ['val' => ...], ['check' => [...]] or ['refresh' => true], value kept in session
     *  - current:       values of the field kept in session, whose linked upload fields are required at once
     *
     * @return void
     */
    public static function displayHiddenTrigger(array $data, array $source, string $mode, array $options = []): void
    {
        $check_values = $data['options'] ?? [];
        if (count($check_values) == 0) {
            return;
        }

        $any     = $options['any'] ?? [];
        $negate  = $options['negate'] ?? [];
        $current = $options['current'] ?? [];

        $rules   = [];
        $uploads = [];
        $field   = new Field();
        foreach ($check_values as $idc => $check_value) {
            $targets = [];
            foreach ($check_value['hidden_link'] ?? [] as $hidden_link) {
                $hidden_link = (int) $hidden_link;
                if ($hidden_link <= 0) {
                    continue;
                }
                $targets[] = $hidden_link;
                if (!in_array($idc, $current)) {
                    continue;
                }
                // Upload fields shown for the value kept in session are required
                if ($field->getFromDB($hidden_link)
                    && $field->fields['type'] == 'upload'
                    && countElementsInTable(self::getTable(), [
                        'plugin_metademands_fields_id' => $data['id'],
                        'hidden_link'                  => $hidden_link,
                    ]) > 0) {
                    $uploads[] = $hidden_link;
                }
            }
            if (count($targets) == 0) {
                continue;
            }

            // Blocks opened by this value, hidden when it no longer matches
            $blocks = [];
            $childs_blocks = !empty($check_value['childs_blocks'])
                ? json_decode($check_value['childs_blocks'], true)
                : [];
            foreach (is_array($childs_blocks) ? $childs_blocks : [] as $childs) {
                foreach (is_array($childs) ? $childs : [] as $child) {
                    $blocks[] = (int) $child;
                }
            }

            $rules[] = [
                'value'   => (string) $idc,
                'any'     => in_array($idc, $any),
                'negate'  => in_array($idc, $negate),
                'regex'   => ($check_value['check_type_value'] ?? 0) == 2,
                'literal' => !empty($options['regex_literal']),
                'targets' => $targets,
                'blocks'  => array_values(array_unique($blocks)),
            ];
        }
        if (count($rules) == 0) {
            return;
        }

        $config = [
            'source'  => $source,
            'mode'    => $mode,
            'rules'   => $rules,
            'uploads' => array_values(array_unique($uploads)),
        ];
        if (isset($options['restore'])) {
            $config['restore'] = $options['restore'];
        }

        TemplateRenderer::getInstance()->display('@metademands/wizard/hidden_trigger.html.twig', [
            'config' => $config,
        ]);
    }

    /**
     * Show or hide the blocks linked to the values of a field when the field changes.
     *
     * Replaces the script the Fields classes generated: a marker read by
     * public/scripts/wizard_form.js (initBlockTrigger) binds the change handler.
     * A linked block is shown as soon as one of its values matches, with the child
     * blocks no other field controls, and its mandatory fields become required.
     * Otherwise it is hidden with the child blocks of the value, its inputs are
     * emptied and made optional. When the form is displayed, the blocks follow the
     * current state, and are emptied only when the field has no value yet.
     *
     * Modes are those of displayMandatoryTrigger().
     *
     * @param array  $data    the field, with its options
     * @param array  $source  what the handler listens to: ['name' => ..., 'match' => 'exact'|'prefix'] or ['id' => ...]
     * @param string $mode    see above
     * @param array  $options
     *  - any:           checked values meaning "any value"
     *  - negate:        checked values showing the linked blocks when they do NOT match
     *  - regex_literal: the regex of the checked values is a JS literal (/pattern/flags)
     *  - restore:       ['val' => ...] or ['check' => [...]], value kept in session
     *
     * @return void
     */
    public static function displayBlockTrigger(array $data, array $source, string $mode, array $options = []): void
    {
        $rules = self::getBlockTriggerRules($data, $options);
        if (count($rules) == 0) {
            return;
        }
        $ranks = [];
        foreach ($rules as $rule) {
            $ranks = array_merge($ranks, $rule['blocks'], $rule['open']);
        }

        $metaid = $data['plugin_metademands_metademands_id'] ?? 0;

        // Mandatory fields of the blocks, required while their block is shown
        $mandatory = [];
        $ranks     = array_values(array_unique($ranks));
        $fields    = (new Field())->find(['plugin_metademands_metademands_id' => $metaid, 'rank' => $ranks, 'is_active' => 1]);
        if (count($fields) > 0) {
            $parameters = (new FieldParameter())->find([
                'plugin_metademands_fields_id' => array_keys($fields),
                'is_mandatory'                 => 1,
            ]);
            foreach ($parameters as $parameter) {
                $field = $fields[$parameter['plugin_metademands_fields_id']];
                $mandatory[] = [
                    'id'     => (int) $field['id'],
                    'block'  => (int) $field['rank'],
                    'upload' => $field['type'] == 'upload',
                ];
            }
        }

        $metademand = new Metademand();
        $config = [
            'source'    => $source,
            'mode'      => $mode,
            'rules'     => $rules,
            'mandatory' => $mandatory,
            'step'      => $metademand->getFromDB($metaid) && $metademand->fields['step_by_step_mode'] == 1,
            // Nothing kept in session: the inputs of the hidden blocks are emptied
            'empty'     => !isset($data['value']),
        ];
        if (isset($options['restore'])) {
            $config['restore'] = $options['restore'];
        }

        TemplateRenderer::getInstance()->display('@metademands/wizard/block_trigger.html.twig', [
            'config' => $config,
        ]);
    }

    /**
     * The rules of the block trigger of a field, as the wizard applies them (displayBlockTrigger()) and
     * as the server evaluates them (getBlockVisibility()): one per value of the field showing blocks.
     *
     * - blocks: the blocks (hidden_block) shown when the value matches, hidden otherwise;
     * - childs: the child blocks of the value (childs_blocks), hidden with them;
     * - open:   the child blocks no option of an active field of the meta-demand controls, shown
     *           with them as well.
     *
     * @param array<string, mixed>  $data       the field, with its options
     * @param array<string, mixed>  $options    any, negate, regex_literal: see displayBlockTrigger()
     * @param array<int, true>|null $controlled the blocks an option of an active field targets
     *                                          (getControlledBlocks()), read when null
     *
     * @return list<array{value: string, any: bool, negate: bool, regex: bool, literal: bool, blocks: list<int>, childs: list<int>, open: list<int>}>
     */
    private static function getBlockTriggerRules(array $data, array $options, ?array $controlled = null): array
    {
        $check_values = $data['options'] ?? [];
        if (!is_array($check_values) || count($check_values) == 0) {
            return [];
        }

        $any    = $options['any'] ?? [];
        $negate = $options['negate'] ?? [];

        $rules = [];
        foreach ($check_values as $idc => $check_value) {
            $blocks = [];
            foreach ($check_value['hidden_block'] ?? [] as $hidden_block) {
                if ((int) $hidden_block > 0) {
                    $blocks[] = (int) $hidden_block;
                }
            }
            if (count($blocks) == 0) {
                continue;
            }

            $childs = [];
            $childs_blocks = !empty($check_value['childs_blocks'])
                ? json_decode($check_value['childs_blocks'], true)
                : [];
            foreach (is_array($childs_blocks) ? $childs_blocks : [] as $group) {
                foreach (is_array($group) ? $group : [] as $child) {
                    $childs[] = (int) $child;
                }
            }
            $childs = array_values(array_unique($childs));

            // Child blocks no field option controls are opened with their parent value
            $open = [];
            if ($childs !== []) {
                $controlled ??= self::getControlledBlocks((int) ($data['plugin_metademands_metademands_id'] ?? 0));
                foreach ($childs as $child) {
                    if (!isset($controlled[$child])) {
                        $open[] = $child;
                    }
                }
            }

            $rules[] = [
                'value'   => (string) $idc,
                'any'     => in_array($idc, $any),
                'negate'  => in_array($idc, $negate),
                'regex'   => ($check_value['check_type_value'] ?? 0) == 2,
                'literal' => !empty($options['regex_literal']),
                'blocks'  => array_values(array_unique($blocks)),
                'childs'  => $childs,
                'open'    => $open,
            ];
        }

        return $rules;
    }

    /**
     * The blocks an option of an active field of the meta-demand targets (hidden_block): an inactive
     * field controls no block, nor do the fields of the other meta-demands.
     *
     * @param int $metademands_id
     *
     * @return array<int, true> by rank
     */
    private static function getControlledBlocks(int $metademands_id): array
    {
        $active_fields_ids = array_keys((new Field())->find([
            'plugin_metademands_metademands_id' => $metademands_id,
            'is_active'                         => 1,
        ]));
        if ($active_fields_ids === []) {
            return [];
        }

        $controlled = [];
        foreach ((new self())->find(['plugin_metademands_fields_id' => $active_fields_ids]) as $option) {
            $controlled[(int) $option['hidden_block']] = true;
        }

        return $controlled;
    }

    /**
     * The block trigger of a field (Fields\<Type>::getBlockTriggerConfig()), the one
     * blocksHiddenScript() renders without the value kept in session: null for the types showing
     * no block (dates, numbers, uploads, titles, LDAP lists, parent field, rich text...) and for
     * the types of the other plugins, which the server cannot read.
     *
     * @param array<string, mixed> $data the field, with its parameters (display type, rich text, custom values...)
     *
     * @return array{source: array<string, string>, mode: string, options: array<string, mixed>}|null
     */
    public static function getBlockTriggerConfig(array $data): ?array
    {
        $type = (string) ($data['type'] ?? '');
        if (!in_array($type, self::BLOCK_TRIGGER_TYPES, true)) {
            return null;
        }
        $class = Field::getClassFromType($type);

        return $class::getBlockTriggerConfig($data);
    }

    /**
     * Whether the value of a field meets a rule of its block trigger, as the wizard compares it
     * (taskRuleMatches() of public/scripts/wizard_form.js), the negation applied:
     *
     * - filled:   a value not blank;
     * - select:   a value other than the empty choice (0, nothing), the one checked or any;
     * - options:  one of the values selected does;
     * - listed:   the value is one of the list (right side of a double column list);
     * - checked:  one box checked is the value, or any;
     * - switch:   the switch on (value 2);
     * - quantity: a quantity above zero ($context['quantities']), unknown without those of the basket.
     *
     * A regex (select, options) is checked on the label the wizard shows, resolved on the server
     * ('-----' removed): custom value, yes / no, name of the object. The /pattern/flags form is read
     * only for the fields injecting it so (regex_literal).
     *
     * @param array<string, mixed> $field       the field, with its parameters
     * @param array<string, mixed> $config      its block trigger, see getBlockTriggerConfig()
     * @param int|string           $check_value the value the rule checks
     * @param array<string, mixed> $rule        the rule: any, negate, regex, literal (getBlockTriggerRules())
     * @param mixed                $value       value of the field: scalar, list, JSON of a list, null when empty
     * @param array<string, mixed> $context     quantities: the quantities of the baskets, by field id
     *
     * @return bool|null null when the server cannot tell: a label it cannot resolve, a pattern PCRE
     *                   does not read, quantities it was not given
     */
    public static function isBlockRuleMet(
        array $field,
        array $config,
        int|string $check_value,
        array $rule,
        mixed $value,
        array $context = []
    ): ?bool {
        $met = self::matchesBlockRule($field, (string) ($config['mode'] ?? ''), (string) $check_value, $rule, $value, $context);

        return $met === null ? null : $met !== !empty($rule['negate']);
    }

    /**
     * isBlockRuleMet() before the negation.
     *
     * @param array<string, mixed> $field
     * @param array<string, mixed> $rule
     * @param array<string, mixed> $context
     *
     * @return bool|null
     */
    private static function matchesBlockRule(array $field, string $mode, string $check_value, array $rule, mixed $value, array $context): ?bool
    {
        $values = self::getTriggerValues($value);
        $chosen = array_values(array_filter($values, static fn(string $item) => !self::isEmptyChoice($item)));
        $any    = !empty($rule['any']);

        switch ($mode) {
            case 'filled':
                foreach ($values as $item) {
                    if (trim($item) !== '') {
                        return true;
                    }
                }
                return false;

            case 'select':
                // A select has a single value, the empty choice ('-----') when none
                $selected = $values[0] ?? '';
                if (!empty($rule['regex'])) {
                    return self::matchesRuleRegex($field, $check_value, !empty($rule['literal']), [$selected]);
                }
                return !self::isEmptyChoice($selected) && ($any || $selected === $check_value);

            case 'options':
                if (!empty($rule['regex'])) {
                    return self::matchesRuleRegex($field, $check_value, !empty($rule['literal']), $chosen);
                }
                foreach ($chosen as $item) {
                    if ($any || $item === $check_value) {
                        return true;
                    }
                }
                return false;

            case 'listed':
                return in_array($check_value, $values, true);

            case 'checked':
                foreach ($chosen as $item) {
                    if ($any || $item === $check_value) {
                        return true;
                    }
                }
                return false;

            case 'switch':
                return ($values[0] ?? '') === '2';

            case 'quantity':
                // The quantities of this basket: those of another one tell nothing of it
                $fields_id = (int) ($field['id'] ?? 0);
                if (!is_array($context['quantities'] ?? null) || !array_key_exists($fields_id, $context['quantities'])) {
                    return null;
                }
                foreach (self::getTriggerValues($context['quantities'][$fields_id]) as $quantity) {
                    if (is_numeric($quantity) && (float) $quantity > 0) {
                        return true;
                    }
                }
                return false;
        }

        return false;
    }

    /**
     * The values of a field as strings: a list, the JSON of a list (stored values of the checkboxes, of
     * the multiple lists), a scalar; nothing for null.
     *
     * @return list<string>
     */
    private static function getTriggerValues(mixed $value): array
    {
        if (is_string($value) && $value !== '' && ($value[0] === '[' || $value[0] === '{')) {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                $value = $decoded;
            }
        }
        if (is_array($value)) {
            $values = [];
            foreach ($value as $item) {
                if (is_scalar($item)) {
                    $values[] = (string) $item;
                }
            }
            return $values;
        }

        return is_scalar($value) ? [(string) $value] : [];
    }

    /**
     * The empty choice of a list: no value, or 0 ('' == 0 in the wizard).
     */
    private static function isEmptyChoice(string $value): bool
    {
        $value = trim($value);

        return $value === '' || (is_numeric($value) && (float) $value == 0);
    }

    /**
     * Whether the label of one of the values matches the regex of a rule, null when a label or the
     * pattern cannot be read on the server.
     *
     * @param array<string, mixed> $field
     * @param list<string>         $values
     *
     * @return bool|null
     */
    private static function matchesRuleRegex(array $field, string $pattern, bool $literal, array $values): ?bool
    {
        $regex = self::getPcreRegex($pattern, $literal);
        if ($regex === null) {
            return null;
        }

        $unknown = false;
        foreach ($values as $value) {
            $label = self::getValueLabel($field, $value);
            $match = $label === null ? null : self::matchesPcre($regex, $label);
            if ($match === true) {
                return true;
            }
            $unknown = $unknown || $match === null;
        }

        return $unknown ? null : false;
    }

    /**
     * The PCRE regex of a JS one: new RegExp(pattern) or, for the fields injecting a literal,
     * new RegExp(body, flags) of /body/flags. Null for a flag PCRE has no counterpart for.
     */
    private static function getPcreRegex(string $pattern, bool $literal): ?string
    {
        $flags = ['u' => true];
        if ($literal && preg_match('/^\/(.*)\/([a-z]*)$/s', $pattern, $matches) === 1) {
            $pattern = $matches[1];
            foreach (str_split($matches[2]) as $flag) {
                if (in_array($flag, ['i', 'm', 's', 'u'], true)) {
                    $flags[$flag] = true;
                } elseif (!in_array($flag, ['g', 'y', 'd'], true)) {
                    return null;
                }
            }
        }
        // The slashes the pattern does not escape yet: the PCRE delimiter
        $pattern = (string) preg_replace('~(?<!\\\\)((?:\\\\\\\\)*)/~', '$1\\/', $pattern);

        return '/' . $pattern . '/' . implode('', array_keys($flags));
    }

    /**
     * preg_match() without the warning of an invalid pattern: null for it.
     */
    private static function matchesPcre(string $regex, string $subject): ?bool
    {
        set_error_handler(static fn(): bool => true);
        try {
            $result = preg_match($regex, $subject);
        } finally {
            restore_error_handler();
        }

        return $result === false ? null : $result === 1;
    }

    /**
     * The label the wizard shows for a value of a field, '-----' removed: the empty choice, yes / no,
     * a level of urgency, impact or priority, a custom value, the name of an object. Null when the
     * server cannot resolve it.
     *
     * @param array<string, mixed> $field the field, with its custom values
     */
    private static function getValueLabel(array $field, string $value): ?string
    {
        if (self::isEmptyChoice($value)) {
            return '';
        }

        $type  = (string) ($field['type'] ?? '');
        $item  = (string) ($field['item'] ?? '');
        $label = null;
        if ($type === 'yesno') {
            $label = match ($value) {
                '2'     => __('Yes'),
                '1'     => __('No'),
                default => null,
            };
        } elseif (in_array($item, ['urgency', 'impact', 'priority'], true)) {
            $label = match ($item) {
                'urgency' => Ticket::getUrgencyName((int) $value),
                'impact'  => Ticket::getImpactName((int) $value),
                default   => Ticket::getPriorityName((int) $value),
            };
        } else {
            foreach (is_array($field['custom_values'] ?? null) ? $field['custom_values'] : [] as $key => $custom_value) {
                if (is_array($custom_value) && isset($custom_value['name'])
                    && (string) ($custom_value['id'] ?? $key) === $value) {
                    $label = (string) $custom_value['name'];
                    break;
                }
            }
            if ($item === 'ITILCategory_Metademands') {
                $item = ITILCategory::class;
            }
            if ($label === null && ctype_digit($value) && is_a($item, CommonDBTM::class, true)) {
                $name = $item === User::class
                    ? getUserName((int) $value)
                    : Dropdown::getDropdownName($item::getTable(), (int) $value);
                // An object that no longer exists has no label
                $label = is_string($name) && $name !== '' ? $name : null;
            }
        }

        return is_string($label) ? str_replace('-----', '', $label) : null;
    }

    /**
     * The block triggers of the fields of a form: the part of getBlockVisibility() the values do not
     * change, to compute once when the visibility is asked for several sets of values.
     *
     * The fields linked to a user field show no block. A field of another plugin may show blocks the
     * server cannot evaluate: its rules are unknown.
     *
     * @param array<int|string, array<string, mixed>> $form the active fields, as
     *        Metademand::constructMetademands() builds $line['form']
     *
     * @return list<array{field: array<string, mixed>, config: array<string, mixed>, rank: int, rules: list<array<string, mixed>>, unknown: bool}>
     */
    public static function getBlockTriggers(array $form): array
    {
        $ids            = [];
        $metademands_id = 0;
        foreach ($form as $field) {
            if (is_array($field) && isset($field['id'])) {
                $ids[]          = (int) $field['id'];
                $metademands_id = $metademands_id ?: (int) ($field['plugin_metademands_metademands_id'] ?? 0);
            }
        }
        FieldParameter::preloadForFields($ids);
        FieldCustomvalue::preloadForFields($ids);

        $controlled = null;
        $triggers   = [];
        foreach ($form as $field) {
            if (!is_array($field) || !isset($field['id'], $field['rank'])
                || !is_array($field['options'] ?? null) || $field['options'] === []) {
                continue;
            }
            $object         = new Field();
            $object->fields = $field;
            $data           = array_merge($field, Field::getAllParamsFromField($object));
            if ((int) ($data['link_to_user'] ?? 0) > 0) {
                continue;
            }

            $config  = self::getBlockTriggerConfig($data);
            $unknown = false;
            if ($config === null) {
                if (in_array($data['type'] ?? '', Field::$field_types, true)) {
                    continue;
                }
                $unknown = true;
            }

            $controlled ??= self::getControlledBlocks($metademands_id);
            $rules = self::getBlockTriggerRules($data, $config['options'] ?? [], $controlled);
            if ($rules !== []) {
                $triggers[] = [
                    'field'   => $data,
                    'config'  => $config ?? [],
                    'rank'    => (int) $field['rank'],
                    'rules'   => $rules,
                    'unknown' => $unknown,
                ];
            }
        }

        return $triggers;
    }

    /**
     * The blocks the wizard shows for these values, as the block triggers of the fields set them
     * (displayBlockTrigger(), initBlockTrigger() of public/scripts/wizard_form.js):
     *
     * - a block no rule shows nor hides is shown;
     * - otherwise it is shown when a rule of any field matches with it among its blocks or the child
     *   blocks it opens (several fields: OR, as blockShownBy), unknown when no rule matches but one
     *   may, hidden when a rule hides it (its blocks, its child blocks), shown when none does;
     * - the field of a hidden block counts as empty, as the wizard empties it, up to a fixed point;
     * - a sub-block is hidden with the tab rendering it (hosts); a rank no tab renders is hidden and
     *   its fields show nothing.
     *
     * The caller gives the values to judge with: stored values of the blocks of the previous actors,
     * posted values of the actor's own blocks, the category in the field of the category. A value
     * missing is empty. What the server cannot tell is null (see isBlockRuleMet()); blocks showing
     * and hiding each other without a fixed point are null as well.
     *
     * @param array<int|string, array<string, mixed>> $form    the active fields, as
     *        Metademand::constructMetademands() builds $line['form']
     * @param array<int|string, mixed>                $values  values by field id
     * @param array<int, int>                         $hosts   rank => rank of the tab rendering it (Step::getTabBlocks())
     * @param array<string, mixed>                    $context quantities: the quantities of the baskets by field id;
     *                                                         triggers: getBlockTriggers() of the form
     *
     * @return array<int, bool|null> by rank
     */
    public static function getBlockVisibility(array $form, array $values, array $hosts, array $context = []): array
    {
        $triggers = is_array($context['triggers'] ?? null) ? $context['triggers'] : self::getBlockTriggers($form);

        $ranks = [];
        foreach ($form as $field) {
            if (is_array($field) && isset($field['rank'])) {
                $ranks[(int) $field['rank']] = true;
            }
        }
        foreach (array_keys($hosts) as $rank) {
            $ranks[(int) $rank] = true;
        }
        $ranks = array_keys($ranks);
        sort($ranks);

        $visibility = array_fill_keys($ranks, true);
        $previous   = $visibility;
        // Each round may hide one more level of nested blocks: as many rounds as blocks
        for ($round = 0; $round <= count($ranks) + 1; $round++) {
            $next = self::computeBlockVisibility($triggers, $values, $hosts, $ranks, $visibility, $context);
            if ($next === $visibility) {
                return $visibility;
            }
            $previous   = $visibility;
            $visibility = $next;
        }

        // No fixed point: what still changes cannot be told
        foreach ($visibility as $rank => $state) {
            if ($previous[$rank] !== $state) {
                $visibility[$rank] = null;
            }
        }

        return $visibility;
    }

    /**
     * One round of getBlockVisibility(), the fields judged with the visibility of their block of the
     * previous round.
     *
     * @param list<array<string, mixed>> $triggers
     * @param array<int|string, mixed>   $values
     * @param array<int, int>            $hosts
     * @param list<int>                  $ranks
     * @param array<int, bool|null>      $visibility
     * @param array<string, mixed>       $context
     *
     * @return array<int, bool|null>
     */
    private static function computeBlockVisibility(
        array $triggers,
        array $values,
        array $hosts,
        array $ranks,
        array $visibility,
        array $context
    ): array {
        $shows = [];
        $hides = [];
        foreach ($triggers as $trigger) {
            $source = $trigger['rank'];
            // Not rendered: no trigger in the wizard
            if ($hosts !== [] && !isset($hosts[$source])) {
                continue;
            }
            // An unknown state (null) is kept: ?? would read it as shown
            $state     = array_key_exists($source, $visibility) ? $visibility[$source] : true;
            $fields_id = (int) $trigger['field']['id'];
            $value     = $state === false ? null : ($values[$fields_id] ?? null);
            // The field of a hidden block is empty: the quantities of a basket with it
            $empty_context = [
                'quantities' => [$fields_id => []] + (is_array($context['quantities'] ?? null) ? $context['quantities'] : []),
            ] + $context;
            $rule_context = $state === false ? $empty_context : $context;
            foreach ($trigger['rules'] as $rule) {
                $met = null;
                if (!$trigger['unknown']) {
                    $met = self::isBlockRuleMet($trigger['field'], $trigger['config'], $rule['value'], $rule, $value, $rule_context);
                    // A block which may be hidden: its field may be empty
                    if ($state === null
                        && $met !== self::isBlockRuleMet($trigger['field'], $trigger['config'], $rule['value'], $rule, null, $empty_context)) {
                        $met = null;
                    }
                }
                foreach (array_merge($rule['blocks'], $rule['open']) as $rank) {
                    $shows[$rank][] = $met;
                }
                foreach (array_merge($rule['blocks'], $rule['childs']) as $rank) {
                    $hides[$rank][] = $met;
                }
            }
        }

        $next = [];
        foreach ($ranks as $rank) {
            $shown_by  = $shows[$rank] ?? [];
            $hidden_by = $hides[$rank] ?? [];
            if (in_array(true, $shown_by, true)) {
                $next[$rank] = true;
            } elseif (in_array(false, $hidden_by, true)) {
                // Hidden by a rule, unless one the server cannot tell shows it
                $next[$rank] = in_array(null, $shown_by, true) ? null : false;
            } elseif (in_array(null, $shown_by, true) || in_array(null, $hidden_by, true)) {
                $next[$rank] = null;
            } else {
                $next[$rank] = true;
            }
        }

        if ($hosts === []) {
            return $next;
        }
        foreach ($ranks as $rank) {
            if (!isset($hosts[$rank])) {
                $next[$rank] = false;
                continue;
            }
            $host = $hosts[$rank];
            if ($host === $rank) {
                continue;
            }
            // A sub-block is rendered within its tab
            $host_state = array_key_exists($host, $next) ? $next[$host] : true;
            if ($host_state === false) {
                $next[$rank] = false;
            } elseif ($host_state === null && $next[$rank] === true) {
                $next[$rank] = null;
            }
        }

        return $next;
    }

    public static function fieldsHiddenScript($data, $itilcategories_id = 0)
    {
        global $PLUGIN_HOOKS;

        $class = Field::getClassFromType($data['type']);

        switch ($data['type']) {
            case 'title-block':
            case 'informations':
            case 'forminformation':
            case 'contractinformation':
            case 'number':
            case 'range':
            case 'freetable':
            case 'date':
            case 'time':
            case 'date_interval':
            case 'datetime_interval':
            case 'datetime':
            case 'upload':
            case 'link':
            case 'title':
                break;
            case 'tel':
            case 'email':
            case 'url':
            case 'textarea':
            case 'dropdown':
            case 'dropdown_object':
            case 'dropdown_ldap':
            case 'dropdown_multiple':
            case 'checkbox':
            case 'radio':
            case 'yesno':
            case 'basket':
            case 'text':
                $class::fieldsHiddenScript($data);
                break;
            case 'dropdown_meta':
                $class::fieldsHiddenScript($data, $itilcategories_id);
                break;
            case 'parent_field':
                break;
            default:
                //plugin case
                if (isset($PLUGIN_HOOKS['metademands'])) {
                    foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                        if (Plugin::isPluginActive($plug)) {
                            $case = self::addPluginFieldHiddenLink($plug, $data);
                            return $case;
                        }
                    }
                }
                break;
        }
    }

    public static function blocksHiddenScript($data, $itilcategories_id = 0)
    {
        global $PLUGIN_HOOKS;

        $class = Field::getClassFromType($data['type']);

        switch ($data['type']) {
            case 'title-block':
            case 'informations':
            case 'forminformation':
            case 'contractinformation':
            case 'number':
            case 'range':
            case 'freetable':
            case 'date':
            case 'date_interval':
            case 'time':
            case 'datetime':
            case 'datetime_interval':
            case 'upload':
            case 'link':
            case 'title':
                break;
            case 'tel':
            case 'email':
            case 'url':
            case 'textarea':
            case 'dropdown_object':
            case 'dropdown_ldap':
            case 'dropdown':
            case 'dropdown_multiple':
            case 'checkbox':
            case 'radio':
            case 'yesno':
            case 'basket':
            case 'text':
                $class::blocksHiddenScript($data);
                break;
            case 'dropdown_meta':
                $class::blocksHiddenScript($data, $itilcategories_id);
                break;
            case 'parent_field':
                break;
            default:
                //plugin case
                if (isset($PLUGIN_HOOKS['metademands'])) {
                    foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                        if (Plugin::isPluginActive($plug)) {
                            $case = self::addPluginBlockHiddenLink($plug, $data);
                            return $case;
                        }
                    }
                }
                break;
        }
        //        }
    }

    public static function checkboxScript($data)
    {
        if (($data['type'] ?? '') == 'dropdown_multiple' && is_array($data['options'] ?? null)) {
            Dropdownmultiple::checkboxScript($data);
        }
    }

    /**
     * How the wizard sets the value an option gives by default to a field (default_field_id):
     *
     * - item:   an object of a GLPI dropdown, by id;
     * - custom: a custom value of a list or of radio buttons, by id;
     * - text:   a plain text input.
     *
     * Null for the other fields: several values, dates, numbers, rich texts, uploads, the
     * category, the lists of other objects...
     *
     * @param array<string, mixed> $field row of the field
     *
     * @return 'item'|'custom'|'text'|null
     */
    public static function getDefaultValueKind(array $field): ?string
    {
        $item = (string) ($field['item'] ?? '');

        switch ((string) ($field['type'] ?? '')) {
            case 'dropdown':
            case 'dropdown_object':
                return $item !== '' && is_a($item, CommonDBTM::class, true) ? 'item' : null;
            case 'dropdown_meta':
                return $item === 'other' ? 'custom' : null;
            case 'radio':
                return 'custom';
            case 'text':
            case 'tel':
            case 'email':
            case 'url':
                return 'text';
            case 'textarea':
                // A rich text is an editor, not an input the wizard sets
                $parameters = (new FieldParameter())->find(['plugin_metademands_fields_id' => (int) ($field['id'] ?? 0)], [], 1);
                $parameter  = reset($parameters);
                return $parameter !== false && (int) $parameter['use_richtext'] === 0 ? 'text' : null;
        }

        return null;
    }

    /**
     * Fields an option of a field may give a value by default: the other active fields of its
     * metademand whose value the wizard sets (getDefaultValueKind()).
     *
     * @param int $metademands_id
     * @param int $fields_id      field of the option
     *
     * @return array<int, string> field id => "block - name", the empty choice first
     */
    public static function getDefaultValueTargets(int $metademands_id, int $fields_id): array
    {
        $choices = [0 => Dropdown::EMPTY_VALUE];
        foreach ((new Field())->find([
            'plugin_metademands_metademands_id' => $metademands_id,
            'is_active'                         => 1,
            'NOT'                               => ['id' => $fields_id],
        ], ['rank', 'order']) as $id => $field) {
            if (self::getDefaultValueKind($field) !== null) {
                $name         = trim((string) $field['name']);
                $choices[$id] = $field['rank'] . ' - ' . ($name !== '' ? $name : $id);
            }
        }

        return $choices;
    }

    /**
     * Custom values of a field, in their order.
     *
     * @param array<string, mixed> $field row of the field
     *
     * @return array<int, string> custom value id => name
     */
    public static function getDefaultValueChoices(array $field): array
    {
        $choices = [];
        foreach ((new FieldCustomvalue())->find(['plugin_metademands_fields_id' => (int) ($field['id'] ?? 0)], 'rank') as $id => $custom) {
            $choices[(int) $id] = (string) $custom['name'];
        }

        return $choices;
    }

    /**
     * Print the widget of the value an option gives by default to a field: the dropdown of its
     * objects or of its custom values, or a text input. Nothing for another field.
     * Reloaded by ajax/defaultvalue.php when the field changes.
     *
     * @param int         $fields_id the field given the value
     * @param string|null $value     the value saved
     *
     * @return void
     */
    public static function showDefaultValueWidget(int $fields_id, ?string $value): void
    {
        $field = new Field();
        if ($fields_id <= 0 || !$field->getFromDB($fields_id)) {
            return;
        }

        $value = (string) $value;
        switch (self::getDefaultValueKind($field->fields)) {
            case 'item':
                $itemtype = $field->fields['item'];
                $options  = [
                    'name'   => 'default_value',
                    'value'  => (int) $value,
                    'entity' => $_SESSION['glpiactiveentities'] ?? [],
                    'width'  => '100%',
                ];
                // Any user, as the value to check of a user field
                if ($itemtype === User::class) {
                    $options['right'] = 'all';
                }
                $itemtype::dropdown($options);
                break;
            case 'custom':
                Dropdown::showFromArray('default_value', self::getDefaultValueChoices($field->fields), [
                    'value'               => $value,
                    'display_emptychoice' => true,
                    'width'               => '100%',
                ]);
                break;
            case 'text':
                TemplateRenderer::getInstance()->display('@metademands/fields/field_option_default_value.html.twig', [
                    'value' => $value,
                ]);
                break;
        }
    }

    /**
     * Text of the value an option gives by default to a field: name of the object, custom
     * value or the text itself.
     *
     * @param array<string, mixed> $field row of the field given the value
     * @param string               $value
     *
     * @return string
     */
    public static function getDefaultValueLabel(array $field, string $value): string
    {
        switch (self::getDefaultValueKind($field)) {
            case 'item':
                if ((int) $value <= 0) {
                    return '';
                }
                // A user by his name and first name, as his dropdown shows him, not his login
                return $field['item'] === User::class
                    ? getUserName((int) $value)
                    : Dropdown::getDropdownName($field['item']::getTable(), (int) $value);
            case 'custom':
                return self::getDefaultValueChoices($field)[(int) $value] ?? '';
            case 'text':
                return $value;
        }

        return '';
    }

    /**
     * Give their value by default to the fields the options of a field target (default_values of
     * each value, see Metademand::constructMetademands()) when its value matches: a marker read by
     * public/scripts/wizard_form.js (initDefaultValueTrigger), which compares the value as the
     * blocks shown do (getBlockTriggerConfig()). Nothing for the types showing no block.
     *
     * @param array<string, mixed> $data the field, with its options
     *
     * @return void
     */
    public static function displayDefaultValueTrigger(array $data): void
    {
        $check_values = $data['options'] ?? [];
        if (!is_array($check_values) || $check_values === []) {
            return;
        }
        $config = self::getBlockTriggerConfig($data);
        if ($config === null) {
            return;
        }

        $any    = $config['options']['any'] ?? [];
        $negate = $config['options']['negate'] ?? [];
        $rules  = [];
        $target = new Field();
        foreach ($check_values as $idc => $check_value) {
            $targets = [];
            foreach ($check_value['default_values'] ?? [] as $default) {
                $value = (string) ($default['value'] ?? '');
                if ($value === ''
                    || !$target->getFromDB((int) ($default['fields_id'] ?? 0))
                    || self::getDefaultValueKind($target->fields) === null) {
                    continue;
                }
                $targets[] = [
                    'id'    => $target->getID(),
                    'value' => $value,
                    // The option a list loaded on demand (users...) does not hold yet
                    'label' => self::getDefaultValueLabel($target->fields, $value),
                ];
            }
            if ($targets === []) {
                continue;
            }
            $rules[] = [
                'value'   => (string) $idc,
                'any'     => in_array($idc, $any),
                'negate'  => in_array($idc, $negate),
                'regex'   => ($check_value['check_type_value'] ?? 0) == 2,
                'literal' => !empty($config['options']['regex_literal']),
                'targets' => $targets,
            ];
        }
        if ($rules === []) {
            return;
        }

        TemplateRenderer::getInstance()->display('@metademands/wizard/default_value_trigger.html.twig', [
            'config' => [
                'source' => $config['source'],
                'mode'   => $config['mode'],
                'rules'  => $rules,
            ],
        ]);
    }

    public static function checkConditions($data)
    {
        $metaid = $data['plugin_metademands_metademands_id'];
        $metademands = new Metademand();
        $metademands->getFromDB($metaid);

        $metaconditionsparams = Wizard::getConditionsParams($metademands);

        $class = Field::getClassFromType($data['type']);

        switch ($data['type']) {
            case 'title-block':
            case 'informations':
            case 'forminformation':
            case 'contractinformation':
            case 'range':
            case 'number':
            case 'freetable':
            case 'date':
            case 'time':
            case 'date_interval':
            case 'datetime_interval':
            case 'datetime':
            case 'upload':
            case 'link':
            case 'title':
                break;
            case 'basket':
            case 'yesno':
            case 'radio':
            case 'checkbox':
            case 'dropdown_multiple':
            case 'dropdown':
            case 'dropdown_object':
            case 'dropdown_ldap':
            case 'dropdown_meta':
            case 'textarea':
            case 'url':
            case 'email':
            case 'tel':
            case 'text':
                $class::checkConditions($data, $metaconditionsparams);
                break;
            case 'parent_field':
                break;
            default:
                //plugin case
                break;
        }
    }

    /**
     * Normalize the list of child block numbers.
     *
     * The value ends up interpolated into generated JavaScript, so only integers may
     * reach the database. It arrives either as the array posted by the option form or,
     * on an import, as the JSON string carried by the archive.
     *
     * The list is nested: the dropdown is named childs_blocks[] and showFromArray() adds
     * its own [] in multiple mode, so the form posts [["4","5"]], the format every reader
     * walks (a list of groups of block numbers). Each group is kept, its numbers cast:
     * an intval() on the group itself turned it into 1 (issue #367). A flat list, as
     * written by older code, is wrapped into one group.
     *
     * @param mixed $value
     *
     * @return string a JSON array of arrays of integers
     */
    public static function normalizeChildsBlocks($value): string
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }
        if (!is_array($value)) {
            return '[]';
        }

        $groups = [];
        $flat   = [];
        foreach ($value as $group) {
            if (is_array($group)) {
                $blocks = array_values(array_filter(
                    array_map('intval', array_filter($group, 'is_scalar')),
                    static fn(int $block): bool => $block > 0,
                ));
                if ($blocks !== []) {
                    $groups[] = $blocks;
                }
            } elseif (is_scalar($group) && (int) $group > 0) {
                $flat[] = (int) $group;
            }
        }
        if ($flat !== []) {
            $groups[] = $flat;
        }

        return json_encode($groups);
    }

    /**
     * Reset the child blocks destroyed by the normalization of 3.6.15 (issue #367): it
     * stored a flat list of integers ([1] for any selection, since intval() of the posted
     * group is 1) where every reader expects a list of groups. Such a value has never
     * hidden any block, so resetting it to [] keeps the behaviour of the forms; the
     * child blocks of these options must be selected again.
     *
     * @param Migration $migration
     *
     * @return void
     */
    public static function resetFlatChildsBlocks(Migration $migration): void
    {
        global $DB;

        $table = self::getTable();
        if (!$DB->tableExists($table) || !$DB->fieldExists($table, 'childs_blocks')) {
            return;
        }

        $reset = 0;
        foreach ($DB->request([
            'SELECT' => ['id', 'childs_blocks'],
            'FROM'   => $table,
            'WHERE'  => ['childs_blocks' => ['REGEXP', '^\\[[0-9]+(,[0-9]+)*\\]$']],
        ]) as $data) {
            $DB->update($table, ['childs_blocks' => '[]'], ['id' => (int) $data['id']]);
            $reset++;
        }
        if ($reset > 0) {
            $migration->displayMessage(sprintf(
                'metademands: child blocks of %d option(s) lost by version 3.6.15 have been reset, they must be selected again',
                $reset,
            ));
        }
    }

    public function prepareInputForAdd($input)
    {
        if (isset($input['childs_blocks'])) {
            $input['childs_blocks'] = self::normalizeChildsBlocks($input['childs_blocks']);
        }
        $input = $this->filterValidationField($input);
        $input = $this->filterNegation($input);
        $input = $this->filterDefaultValue($input);

        // CommonDBChild resolves the parent and the entity here, and may refuse the input.
        return parent::prepareInputForAdd($input);
    }

    public function prepareInputForUpdate($input)
    {
        if (isset($input['childs_blocks'])) {
            $input['childs_blocks'] = self::normalizeChildsBlocks($input['childs_blocks']);
        }
        $input = $this->filterValidationField($input);
        $input = $this->filterNegation($input);
        $input = $this->filterDefaultValue($input);

        return parent::prepareInputForUpdate($input);
    }

    /**
     * "Any value but this one" (is_negated) only for a real value of a field whose values are
     * known (getFieldValues()): not for "not null" and the like, nor for a GLPI object
     */
    private function filterNegation(array $input): array
    {
        if (empty($input['is_negated'])) {
            return $input;
        }
        $fields_id   = (int) ($input['plugin_metademands_fields_id'] ?? $this->fields['plugin_metademands_fields_id'] ?? 0);
        $check_value = (int) ($input['check_value'] ?? $this->fields['check_value'] ?? 0);
        $input['is_negated'] = $check_value > 0
            && (int) ($input['check_type_value'] ?? $this->fields['check_type_value'] ?? 1) !== 2
            && in_array($check_value, self::getFieldValues($fields_id), true) ? 1 : 0;

        return $input;
    }

    /**
     * The validator fields must be user fields of the same metademand
     * (FieldValidation::getValidatorFieldChoices()): any other value is dropped. Posted as
     * a list by the form, or as its JSON (import, copy), stored as JSON.
     */
    private function filterValidationField(array $input): array
    {
        if (!array_key_exists('validation_fields_ids', $input)) {
            return $input;
        }

        $posted = $input['validation_fields_ids'];
        if (!is_array($posted)) {
            $posted = json_decode((string) $posted, true);
        }
        $posted = is_array($posted) ? $posted : [];

        $kept      = [];
        $field     = new Field();
        $fields_id = (int) ($input['plugin_metademands_fields_id'] ?? $this->fields['plugin_metademands_fields_id'] ?? 0);
        if ($posted !== [] && $field->getFromDB($fields_id)) {
            $choices = FieldValidation::getValidatorFieldChoices((int) $field->fields['plugin_metademands_metademands_id']);
            foreach ($posted as $validation_fields_id) {
                // The empty value of the multiple select is posted with the list
                $validation_fields_id = (int) $validation_fields_id;
                if (isset($choices[$validation_fields_id])) {
                    $kept[] = $validation_fields_id;
                }
            }
        }
        $input['validation_fields_ids'] = json_encode(array_values(array_unique($kept)));

        return $input;
    }

    /**
     * The field given a value by default must be another field of the same metademand, of a type
     * whose value the wizard sets (getDefaultValueKind()); its value an object or a custom value
     * of that field, or a text. Anything else is dropped.
     */
    private function filterDefaultValue(array $input): array
    {
        if (!array_key_exists('default_field_id', $input)) {
            return $input;
        }

        $fields_id        = (int) ($input['plugin_metademands_fields_id'] ?? $this->fields['plugin_metademands_fields_id'] ?? 0);
        $default_field_id = (int) $input['default_field_id'];
        $source           = new Field();
        $target           = new Field();
        $kind             = null;
        if ($default_field_id > 0
            && $default_field_id !== $fields_id
            && $source->getFromDB($fields_id)
            && $target->getFromDB($default_field_id)
            && (int) $target->fields['plugin_metademands_metademands_id'] === (int) $source->fields['plugin_metademands_metademands_id']) {
            $kind = self::getDefaultValueKind($target->fields);
        }
        if ($kind === null) {
            $input['default_field_id'] = 0;
            $input['default_value']    = null;

            return $input;
        }

        $value = $input['default_value'] ?? $this->fields['default_value'] ?? '';
        $value = is_scalar($value) ? trim((string) $value) : '';
        if ($kind === 'custom') {
            $value = isset(self::getDefaultValueChoices($target->fields)[(int) $value]) ? (string) (int) $value : '';
        } elseif ($kind === 'item') {
            $value = (int) $value > 0 ? (string) (int) $value : '';
        }
        $input['default_field_id'] = $default_field_id;
        $input['default_value']    = $value;

        return $input;
    }

    /**
     * check fields_link to be mandatory
     * @param $id
     * @param $value
     * @param $fields
     * @return array
     */
    public static function getMandatoryFields($id, $values, $fields_links, $fields)
    {
        $toBeMandatory = [];

        $ids = [];
        if (isset($values['id'])) {
            $ids[] = $values['id'];
        }


        if (in_array($id, $ids) && !array_key_exists($id, $fields)) {
            $toBeMandatory[] = $id;
        }

        if (array_key_exists($id, $fields)
            && in_array($id, $fields_links)
            && $fields[$id] == null
        ) {
            $toBeMandatory[] = $id;
        }

        return $toBeMandatory;
    }


    /**
     * Unset values in data & post for hiddens fields
     *
     * @param $data
     * @param $post
     */
    public static function unsetHidden(&$data, &$post)
    {
        foreach ($data as $id => $value) {
            //if field is hidden remove it from Data & Post
            if (isset($value['options'])) {
                $check_values = $value['options'];

                if (is_array($check_values)) {
                    foreach ($check_values as $idc => $check_value) {
                        $hidden_link = $check_value['hidden_link'];
                        $hidden_block = $check_value['hidden_block'];
                        //                        $taskChild = $check_value['plugin_metademands_tasks_id'];
                        $toKeep = [];
                        //for hidden fields
                        if (!isset($toKeep[$hidden_link])) {
                            $toKeep[$hidden_link] = false;
                        }
                        if (isset($post[$id]) && isset($hidden_link)) {
                            $test = Ticket_Field::isCheckValueOKFieldsLinks(
                                $post[$id],
                                $idc,
                                $value['type'],
                            );
                        } else {
                            $test = false;
                        }

                        if ($test == true) {
                            $toKeep[$hidden_link] = true;
                            //                            if ($taskChild != 0) {
                            //                                $metaTask = new MetademandTask();
                            //                                $metaTask->getFromDB($taskChild);
                            //                                $idChild = $metaTask->getField('plugin_metademands_metademands_id');
                            //                                unset($_SESSION['metademands_hide'][$idChild]);
                            //                            }
                        } else {
                            //                            if ($taskChild != 0) {
                            //                                $metaTask = new MetademandTask();
                            //                                $metaTask->getFromDB($taskChild);
                            //                                $idChild = $metaTask->getField('plugin_metademands_metademands_id');
                            //                                $_SESSION['metademands_hide'][$idChild] = $idChild;
                            //                            }
                        }
                        $hidden_blocks = [$hidden_block];
                        //include child blocks
                        if (isset($check_value['childs_blocks']) && $check_value['childs_blocks'] != null) {
                            $childs_blocks = json_decode($check_value['childs_blocks'], true);
                            if (isset($childs_blocks)
                                && is_array($childs_blocks)
                                && count($childs_blocks) > 0) {
                                foreach ($childs_blocks as $childs) {
                                    if (is_array($childs)) {
                                        foreach ($childs as $childs_block) {
                                            if (!is_array($childs_block)) {
                                                $hidden_blocks[] = $childs_block;
                                            }
                                        }
                                    }
                                }
                            }
                        }

                        //for hidden blocks
                        $metademandsFields = new Field();
                        $metademandsFields = $metademandsFields->find([
                            "rank" => $hidden_blocks,
                            'plugin_metademands_metademands_id' => $value['plugin_metademands_metademands_id'],
                        ], 'order');

                        foreach ($metademandsFields as $metademandField) {
                            if (!isset($toKeep[$metademandField['id']])) {
                                $toKeep[$metademandField['id']] = false;
                            }
                            if (isset($post[$id]) && isset($metademandField['id'])) {
                                $test = Ticket_Field::isCheckValueOKFieldsLinks(
                                    $post[$id],
                                    $idc,
                                    $value['type'],
                                );
                            } else {
                                $test = false;
                            }

                            if ($test == true) {
                                $toKeep[$metademandField['id']] = true;
                                //                                if ($taskChild != 0) {
                                //                                    $metaTask = new MetademandTask();
                                //                                    $metaTask->getFromDB($taskChild);
                                //                                    $idChild = $metaTask->getField('plugin_metademands_metademands_id');
                                //                                    unset($_SESSION['metademands_hide'][$idChild]);
                                //                                }
                            } else {
                                //                                if ($taskChild != 0) {
                                //                                    $metaTask = new MetademandTask();
                                //                                    $metaTask->getFromDB($taskChild);
                                //                                    $idChild = $metaTask->getField('plugin_metademands_metademands_id');
                                //                                    $_SESSION['metademands_hide'][$idChild] = $idChild;
                                //                                }
                            }
                        }

                        foreach ($toKeep as $k => $v) {
                            if ($v == false) {
                                if (isset($post[$k])) {
                                    unset($post[$k]);
                                }
                                if (isset($data[$k])) {
                                    $data[$k]['is_mandatory'] = false;
                                }
                            }
                        }
                    }
                }
            }
        }
    }


    /**
     * Load fields from plugins
     *
     * @param $plug
     */
    public static function addPluginFieldMandatoryLink($plug, $data)
    {
        global $PLUGIN_HOOKS;

        $dbu = new DbUtils();
        if (isset($PLUGIN_HOOKS['metademands'][$plug])) {
            $pluginclasses = $PLUGIN_HOOKS['metademands'][$plug];

            foreach ($pluginclasses as $pluginclass) {
                if (!class_exists($pluginclass)) {
                    continue;
                }
                $check_values = $data['options'] ?? [];
                $form[$pluginclass] = [];
                $item = $dbu->getItemForItemtype($pluginclass);
                if ($item && is_callable([$item, 'addFieldMandatoryLink'])) {
                    return $item->addFieldMandatoryLink($data, $check_values);
                }
            }
        }
    }

    /**
     * Load fields from plugins
     *
     * @param $plug
     */
    public static function addPluginFieldHiddenLink($plug, $data)
    {
        global $PLUGIN_HOOKS;

        $dbu = new DbUtils();
        if (isset($PLUGIN_HOOKS['metademands'][$plug])) {
            $pluginclasses = $PLUGIN_HOOKS['metademands'][$plug];

            foreach ($pluginclasses as $pluginclass) {
                if (!class_exists($pluginclass)) {
                    continue;
                }
                $check_values = $data['options'] ?? [];
                $form[$pluginclass] = [];
                $item = $dbu->getItemForItemtype($pluginclass);
                if ($item && is_callable([$item, 'addFieldHiddenLink'])) {
                    return $item->addFieldHiddenLink($data, $check_values);
                }
            }
        }
    }

    public static function addPluginBlockHiddenLink($plug, $data)
    {
        global $PLUGIN_HOOKS;

        $dbu = new DbUtils();
        if (isset($PLUGIN_HOOKS['metademands'][$plug])) {
            $pluginclasses = $PLUGIN_HOOKS['metademands'][$plug];

            foreach ($pluginclasses as $pluginclass) {
                if (!class_exists($pluginclass)) {
                    continue;
                }
                $check_values = $data['options'] ?? [];
                $form[$pluginclass] = [];
                $item = $dbu->getItemForItemtype($pluginclass);
                if ($item && is_callable([$item, 'addBlockHiddenLink'])) {
                    return $item->addBlockHiddenLink($data, $check_values);
                }
            }
        }
    }

    public static function preMigrateFieldsOptions($migration)
    {
        global $DB;

        $table_fields = "glpi_plugin_metademands_fields";

        if (!$DB->fieldExists($table_fields, "fields_link")) {
            $migration->addField($table_fields, "fields_link", "int(11) default 0");
            if (!isIndex($table_fields, "fields_link")) {
                $migration->addKey($table_fields, "fields_link");
            }
            $migration->migrationOneTable($table_fields);
        }
        if (!$DB->fieldExists($table_fields, "display_type")) {
            $migration->addField($table_fields, "display_type", "int(11) NOT NULL default 0 AFTER date_mod");
            $migration->migrationOneTable($table_fields);
        }
        if (!$DB->fieldExists($table_fields, "used_by_ticket")) {
            $migration->addField($table_fields, "used_by_ticket", "int(11) NOT NULL default 0 AFTER display_type");
            $migration->migrationOneTable($table_fields);
        }
        if (!$DB->fieldExists($table_fields, "hide_title")) {
            $migration->addField($table_fields, "hide_title", "TINYINT(1) NOT NULL DEFAULT '0'");
            $migration->migrationOneTable($table_fields);
        }
        if (!$DB->fieldExists($table_fields, "used_by_child")) {
            $migration->addField($table_fields, "used_by_child", "TINYINT(1) NOT NULL DEFAULT '0'");
            $migration->migrationOneTable($table_fields);
        }
        if (!$DB->fieldExists($table_fields, "default_use_id_requester")) {
            $migration->addField($table_fields, "default_use_id_requester", "TINYINT(1) NOT NULL DEFAULT '1'");
            $migration->migrationOneTable($table_fields);
        }
        if (!$DB->fieldExists($table_fields, "additional_number_day")) {
            $migration->addField($table_fields, "additional_number_day", "int(11) NOT NULL default 0 AFTER default_use_id_requester");
            $migration->migrationOneTable($table_fields);
        }
        if (!$DB->fieldExists($table_fields, "use_date_now")) {
            $migration->addField($table_fields, "use_date_now", "TINYINT(1) NOT NULL default 0 AFTER additional_number_day");
            $migration->migrationOneTable($table_fields);
        }
        if (!$DB->fieldExists($table_fields, "link_to_user")) {
            $migration->addField($table_fields, "link_to_user", "INT(11) NOT NULL DEFAULT '0'");
            $migration->migrationOneTable($table_fields);
        }

        //version 2.7.5 ++
        if (!$DB->fieldExists($table_fields, "informations_to_display")) {
            $migration->addField($table_fields, "informations_to_display", "varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL default '[]'");
            $migration->migrationOneTable($table_fields);
        }
        if (!$DB->fieldExists($table_fields, "use_richtext")) {
            $migration->addField($table_fields, "use_richtext", "tinyint NOT NULL DEFAULT '1'");
            $migration->migrationOneTable($table_fields);
        }
        if (!$DB->fieldExists($table_fields, "users_id_validate")) {
            $migration->addField($table_fields, "users_id_validate", "varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL default '0'");
            $migration->migrationOneTable($table_fields);
        }
        $migration->changeField($table_fields, 'default_use_id_requester', 'default_use_id_requester', "int unsigned default 0");
        $migration->migrationOneTable($table_fields);

        if (!$DB->fieldExists($table_fields, "childs_blocks")) {
            $migration->addField($table_fields, "childs_blocks", "VARCHAR (255) NOT NULL DEFAULT '[]'");
            $migration->migrationOneTable($table_fields);
        }

        if (!$DB->fieldExists($table_fields, "checkbox_value")) {
            $migration->addField($table_fields, "checkbox_value", "VARCHAR (255) NOT NULL DEFAULT '[]'");
            $migration->migrationOneTable($table_fields);
        }

        if (!$DB->fieldExists($table_fields, "checkbox_id")) {
            $migration->addField($table_fields, "checkbox_id", "VARCHAR (255) NOT NULL DEFAULT '[]'");
            $migration->migrationOneTable($table_fields);
        }

        $migration->changeField($table_fields, 'additional_number_day', 'additional_number_day', "int DEFAULT 0");
        $migration->migrationOneTable($table_fields);

        $migration->changeField($table_fields, 'display_type', 'display_type', "int DEFAULT 0");
        $migration->migrationOneTable($table_fields);

        $migration->changeField($table_fields, 'fields_link', 'fields_link', "varchar(255) NOT NULL DEFAULT 0");
        $migration->migrationOneTable($table_fields);

        $migration->changeField($table_fields, 'hidden_link', 'hidden_link', "varchar(255) NOT NULL DEFAULT 0");
        $migration->migrationOneTable($table_fields);

        $migration->changeField($table_fields, 'hidden_block', 'hidden_block', "varchar(255) NOT NULL DEFAULT 0");
        $migration->migrationOneTable($table_fields);

        $migration->changeField($table_fields, 'link_to_user', 'link_to_user', "int DEFAULT 0");
        $migration->migrationOneTable($table_fields);

        $migration->changeField($table_fields, 'use_date_now', 'use_date_now', "tinyint DEFAULT 0");
        $migration->migrationOneTable($table_fields);

        $migration->changeField($table_fields, 'used_by_child', 'used_by_child', "tinyint DEFAULT 0");
        $migration->migrationOneTable($table_fields);

        $migration->changeField($table_fields, 'default_use_id_requester', 'default_use_id_requester', "int unsigned DEFAULT 0");
        $migration->migrationOneTable($table_fields);

        if (!$DB->fieldExists($table_fields, "use_future_date")) {
            $migration->addField($table_fields, "use_future_date", "tinyint DEFAULT 0");
            $migration->migrationOneTable($table_fields);
        }

        if (!$DB->fieldExists($table_fields, "icon")) {
            $migration->addField($table_fields, "icon", "varchar(255) DEFAULT NULL");
            $migration->migrationOneTable($table_fields);
        }

        if (!$DB->fieldExists($table_fields, "readonly")) {
            $migration->addField($table_fields, "readonly", "tinyint DEFAULT 0");
            $migration->migrationOneTable($table_fields);
        }

        if (!$DB->fieldExists($table_fields, "hidden")) {
            $migration->addField($table_fields, "hidden", "tinyint DEFAULT 0");
            $migration->migrationOneTable($table_fields);
        }

        // Schema inspection through the connection helper rather than a concatenated
        // SHOW COLUMNS, and the row rewrite through the query builder: fields_link may
        // hold any value the JSON import wrote, so building the UPDATE by string
        // concatenation let a single quote break the statement or widen its WHERE.
        if ($DB->fieldExists($table_fields, 'fields_link')) {
            $fieldsclass           = new Field();
            $fields                = $fieldsclass->find();
            $transient_metademands = [];

            foreach ($fields as $field) {
                $fields_link                                        = [$field['fields_link']];
                $transient_metademands[$field['id']]['fields_link'] = json_encode($fields_link);
                $transient_metademands[$field['id']]['fields_id']   = $field['id'];
            }
            $migration->changeField($table_fields, 'fields_link', 'fields_link', "VARCHAR(255) NOT NULL DEFAULT '[]'");
            $migration->migrationOneTable($table_fields);

            foreach ($transient_metademands as $transient_metademand) {
                $DB->update(
                    $table_fields,
                    ['fields_link' => $transient_metademand['fields_link']],
                    ['id' => (int) $transient_metademand['fields_id']],
                );
            }
        }
        //Migrate existing metademands status for mini-dashboards
        Ticket_Metademand::migrateAllRunningAndToBeClosedMetademands();
        Ticket_Metademand::migrateAllClosedMetademands();

        // Child blocks lost by version 3.6.15 (issue #367)
        self::resetFlatChildsBlocks($migration);
    }
    public static function migrateFieldsOptions($migration)
    {
        global $DB;

        $table_fields = "glpi_plugin_metademands_fields";

        $input = [];
        $field = new Field();
        $fields = $field->find();
        foreach ($fields as $f) {

            if ($f["plugin_metademands_metademands_id"] > 0) {

                $fieldopt = new FieldOption();
                $input["plugin_metademands_fields_id"] = $f["id"];
                $input["parent_field_id"] = $f['parent_field_id'];

                $check_values = FieldParameter::_unserialize($f['check_value']);
                if (is_array($check_values)) {
                    foreach ($check_values as $k => $check_value) {

                        if ((
                            $f["type"] == 'date'
                                || $f["type"] == 'datetime'
                                || $f["type"] == 'date_interval'
                                || $f["type"] == 'datetime_interval'
                        ) && $check_value == 1) {
                            $field->update(["id" => $f["id"], "use_future_date" => 1]);
                        }

                        if ($f["type"] != 'date'
                            && $f["type"] != 'datetime'
                            && $f["type"] != 'date_interval'
                            && $f["type"] != 'datetime_interval') {


                            $input["check_value"] = $check_value;

                            $plugin_metademands_tasks_id = FieldParameter::_unserialize($f['plugin_metademands_tasks_id']);

                            if (is_array($plugin_metademands_tasks_id)) {
                                if (isset($plugin_metademands_tasks_id[$check_value])) {
                                    $input["plugin_metademands_tasks_id"] = $plugin_metademands_tasks_id[$check_value];
                                } else {
                                    if (isset($plugin_metademands_tasks_id[0])) {
                                        $input["plugin_metademands_tasks_id"] = $plugin_metademands_tasks_id[0];
                                    } else {
                                        $input["plugin_metademands_tasks_id"] = 0;
                                    }
                                }
                            } else {
                                $input["plugin_metademands_tasks_id"] = $plugin_metademands_tasks_id;
                            }

                            $users_id_validate = FieldParameter::_unserialize($f['users_id_validate']);
                            if (is_array($users_id_validate)) {
                                if (isset($users_id_validate[$check_value])) {
                                    $input["users_id_validate"] = $users_id_validate[$check_value];
                                } else {
                                    if (isset($users_id_validate[0])) {
                                        $input["users_id_validate"] = $users_id_validate[0];
                                    } else {
                                        $input["users_id_validate"] = 0;
                                    }
                                }
                            } else {
                                $input["users_id_validate"] = $users_id_validate;
                            }

                            $fields_link = FieldParameter::_unserialize($f['fields_link']);
                            if (is_array($fields_link)) {
                                if (isset($fields_link[$check_value])) {
                                    $input["fields_link"] = $fields_link[$check_value];
                                } else {
                                    if (isset($fields_link[0])) {
                                        $input["fields_link"] = $fields_link[0];
                                    } else {
                                        $input["fields_link"] = 0;
                                    }
                                }
                            } else {
                                $input["fields_link"] = $fields_link;
                            }

                            $hidden_link = FieldParameter::_unserialize($f['hidden_link']);
                            if (is_array($hidden_link)) {
                                if (isset($hidden_link[$check_value])) {
                                    $input["hidden_link"] = $hidden_link[$check_value];
                                } else {
                                    if (isset($hidden_link[0])) {
                                        $input["hidden_link"] = $hidden_link[0];
                                    } else {
                                        $input["hidden_link"] = 0;
                                    }
                                }
                            } else {
                                $input["hidden_link"] = $hidden_link;
                            }

                            $hidden_block = FieldParameter::_unserialize($f['hidden_block']);
                            if (is_array($hidden_block)) {
                                if (isset($hidden_block[$check_value])) {
                                    $input["hidden_block"] = $hidden_block[$check_value];
                                } else {
                                    if (isset($hidden_block[0])) {
                                        $input["hidden_block"] = $hidden_block[0];
                                    } else {
                                        $input["hidden_block"] = 0;
                                    }
                                }
                            } else {
                                $input["hidden_block"] = $hidden_block;
                            }


                            $childs_blocks = json_decode($f['childs_blocks'], true);

                            if (is_array($childs_blocks)) {
                                if (isset($childs_blocks[$check_value])) {
                                    $input["childs_blocks"] = json_encode($childs_blocks[$check_value]);
                                } else {
                                    $input["childs_blocks"] = json_encode([]);
                                }
                            } else {
                                $input["childs_blocks"] = json_encode($childs_blocks);
                            }


                            $checkbox_value = FieldParameter::_unserialize($f['checkbox_value']);
                            if (is_array($checkbox_value)) {
                                if (isset($checkbox_value[$check_value])) {
                                    $input["checkbox_value"] = $checkbox_value[$check_value];
                                } else {
                                    if (isset($checkbox_value[0])) {
                                        $input["checkbox_value"] = $checkbox_value[0];
                                    } else {
                                        $input["checkbox_value"] = 0;
                                    }
                                }
                            } else {
                                $input["checkbox_value"] = $checkbox_value;
                            }

                            $checkbox_id = FieldParameter::_unserialize($f['checkbox_id']);
                            if (is_array($checkbox_id)) {
                                if (isset($checkbox_id[$check_value])) {
                                    $input["checkbox_id"] = $checkbox_id[$check_value];
                                } else {
                                    if (isset($checkbox_id[0])) {
                                        $input["checkbox_id"] = $checkbox_id[0];
                                    } else {
                                        $input["checkbox_id"] = 0;
                                    }
                                }
                            } else {
                                $input["checkbox_id"] = $checkbox_id;
                            }

                            if (empty($input["check_value"])) {
                                $input["check_value"] = 0;
                            }
                            if ($input["check_value"] == -1) {
                                $input["check_value"] = 0;
                            }
                            if ($input["check_value"] == 'NOT_NULL') {
                                $input["check_value"] = 0;
                            }
                            if ($input["plugin_metademands_tasks_id"] == 'NULL') {
                                $input["plugin_metademands_tasks_id"] = 0;
                            }
                            if (empty($input["plugin_metademands_tasks_id"])) {
                                $input["plugin_metademands_tasks_id"] = 0;
                            }
                            if (empty($input["fields_link"])) {
                                $input["fields_link"] = 0;
                            }
                            if (empty($input["hidden_link"])) {
                                $input["hidden_link"] = 0;
                            }
                            if (empty($input["hidden_block"])) {
                                $input["hidden_block"] = 0;
                            }
                            if (empty($input["users_id_validate"])) {
                                $input["users_id_validate"] = 0;
                            }
                            if (empty($input["checkbox_value"])) {
                                $input["checkbox_value"] = 0;
                            }
                            if (empty($input["checkbox_id"])) {
                                $input["checkbox_id"] = 0;
                            }
                            if (empty($input["parent_field_id"])) {
                                $input["parent_field_id"] = 0;
                            }


                            $fieldopt->add($input);
                        }
                    }

                } else {

                    if ($f["type"] != 'date'
                        && $f["type"] != 'datetime'
                        && $f["type"] != 'date_interval'
                        && $f["type"] != 'datetime_interval') {
                        $input["check_value"] = $check_value = $f["check_value"];

                        $plugin_metademands_tasks_id = FieldParameter::_unserialize($f['plugin_metademands_tasks_id']);

                        if (is_array($plugin_metademands_tasks_id)) {
                            if (isset($plugin_metademands_tasks_id[$check_value])) {
                                $input["plugin_metademands_tasks_id"] = $plugin_metademands_tasks_id[$check_value];
                            } else {
                                if (isset($plugin_metademands_tasks_id[0])) {
                                    $input["plugin_metademands_tasks_id"] = $plugin_metademands_tasks_id[0];
                                } else {
                                    $input["plugin_metademands_tasks_id"] = 0;
                                }
                            }
                        } else {
                            $input["plugin_metademands_tasks_id"] = $plugin_metademands_tasks_id;
                        }

                        $users_id_validate = FieldParameter::_unserialize($f['users_id_validate']);
                        if (is_array($users_id_validate)) {
                            if (isset($users_id_validate[$check_value])) {
                                $input["users_id_validate"] = $users_id_validate[$check_value];
                            } else {
                                if (isset($users_id_validate[0])) {
                                    $input["users_id_validate"] = $users_id_validate[0];
                                } else {
                                    $input["users_id_validate"] = 0;
                                }
                            }
                        } else {
                            $input["users_id_validate"] = $users_id_validate;
                        }

                        $fields_link = FieldParameter::_unserialize($f['fields_link']);
                        if (is_array($fields_link)) {
                            if (isset($fields_link[$check_value])) {
                                $input["fields_link"] = $fields_link[$check_value];
                            } else {
                                if (isset($fields_link[0])) {
                                    $input["fields_link"] = $fields_link[0];
                                } else {
                                    $input["fields_link"] = 0;
                                }
                            }
                        } else {
                            $input["fields_link"] = $fields_link;
                        }

                        $hidden_link = FieldParameter::_unserialize($f['hidden_link']);
                        if (is_array($hidden_link)) {
                            if (isset($hidden_link[$check_value])) {
                                $input["hidden_link"] = $hidden_link[$check_value];
                            } else {
                                if (isset($hidden_link[0])) {
                                    $input["hidden_link"] = $hidden_link[0];
                                } else {
                                    $input["hidden_link"] = 0;
                                }
                            }
                        } else {
                            $input["hidden_link"] = $hidden_link;
                        }

                        $hidden_block = FieldParameter::_unserialize($f['hidden_block']);
                        if (is_array($hidden_block)) {
                            if (isset($hidden_block[$check_value])) {
                                $input["hidden_block"] = $hidden_block[$check_value];
                            } else {
                                if (isset($hidden_block[0])) {
                                    $input["hidden_block"] = $hidden_block[0];
                                } else {
                                    $input["hidden_block"] = 0;
                                }
                            }
                        } else {
                            $input["hidden_block"] = $hidden_block;
                        }


                        $childs_blocks = json_decode($f['childs_blocks'], true);

                        if (is_array($childs_blocks)) {
                            if (isset($childs_blocks[$check_value])) {
                                $input["childs_blocks"] = json_encode($childs_blocks[$check_value]);
                            } else {
                                $input["childs_blocks"] = json_encode([]);
                            }
                        } else {
                            $input["childs_blocks"] = json_encode($childs_blocks);
                        }


                        $checkbox_value = FieldParameter::_unserialize($f['checkbox_value']);
                        if (is_array($checkbox_value)) {
                            if (isset($checkbox_value[$check_value])) {
                                $input["checkbox_value"] = $checkbox_value[$check_value];
                            } else {
                                if (isset($checkbox_value[0])) {
                                    $input["checkbox_value"] = $checkbox_value[0];
                                } else {
                                    $input["checkbox_value"] = 0;
                                }
                            }
                        } else {
                            $input["checkbox_value"] = $checkbox_value;
                        }

                        $checkbox_id = FieldParameter::_unserialize($f['checkbox_id']);
                        if (is_array($checkbox_id)) {
                            if (isset($checkbox_id[$check_value])) {
                                $input["checkbox_id"] = $checkbox_id[$check_value];
                            } else {
                                if (isset($checkbox_id[0])) {
                                    $input["checkbox_id"] = $checkbox_id[0];
                                } else {
                                    $input["checkbox_id"] = 0;
                                }
                            }
                        } else {
                            $input["checkbox_id"] = $checkbox_id;
                        }

                        if (empty($input["check_value"])) {
                            $input["check_value"] = 0;
                        }
                        if ($input["check_value"] == -1) {
                            $input["check_value"] = 0;
                        }
                        if ($input["check_value"] == 'NOT_NULL') {
                            $input["check_value"] = 0;
                        }
                        if ($input["plugin_metademands_tasks_id"] == 'NULL') {
                            $input["plugin_metademands_tasks_id"] = 0;
                        }
                        if (empty($input["plugin_metademands_tasks_id"])) {
                            $input["plugin_metademands_tasks_id"] = 0;
                        }
                        if (empty($input["fields_link"])) {
                            $input["fields_link"] = 0;
                        }
                        if (empty($input["hidden_link"])) {
                            $input["hidden_link"] = 0;
                        }
                        if (empty($input["hidden_block"])) {
                            $input["hidden_block"] = 0;
                        }
                        if (empty($input["users_id_validate"])) {
                            $input["users_id_validate"] = 0;
                        }
                        if (empty($input["checkbox_value"])) {
                            $input["checkbox_value"] = 0;
                        }
                        if (empty($input["checkbox_id"])) {
                            $input["checkbox_id"] = 0;
                        }
                        if (empty($input["parent_field_id"])) {
                            $input["parent_field_id"] = 0;
                        }

                        $fieldopt->add($input);
                    }
                }
            }
        }

        //delete empty options
        $fieldopt = new FieldOption();
        $fieldemptyopts = $fieldopt->find(["plugin_metademands_tasks_id" => 0,
            "fields_link" => 0,
            "hidden_link" => 0,
            "hidden_block" => 0,
            "childs_blocks" => "[]",
            "checkbox_value" => 0,
            "checkbox_id" => 0]);
        foreach ($fieldemptyopts as $opt) {
            $fieldopt->delete(["id" => $opt["id"]], 1);
        }

        // Child blocks stored as an empty JSON string ("") become an empty JSON list. The
        // criterion used to be '\"\"' -- backslashes included -- which matched no row.
        $DB->update(
            "glpi_plugin_metademands_fieldoptions",
            ['childs_blocks' => '[]'],
            ['childs_blocks' => '""'],
        );

        $migration->dropField($table_fields, "check_value");
        $migration->migrationOneTable($table_fields);
        $migration->dropField($table_fields, "plugin_metademands_tasks_id");
        $migration->migrationOneTable($table_fields);
        $migration->dropField($table_fields, "fields_link");
        $migration->migrationOneTable($table_fields);
        $migration->dropField($table_fields, "hidden_link");
        $migration->migrationOneTable($table_fields);
        $migration->dropField($table_fields, "hidden_block");
        $migration->migrationOneTable($table_fields);
        $migration->dropField($table_fields, "users_id_validate");
        $migration->migrationOneTable($table_fields);
        $migration->dropField($table_fields, "childs_blocks");
        $migration->migrationOneTable($table_fields);
        $migration->dropField($table_fields, "parent_field_id");
        $migration->migrationOneTable($table_fields);
        $migration->dropField($table_fields, "checkbox_value");
        $migration->migrationOneTable($table_fields);
        $migration->dropField($table_fields, "checkbox_id");
        $migration->migrationOneTable($table_fields);
    }
}
