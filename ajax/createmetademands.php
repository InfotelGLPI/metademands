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

use GlpiPlugin\Metademands\Basketline;
use GlpiPlugin\Metademands\Field;
use GlpiPlugin\Metademands\FieldOption;
use GlpiPlugin\Metademands\FieldValidation;
use GlpiPlugin\Metademands\Fields\Basket;
use GlpiPlugin\Metademands\Metademand;
use GlpiPlugin\Metademands\Step;
use GlpiPlugin\Metademands\Wizard;
use GlpiPlugin\Metademands\Group;
use Glpi\Exception\Http\AccessDeniedHttpException;

//use PluginOrderprojectsMetademand;

if (isset($_POST['see_basket_summary'])) {
    header("Content-Type: text/html; charset=UTF-8");
} else {
    header("Content-Type: application/json; charset=UTF-8");
}

Html::header_nocache();

// Gate on the same rights as the wizard entry point (see front/wizard.form.php):
// the per-branch checks below rely on Group::isUserHaveRight(), which returns true
// by default when no group is configured on the meta-demand, so they cannot stand
// in for a right check.
Session::checkSeveralRightsOr([
    'plugin_metademands' => READ,
    'plugin_metademands_createmeta' => READ,
    'plugin_metademands_fillform' => READ,
]);

// The meta-demands checked below are the ones then read from $_POST (constructMetademands(),
// session keys, rows written): integers, the same value everywhere ("5x7" was checked as 57 and
// its fields read as the 5's)
foreach (['metademands_id', 'form_metademands_id'] as $key) {
    if (isset($_POST[$key])) {
        $_POST[$key] = is_scalar($_POST[$key]) ? (int) $_POST[$key] : 0;
    }
}

$KO = false;
$step = ($_POST['step'] ?? 0) + 1;
$metademands = new Metademand();
$wizard = new Wizard();
$fields = new Field();
$nofreetable = false;

//Add Ajax fields loaded by ulocationUpdate.php etc..
if (isset($_SESSION['plugin_metademands'][$_POST['metademands_id']]['fields'])) {
    $session_fields = $_SESSION['plugin_metademands'][$_POST['metademands_id']]['fields'];
    foreach ($session_fields as $name => $session_field) {
        $_POST['field'][$name] = $session_field;
    }
}

//if (isset($_POST['is_freetable'])
//    && $_POST['is_freetable'] == 1
//    && isset($_SESSION['plugin_orderfollowup']['freetables'])) {
//    if (count($_SESSION['plugin_orderfollowup']['freetables']) == 0) {
//        $nofreetable = true;
//        $step = $_POST['step'];
//        unset($_POST['create_metademands']);
//        Session::addMessageAfterRedirect(__("There is no line on the basket", "metademands"), false, ERROR);
//
//        echo $nofreetable;
//    }
//}

$current_ticket_id = 0;
$meta_validated = false;
if (isset($_GET['current_ticket_id']) && $_GET['current_ticket_id'] > 0) {
    $_POST['current_ticket_id'] = $_GET['current_ticket_id'];
    $current_ticket_id = $_GET['current_ticket_id'];
}
if (isset($_POST['tickets_id']) && $_POST['tickets_id'] > 0) {
    $_POST['current_ticket_id'] = $_POST['tickets_id'];
    $current_ticket_id = $_POST['tickets_id'];
}

if (empty($_POST['ancestor_tickets_id'])) {
    $_POST['ancestor_tickets_id'] = 0;
}

if (isset($_POST['ancestor_tickets_id'])) {
    $ancestor_tickets_id = $_POST['ancestor_tickets_id'];
}

if (isset($_GET['meta_validated'])) {
    if ($_GET['meta_validated'] > 0) {
        $_POST['meta_validated'] = true;
    } else {
        $_POST['meta_validated'] = false;
    }
    $meta_validated = $_POST['meta_validated'];
}

if (isset($PLUGIN_HOOKS['metademands'])) {
    foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
        if (Plugin::isPluginActive($plug)) {
            echo Metademand::pluginPreItemAdd($plug);
        }
    }
}

if ($nofreetable == false) {
    if (isset($_POST['see_basket_summary']) && $_POST['see_basket_summary'] == 1) {
        $_POST['see_basket_summary'] = 0;

        if (isset($_SESSION['plugin_metademands'][$_POST['metademands_id']]['freetables'])) {
            $freetables = $_SESSION['plugin_metademands'][$_POST['metademands_id']]['freetables'];
            foreach ($freetables as $field_id => $freetable) {
                $_POST['freetables'][$field_id] = $freetable;
            }
        }

        $post = $_POST;

        //why i don't know
        if (isset($post['quantity']) && is_array($post['quantity'])) {
            foreach ($post['quantity'] as $k => $v) {
                foreach ($v as $key => $q) {
                    if ($q > 0) {
                        $post['field'][$k][$key] = $key;
                    }
                    if ($q == 0) {
                        unset($post['quantity'][$k][$key]);
                        unset($post['field'][$k][$key]);
                    }
                }
            }
        }

        // Rendering a meta-demand summary discloses its structure: enforce the same access
        // check as the sibling branch below (prevents cross-entity/rights enumeration by id).
        if (
            !$metademands->getFromDB($_POST['form_metademands_id'])
            || !($metademands->canCreate() || Group::isUserHaveRight($_POST['form_metademands_id']))
            || !Session::haveAccessToEntity($metademands->fields['entities_id'], $metademands->fields['is_recursive'])
            // Inactive, in the trashbin or a template (#377): the preview of its designers only
            || !$metademands->canBeFilled(true)
        ) {
            throw new AccessDeniedHttpException();
        }

        if ($metademands->fields['is_basket'] == 1) {
            echo Basket::displayBasketSummary($post);
        }

        if ($metademands->fields['is_order'] == 1) {
            $metademands_data = Metademand::constructMetademands($_POST['form_metademands_id']);
            //Reorder array
            $metademands_data = array_values($metademands_data);
            array_unshift($metademands_data, "", "");
            unset($metademands_data[0]);
            unset($metademands_data[1]);

            if (count($metademands_data)) {
                foreach ($metademands_data as $form_step => $data) {
                    foreach ($data as $form_metademands_id => $line) {
                        echo Basketline::displayBasketSummary(
                            $_POST['form_metademands_id'],
                            $line['form'],
                            $post,
                        );
                    }
                }
            }
        }
    } elseif (isset($_POST['form_metademands_id'])) {
        if ($metademands->canCreate()
            || Group::isUserHaveRight($_POST['form_metademands_id'])) {
            // Inactive fields are not in the wizard: neither checked nor their options applied
            $data = $fields->find([
                'plugin_metademands_metademands_id' => $_POST['form_metademands_id'],
                'is_active'                         => 1,
            ]);
            $metademands->getFromDB($_POST['form_metademands_id']);

            // Entity scope (anti-IDOR): plugin CREATE is a global bit, so mirror the
            // see_basket_summary branch above and require access to the targeted
            // meta-demand's entity before validating fields and staging the session
            // (STEP_CREATE) - otherwise a user could drive a meta-demand of an entity
            // outside his scope by enumerating form_metademands_id.
            if (!isset($metademands->fields['entities_id'])
                || !Session::haveAccessToEntity(
                    $metademands->fields['entities_id'],
                    $metademands->fields['is_recursive'],
                )
                // Inactive, in the trashbin or a template (#377): the checks of the preview of its designers only, the
                // ticket is not created (front/wizard.form.php, step create_metademands)
                || !$metademands->canBeFilled(true)) {
                throw new AccessDeniedHttpException();
            }

            // Step by step, the request is created by its last actor only (Step::prepareCreation()): told here,
            // before the step create_metademands, which checks it again (a GET reaches it). The category and
            // the quantities of a basket, which show blocks, are put in session below: taken as posted.
            $step_values = $_SESSION['plugin_metademands'][$_POST['form_metademands_id']] ?? [];
            $step_values = is_array($step_values) ? $step_values : [];
            if (isset($_POST['field_plugin_servicecatalog_itilcategories_id'])) {
                $step_values['field_plugin_servicecatalog_itilcategories_id'] = $_POST['field_plugin_servicecatalog_itilcategories_id'];
            }
            if (isset($_POST['quantity'])) {
                $step_values['quantities'] = $_POST['quantity'];
            }
            $creation = Step::prepareCreation($metademands, $step_values);
            if (!$creation['allowed']) {
                Session::addMessageAfterRedirect($creation['message'], false, ERROR);
                $KO = true;
            }

            $meta = [];
            //            if (Plugin::isPluginActive('orderprojects')
            //                && $metademands->fields['is_order'] == 1) {
            //                $orderprojects = new PluginOrderprojectsMetademand();
            //                $meta = $orderprojects->find(['plugin_metademands_metademands_id' => $_POST['form_metademands_id']]);
            //            }

            //            if (Plugin::isPluginActive('orderfollowup') && (!isset($_POST['field']) || empty($_POST['field']))) {
            //                if (isset($_SESSION['plugin_orderfollowup']['freeinputs'])) {
            //                    $freeinputs = $_SESSION['plugin_orderfollowup']['freeinputs'];
            //                    foreach ($freeinputs as $freeinput) {
            //                        $_POST['field'][] = $freeinput;
            //                    }
            //                }
            //            }

            if (isset($_SESSION['plugin_metademands'][$_POST['form_metademands_id']]['freetables'])) {
                $freetables = $_SESSION['plugin_metademands'][$_POST['form_metademands_id']]['freetables'];
                foreach ($freetables as $freetable) {
                    $_POST['field'][] = $freetable;
                }
            }

            if (Plugin::isPluginActive('fdrpi') &&
                isset($_SESSION['plugin_metademands'][$_POST['form_metademands_id']]['fdrpi'])) {
                $fdrpis = $_SESSION['plugin_metademands'][$_POST['form_metademands_id']]['fdrpi'];
                foreach ($fdrpis as $fdrpi) {
                    $_POST['field'][] = $fdrpi;
                }
            }
            if (count($meta) == 1) {
                //                $orderprojects->createFromMetademands($_POST);
                Html::back();
            } else {
                $nblines = 0;
                //Create ticket
                if ($metademands->fields['is_order'] == 1) {
                    $basketline = new Basketline();
                    $basketToSend = $basketline->find([
                        'plugin_metademands_metademands_id' => $_POST['form_metademands_id'],
                        'users_id' => Session::getLoginUserID(),
                    ]);

                    $basketLines = [];
                    foreach ($basketToSend as $basketLine) {
                        $basketLines[$basketLine['line']][] = $basketLine;
                    }

                    $basket = [];
                    if (count($basketLines) > 0) {
                        foreach ($basketLines as $idline => $field) {
                            foreach ($field as $k => $v) {
                                $basket[$v['plugin_metademands_fields_id']] = $v['value'];
                            }

                            $_SESSION['plugin_metademands'][$_POST['form_metademands_id']]['basket'][$nblines] = $basket;
                            $nblines++;
                        }
                        $_POST['field'] = $basket;
                    } else {
                        $KO = true;
                        Session::addMessageAfterRedirect(
                            __("There is no line on the basket", "metademands"),
                            false,
                            ERROR,
                        );
                    }
                }
                if ($nblines == 0) {
                    $post = $_POST['field'];
                    if (isset($_POST['field_plugin_servicecatalog_itilcategories_id_key'])
                        && isset($_POST['field_plugin_servicecatalog_itilcategories_id'])) {
                        $post[$_POST['field_plugin_servicecatalog_itilcategories_id_key']] = $_POST['field_plugin_servicecatalog_itilcategories_id'];
                    }
                    $nblines = 1;
                }
                if ($KO === false) {
                    $checks = [];
                    $content = [];

                    for ($i = 0; $i < $nblines; $i++) {
                        if ($metademands->fields['is_order'] == 1) {
                            $post = $_SESSION['plugin_metademands'][$_POST['form_metademands_id']]['basket'][$i];
                        } else {
                            if (isset($_SESSION['plugin_metademands'][$_POST['form_metademands_id']]['fields'])) {
                                $post = $_SESSION['plugin_metademands'][$_POST['form_metademands_id']]['fields'];
                            }
                        }

                        foreach ($data as $idf => $form_data_fields) {
                            // An option on any value but one applies to each other value
                            if ($opts = FieldOption::findApplied(["plugin_metademands_fields_id" => $idf])) {
                                foreach ($opts as $opt) {
                                    $check_value = $opt["check_value"];

                                    $data[$idf]["options"][$check_value]['plugin_metademands_tasks_id'][] = $opt['plugin_metademands_tasks_id'] ?? 0;
                                    $data[$idf]["options"][$check_value]['fields_link'][] = $opt['fields_link'] ?? 0;
                                    $data[$idf]["options"][$check_value]['hidden_link'][] = $opt['hidden_link'] ?? 0;
                                    $data[$idf]["options"][$check_value]['hidden_block'][] = $opt['hidden_block'] ?? 0;
                                    $data[$idf]["options"][$check_value]['users_id_validate'] = isset($opt['users_id_validate']) && $opt['users_id_validate'] > 0 ? $opt['users_id_validate'] : ($data[$idf]["options"][$check_value]['users_id_validate'] ?? 0);
                                    $data[$idf]["options"][$check_value]['childs_blocks'] = isset($opt['childs_blocks']) && $opt['childs_blocks'] != '[]' ? $opt['childs_blocks'] : (isset($data[$idf]["options"][$check_value]['childs_blocks']) && $data[$idf]["options"][$check_value]['childs_blocks'] != '[]' ? $data[$idf]["options"][$check_value]['childs_blocks'] : $opt['childs_blocks']);
                                    $data[$idf]["options"][$check_value]['checkbox_value'] = isset($opt['checkbox_value']) && $opt['checkbox_value'] > 0 ? $opt['checkbox_value'] : ($data[$idf]["options"][$check_value]['checkbox_value'] ?? 0);
                                    $data[$idf]["options"][$check_value]['checkbox_id'] = isset($opt['checkbox_id']) && $opt['checkbox_id'] > 0 ? $opt['checkbox_id'] : ($data[$idf]["options"][$check_value]['checkbox_id'] ?? 0);
                                    $data[$idf]["options"][$check_value]['parent_field_id'] = isset($opt['parent_field_id']) && $opt['parent_field_id'] > 0 ? $opt['parent_field_id'] : ($data[$idf]["options"][$check_value]['parent_field_id'] ?? 0);
                                }
                            }
                        }

                        //Drop empty values for launch check_values
                        $post = array_filter($post);

                        // A "<field id>#<colour>" key is only ever built server side, for
                        // the form-changes rendering: no client posts one. Strip the
                        // suffix off whatever arrives with it -- keeping the value -- so a
                        // forged key cannot feed the colour handling of formatFields().
                        $normalized_post = [];
                        foreach ($post as $post_key => $post_value) {
                            $hash_position = strpos((string) $post_key, '#');
                            if ($hash_position > 0) {
                                $post_key = substr((string) $post_key, 0, $hash_position);
                            }
                            $normalized_post[$post_key] = $post_value;
                        }
                        $post = $normalized_post;

                        //Clean $post & $data & $_POST
                        $dataOld = $data;

                        // Double appel for prevent order fields
                        $_POST['field'] = $post;

                        // Compute which block ranks are shown (visible) based on submitted values and FieldOption rules
                        $shown_block_ranks = [];
                        $controlled_block_ranks = [];
                        foreach ($data as $cond_id => $cond_value) {
                            if (!isset($cond_value['options'])) {
                                continue;
                            }
                            foreach ($cond_value['options'] as $check_val => $option) {
                                foreach ($option['hidden_block'] ?? [] as $hb) {
                                    if ((int) $hb > 0) {
                                        $controlled_block_ranks[(int) $hb] = true;
                                        $submitted = $post[$cond_id] ?? null;
                                        if (is_object($submitted)) {
                                            $submitted = null;
                                        }
                                        if ($submitted !== null && is_scalar($submitted) && (string) $submitted !== '0'
                                            && ((string) $submitted === (string) $check_val
                                                || (int) $check_val === 0
                                                || (int) $check_val === -1)) {
                                            $shown_block_ranks[(int) $hb] = true;
                                        } elseif (is_array($submitted) && !empty(array_filter($submitted))
                                            && (in_array((string) $check_val, array_map('strval', $submitted))
                                                || (int) $check_val === 0
                                                || (int) $check_val === -1)) {
                                            $shown_block_ranks[(int) $hb] = true;
                                        }
                                    }
                                }
                            }
                        }

                        //end fields_link to be mandatory
                        foreach ($data as $id => $value) {
                            $field = new Field();
                            if ($field->getFromDB($id)) {
                                $parameters = Field::getAllParamsFromField($field);
                            }

                            if ($parameters['is_mandatory'] == 1 && $value['item'] != 'ITILCategory_Metademands') {
                                if (!isset($post[$id])) {
                                    continue;
                                }
                            }

                            if (isset($value['options'])) {
                                $check_values = $value['options'];
                                foreach ($check_values as $key => $check) {
                                    //Permit to launch child metademand on check value
                                    $value['check_value'] = $key;
                                    if (isset($check['hidden_link'])) {
                                        $value['plugin_metademands_tasks_id'] = $check['hidden_link'];
                                    }
                                    $value['fields_link'] = $check['fields_link'] ?? 0;
                                }
                            }

                            if ($value['type'] == 'radio') {
                                if (!isset($_POST['field'][$id])) {
                                    $_POST['field'][$id] = null;
                                }
                            }
                            if ($value['type'] == 'checkbox') {
                                if (!isset($_POST['field'][$id])) {
                                    $_POST['field'][$id] = "";
                                }
                            }
                            if (in_array($value['type'], ['informations', 'forminformation', 'contractinformation'])
                                || $value['type'] == 'title') {
                                if (!isset($_POST['field'][$id])) {
                                    $_POST['field'][$id] = 0;
                                }
                            }
                            if ($value['item'] == 'ITILCategory_Metademands') {
                                $_POST['field'][$id] = $_POST['field_plugin_servicecatalog_itilcategories_id'] ?? 0;
                                $_SESSION['plugin_metademands'][$_POST['form_metademands_id']]['fields'][$id] = $_POST['field'][$id];
                            }

                            if ($value['type'] == 'freetable') {
                                if (isset($_POST["is_freetable_mandatory"])) {
                                    $mandatories = $_POST["is_freetable_mandatory"];
                                    foreach ($mandatories as $fm => $mandatory) {
                                        if ($mandatory == 1 && $fm == $id) {
                                            $block_rank = (int) $value['rank'];
                                            if (isset($controlled_block_ranks[$block_rank]) && !isset($shown_block_ranks[$block_rank])) {
                                                continue;
                                            }
                                            if (!isset($_SESSION['plugin_metademands'][$_POST['form_metademands_id']]['freetables'][$fm])
                                                || count(
                                                    $_SESSION['plugin_metademands'][$_POST['form_metademands_id']]['freetables'][$fm],
                                                ) == 0) {
                                                $translated = Field::displayField($id, 'name');
                                                $msg = sprintf(__("There is no line on the mandatory table %s", "metademands"), $translated !== '' ? $translated : $value['name']);
                                                Session::addMessageAfterRedirect(
                                                    $msg,
                                                    false,
                                                    ERROR,
                                                );
                                                $KO = true;
                                            }
                                        }
                                    }
                                }
                            }

                            $checks[] = Wizard::checkvalues($value, $id, $_POST, 'field');
                        }

                        foreach ($checks as $check) {
                            if ($check['result'] == true) {
                                $KO = true;
                            }
                            //                            $content = array_merge($content, $check['content']);
                        }
                        // Child tickets waiting for validators chosen in the form: at least one
                        // the pickers offered, the fields are named otherwise. Step by step, the
                        // values the request is created with, a locked field judged as stored.
                        if ($KO === false
                            && !FieldValidation::checkSubmittedValidators(
                                (int) $_POST['form_metademands_id'],
                                $creation['step_by_step']
                                    ? (is_array($creation['values']['fields'] ?? null) ? $creation['values']['fields'] : [])
                                    : (is_array($_POST['field'] ?? null) ? $_POST['field'] : []),
                                $creation['locked_fields'],
                            )) {
                            $KO = true;
                        }
                        if ($KO === false) {
                            // Save requester user
                            $_SESSION['plugin_metademands'][$_POST['form_metademands_id']]['fields']['_users_id_requester'] = $_POST['_users_id_requester'];
                            // Case of simple ticket convertion
                            $_SESSION['plugin_metademands'][$_POST['form_metademands_id']]['fields']['tickets_id'] = $_POST['tickets_id'];
                            //case of child metademands for link it
                            if (isset($ancestor_tickets_id)) {
                                $_SESSION['plugin_metademands'][$_POST['form_metademands_id']]['ancestor_tickets_id'] = $ancestor_tickets_id;
                            }
                            $_SESSION['plugin_metademands'][$_POST['form_metademands_id']]['fields']['current_ticket_id'] = $current_ticket_id;

                            $_SESSION['plugin_metademands'][$_POST['form_metademands_id']]['fields']['meta_validated'] = $meta_validated;

                            // Resources id
                            $_SESSION['plugin_metademands'][$_POST['form_metademands_id']]['fields']['resources_id'] = $_POST['resources_id'];
                            // Resources step
                            $_SESSION['plugin_metademands'][$_POST['form_metademands_id']]['fields']['resources_step'] = $_POST['resources_step'];

                            //Category id if have category field
                            $_SESSION['plugin_metademands'][$_POST['form_metademands_id']]['field_plugin_servicecatalog_itilcategories_id'] = $_POST['field_plugin_servicecatalog_itilcategories_id'] ?? 0;
                            $_SESSION['plugin_metademands'][$_POST['form_metademands_id']]['field_plugin_servicecatalog_itilcategories_id'] =
                                (isset($_POST['basket_plugin_servicecatalog_itilcategories_id'])
                                    && $_SESSION['plugin_metademands'][$_POST['form_metademands_id']]['field_plugin_servicecatalog_itilcategories_id'] == 0) ? $_POST['basket_plugin_servicecatalog_itilcategories_id'] : $_SESSION['plugin_metademands'][$_POST['form_metademands_id']]['field_plugin_servicecatalog_itilcategories_id'];
                        }

                        if ($KO) {
                            $step = $_POST['step'];
                        } elseif (isset($_POST['create_metademands'])) {
                            if (isset($_POST['quantity'])) {
                                $_SESSION['plugin_metademands'][$_POST['form_metademands_id']]['quantities'] = $_POST['quantity'];
                            }
                            $step = Metademand::STEP_CREATE;
                        }
                    }
                }
            }
        }
        if ($KO === false) {
            echo 0;
        } else {
            echo $KO;
        }
    } else {
        $KO = true;
        echo $KO;
    }
}
