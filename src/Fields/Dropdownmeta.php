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
use CommonITILObject;
use DbUtils;
use Glpi\Application\View\TemplateRenderer;
use Glpi\RichText\RichText;
use GlpiPlugin\Badges\Badge;
use GlpiPlugin\Metademands\Condition;
use GlpiPlugin\Metademands\Field;
use GlpiPlugin\Metademands\FieldCustomvalue;
use GlpiPlugin\Metademands\FieldOption;
use GlpiPlugin\Metademands\Metademand;
use GlpiPlugin\Metademands\MetademandTask;
use GlpiPlugin\Resources\Resource;
use Group_Item;
use Html;
use ITILCategory;
use Plugin;
use Session;
use Toolbox;
use User;

/**
 * Dropdownmeta Class
 *
 **/
class Dropdownmeta extends CommonDBTM
{
    public static $dropdown_meta_items = [
        '',
        'other',
        'ITILCategory_Metademands',
        'urgency',
        'impact',
        'priority',
        'mydevices',
    ];

    public const CLASSIC_DISPLAY = 0;
    public const ICON_DISPLAY = 1;

    public const BLOCK_DISPLAY = 2;

    /** Objects whose values are the levels of a ticket: list or block display, comment per level */
    public const LEVEL_ITEMS = ['urgency', 'impact', 'priority'];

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
        return __('Specific dropdown', 'metademands');
    }

    public static function showWizardField($data, $namefield, $value, $on_order, $itilcategories_id)
    {
        global $PLUGIN_HOOKS;

        $metademand = new Metademand();
        $metademand->getFromDB($data['plugin_metademands_metademands_id']);

        if (empty($comment = Field::displayField($data['id'], 'comment'))) {
            $comment = $data['comment'];
        }

        $field = "";
        // A block a previous actor of the step form filled (Wizard::displayBlockFields()): the value he
        // stored, never a default value nor the category of the request, as the server keeps it
        $step_locked = !empty($data['md_step_locked']);
        switch ($data['item']) {
            case 'other':
                if (!empty($data['custom_values'])) {
                    $custom_values = $data['custom_values'];

                    if ($data["display_type"] == self::BLOCK_DISPLAY) {
                        $field .= "<div class='row flex-row'>";
                    }

                    $default_value = "";
                    $choices = [];
                    $block_options = [];
                    if (count($custom_values) > 0) {
                        foreach ($custom_values as $key => $label) {
                            if (empty($name = Field::displayCustomvaluesField($data['id'], $key))) {
                                $name = $label['name'];
                            }

                            $choices[$label['id']] = $name;
                            if ($label['is_default'] == 1) {
                                $default_value = $label['id'];
                            }

                            if ($data["display_type"] == self::BLOCK_DISPLAY) {
                                $icon = $label['icon'];
                                if (empty($label['icon'])) {
                                    $icon = $data['icon'];
                                }
                                $has_icon = !empty($icon);

                                if (empty($name = Field::displayCustomvaluesField($data['id'], $key))) {
                                    $name = $label['name'];
                                }

                                $comment = "";
                                if (isset($label['comment']) && !empty($label['comment'])) {
                                    if (empty(
                                        $comment = Field::displayCustomvaluesField(
                                            $data['id'],
                                            $key,
                                            "comment",
                                        )
                                    )) {
                                        $comment = $label['comment'];
                                    }
                                }

                                $is_checked = false;
                                if (!$step_locked && empty($value) && isset($label['is_default']) && $on_order == false) {
                                    $is_checked = $label['is_default'] == 1;
                                }
                                if (isset($value) && $value == $key) {
                                    $is_checked = true;
                                }

                                // Label and icon are escaped by the template, the comment
                                // (stored rich text) is sanitized there.
                                $block_options[] = [
                                    'key'          => $key,
                                    'name'         => (string) $name,
                                    'has_icon'     => $has_icon,
                                    'icon'         => (string) $icon,
                                    'icon_is_fa'   => $has_icon && str_contains((string) $icon, 'fa-'),
                                    'comment'      => (string) $comment,
                                    'is_checked'   => $is_checked,
                                ];
                            }
                        }
                    }

                    $value = !empty($value) ? $value : ($step_locked ? '' : $default_value);

                    if ($data["display_type"] == self::BLOCK_DISPLAY) {
                        $field .= TemplateRenderer::getInstance()->render(
                            '@metademands/fields/field_dropdownmeta_block.html.twig',
                            [
                                'options'   => $block_options,
                                'namefield' => $namefield,
                                'id'        => $data['id'],
                                'is_required' => $data['is_mandatory'] == 1,
                            ],
                        );
                        $field .= "</div>";
                    }

                    if ($data["display_type"] == self::CLASSIC_DISPLAY) {
                        $field = "";
                        $field .= \Dropdown::showFromArray(
                            $namefield . "[" . $data['id'] . "]",
                            $choices,
                            [
                                'value' => $value,
                                'width' => '100%',
                                'display_emptychoice' => true,
                                'display' => false,
                                'required' => ($data['is_mandatory'] ? "required" : ""),
                            ],
                        );
                    }
                }
                break;

            case 'ITILCategory_Metademands':
                if ($on_order == false) {
                    $nameitil = 'field';
                } else {
                    $nameitil = 'basket';
                }
                $values = json_decode($metademand->fields['itilcategories_id']);
                //from Service Catalog
                if ($itilcategories_id > 0 && !$step_locked) {
                    $value = $itilcategories_id;
                }
                //                  if (!empty($values) && count($values) == 1) {
                //                     foreach ($values as $key => $val)
                //                        $itilcategories_id = $val;
                //                  }
                //                  if ($itilcategories_id > 0) {
                //                     // itilcat from service catalog
                //                     $itilCategory = new ITILCategory();
                //                     $itilCategory->getFromDB($itilcategories_id);
                //                     $field = "<span>" . $itilCategory->getField('name');
                //                     $field .= "<input type='hidden' name='" . $nameitil . "_type' value='" . $metademand->fields['type'] . "' >";
                //                     $field .= "<input type='hidden' name='" . $nameitil . "_plugin_servicecatalog_itilcategories_id' value='" . $itilcategories_id . "' >";
                //                     $field .= "<span>";
                //                  } else {
                $readonly = $data['readonly'];
                $hidden = $data['hidden'];
                if ($hidden == 1 && isset($_SESSION['glpiactiveprofile']['interface'])
                    && $_SESSION['glpiactiveprofile']['interface'] == 'central') {
                    $hidden = 0;
                }

                if ($data['readonly'] == 1 && isset($_SESSION['glpiactiveprofile']['interface'])
                    && $_SESSION['glpiactiveprofile']['interface'] == 'central') {
                    $readonly = 0;
                }
                $opt = [
                    'name' => $nameitil . "_plugin_servicecatalog_itilcategories_id",
                    'right' => 'all',
                    'value' => $value,
                    'condition' => [(new ITILCategory())::getTable() . ".id" => $values],
                    'display' => false,
                    'readonly' => $readonly ?? false,
                    'class' => 'form-select itilmeta',
                ];
                if ($data['is_mandatory'] == 1) {
                    $opt['specific_tags'] = ['required' => ($data['is_mandatory'] == 1 ? "required" : "")];
                }
                $field = "";
                if ($hidden == 0) {
                    $pass = true;
                    if (isset($PLUGIN_HOOKS['metademands'])) {
                        foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                            if (Plugin::isPluginActive($plug)) {
                                if ($field .= self::getPluginDropdownItilcategory($plug, $opt)) {
                                    $pass = false;
                                }
                            }
                        }
                    }
                    if ($pass) {
                        $field .= ITILCategory::dropdown($opt);
                    }

                    $field .= Html::hidden($nameitil . "_plugin_servicecatalog_itilcategories_id_key", ['value' => $data['id']]);
                }

                if ($readonly == 1 || $hidden == 1) {
                    $field .= Html::hidden($nameitil . "_plugin_servicecatalog_itilcategories_id", ['value' => $value]);
                }
                break;
            case 'mydevices':
                $field = "";

                if ($on_order == false) {
                    if (isset($data["display_type"])
                        && $data["display_type"] == self::ICON_DISPLAY) {
                        // My items
                        //TODO : used_by_ticket -> link with item's ticket
                        $field = "";
                        $default_values = $data['default_values'] ?? [];

                        $_POST['field'] = $namefield . "[" . $data['id'] . "]";
                        //                     $users_id = 0;
                        if ($data['link_to_user'] > 0) {
                            $fieldUser = new Field();
                            $fieldUser->getFromDBByCrit([
                                'id' => $data['link_to_user'],
                                'type' => "dropdown_object",
                                'item' => User::getType(),
                            ]);
                            //First load POST datas
                            if (!empty($fieldUser->fields)) {
                                $params = Field::getAllParamsFromField($fieldUser);
                                $_POST['users_id'] = ($params['default_use_id_requester'] == 0) ? 0 : Session::getLoginUserID();
                            } else {
                                $_POST['users_id'] = 0;
                            }
                            $_POST['display_type'] = $data['display_type'];
                            $_POST['id_fielduser'] = $data['link_to_user'];
                            $_POST['fields_id'] = $data['id'];
                            $_POST['limit'] = json_encode($default_values);
                            $_POST['metademands_id'] = $data['plugin_metademands_metademands_id'];

                            $selected_items_id = 0;
                            $selected_itemtype = "";

                            $users_id = $_POST['users_id'];
                            // The included endpoint prints the field: capture it and let the
                            // template own the input-group wrapper, which two distant `echo`
                            // used to open and close.
                            ob_start();

                            if (isset($value) && !empty($value)) {
                                $splitter = explode("_", $value);
                                if (count($splitter) == 2) {
                                    $selected_itemtype = $splitter[0];
                                    $selected_items_id = $splitter[1];
                                }
                            }
                            $_POST['selected_items_id'] = $selected_items_id;
                            $_POST['selected_itemtype'] = $selected_itemtype;
                            $_POST['is_mandatory'] = $data['is_mandatory'] ?? 0;
                            include(PLUGIN_METADEMANDS_DIR . "/ajax/umydevicesUpdate.php");
                            $field .= TemplateRenderer::getInstance()->render(
                                '@metademands/fields/field_input_group.html.twig',
                                [
                                    'id'      => 'mydevices_user' . $data['link_to_user'] . $data['id'],
                                    'content' => ob_get_clean(),
                                ],
                            );

                            if ($data['is_mandatory']) {
                                $field .= TemplateRenderer::getInstance()->render(
                                    '@metademands/fields/field_alert_elt.html.twig',
                                    [
                                        'message' => __('This field is mandatory, please select your equipment', 'metademands'),
                                    ],
                                );
                            }
                        } else {
                            $rand = mt_rand();

                            $p = [
                                'rand' => $rand,
                                'name' => $_POST["field"],
                                'value' => $data['value'] ?? 0,
                                'is_mandatory' => $data['is_mandatory'] ?? 0,
                                'users_id' => Session::getLoginUserID(),
                                'limit' => $default_values,
                                'required' => $data['is_mandatory'] ?? 0,
                            ];
                            $p['selected_itemtype'] = "";
                            $p['selected_items_id'] = 0;
                            if (isset($value) && !empty($value)) {
                                $splitter = explode("_", $value);
                                if (count($splitter) == 2) {
                                    $p['selected_itemtype'] = $splitter[0];
                                    $p['selected_items_id'] = $splitter[1];
                                }
                            }

                            $field .= self::getItemsForUser($p);
                        }
                    } else {
                        // My items
                        //TODO : used_by_ticket -> link with item's ticket
                        $field = "";
                        $default_values = $data['default_values'] ?? [];

                        $_POST['field'] = $namefield . "[" . $data['id'] . "]";
                        //                     $users_id = 0;
                        if ($data['link_to_user'] > 0) {
                            // The included endpoint prints the field: capture it and let the
                            // template own the input-group wrapper, which two distant `echo`
                            // used to open and close.
                            ob_start();
                            $fieldUser = new Field();
                            $fieldUser->getFromDBByCrit([
                                'id' => $data['link_to_user'],
                                'type' => "dropdown_object",
                                'item' => User::getType(),
                            ]);
                            //First load POST datas
                            if (!empty($fieldUser->fields)) {
                                $params = Field::getAllParamsFromField($fieldUser);
                                $_POST['users_id'] = ($params['default_use_id_requester'] == 0) ? 0 : Session::getLoginUserID();
                            } else {
                                $_POST['users_id'] = 0;
                            }
                            $_POST['display_type'] = $data['display_type'];
                            $_POST['id_fielduser'] = $data['link_to_user'];
                            $_POST['fields_id'] = $data['id'];
                            $_POST['is_mandatory'] = $data['is_mandatory'];
                            $_POST['limit'] = json_encode($default_values);
                            $_POST['metademands_id'] = $data['plugin_metademands_metademands_id'];
                            include(PLUGIN_METADEMANDS_DIR . "/ajax/umydevicesUpdate.php");
                            $field .= TemplateRenderer::getInstance()->render(
                                '@metademands/fields/field_input_group.html.twig',
                                [
                                    'id'      => 'mydevices_user' . $data['link_to_user'] . $data['id'],
                                    'content' => ob_get_clean(),
                                ],
                            );
                        } else {
                            $rand = mt_rand();
                            $p = [
                                'rand' => $rand,
                                'name' => $_POST["field"],
                                'value' => $data['value'] ?? 0,
                                'required' => $data['is_mandatory'] ?? 0,
                            ];
                            $field .= Field::dropdownMyDevices(
                                Session::getLoginUserID(),
                                $_SESSION['glpiactiveentities'],
                                0,
                                0,
                                $p,
                                $default_values,
                                false,
                            );
                        }
                    }
                } else {
                    $dbu = new DbUtils();
                    $itemtype = null;
                    $items_id = null;
                    $splitter = explode("_", $value);
                    if (count($splitter) == 2) {
                        $itemtype = $splitter[0];
                        $items_id = $splitter[1];
                    }
                    $field .= Html::hidden($namefield . "[" . $data['id'] . "]", ['value' => $value]);
                    // The itemtype half is carved out of a session value the requester controls, so
                    // it is validated before being resolved into a table name rather than trusted:
                    // only a real CommonDBTM may be read, and only at a positive row id.
                    if (is_a($itemtype, CommonDBTM::class, true) && (int) $items_id > 0) {
                        $field .= \Dropdown::getDropdownName(
                            $dbu->getTableForItemType($itemtype),
                            (int) $items_id,
                        );
                    }
                }

                break;
            case 'urgency':
            case 'impact':
            case 'priority':
                $field = self::getLevelFieldInput($data, $metademand, $namefield, $value, (int) $itilcategories_id);
                break;
            default:
                //example other plugin with metademand class
                $cond = [];
                $field = "";
                $opt = [
                    'value' => $value,
                    'entity' => $_SESSION['glpiactiveentities'],
                    'name' => $namefield . "[" . $data['id'] . "]",
                    //                          'readonly'  => true,
                    'condition' => $cond,
                    'display' => false,
                ];
                $dbu = new DbUtils();
                if ($dbu->getItemForItemtype($data["item"])) {
                    $container_class = new $data['item']();
                    $field .= $container_class::dropdown($opt);
                }

                break;
        }

        echo $field;
    }

    /**
     * Whether the object of a specific dropdown is a level of the ticket (urgency, impact or
     * priority): offered as a list or as blocks, each level with an optional comment.
     *
     * @param mixed $item
     *
     * @return bool
     */
    public static function isLevelItem($item): bool
    {
        return in_array($item, self::LEVEL_ITEMS, true);
    }

    /**
     * Levels a field offers, from the highest to the lowest, as the dropdowns of the core
     * do: the urgencies and impacts allowed by the configuration, the priorities 5 to 1.
     *
     * @param string $item urgency, impact or priority
     *
     * @return array<int, string> level => name
     */
    public static function getLevelChoices(string $item): array
    {
        global $CFG_GLPI;

        $mask = match ($item) {
            'urgency' => (int) ($CFG_GLPI['urgency_mask'] ?? 0),
            'impact'  => (int) ($CFG_GLPI['impact_mask'] ?? 0),
            default   => null,
        };

        $choices = [];
        for ($level = 5; $level >= 1; $level--) {
            // The medium level is always offered, as the core does
            if ($mask !== null && $level !== 3 && !($mask & (1 << $level))) {
                continue;
            }
            $choices[$level] = match ($item) {
                'urgency' => \Ticket::getUrgencyName($level),
                'impact'  => \Ticket::getImpactName($level),
                default   => \Ticket::getPriorityName($level),
            };
        }

        return $choices;
    }

    /**
     * Comments of the levels of a field (parameter level_comments), empty ones left out.
     *
     * @param mixed $raw JSON object level => comment, or its decoded array
     *
     * @return array<int, string>
     */
    public static function decodeLevelComments($raw): array
    {
        if (is_string($raw) && $raw !== '') {
            $raw = json_decode($raw, true);
        }
        if (!is_array($raw)) {
            return [];
        }

        $comments = [];
        foreach ($raw as $level => $comment) {
            $comment = trim((string) (is_scalar($comment) ? $comment : ''));
            if ((int) $level >= 1 && (int) $level <= 6 && $comment !== '') {
                $comments[(int) $level] = $comment;
            }
        }

        return $comments;
    }

    /**
     * The comments posted for the levels of a field, as stored in its parameters: only the
     * levels the field offers, as plain text, empty ones left out.
     *
     * @param string $item     urgency, impact or priority
     * @param mixed  $comments posted comment[level]
     *
     * @return string|null JSON object level => comment, null when there is none
     */
    public static function encodeLevelComments(string $item, $comments): ?string
    {
        if (!is_array($comments)) {
            return null;
        }

        $kept = [];
        foreach (array_keys(self::getLevelChoices($item)) as $level) {
            $comment = trim(strip_tags((string) (is_scalar($comments[$level] ?? null) ? $comments[$level] : '')));
            if ($comment !== '') {
                $kept[$level] = $comment;
            }
        }

        return $kept === [] ? null : json_encode($kept, JSON_UNESCAPED_UNICODE);
    }

    /**
     * The comments of the levels as stored, whatever wrote them (form, duplication, import):
     * a JSON object level => plain text, null when there is none.
     *
     * @param mixed $raw
     *
     * @return string|null
     */
    public static function normalizeLevelComments($raw): ?string
    {
        $comments = array_map(
            static fn(string $comment): string => trim(strip_tags($comment)),
            self::decodeLevelComments($raw),
        );
        $comments = array_filter($comments, static fn(string $comment): bool => $comment !== '');

        return $comments === [] ? null : json_encode($comments, JSON_UNESCAPED_UNICODE);
    }

    /**
     * Input of an urgency, impact or priority field: the dropdown of the core, or one block
     * per level with its comment (display type "Block display").
     *
     * @param array      $data              field, with its parameters
     * @param Metademand $metademand        its meta-demand
     * @param string     $namefield         field or basket
     * @param mixed      $value             value posted before for the field
     * @param int        $itilcategories_id category of the request
     *
     * @return string
     */
    private static function getLevelFieldInput(
        array $data,
        Metademand $metademand,
        string $namefield,
        $value,
        int $itilcategories_id
    ): string {
        $item = (string) $data['item'];
        $options = [];

        if ($itilcategories_id == 0) {
            $itilcategories_id_array = json_decode($metademand->fields['itilcategories_id'], true);
            if (is_array($itilcategories_id_array) && count($itilcategories_id_array) == 1) {
                foreach ($itilcategories_id_array as $arr) {
                    $itilcategories_id = (int) $arr;
                }
            }
        }

        // The value predefined by the ticket template of the category
        if ($itilcategories_id > 0) {
            $meta_tt = (new \Ticket())->getITILTemplateToUse(
                0,
                $metademand->fields['type'],
                $itilcategories_id,
                $metademand->fields['entities_id'],
            );
            if (isset($meta_tt->predefined[$item])) {
                $options['value'] = $meta_tt->predefined[$item];
                $session_value = $_SESSION['plugin_metademands'][$data['plugin_metademands_metademands_id']]['fields'][$data['id']] ?? null;
                if (is_array($session_value)) {
                    foreach ($session_value as $fieldSession) {
                        if ($fieldSession > 0) {
                            $options['value'] = $fieldSession;
                        }
                    }
                }
            }
        }

        // The default value of the field
        if (isset($data['default_values']) && is_array($data['default_values'])) {
            foreach ($data['default_values'] as $v) {
                $options['value'] = $v;
            }
        }

        $is_mandatory = isset($data['is_mandatory']) && $data['is_mandatory'] == 1;

        if (($data['display_type'] ?? self::CLASSIC_DISPLAY) == self::BLOCK_DISPLAY) {
            // A value posted before (previous step, draft) wins over the default one
            $selected = is_scalar($value) && (int) $value > 0 ? (int) $value : (int) ($options['value'] ?? 0);
            $comments = self::decodeLevelComments($data['level_comments'] ?? null);

            // Displayed as the block display of a radio button field: same cards, same icon
            // (the one of the field), same comment under the name
            $icon = (string) ($data['icon'] ?? '');
            $block_options = [];
            foreach (self::getLevelChoices($item) as $level => $name) {
                $comment = $comments[$level] ?? '';
                $block_options[] = [
                    'key'          => $level,
                    'name'         => (string) $name,
                    'is_checked'   => $level === $selected,
                    'has_comment'  => $comment !== '',
                    'comment_html' => $comment !== '' ? RichText::getSafeHtml($comment) : '',
                    'has_icon'     => $icon !== '',
                    'icon'         => $icon,
                    'icon_is_fa'   => str_contains($icon, 'fa-'),
                    'hide_blocks'  => [],
                ];
            }

            return TemplateRenderer::getInstance()->render('@metademands/fields/field_radio.html.twig', [
                'is_block'    => true,
                'is_required' => $is_mandatory,
                'inline'      => '',
                'namefield'   => $namefield,
                'id'          => $data['id'],
                'options'     => $block_options,
            ]);
        }

        $options['name'] = $namefield . "[" . $data['id'] . "]";
        $options['display'] = false;
        $options['required'] = $is_mandatory ? "required" : "";
        $options['display_emptychoice'] = true;

        return match ($item) {
            'urgency' => \Ticket::dropdownUrgency($options),
            'impact'  => \Ticket::dropdownImpact($options),
            default   => \Ticket::dropdownPriority($options),
        };
    }

    /**
     * Tiles of the devices a requester may pick: the ones they hold themselves,
     * then the ones their groups hold.
     *
     * @param array $values
     *
     * @return false|void
     */
    public static function getItemsForUser(
        $values
    ) {
        global $CFG_GLPI, $DB;

        if (!isset($values['users_id'])) {
            return false;
        }

        $users_id_requester = (int) $values['users_id'];

        $objects = $CFG_GLPI['assignable_types'];
        if (count($values['limit']) > 0) {
            $objects = $values['limit'];
        }
        $objects[] = 'Other';

        $device_items = [];
        $found = false;

        if ($users_id_requester > 0) {
            // The requester was reloaded once per item type by the legacy loop.
            $user = new User();
            $locations_id = 0;
            if ($user->getFromDB($users_id_requester)) {
                $locations_id = (int) $user->fields['locations_id'];
            }

            foreach ($objects as $itemtype) {
                if (!self::isSelectableDeviceType($itemtype)
                    || !($item = getItemForItemtype($itemtype))) {
                    continue;
                }

                $criteria = self::getOwnedDevicesCriteria($item, $itemtype, $users_id_requester, $locations_id);
                foreach ($DB->request($criteria) as $data) {
                    $found = true;
                    $device_items[] = self::buildDeviceRow(
                        $itemtype,
                        (int) $data['id'],
                        $values,
                        (string) $data[$item->getNameField()],
                        (string) $item->getTypeName(1),
                        (string) ($data['serial'] ?? ''),
                    );
                }
            }
        }

        $sections = [[
            'title' => __('My devices'),
            'separator' => false,
            'items' => $device_items,
            'empty_message' => $found ? '' : __('No equipment founded', 'metademands'),
        ]];

        if (Session::haveRight(\Profile::HELPDESK_RIGHT_SHOW_GROUP_HARDWARE, 1)) {
            $entity_restrict = (int) $_SESSION['glpiactive_entity'];
            $groups = self::getRequesterGroups($users_id_requester, $entity_restrict);

            if (count($groups) > 0) {
                $group_objects = $CFG_GLPI['linkgroup_types'];
                if (count($values['limit']) > 0) {
                    $group_objects = $values['limit'];
                }

                $group_items = [];
                foreach (self::getGroupDevices($group_objects, $groups, $entity_restrict) as $itemtype => $items_ids) {
                    if (!self::isSelectableDeviceType($itemtype)
                        || !in_array($itemtype, $group_objects)) {
                        continue;
                    }

                    foreach ($items_ids as $items_id) {
                        $group_items[] = self::buildDeviceRow($itemtype, (int) $items_id, $values);
                    }
                }

                // The legacy code opened the section as soon as a device had been
                // collected, even when the exclusion list emptied it right after.
                if (count($group_items) > 0) {
                    $sections[] = [
                        'title' => __('Devices own by my groups', 'metademands'),
                        'separator' => true,
                        'items' => $group_items,
                        'empty_message' => '',
                    ];
                }
            }
        }

        $alert = '';
        if (!$found) {
            $alert = 'off';
        } elseif (!empty($values['is_mandatory'])) {
            $alert = 'on';
        }

        TemplateRenderer::getInstance()->display('@metademands/fields/field_dropdownmeta_devices.html.twig', [
            'sections' => $sections,
            'alert' => $alert,
        ]);
    }

    /**
     * Item types the device picker refuses: the ones a ticket cannot be assigned to,
     * and the ones the tiles were never meant to list.
     *
     * @param string $itemtype
     *
     * @return bool
     */
    private static function isSelectableDeviceType($itemtype): bool
    {
        $excluded = [
            'Other',
            'Certificate',
            'Rack',
            'DatabaseInstance',
            'Simcard',
            'PluginSimcardSimcard',
            'PluginOrderOrder',
            'Domain',
            'Line',
            'PDU',
            Badge::class,
            Resource::class,
        ];

        return !in_array($itemtype, $excluded) && \Ticket::isPossibleToAssignType($itemtype);
    }

    /**
     * Criteria listing the devices the requester holds for one item type.
     *
     * @param \CommonDBTM $item
     * @param string      $itemtype
     * @param int         $users_id_requester
     * @param int         $locations_id       location of the requester, printers only
     *
     * @return array
     */
    private static function getOwnedDevicesCriteria($item, $itemtype, $users_id_requester, $locations_id): array
    {
        global $CFG_GLPI;

        $itemtable = getTableForItemType($itemtype);
        $where = [];

        // An appliance carries no holder: it is listed for the whole entity.
        if ($itemtype != 'Appliance') {
            $where['users_id'] = $users_id_requester;
        }

        $criteria = [
            'FROM' => $itemtable,
            'WHERE' => $where + getEntitiesRestrictCriteria(
                $itemtable,
                '',
                $_SESSION['glpiactive_entity'],
                $item->maybeRecursive(),
            ),
            'ORDER' => $item->getNameField(),
        ];

        if ($item->maybeDeleted()) {
            $criteria['WHERE']['is_deleted'] = 0;
        }
        if ($item->maybeTemplate()) {
            $criteria['WHERE']['is_template'] = 0;
        }
        if ($itemtype == 'Printer' && $locations_id > 0) {
            $criteria['WHERE']['locations_id'] = $locations_id;
        }
        if (in_array($itemtype, $CFG_GLPI['helpdesk_visible_types']) && $itemtype != 'Database') {
            $criteria['WHERE']['is_helpdesk_visible'] = 1;
        }

        return $criteria;
    }

    /**
     * Groups the requester belongs to, ancestors included.
     *
     * @param int $users_id_requester
     * @param int $entity_restrict
     *
     * @return array
     */
    private static function getRequesterGroups($users_id_requester, $entity_restrict): array
    {
        global $DB;

        $iterator = $DB->request([
            'SELECT' => ['glpi_groups_users.groups_id'],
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
                'glpi_groups_users.users_id' => $users_id_requester,
            ] + getEntitiesRestrictCriteria('glpi_groups', '', $entity_restrict, true),
        ]);

        $groups = [];
        foreach ($iterator as $data) {
            $ancestors = getAncestorsOf('glpi_groups', $data['groups_id']);
            $ancestors[$data['groups_id']] = $data['groups_id'];
            $groups = array_merge($groups, $ancestors);
        }

        return $groups;
    }

    /**
     * Devices held by the groups of the requester, indexed by item type.
     *
     * @param array $itemtypes
     * @param array $groups
     * @param int   $entity_restrict
     *
     * @return array
     */
    private static function getGroupDevices($itemtypes, $groups, $entity_restrict): array
    {
        global $DB;

        $devices = [];
        foreach ($itemtypes as $itemtype) {
            if (!($item = getItemForItemtype($itemtype))
                || !\Ticket::isPossibleToAssignType($itemtype)) {
                continue;
            }

            $itemtable = getTableForItemType($itemtype);
            $criteria = [
                'SELECT' => $itemtable . '.id',
                'FROM' => $itemtable,
                'LEFT JOIN' => [
                    'glpi_groups_items' => [
                        'ON' => [
                            'glpi_groups_items' => 'items_id',
                            $itemtable => 'id', [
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
                ] + getEntitiesRestrictCriteria($itemtable, '', $entity_restrict, $item->maybeRecursive()),
                'ORDER' => $item->getNameField(),
            ];

            if ($item->maybeDeleted()) {
                $criteria['WHERE']['is_deleted'] = 0;
            }
            if ($item->maybeTemplate()) {
                $criteria['WHERE']['is_template'] = 0;
            }

            foreach ($DB->request($criteria) as $data) {
                // The join repeats a device once per group it is linked to.
                $devices[$itemtype][$data['id']] = $data['id'];
            }
        }

        return $devices;
    }

    /**
     * One selection tile of the device picker.
     *
     * The two lists feed the same template: the personal one already read its row,
     * the group one only knows an id, so the name, the type name and the serial
     * number are taken from the loaded object when the caller passes nothing.
     *
     * @param string      $itemtype
     * @param int         $items_id
     * @param array       $values
     * @param string|null $name
     * @param string|null $typename
     * @param string|null $serial
     *
     * @return array
     */
    private static function buildDeviceRow(
        $itemtype,
        $items_id,
        $values,
        $name = null,
        $typename = null,
        $serial = null,
    ): array {
        $obj = getItemForItemtype($itemtype);
        $loaded = $obj !== false && $obj->getFromDB($items_id);

        if ($serial === null) {
            $serial = $loaded ? (string) ($obj->fields['serial'] ?? '') : '';
        }

        $comment = '';
        if ($serial !== '') {
            $comment = __('Serial number') . ' : ' . $serial;
        }

        return [
            'varname' => 'hardwareType_' . $itemtype . '_' . $items_id,
            'values_name' => (string) $values['name'],
            'value' => $itemtype . '_' . $items_id,
            'selected' => self::isDeviceSelected($itemtype, $items_id, $values),
            'picture_url' => self::getDevicePictureUrl($itemtype, $loaded ? $obj : null),
            'icon' => (string) self::getIconForType($itemtype),
            'name' => (string) ($name ?? ($loaded ? $obj->getName() : '')),
            'typename' => (string) ($typename ?? ($loaded ? $obj->getTypeName() : '')),
            'comment' => $comment,
        ];
    }

    /**
     * Whether the requester already picked that device.
     *
     * @param string $itemtype
     * @param int    $items_id
     * @param array  $values
     *
     * @return bool
     */
    private static function isDeviceSelected($itemtype, $items_id, $values): bool
    {
        if (isset($values['items_id']) && is_array($values['items_id'])) {
            foreach ($values['items_id'] as $selected_itemtype => $selected_items_id) {
                if ($selected_itemtype == $itemtype && in_array($items_id, $selected_items_id)) {
                    return true;
                }
            }
        }

        return ($values['selected_items_id'] ?? 0) == $items_id
            && ($values['selected_itemtype'] ?? '') == $itemtype;
    }

    /**
     * Illustration of a device: the picture of its model when it carries one, the
     * icon of its item type otherwise.
     *
     * @param string           $itemtype
     * @param \CommonDBTM|null $obj      the loaded device, null when it could not be read
     *
     * @return string
     */
    private static function getDevicePictureUrl($itemtype, $obj): string
    {
        $pictures = [];

        if ($obj !== null) {
            $model_field = strtolower(get_class($obj)) . 'models_id';
            if (!empty($obj->fields[$model_field])
                && ($item_model = getItemForItemtype($itemtype . 'Model'))
                && $item_model->getFromDB($obj->fields[$model_field])
                && $item_model->fields['pictures'] !== null) {
                $pictures = json_decode($item_model->fields['pictures'], true);
            }

            if ($itemtype == 'Appliance' && ($obj->fields['pictures'] ?? null) !== null) {
                $pictures = json_decode($obj->fields['pictures'], true);
            }
        }

        if (is_array($pictures) && count($pictures) > 0) {
            // The legacy loop rebuilt the tag on every picture: the last one won.
            return (string) Toolbox::getPictureUrl(end($pictures));
        }

        return '';
    }

    public static function getIconForType($type)
    {
        if (!empty($type)) {
            $item = new $type();
            return $item->getIcon();
        } else {
            return 'ti ti-exclamation-circle';
        }
    }

    public static function showFieldCustomValues($params)
    {
        global $CFG_GLPI;

        $display_comment = isset($params["display_type"]) && $params["display_type"] == self::BLOCK_DISPLAY;
        $context = FieldCustomvalue::getListContext($params, $display_comment, false, true);

        $item = $params['item'] ?? '';
        if (in_array($item, Field::$field_specificobjects)) {
            $default_values = is_array($params['default_values']) ? $params['default_values'] : [];
            if ($item == 'mydevices') {
                $device_types = [];
                foreach ($CFG_GLPI['assignable_types'] as $itemtype) {
                    if (!($obj = getItemForItemtype($itemtype))) {
                        continue;
                    }
                    if ($obj->canView()) {
                        $device_types[$itemtype] = $obj->getTypeName();
                    }
                }
                $context['specific'] = [
                    'default_values' => $default_values,
                    'device_types'   => $device_types,
                ];
            } else {
                // One comment per level, shown under the level in block display
                $comments = self::decodeLevelComments($params['level_comments'] ?? null);
                $levels = [];
                foreach (self::getLevelChoices($item) as $level => $name) {
                    $levels[] = [
                        'value'   => $level,
                        'name'    => $name,
                        'comment' => $comments[$level] ?? '',
                    ];
                }
                $context['specific'] = [
                    'dropdown'      => [
                        'urgency'  => 'Ticket::dropdownUrgency',
                        'impact'   => 'Ticket::dropdownImpact',
                        'priority' => 'Ticket::dropdownPriority',
                    ][$item],
                    'default_value' => count($default_values) > 0 ? end($default_values) : 0,
                    'levels'        => $levels,
                    'is_block'      => ($params['display_type'] ?? self::CLASSIC_DISPLAY) == self::BLOCK_DISPLAY,
                ];
            }
        }

        FieldCustomvalue::showList($context);
    }

    public static function showFieldParameters($params): string
    {
        $show_used_by_child = in_array($params["item"], ["urgency", "impact", "priority"]);

        // My devices: classic or icon display, linked to a user field
        $show_display_type = $params["item"] == "mydevices";
        $show_link_to_user = $show_display_type;

        $show_itil_options = $params["id"] > 0
            && $params['type'] == "dropdown_meta"
            && $params["item"] == "ITILCategory_Metademands";

        // Free values and ticket levels: classic or block display
        $show_other_display_type = $params["id"] > 0
            && $params['type'] == "dropdown_meta"
            && ($params["item"] == "other" || self::isLevelItem($params["item"]));

        $disp = [];
        $disp[self::CLASSIC_DISPLAY] = __("Classic display", "metademands");
        if ($show_display_type) {
            $disp[self::ICON_DISPLAY] = __("Icon display", "metademands");
        } elseif ($show_other_display_type) {
            $disp[self::BLOCK_DISPLAY] = __("Block display", "metademands");
        }

        $arrayAvailable = [];
        if ($show_link_to_user) {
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
        }

        return TemplateRenderer::getInstance()->render(
            '@metademands/fields/field_parameter_dropdownmeta.html.twig',
            [
                'show_used_by_child'      => $show_used_by_child,
                'used_by_child'           => $params['used_by_child'],
                'show_display_type'       => $show_display_type,
                'show_other_display_type' => $show_other_display_type,
                'display_type'            => $params['display_type'],
                'display_types'           => $disp,
                'show_link_to_user'       => $show_link_to_user,
                'link_to_user'            => $params['link_to_user'],
                'user_fields'             => $arrayAvailable,
                'show_itil_options'       => $show_itil_options,
                'readonly'                => $params['readonly'],
                'hidden'                  => $params['hidden'],
            ],
        );
    }

    public static function getParamsValueToCheck($fieldoption, $item, $params)
    {
        ob_start();
        FieldOption::showRegexDropdown($params['check_type_value'], $params['ID']);
        $regex_html = ob_get_clean();

        ob_start();
        switch ($params['check_type_value']) {
            case 1:
                self::showValueToCheck($fieldoption, $params);
                break;
            case 2:
                FieldOption::showRegexInput($params['check_value_regex']);
                break;
            default:
                echo '';
        }
        $cell_content = ob_get_clean();

        // Value cell, included by the row template; its parameters are read by
        // public/scripts/fieldoption_valuetocheck.js from data-* attributes.
        $valuetocheck = [
            'option_id'       => $params['ID'],
            'with_check_type' => true,
            'with_tech_group' => true,
            'content'         => $cell_content,
        ];

        $link_html = FieldOption::showLinkHtml($item->getID(), $params);

        echo TemplateRenderer::getInstance()->render(
            '@metademands/fields/field_params_value_to_check.html.twig',
            [
                'row_class'         => '',
                'label'             => __('Value to check', 'metademands'),
                'label_colspan'     => 1,
                'regex_html'        => $regex_html,
                'valuetocheck'      => $valuetocheck,
                'link_html'         => $link_html,
                'negation'          => FieldOption::getNegationContext($params),
            ],
        );
    }

    public static function showValueToCheck($item, $params)
    {
        global $PLUGIN_HOOKS;

        $field = new FieldOption();
        $existing_options = $field->find(["plugin_metademands_fields_id" => $params["plugin_metademands_fields_id"]]);
        $already_used = [];
        $name = "check_value";

        switch ($params["item"]) {
            case 'urgency':
                \Ticket::dropdownUrgency(["name" => $name,'value' => $params['check_value']]);

                break;
            case 'ITILCategory_Metademands':
                $metademand = new Metademand();
                $metademand->getFromDB($params["plugin_metademands_metademands_id"]);
                $values = json_decode($metademand->fields['itilcategories_id']);

                $opt = [
                    'name' => $name,
                    'right' => 'all',
                    'value' => $params['check_value'],
                    'condition' => [(new ITILCategory())::getTable() . ".id" => $values],
                    'display' => true,
                    'used' => $already_used,
                ];

                $pass = false;
                if (isset($PLUGIN_HOOKS['metademands'])) {
                    foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                        $new_drop = self::getPluginDropdownItilcategory($plug, $opt);
                        if (Plugin::isPluginActive($plug) && $new_drop != false) {
                            $field .= $new_drop;
                            $pass = true;
                        }
                    }
                }

                if (!$pass) {
                    ITILCategory::dropdown($opt);
                }

                break;
            default:
                $dbu = new DbUtils();
                if ($item = $dbu->getItemForItemtype($params["item"])
                    && $params['type'] != "dropdown_multiple") {
                    //               if ($params['value'] == 'group') {
                    //                  $name = "check_value";// TODO : HS POUR LES GROUPES CAR rajout un RAND dans le dropdownname
                    //               } else {
                    //               }
                    $params['item']::Dropdown([
                        "name" => $name,
                        "value" => $params['check_value'],
                        'used' => $already_used,
                    ]);
                } else {
                    if ($params["item"] != "other" && $params["type"] == "dropdown_multiple") {
                        $elements[-1] = __('Not null value', 'metademands');
                        if (is_array(json_decode($params['custom_values'], true))) {
                            $elements += json_decode($params['custom_values'], true);
                        }
                        foreach ($elements as $key => $val) {
                            if ($key != 0) {
                                $elements[$key] = $params["item"]::getFriendlyNameById($key);
                            }
                        }
                    } else {
                        $elements[-1] = __('Not null value', 'metademands');
                        foreach ($params['custom_values'] as $key => $val) {
                            $elements[$val['id']] = $val['name'];
                        }
                    }
                    \Dropdown::showFromArray(
                        "check_value",
                        $elements,
                        ['value' => $params['check_value'], 'used' => $already_used],
                    );
                }
                break;
        }
    }

    public static function showParamsValueToCheck($params): string
    {
        global $PLUGIN_HOOKS;

        $value = '';
        if ($params['check_value'] == -1 || $params['check_value'] == 0) {
            $value .= __('Not null value', 'metademands');
        } else {
            switch ($params["item"]) {
                case 'urgency':
                    $value .= CommonITILObject::getUrgencyName($params['check_value']);
                    break;
                case 'ITILCategory_Metademands':
                    $pass = false;
                    if (isset($PLUGIN_HOOKS['metademands'])) {
                        foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                            $new_drop = self::getPluginDropdownItilcategoryName($plug, $params['check_value']);
                            if (Plugin::isPluginActive($plug) && $new_drop != false) {
                                $value .= $new_drop;
                                $pass = true;
                            }
                        }
                    }

                    if (!$pass) {
                        $value .= \Dropdown::getDropdownName('glpi_itilcategories', $params['check_value']);
                    }

                    break;
                default:
                    $dbu = new DbUtils();
                    if ($item = $dbu->getItemForItemtype($params["item"])
                        && $params['type'] != "dropdown_multiple") {
                        $value .= \Dropdown::getDropdownName(getTableForItemType($params["item"]), $params['check_value']);
                    } else {
                        if ($params["item"] != "other" && $params["type"] == "dropdown_multiple") {
                            $elements = [];
                            if (is_array(json_decode($params['custom_values'], true))) {
                                $elements += json_decode($params['custom_values'], true);
                            }
                            foreach ($elements as $key => $val) {
                                if ($key != 0) {
                                    $elements[$key] = $params["item"]::getFriendlyNameById($key);
                                }
                            }
                            $value .= $elements[$params['check_value']];
                        } else {
                            $elements = [];
                            foreach ($params['custom_values'] as $key => $val) {
                                $elements[$val['id']] = $val['name'];
                            }
                            $value .= $elements[$params['check_value']] ?? "";
                        }
                    }
                    break;
            }
        }
        return $value;
    }

    public static function isCheckValueOK($value, $check_value)
    {
        if (($check_value == Field::$not_null || $check_value == 0) && empty($value)) {
            return false;
        } elseif ($check_value != $value
            && ($check_value != Field::$not_null && $check_value != 0)) {
            return false;
        }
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
            && ($fields['value'] === null || $fields['value'] === '' || $fields['value'] === 0)) {
            $msg = $value['name'];
            $checkKo = 1;
        }

        return ['checkKo' => $checkKo, 'msg' => $msg];
    }

    public static function fieldsMandatoryScript($data, $itilcategories_id = 0)
    {
        if ($itilcategories_id > 0 && $data['item'] == 'ITILCategory_Metademands') {
            $data['value'] = $itilcategories_id;
        }
        $name = 'field[' . $data['id'] . ']';
        if ($data['item'] == 'ITILCategory_Metademands') {
            $name = 'field_plugin_servicecatalog_itilcategories_id';
        }
        $options = ['any' => [0, -1]];
        if (isset($data['value']) && $data['value'] > 0) {
            $options['restore'] = ['val' => (string) $data['value']];
            $options['current'] = [$data['value']];
        }
        // The regex of the checked values was injected as a JS literal
        $options['regex_literal'] = true;
        FieldOption::displayMandatoryTrigger($data, ['name' => $name, 'match' => 'exact'], 'select', $options);
    }

    public static function taskScript($data, $itilcategories_id = 0)
    {
        if ($itilcategories_id > 0 && $data['item'] == "ITILCategory_Metademands") {
            $data['value'] = $itilcategories_id;
        }
        $name = 'field[' . $data['id'] . ']';
        if ($data['item'] == "ITILCategory_Metademands") {
            $name = 'field_plugin_servicecatalog_itilcategories_id';
        }
        $options = [
            'any'      => [0, -1],
            'defaults' => MetademandTask::getDefaultCustomValues($data['custom_values'] ?? []),
        ];
        if (isset($data['value']) && $data['value'] > 0) {
            $options['restore'] = ['val' => (string) $data['value']];
        }
        MetademandTask::displayTaskTrigger($data, ['name' => $name, 'match' => 'exact'], 'select', $options);
    }

    public static function fieldsHiddenScript($data, $itilcategories_id = 0)
    {
        if ($itilcategories_id > 0 && $data['item'] == 'ITILCategory_Metademands') {
            $data['value'] = $itilcategories_id;
        }
        $name = 'field[' . $data['id'] . ']';
        if ($data['item'] == 'ITILCategory_Metademands') {
            $name = 'field_plugin_servicecatalog_itilcategories_id';
        }
        // The value kept in session, otherwise the default one
        $value = isset($data['value']) && $data['value'] > 0 ? $data['value'] : null;
        if ($value === null && $data['display_type'] != self::BLOCK_DISPLAY) {
            foreach (is_array($data['custom_values'] ?? null) ? $data['custom_values'] : [] as $k => $custom_value) {
                if (($custom_value['is_default'] ?? 0) == 1) {
                    $value = $k;
                }
            }
            if (is_array($data['default_values'] ?? null) && count($data['default_values']) > 0) {
                $value = end($data['default_values']);
            }
        }
        // Value 0 (empty choice): shown when nothing is selected
        $options = ['any' => [0, -1], 'negate' => [0]];
        if (is_scalar($value)) {
            $options['restore'] = ['val' => (string) $value];
            $options['current'] = [$value];
        }
        FieldOption::displayHiddenTrigger($data, ['name' => $name, 'match' => 'exact'], 'select', $options);
    }

    /**
     * The block trigger of the field (FieldOption::displayBlockTrigger()) without the value kept in
     * session: what the wizard listens to and how it compares, which the server reads as well
     * (FieldOption::getBlockVisibility()). Values 0 and -1: any value. The category is posted
     * outside field[].
     *
     * @param array<string, mixed> $data the field, with its options
     *
     * @return array{source: array<string, string>, mode: string, options: array<string, mixed>}|null
     */
    public static function getBlockTriggerConfig(array $data): ?array
    {
        $name = ($data['item'] ?? '') == 'ITILCategory_Metademands'
            ? 'field_plugin_servicecatalog_itilcategories_id'
            : 'field[' . $data['id'] . ']';

        return [
            'source'  => ['name' => $name, 'match' => 'exact'],
            'mode'    => 'select',
            'options' => ['any' => [0, -1]],
        ];
    }

    public static function blocksHiddenScript($data, $itilcategories_id = 0)
    {
        if ($itilcategories_id > 0 && $data['item'] == 'ITILCategory_Metademands') {
            $data['value'] = $itilcategories_id;
        }
        $config = self::getBlockTriggerConfig($data);
        // The value kept in session, otherwise the default one
        $value = isset($data['value']) && $data['value'] > 0 ? $data['value'] : null;
        if ($value === null && $data['display_type'] != self::BLOCK_DISPLAY) {
            foreach (is_array($data['custom_values'] ?? null) ? $data['custom_values'] : [] as $k => $custom_value) {
                if (($custom_value['is_default'] ?? 0) == 1) {
                    $value = $k;
                }
            }
            if (is_array($data['default_values'] ?? null) && count($data['default_values']) > 0) {
                $value = end($data['default_values']);
            }
        }
        $options = $config['options'];
        if (is_scalar($value)) {
            $options['restore'] = ['val' => (string) $value];
        }
        FieldOption::displayBlockTrigger($data, $config['source'], $config['mode'], $options);
    }

    public static function checkConditions($data, $metaparams)
    {
        $name = 'field[' . $data['id'] . ']';
        if ($data['item'] == 'ITILCategory_Metademands') {
            $name = 'field_plugin_servicecatalog_itilcategories_id';
        }
        Condition::displayTrigger($data, $metaparams, ['name' => $name, 'match' => 'exact']);
    }

    public static function getFieldValue($field, $lang)
    {
        global $PLUGIN_HOOKS;

        $dbu = new DbUtils();
        if (!empty($field['custom_values'])
            && $field['item'] == 'other') {
            $custom_values = [];
            foreach ($field['custom_values'] as $val) {
                $translated = Field::displayField($field["id"], "custom" . $val['rank'], $lang);
                $custom_values[$val['id']] = $translated !== '' ? $translated : $val['name'];
            }
            return $custom_values[$field['value']] ?? "";
        } else {
            if ($field['value'] != 0) {
                switch ($field['item']) {
                    case 'ITILCategory_Metademands':
                        if (isset($PLUGIN_HOOKS['metademands'])) {
                            foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                                $new_drop = self::getPluginDropdownItilcategoryName($plug, $field['value']);
                                if (Plugin::isPluginActive($plug) && $new_drop != false) {
                                    return $new_drop;
                                }
                            }
                        }
                        return \Dropdown::getDropdownName(
                            $dbu->getTableForItemType('ITILCategory'),
                            $field['value'],
                        );
                    case 'mydevices':
                        $splitter = explode("_", $field['value']);
                        if (count($splitter) == 2) {
                            $itemtype = $splitter[0];
                            $items_id = $splitter[1];
                        }
                        if (isset($items_id)) {
                            return \Dropdown::getDropdownName(
                                $dbu->getTableForItemType($itemtype),
                                $items_id,
                            );
                        }
                        return "";
                    case 'urgency':
                        return \Ticket::getUrgencyName($field['value']);
                    case 'impact':
                        return \Ticket::getImpactName($field['value']);
                    case 'priority':
                        return \Ticket::getPriorityName($field['value']);
                    default:
                        return \Dropdown::getDropdownName(
                            $dbu->getTableForItemType($field['item']),
                            $field['value'],
                        );
                }
            }
        }
        return "";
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

        if (!empty($field['custom_values'])
            && $field['item'] == 'other' && $field['value'] > 0) {
            $custom_values[0] = \Dropdown::EMPTY_VALUE;
            foreach ($field['custom_values'] as $val) {
                $translated = Field::displayField($field["id"], "custom" . $val['rank'], $lang);
                $custom_values[$val['id']] = $translated !== '' ? $translated : $val['name'];
            }
            if (isset($custom_values[$field['value']])) {
                $result[$field['rank']]['content'] .= Field::renderContentCells(
                    (bool) $formatAsTable,
                    (string) $title_style,
                    [[
                        'label'   => (string) $label,
                        'value'   => (string) $custom_values[$field['value']],
                        'colspan' => $colspan,
                    ]],
                );
            }
        } else {
            if ($field['value'] != 0) {
                switch ($field['item']) {
                    case 'mydevices':
                        $splitter = explode("_", $field['value']);
                        $itemtype = count($splitter) == 2 ? $splitter[0] : null;
                        $items_id = count($splitter) == 2 ? $splitter[1] : null;
                        $result[$field['rank']]['content'] .= Field::renderContentCells(
                            (bool) $formatAsTable,
                            (string) $title_style,
                            [[
                                'label'   => (string) $label,
                                'value'   => $itemtype && $items_id ? (string) self::getFieldValue($field, $lang) : '',
                                'colspan' => $colspan,
                            ]],
                        );
                        break;
                    case 'priority':
                    case 'impact':
                    case 'urgency':
                        $result[$field['rank']]['content'] .= Field::renderContentCells(
                            (bool) $formatAsTable,
                            (string) $title_style,
                            [[
                                'label'   => (string) $label,
                                'value'   => (string) self::getFieldValue($field, $lang),
                                'colspan' => $colspan,
                            ]],
                        );
                        break;
                    default:
                        $hidden = $field['hidden'];
                        if ($hidden == 0) {
                            $result[$field['rank']]['content'] .= Field::renderContentCells(
                                (bool) $formatAsTable,
                                (string) $title_style,
                                [[
                                    'label'   => (string) $label,
                                    'value'   => (string) self::getFieldValue($field, $lang),
                                    'colspan' => $colspan,
                                ]],
                            );
                        }
                        break;
                }
            }
        }

        return $result;
    }

    private static function getPluginDropdownItilcategory($plug, $opt)
    {
        global $PLUGIN_HOOKS;

        $dbu = new DbUtils();
        if (isset($PLUGIN_HOOKS['metademands'][$plug])) {
            $pluginclasses = $PLUGIN_HOOKS['metademands'][$plug];

            foreach ($pluginclasses as $pluginclass) {
                if (!class_exists($pluginclass)) {
                    continue;
                }
                $item = $dbu->getItemForItemtype($pluginclass);
                if ($item && is_callable([$item, 'getdropdownItilcategory'])) {
                    return $item->getdropdownItilcategory($opt);
                }
            }
        }
    }

    public static function getPluginDropdownItilcategoryName($plug, $opt)
    {
        global $PLUGIN_HOOKS;

        $dbu = new DbUtils();
        if (isset($PLUGIN_HOOKS['metademands'][$plug])) {
            $pluginclasses = $PLUGIN_HOOKS['metademands'][$plug];

            foreach ($pluginclasses as $pluginclass) {
                if (!class_exists($pluginclass)) {
                    continue;
                }
                $item = $dbu->getItemForItemtype($pluginclass);
                if ($item && is_callable([$item, 'getdropdownItilcategoryName'])) {
                    return $item->getdropdownItilcategoryName($opt);
                }
            }
        }
    }
}
