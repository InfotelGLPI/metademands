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

namespace GlpiPlugin\Metademands\Fields;

use CommonDBTM;
use Glpi\Application\View\TemplateRenderer;
use Glpi\RichText\RichText;
use GlpiPlugin\Metademands\Condition;
use Html;
use GlpiPlugin\Metademands\Field;
use GlpiPlugin\Metademands\FieldOption;
use GlpiPlugin\Metademands\FieldParameter;
use GlpiPlugin\Metademands\MetademandTask;
use Search;
use User;

/**
 * Text Class
 *
 **/
class Text extends CommonDBTM
{
    /**
     * Return the localized name of the current Type
     * Should be overloaded in each new class
     *
     * @param integer $nb Number of items
     *
     * @return string
     **/
    public static function getTypeName($nb = 0)
    {
        return __('Text', 'metademands');
    }

    public static function showWizardField($data, $namefield, $value, $on_order)
    {
        if (empty($comment = Field::displayField($data['id'], 'comment'))) {
            $comment = $data['comment'];
        }

        $size = "35";
        if ($data['row_display'] == 1) {
            $size = "70";
        }
        $name = $namefield . "[" . $data['id'] . "]";
        $opt = [
            'id-field' => $name,
            'value' => $value,
            'placeholder' => ($comment !== null) ? RichText::getTextFromHtml($comment) : "",
            'size' => $size,
        ];
        if ($data['regex']) {
            $opt['pattern'] = $data['regex'];
            // Shown by the browser in its message when the answer has another format
            if (trim((string) ($data['regex_example'] ?? '')) !== '') {
                $opt['title'] = sprintf(__('Expected format: %s', 'metademands'), trim((string) $data['regex_example']));
            }
        }
        if ($data['is_mandatory'] == 1) {
            $opt['required'] = "required";
        }
        if (!empty($data['used_by_ticket']) && (int) ($data['link_to_user'] ?? 0) > 0) {
            // Prefilled from the linked "User" field by public/scripts/wizard_form.js
            // (initUserPrefill). Html::input() escapes the attributes.
            $opt['data-md-user-source'] = $namefield . "[" . $data['link_to_user'] . "]";
            // The User field offering the user: the route only reads a user that field may offer
            $opt['data-md-user-field']  = (int) $data['link_to_user'];
            $opt['data-md-user-key']    = $data['used_by_ticket'];
            $opt['data-md-user-url']    = PLUGIN_METADEMANDS_WEBDIR . '/ajax/uTextFieldUpdate.php';
        }

        TemplateRenderer::getInstance()->display(
            '@metademands/fields/field_input_widget.html.twig',
            ['input_html' => Html::input($name, $opt)],
        );
    }

    public static function showFieldCustomValues($params) {}

    public static function showFieldParameters($params): string
    {
        $arrayAvailable[0] = \Dropdown::EMPTY_VALUE;
        $field = new Field();
        $fields = $field->find([
            "plugin_metademands_metademands_id" => $params['plugin_metademands_metademands_id'],
            'type' => "dropdown_object",
            "item" => User::getType(),
        ]);
        foreach ($fields as $f) {
            $arrayAvailable[$f['id']] = $f['rank'] . " - " . urldecode(html_entity_decode($f['name']));
        }
        $show_user_info = $params['link_to_user'] > 0;
        $options = [];
        if ($show_user_info) {
            $options = [
                0  => \Dropdown::EMPTY_VALUE,
                6  => _n('Phone', 'Phones', 0),
                11 => __('Mobile phone'),
                22 => _x('infocom', 'Administrative number'),
            ];
        }

        // Answer used as title of the object to create, when a plugin grants its title to the
        // text fields (hook getGrantedFields()): createObjects() projects it as the other object
        // fields. Not with a linked user, where used_by_ticket is the user information to get.
        $title_options = [];
        $title_option  = self::getTitleSearchOption($params['object_to_create'] ?? '');
        if (!$show_user_info
            && $title_option > 0
            && in_array('name', FieldParameter::getGrantedFieldsFromPlugins($params), true)) {
            $title_options = [
                0             => \Dropdown::EMPTY_VALUE,
                $title_option => __('Title'),
            ];
        }

        return TemplateRenderer::getInstance()->render(
            '@metademands/fields/field_parameter_text.html.twig',
            [
                'link_to_user'      => $params['link_to_user'],
                'user_fields'       => $arrayAvailable,
                'show_user_info'    => $show_user_info,
                'used_by_ticket'    => $params['used_by_ticket'],
                'user_info_options' => $options,
                'title_options'     => $title_options,
                'regex'             => $params['regex'],
                'regex_example'     => (string) ($params['regex_example'] ?? ''),
                'regex_presets'     => FieldParameter::getRegexPresets(),
            ],
        );
    }

    /**
     * Search option of the title of an object, 0 when it has none
     */
    private static function getTitleSearchOption(string $itemtype): int
    {
        $item = getItemForItemtype($itemtype);
        if (!$item) {
            return 0;
        }
        foreach (Search::getOptions($itemtype) as $id => $option) {
            if (is_array($option)
                && ($option['table'] ?? '') === $item::getTable()
                && ($option['field'] ?? '') === 'name') {
                return (int) $id;
            }
        }
        return 0;
    }

    public static function getParamsValueToCheck($fieldoption, $item, $params)
    {
        ob_start();
        self::showValueToCheck($fieldoption, $params);
        $cell_content = ob_get_clean();

        // Value cell, included by the row template; its parameters are read by
        // public/scripts/fieldoption_valuetocheck.js from data-* attributes.
        $valuetocheck = [
            'option_id'       => $params['ID'],
            'with_check_type' => false,
            'with_tech_group' => false,
            'content'         => $cell_content,
        ];

        if ($params['check_value'] == '') {
            $params['check_value'] = 1;
        }

        $link_html = FieldOption::showLinkHtml($item->getID(), $params);

        echo TemplateRenderer::getInstance()->render(
            '@metademands/fields/field_params_value_to_check.html.twig',
            [
                'row_class'         => '',
                'label'             => __('If field empty', 'metademands'),
                'label_colspan'     => 2,
                'regex_html'        => '',
                'valuetocheck'      => $valuetocheck,
                'link_html'         => $link_html,
                'negation'          => FieldOption::getNegationContext($params),
            ],
        );
    }

    public static function showValueToCheck($item, $params)
    {
        $field = new FieldOption();
        $existing_options = $field->find(["plugin_metademands_fields_id" => $params["plugin_metademands_fields_id"]]);
        $already_used = [];
        $options[1] = __('No');
        //cannot use it
        //        $options[2] = __('Yes');
        \Dropdown::showFromArray("check_value", $options, ['value' => $params['check_value'], 'used' => $already_used]);
    }


    /**
     * @param array $value
     * @param array $fields
     * @return array
     */
    public static function checkMandatoryFields($value = [], $fields = [])
    {
        $msg = "";
        $checkKo = 0;
        // Check fields empty
        if ($value['is_mandatory']
            && ($fields['value'] === null || $fields['value'] === '')) {
            $msg = $value['name'];
            $checkKo = 1;
        }

        return ['checkKo' => $checkKo, 'msg' => $msg];
    }

    public static function isCheckValueOK($value, $check_value)
    {
        if (($check_value == 2 && $value != "")) {
            return false;
        } elseif ($check_value == 1 && $value == "") {
            return false;
        }
        return true;
    }

    public static function showParamsValueToCheck($params): string
    {
        $options[1] = __('No');
        $options[2] = __('Yes');
        return $options[$params['check_value']] ?? "";
    }

    public static function fieldsMandatoryScript($data)
    {
        // Value 1: mandatory when the field is filled, otherwise when it is empty
        $options = [
            'negate' => array_values(array_filter(array_keys($data['options'] ?? []), static fn($idc) => $idc != 1)),
        ];
        if (isset($data['value'])) {
            $options['restore'] = ['val' => (string) $data['value']];
            $options['current'] = [$data['value']];
        }
        FieldOption::displayMandatoryTrigger($data, ['name' => 'field[' . $data['id'] . ']', 'match' => 'prefix'], 'filled', $options);
    }

    public static function taskScript($data)
    {
        MetademandTask::displayTaskTrigger($data, ['name' => 'field[' . $data['id'] . ']', 'match' => 'prefix']);
    }

    public static function fieldsHiddenScript($data)
    {
        // Value 1: shown when the field is filled, otherwise when it is empty
        $options = [
            'negate' => array_values(array_filter(array_keys($data['options'] ?? []), static fn($idc) => $idc != 1)),
        ];
        if (isset($data['value'])) {
            $options['restore'] = ['val' => (string) $data['value']];
            $options['current'] = [$data['value']];
        }
        FieldOption::displayHiddenTrigger($data, ['name' => 'field[' . $data['id'] . ']', 'match' => 'prefix'], 'filled', $options);
    }

    /**
     * The block trigger of the field (FieldOption::displayBlockTrigger()) without the value kept in
     * session: what the wizard listens to and how it compares, which the server reads as well
     * (FieldOption::getBlockVisibility()). Value 1: blocks shown when the field is filled,
     * any other value: when it is empty.
     *
     * @param array<string, mixed> $data the field, with its options
     *
     * @return array{source: array<string, string>, mode: string, options: array<string, mixed>}|null
     */
    public static function getBlockTriggerConfig(array $data): ?array
    {
        return [
            'source'  => ['name' => 'field[' . $data['id'] . ']', 'match' => 'prefix'],
            'mode'    => 'filled',
            'options' => [
                'negate' => array_values(array_filter(array_keys($data['options'] ?? []), static fn($idc) => $idc != 1)),
            ],
        ];
    }

    public static function blocksHiddenScript($data)
    {
        $config  = self::getBlockTriggerConfig($data);
        $options = $config['options'];
        if (isset($data['value'])) {
            $options['restore'] = ['val' => (string) $data['value']];
        }
        FieldOption::displayBlockTrigger($data, $config['source'], $config['mode'], $options);
    }

    public static function checkConditions($data, $metaparams)
    {
        Condition::displayTrigger($data, $metaparams, ['name' => 'field[' . $data['id'] . ']', 'match' => 'prefix']);
    }

    public static function getFieldValue($field)
    {
        if ($field['value'] != 0) {
            $field['value'] = RichText::getSafeHtml($field['value']);
            $field['value'] = RichText::getTextFromHtml($field['value']);
        }
        return $field['value'];
    }

    public static function displayFieldItems(
        &$result,
        $formatAsTable,
        $title_style,
        $label,
        $field,
        $return_value,
        $lang,
        $is_order = false
    ) {
        $colspan = $is_order ? 6 : 1;
        $result[$field['rank']]['display'] = true;
        if ($field['value'] != "") {
            // Label and getFieldValue() are plain text: the template escapes both.
            $result[$field['rank']]['content'] .= Field::renderContentCells(
                (bool) $formatAsTable,
                (string) $title_style,
                [[
                    'label'   => (string) $label,
                    'value'   => (string) self::getFieldValue($field),
                    'colspan' => $colspan,
                ]],
            );
        }

        return $result;
    }

}
