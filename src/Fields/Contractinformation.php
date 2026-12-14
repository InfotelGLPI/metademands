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
use GlpiPlugin\Manageentities\CustomerSummary;
use GlpiPlugin\Manageentities\Entity as ManageentitiesEntity;
use GlpiPlugin\Metademands\Field;
use Plugin;
use Session;

/**
 * Contract information of the customer
 *
 * Shows in the wizard the "Ongoing contract" and "Publisher subscription" badges of the
 * summary card the Manageentities plugin draws on the home page of the service catalog
 * (CustomerSummary::showContractBadges()). Display only: nothing is posted, nothing goes to the
 * PDF. The field shows nothing, and takes no room, unless the active entity is a customer
 * of Manageentities (an entity under the customers entity of its configuration, archived
 * customers left out) with an ongoing contract, and unless the user may see the contracts.
 */
class Contractinformation extends CommonDBTM
{
    public const TYPE = 'contractinformation';

    /**
     * Return the localized name of the current Type
     *
     * @param integer $nb Number of items
     *
     * @return string
     **/
    public static function getTypeName($nb = 0)
    {
        return __('Contract information', 'metademands');
    }

    /**
     * Is the Manageentities plugin there to give the contract information?
     */
    public static function isAvailable(): bool
    {
        return Plugin::isPluginActive('manageentities')
            && class_exists(CustomerSummary::class)
            && class_exists(ManageentitiesEntity::class);
    }

    /**
     * The customer whose contract information the wizard shows: the active entity, when it
     * is a customer of Manageentities the user may see, with an ongoing contract
     *
     * @return int|null the entity, null when nothing is to be shown
     */
    public static function getDisplayableEntity(): ?int
    {
        if (!self::isAvailable() || !isset($_SESSION['glpiactive_entity'])) {
            return null;
        }
        // Same right as the card of the service catalog (Manageentities\Servicecatalog::canUse())
        if (!Session::haveRight(ManageentitiesEntity::$rightname, READ)) {
            return null;
        }

        $entities_id = (int) $_SESSION['glpiactive_entity'];
        if (!array_key_exists($entities_id, ManageentitiesEntity::getSelectableClients())) {
            return null;
        }
        if (CustomerSummary::countOngoingContracts([$entities_id]) < 1) {
            return null;
        }

        return $entities_id;
    }

    public static function showWizardField($data, $namefield, $value, $on_order, $preview, $config_url)
    {
        if ($on_order) {
            return;
        }

        // Already judged by Field::displayFieldByType(), which leaves the field out when null
        $entities_id = array_key_exists('_contract_entities_id', $data)
            ? $data['_contract_entities_id']
            : self::getDisplayableEntity();
        if ($entities_id === null && !$preview) {
            return;
        }

        $name = '';
        if (($data['hide_title'] ?? 1) == 0) {
            $name = (string) (Field::displayField($data['id'], 'name') ?: $data['name']);
        }

        $placeholder = '';
        if ($entities_id === null) {
            // The designer sees where the card goes, and why it is not there
            $placeholder = self::isAvailable()
                ? __('The contract information of the customer is shown here when the active entity is a customer of Manageentities with an ongoing contract.', 'metademands')
                : __('The Manageentities plugin is not active: this field shows nothing.', 'metademands');
        }

        echo TemplateRenderer::getInstance()->render('@metademands/fields/field_display_contractinformation.html.twig', [
            'name'        => $name,
            'entities_id' => $entities_id,
            'placeholder' => $placeholder,
            'preview'     => (bool) $preview,
            'config_url'  => $config_url,
        ]);
    }

    public static function showFieldCustomValues($params) {}

    public static function showFieldParameters($params): string
    {
        return '';
    }

    public static function fieldsMandatoryScript($data) {}

    public static function fieldsHiddenScript($data) {}

    public static function blocksHiddenScript($data) {}

    public static function displayFieldItems(&$result, $formatAsTable, $title_style, $label, $field, $return_value, $lang, $is_order = false)
    {
        // Shows no block on its own, as an information (Information::displayFieldItems())
        $result[$field['rank']]['display'] ??= false;
        return $result;
    }
}
