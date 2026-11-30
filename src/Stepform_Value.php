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
use DBConnection;
use GlpiPlugin\Metademands\Fields\Signature;
use Migration;

/**
 * Class Stepform_Value
 */
class Stepform_Value extends CommonDBTM
{
    // Stored values of the plugin: no generic access (REST API, generic routes)
    use InternalStorageTrait;

    public static string $rightname = 'plugin_metademands';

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
                        `plugin_metademands_stepforms_id` int {$default_key_sign} NOT NULL           DEFAULT '0',
                        `plugin_metademands_fields_id`    int {$default_key_sign} NOT NULL           DEFAULT '0',
                        `value`                           text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                        `value2`                          text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                        PRIMARY KEY (`id`),
                        KEY `plugin_metademands_stepforms_id` (`plugin_metademands_stepforms_id`),
                        KEY `plugin_metademands_fields_id` (`plugin_metademands_fields_id`)
               ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC;";

            $DB->doQuery($query);
        }

        //version 3.3.0
        if (!isIndex($table, "plugin_metademands_stepforms_id")) {
            $migration->addKey($table, "plugin_metademands_stepforms_id");
        }
        if (!isIndex($table, "plugin_metademands_fields_id")) {
            $migration->addKey($table, "plugin_metademands_fields_id");
        }
        $migration->migrationOneTable($table);

    }

    public static function uninstall()
    {
        global $DB;

        $DB->dropTable(self::getTable(), true);
    }

    /**
     * @param $parent_fields
     * @param $values
     * @param $tickets_id
     */
    public static function setFormValues($metademands_id, $parent_fields, $values, $form_id)
    {
        $form_value = new self();

        if (count($parent_fields)) {
            foreach ($parent_fields as $fields_id => $field) {

                $fieldparameter            = new FieldParameter();
                if ($fieldparameter->getFromDBByCrit(['plugin_metademands_fields_id' => $fields_id])) {
                    unset($fieldparameter->fields['plugin_metademands_fields_id']);
                    unset($fieldparameter->fields['id']);

                    $params = $fieldparameter->fields;
                    $field = array_merge($field, $params);
                    if (isset($fieldparameter->fields['default'])) {
                        $field['default_values'] = FieldParameter::_unserialize($fieldparameter->fields['default']);
                    }

                    if (isset($fieldparameter->fields['custom'])) {
                        $field['custom_values'] = FieldParameter::_unserialize($fieldparameter->fields['custom']);
                    }
                }

                $allowed_customvalues_types = FieldCustomvalue::$allowed_customvalues_types;
                $allowed_customvalues_items = FieldCustomvalue::$allowed_customvalues_items;

                if (isset($field['type'])
                    && in_array($field['type'], $allowed_customvalues_types)
                    || in_array($field['item'], $allowed_customvalues_items)) {
                    $field_custom = new FieldCustomvalue();
                    if ($customs = $field_custom->find(["plugin_metademands_fields_id" => $fields_id], "rank")) {
                        if (count($customs) > 0) {
                            $field['custom_values'] = $customs;
                        }
                    }
                }

                $field['value'] = '';
                if (isset($values[$fields_id]) && !is_array($values[$fields_id])) {

                    if ($field['type'] == "textarea" && $field['use_richtext'] == 1
                        || $field['type'] == "upload"
                    ) {
                        $linked_docs = [];
                        if ($field['type'] == "upload"
                        ) {

                            $field['value'] = 'filename';

                        } elseif ($field['type'] == "textarea" && $field['use_richtext'] == 1) {

                            if (isset($_SESSION['plugin_metademands'][$metademands_id]['fields']['files']['_filename'])) {
                                $linked_docs['_filename'] = $_SESSION['plugin_metademands'][$metademands_id]['fields']['files']['_filename'];
                            }
                            if (isset($_SESSION['plugin_metademands'][$metademands_id]['fields']['files']['_prefix_filename'])) {
                                $linked_docs['_prefix_filename'] = $_SESSION['plugin_metademands'][$metademands_id]['fields']['files']['_prefix_filename'];
                            }
                            if (isset($_SESSION['plugin_metademands'][$metademands_id]['fields']['files']['_tag_filename'])) {
                                $linked_docs['_tag_filename'] = $_SESSION['plugin_metademands'][$metademands_id]['fields']['files']['_tag_filename'];
                            }

                            $fieldname = "field" . $fields_id;
                            $linked_docs[$fieldname] = $values[$fields_id];

                            $linked_docs = $form_value->addFiles(
                                $linked_docs,
                                [
                                    'force_update' => false,
                                    'content_field' => $fieldname,
                                    '_add_link' => false,
                                ],
                            );

                            $field['value'] = $linked_docs[$fieldname];
                        }

                    } else {
                        $field['value'] = $values[$fields_id];
                    }
                    $_SESSION['plugin_metademands'][$metademands_id]['fields'][$fields_id] = $field['value'];

                } elseif (isset($values[$fields_id]) && is_array($values[$fields_id])) {

                    $metafield = new Field();
                    if ($metafield->getFromDB($fields_id)) {
                        // A basket asking for quantities gets them as its value (Step::getForwarding()):
                        // never those the session holds, which its actor did not post for this step
                        $field['value'] = json_encode($values[$fields_id]);
                        $_SESSION['plugin_metademands'][$metademands_id]['fields'][$fields_id] = $values[$fields_id];
                    }
                }
                $field['value2'] = '';
                if (isset($values[$fields_id . "-2"]) && !is_array($values[$fields_id . "-2"])) {
                    $field['value2'] = $values[$fields_id . "-2"];
                    $_SESSION['plugin_metademands'][$metademands_id]['fields'][$fields_id . "-2"] = $field['value2'];
                } elseif (isset($values[$fields_id . "-2"]) && is_array($values[$fields_id . "-2"])) {
                    $field['value2'] = json_encode($values[$fields_id . "-2"]);
                    $_SESSION['plugin_metademands'][$metademands_id]['fields'][$fields_id . "-2"] = $field['value2'];
                }
                $form_value->add([
                    'value'                        => $field['value'],
                    'value2'                       => $field['value2'],
                    'plugin_metademands_stepforms_id' => $form_id,
                    'plugin_metademands_fields_id' => $fields_id]);
            }
        }
    }

    /**
     * The values a step form holds: the most recent row of each field wins. setFormValues()
     * appended one row per field and per forwarding, and a read without order left the
     * winner to chance. Decoded as they go in session (JSON lists of checkboxes, multiple
     * lists, baskets...); the "<id>-2" key (second value of the field) is set only when the
     * row carries one, so an empty value2 of a later row clears the previous one.
     *
     * @param int $stepforms_id
     *
     * @return array<int|string, mixed> values keyed by field id, and "<id>-2"
     */
    public static function getStoredValues(int $stepforms_id): array
    {
        $values = [];
        if ($stepforms_id <= 0) {
            return $values;
        }

        $rows = (new self())->find(['plugin_metademands_stepforms_id' => $stepforms_id], ['id ASC']);
        foreach ($rows as $row) {
            $fields_id = (int) $row['plugin_metademands_fields_id'];
            $values[$fields_id] = self::decodeStoredValue($row['value']);
            unset($values[$fields_id . '-2']);
            if (!empty($row['value2'])) {
                $values[$fields_id . '-2'] = self::decodeStoredValue($row['value2']);
            }
        }

        return $values;
    }

    /**
     * Write the values of a forwarding without piling them up: the rows of the purged fields
     * are deleted first, then the fields of $form are written once (setFormValues()).
     *
     * The caller purges the fields of the blocks the actor may fill (and those the step forms
     * stored for the whole form before), and writes the fields he filled only: the rows of the
     * blocks filled by the previous actors are never touched.
     *
     * @param int                              $metademands_id
     * @param list<int>                        $purge_ids    fields whose rows are deleted
     * @param array<int, array<string, mixed>> $form         fields to write, keyed by id
     * @param array<int|string, mixed>         $values       values keyed by field id, and "<id>-2"
     * @param int                              $stepforms_id
     *
     * @return void
     */
    public static function replaceFormValues(
        int $metademands_id,
        array $purge_ids,
        array $form,
        array $values,
        int $stepforms_id
    ): void {
        if ($stepforms_id <= 0) {
            return;
        }

        $purge_ids = array_values(array_unique(array_map('intval', $purge_ids)));
        if ($purge_ids !== []) {
            (new self())->deleteByCriteria([
                'plugin_metademands_stepforms_id' => $stepforms_id,
                'plugin_metademands_fields_id'    => $purge_ids,
            ]);
        }

        self::setFormValues($metademands_id, $form, $values, $stepforms_id);
    }

    /**
     * Put the values of a step form in the session of its meta-demand, as getStoredValues()
     * reads them: one value per field, the most recent.
     *
     * @param int|string $plugin_metademands_metademands_id
     * @param int|string $plugin_metademands_forms_id step form
     *
     * @return void
     */
    public static function loadFormValues($plugin_metademands_metademands_id, $plugin_metademands_forms_id)
    {
        $metademands_id = (int) $plugin_metademands_metademands_id;
        $stepforms_id   = (int) $plugin_metademands_forms_id;
        $stored         = self::getStoredValues($stepforms_id);

        $_SESSION['plugin_metademands'][$metademands_id]['plugin_metademands_stepforms_id'] = $stepforms_id;
        // A signature is the value of its own field: the "<id>-2" keys carry none
        Signature::registerLoadedValues(array_filter($stored, 'is_int', ARRAY_FILTER_USE_KEY));

        // A stored field replaces both values the session had for it: its "<id>-2" is only
        // put back when stored
        foreach (array_keys($stored) as $key) {
            if (is_int($key)) {
                unset(
                    $_SESSION['plugin_metademands'][$metademands_id]['fields'][$key],
                    $_SESSION['plugin_metademands'][$metademands_id]['fields'][$key . '-2'],
                );
            }
        }
        foreach ($stored as $key => $value) {
            $_SESSION['plugin_metademands'][$metademands_id]['fields'][$key] = $value;
        }
    }

    /**
     * A stored value as the session holds it: the JSON of a list decoded, anything else as is.
     *
     * @param string|null $value
     *
     * @return mixed
     */
    private static function decodeStoredValue(?string $value): mixed
    {
        if ($value === null) {
            return null;
        }

        return json_decode($value, true) ?? $value;
    }
}
