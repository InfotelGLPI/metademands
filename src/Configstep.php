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
use Glpi\Application\View\TemplateRenderer;
use Html;
use Migration;
use Session;
use CommonGLPI;
use Toolbox;

/**
 * Configstep Class
 *
 **/
class Configstep extends CommonDBTM
{
    public static string $rightname = 'plugin_metademands';

    public static $itemtype = Metademand::class;
    public static $items_id = 'plugin_metademands_metademands_id';

    public const BOTH_INTERFACE = 0;
    public const ONLY_HELPDESK_INTERFACE = 1;
    public const ONLY_CENTRAL_INTERFACE = 2;

    public static $disableAutoEntityForwarding   = true;

    /**
     * @param int $nb
     *
     * @return string
     */
    public static function getTypeName($nb = 0)
    {
        return __('Step by step settings', 'metademands');
    }

    public static function getIcon()
    {
        return "ti ti-adjustments-pause";
    }

    public static function canView(): bool
    {
        return Session::haveRight(self::$rightname, UPDATE);
    }


    /**
     * @return bool
     */
    public static function canCreate(): bool
    {
        return Session::haveRightsOr(self::$rightname, [CREATE, UPDATE, DELETE]);
    }


    /**
     * Whitelist and cast the writable columns to prevent mass-assignment
     * from a raw $_POST passed by the controller.
     *
     * @param array $input
     *
     * @return array
     */
    private function normalizeInput(array $input): array
    {
        $int_fields = [
            'plugin_metademands_metademands_id',
            'see_blocks_as_tab',
            'link_user_block',
            'multiple_link_groups_blocks',
            'add_user_as_requester',
            'supervisor_validation',
            'step_by_step_interface',
            'change_step_by_step_option',
        ];

        $clean = [];
        foreach ($int_fields as $field) {
            if (array_key_exists($field, $input)) {
                $clean[$field] = (int) $input[$field];
            }
        }
        if (isset($input['id'])) {
            $clean['id'] = (int) $input['id'];
        }

        return $clean;
    }

    public function prepareInputForAdd($input)
    {
        $input = $this->normalizeInput($input);
        unset($input['id']);
        return $input;
    }

    public function prepareInputForUpdate($input)
    {
        return $this->normalizeInput($input);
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
                        `plugin_metademands_metademands_id` int {$default_key_sign} NOT NULL DEFAULT '0',
                        `see_blocks_as_tab`                 tinyint      NOT NULL DEFAULT '0',
                        `link_user_block`                   tinyint      NOT NULL DEFAULT '0',
                        `multiple_link_groups_blocks`       tinyint      NOT NULL DEFAULT '0',
                        `add_user_as_requester`             tinyint      NOT NULL DEFAULT '0',
                        `supervisor_validation`             tinyint      NOT NULL DEFAULT '0',
                        `step_by_step_interface`            tinyint      NOT NULL DEFAULT '0',
                        `change_step_by_step_option`        tinyint      NOT NULL DEFAULT '0',
                        PRIMARY KEY (`id`),
                        KEY `plugin_metademands_metademands_id` (`plugin_metademands_metademands_id`)
               ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC;";

            $DB->doQuery($query);
        }

        //version 3.3.8
        if (!$DB->fieldExists($table, "step_by_step_interface")) {
            $migration->addField($table, "step_by_step_interface", "tinyint NOT NULL DEFAULT '0'");
            $migration->migrationOneTable($table);
        }

        //version 3.3.23
        if (!$DB->fieldExists($table, "see_blocks_as_tab")) {
            $migration->addField($table, "see_blocks_as_tab", "tinyint NOT NULL DEFAULT '0'");
            $migration->migrationOneTable($table);
        }
        //version 3.3.24
        if (!$DB->fieldExists($table, "supervisor_validation")) {
            $migration->addField($table, "supervisor_validation", " tinyint NOT NULL DEFAULT '0'");
            $migration->migrationOneTable($table);
        }
        //version 3.5.5
        if (!$DB->fieldExists($table, "change_step_by_step_option")) {
            $migration->addField($table, "change_step_by_step_option", "tinyint NOT NULL DEFAULT '0'");
            $migration->migrationOneTable($table);
        }
    }

    public static function uninstall()
    {
        global $DB;

        $DB->dropTable(self::getTable(), true);
    }

    /**
     * The step by step settings of a meta-demand: its first row. A meta-demand is meant to
     * have one, yet duplicates happen (Wizard::constructForm() resets them when it renders):
     * getFromDBByCrit() throws on them, the settings are read here without failing.
     *
     * @param int $metademands_id
     *
     * @return array<string, mixed>|null null when the meta-demand has no settings row
     */
    public static function getRow(int $metademands_id): ?array
    {
        if ($metademands_id <= 0) {
            return null;
        }
        $rows = (new self())->find(['plugin_metademands_metademands_id' => $metademands_id], ['id ASC'], 1);
        $row = reset($rows);

        return is_array($row) ? $row : null;
    }

    /**
     * Whether the meta-demand is filled step by step, the one definition shared by the
     * wizard and the server checks of the steps. Otherwise it is a plain form, sent at once.
     *
     * - never in the preview, nor when the step by step mode of the meta-demand is off;
     * - a request already started (the step form the current user holds, see
     *   Stepform::getHeldStepform()) stays step by step whatever the interface: changing
     *   one's profile does not unlock the blocks the previous actors filled;
     * - otherwise its settings decide by the current interface: both, the simplified one
     *   (helpdesk) or the standard one (central). Without any settings row, a plain form,
     *   as the wizard has always rendered it.
     *
     * @param Metademand    $metademand
     * @param bool          $preview the "Preview" of the designers
     * @param Stepform|null $held    step form held by the current user, if any
     *
     * @return bool
     */
    public static function isStepByStepActive(Metademand $metademand, bool $preview = false, ?Stepform $held = null): bool
    {
        if ($preview || (int) ($metademand->fields['step_by_step_mode'] ?? 0) !== 1) {
            return false;
        }

        $metademands_id = (int) $metademand->getID();
        if ($held !== null
            && (int) $held->getID() > 0
            && (int) ($held->fields['plugin_metademands_metademands_id'] ?? 0) === $metademands_id) {
            return true;
        }

        $row = self::getRow($metademands_id);
        if ($row === null) {
            return false;
        }

        return match ((int) $row['step_by_step_interface']) {
            self::BOTH_INTERFACE          => true,
            self::ONLY_HELPDESK_INTERFACE => Session::getCurrentInterface() === 'helpdesk',
            self::ONLY_CENTRAL_INTERFACE  => Session::getCurrentInterface() === 'central',
            default                       => false,
        };
    }

    public static function getEnumInterface()
    {
        return [
            self::ONLY_CENTRAL_INTERFACE => __('Standard interface'),
            self::ONLY_HELPDESK_INTERFACE => __('Simplified interface'),
            self::BOTH_INTERFACE => __('Both', 'metademands'),
        ];
    }


    /**
     * @param \CommonGLPI $item
     * @param int         $withtemplate
     *
     * @return array|string
     * @see CommonGLPI::getTabNameForItem()
     */
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        switch ($item->getType()) {
            case Metademand::getType():
                if ($item->fields['step_by_step_mode'] == 1) {
                    return self::createTabEntry(self::getTypeName());
                } else {
                    return false;
                }
                break;
        }
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        $field = new self();

        if ($item->getType() == Metademand::class) {
            $field->showForMetademand($item);
        }
        return true;
    }


    /**
     * @param $item
     *
     * @return bool
     */
    public function showForMetademand($item)
    {

        if (!$this->canView()) {
            return false;
        }
        if (!$this->canCreate()) {
            return false;
        }
        $userLink = 0;
        $supervisor_validation = 0;
        $multipleGroup = 0;
        $addasrequester = 0;
        $confStep = new self();
        if ($confStep->getFromDBByCrit(['plugin_metademands_metademands_id' => $item->fields['id']])) {
            $userLink = $confStep->fields['link_user_block'];
            $supervisor_validation = $confStep->fields['supervisor_validation'];
            $multipleGroup = $confStep->fields['multiple_link_groups_blocks'];
            $addasrequester = $confStep->fields['add_user_as_requester'];
            $blocksastab = $confStep->fields['see_blocks_as_tab'];
        }

        TemplateRenderer::getInstance()->display('@metademands/configstep.html.twig', [
            'action'          => Toolbox::getItemTypeFormURL(Configstep::class),
            'metademand_id'   => $item->fields['id'],
            'confstep_fields' => $confStep->fields,
            'enum_interface'  => self::getEnumInterface(),
        ]);
    }
}
