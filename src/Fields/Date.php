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
use Html;
use GlpiPlugin\Metademands\Field;

/**
 * Date Class
 *
 **/
class Date extends CommonDBTM
{
    /** Types of the fields a date field can be compared with (Datetime included) */
    public const COMPARABLE_TYPES = ['date', 'datetime'];

    public const DEFAULT_COMPARE_OPERATOR = '>=';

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
        return __('Date', 'metademands');
    }

    public static function showWizardField($data, $namefield, $value, $on_order)
    {
        $opt = [
            'value' => $value,
            'display' => false,
            'required' => (bool) $data['is_mandatory'],
            'size' => 40,
        ];

        $use_future_date = $data['use_future_date'];
        if (isset($use_future_date) && !empty($use_future_date)) {
            $opt['min'] = date("Y-m-d");
        }

        if (isset($data["use_date_now"]) && $data["use_date_now"] == true) {
            $date = date("Y-m-d");
            $addDays = $data['additional_number_day'];
            $value = date('Y-m-d', strtotime($date . " + $addDays days"));
            $opt['value'] = $value;
            $use_future_date = $data['use_future_date'];
            if (isset($use_future_date) && !empty($use_future_date)) {
                $opt['min'] = $value;
            }
        }

        echo TemplateRenderer::getInstance()->render(
            '@metademands/fields/field_span_widget.html.twig',
            [
                'widget_html' => Html::showDateField($namefield . "[" . $data['id'] . "]", $opt),
                'attributes'  => Date::getCompareAttributes($data),
            ],
        );
    }

    public static function showFieldCustomValues($params) {}

    /**
     * @return array<string, string> operator => label, the date of the field being the subject
     */
    public static function getCompareOperators(): array
    {
        return [
            '>=' => __('Later than or equal to', 'metademands'),
            '>'  => __('Later than', 'metademands'),
            '<=' => __('Earlier than or equal to', 'metademands'),
            '<'  => __('Earlier than', 'metademands'),
        ];
    }

    /**
     * The other date fields of a meta-demand, a date field can be compared with.
     *
     * @param int $metademands_id
     * @param int $fields_id field being compared, left out
     *
     * @return array<int, string> field id => name
     */
    public static function getCompareFieldChoices(int $metademands_id, int $fields_id): array
    {
        global $DB;

        $choices = [];
        if ($metademands_id <= 0) {
            return $choices;
        }
        foreach ($DB->request([
            'SELECT' => ['id', 'name'],
            'FROM'   => Field::getTable(),
            'WHERE'  => [
                'plugin_metademands_metademands_id' => $metademands_id,
                'type'                              => self::COMPARABLE_TYPES,
                'NOT'                               => ['id' => $fields_id],
            ],
            'ORDER'  => ['rank', 'order'],
        ]) as $row) {
            $name = trim((string) $row['name']);
            $choices[(int) $row['id']] = $name !== '' ? $name : sprintf('%s %d', __('ID'), $row['id']);
        }

        return $choices;
    }

    /**
     * Context of the comparison in the specific parameters of a date or date & hour field.
     *
     * @param array $params field parameters
     *
     * @return array<string, mixed>
     */
    public static function getCompareParameters(array $params): array
    {
        return [
            'compare_choices'        => [0 => \Dropdown::EMPTY_VALUE] + self::getCompareFieldChoices(
                (int) ($params['plugin_metademands_metademands_id'] ?? 0),
                (int) ($params['id'] ?? 0),
            ),
            'compare_operators'      => self::getCompareOperators(),
            'date_compare_fields_id' => (int) ($params['date_compare_fields_id'] ?? 0),
            'date_compare_operator'  => (string) ($params['date_compare_operator'] ?? self::DEFAULT_COMPARE_OPERATOR),
        ];
    }

    /**
     * Attributes of the widget read by public/scripts/date_constraints.js.
     *
     * @param array $data field data
     *
     * @return array<string, string>
     */
    public static function getCompareAttributes(array $data): array
    {
        $reference_id = (int) ($data['date_compare_fields_id'] ?? 0);
        if ($reference_id <= 0) {
            return [];
        }

        return [
            'data-md-date-compare-field'    => (string) $reference_id,
            'data-md-date-compare-operator' => (string) ($data['date_compare_operator'] ?? self::DEFAULT_COMPARE_OPERATOR),
        ];
    }

    /**
     * Whether a date respects its comparison with another one. Nothing to compare while one of
     * them is empty; a date without hour is compared with the day of the other one.
     *
     * @param mixed  $date      date of the field
     * @param mixed  $reference date it is compared with
     * @param string $operator  one of getCompareOperators()
     *
     * @return bool
     */
    public static function isCompareOk($date, $reference, string $operator): bool
    {
        if (!is_string($date) || !is_string($reference)
            || in_array($date, ['', 'NULL'], true) || in_array($reference, ['', 'NULL'], true)) {
            return true;
        }
        if (strlen($date) <= 10 || strlen($reference) <= 10) {
            $date      = substr($date, 0, 10);
            $reference = substr($reference, 0, 10);
        }
        $date_time      = strtotime($date);
        $reference_time = strtotime($reference);
        if ($date_time === false || $reference_time === false) {
            return true;
        }

        return match ($operator) {
            '>'     => $date_time > $reference_time,
            '<='    => $date_time <= $reference_time,
            '<'     => $date_time < $reference_time,
            default => $date_time >= $reference_time,
        };
    }

    /**
     * @param string $operator        one of getCompareOperators()
     * @param string $label           name of the field
     * @param string $reference_label name of the field it is compared with
     *
     * @return string the error of a date not respecting its comparison
     */
    public static function getCompareMessage(string $operator, string $label, string $reference_label): string
    {
        $message = match ($operator) {
            '>'     => __('%1$s must be later than %2$s', 'metademands'),
            '<='    => __('%1$s cannot be later than %2$s', 'metademands'),
            '<'     => __('%1$s must be earlier than %2$s', 'metademands'),
            default => __('%1$s cannot be earlier than %2$s', 'metademands'),
        };

        return sprintf($message, $label, $reference_label);
    }

    /**
     * @param string $operator     one of getCompareOperators()
     * @param int    $reference_id field the date is compared with
     *
     * @return string the comparison, for the list of the fields ("Later than or equal to Departure")
     */
    public static function getCompareLabel(string $operator, int $reference_id): string
    {
        $reference = new Field();
        if (!$reference->getFromDB($reference_id)) {
            return '';
        }
        $operators = self::getCompareOperators();

        return sprintf(
            '%1$s %2$s',
            $operators[$operator] ?? $operators[self::DEFAULT_COMPARE_OPERATOR],
            trim((string) $reference->fields['name']) !== ''
                ? $reference->fields['name']
                : sprintf('%s %d', __('ID'), $reference_id),
        );
    }

    public static function showFieldParameters($params): string
    {
        return TemplateRenderer::getInstance()->render(
            '@metademands/fields/field_parameter_date.html.twig',
            [
                'used_by_child'         => $params['used_by_child'],
                'use_future_date'       => $params['use_future_date'],
                'use_date_now'          => $params['use_date_now'],
                'additional_number_day' => $params['additional_number_day'],
            ] + Date::getCompareParameters($params),
        );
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
            && ($fields['value'] === null || $fields['value'] === '' || $fields['value'] === 'NULL')) {
            $msg = $value['name'];
            $checkKo = 1;
        }

        return ['checkKo' => $checkKo, 'msg' => $msg];
    }

    public static function fieldsMandatoryScript($data) {}

    public static function fieldsHiddenScript($data) {}

    public static function blocksHiddenScript($data) {}

    public static function getFieldValue($field)
    {
        return Html::convDate($field['value']);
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
        if ($field['value'] != 0) {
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
