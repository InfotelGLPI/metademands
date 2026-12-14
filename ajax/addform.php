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

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Metademands\Field;
use GlpiPlugin\Metademands\Fields\Signature;
use GlpiPlugin\Metademands\FieldOption;
use GlpiPlugin\Metademands\Form;
use GlpiPlugin\Metademands\Group;
use GlpiPlugin\Metademands\Form_Value;
use GlpiPlugin\Metademands\Metademand;
use GlpiPlugin\Metademands\Step;
use GlpiPlugin\Metademands\Wizard;

header("Content-Type: application/json; charset=UTF-8");

Html::header_nocache();

// Gate on the same rights as the wizard entry point (see front/wizard.form.php):
// the check below relies on Group::isUserHaveRight(), which returns true by default
// when no group is configured on the meta-demand, so it cannot stand in for a right
// check -- ajax/createmetademands.php already gates on the same three rights.
Session::checkSeveralRightsOr([
    'plugin_metademands' => READ,
    'plugin_metademands_createmeta' => READ,
    'plugin_metademands_fillform' => READ,
]);

$KO = false;
$step = ($_POST['step'] ?? 0) + 1;
$metademands = new Metademand();
$wizard = new Wizard();
$fields = new Field();
$nofreetable = false;

//if (isset($_POST['is_freetable'])
//    && $_POST['is_freetable'] == 1
//    && isset($_SESSION['plugin_orderfollowup']['freetables'])) {
//    if (count($_SESSION['plugin_orderfollowup']['freetables']) == 0) {
//        $nofreetable = true;
//        $step = $_POST['step'];
//        unset($_POST['create_metademands']);
//    }
//}

//why i don't know
if (isset($_POST['quantity']) && is_array($_POST['quantity'])) {
    foreach ($_POST['quantity'] as $k => $v) {
        foreach ($v as $key => $q) {
            if ($q > 0) {
                $_POST['field'][$k][$key] = $key;
            }
            if ($q == 0) {
                unset($_POST['quantity'][$k][$key]);
                unset($_POST['field'][$k][$key]);
            }
        }
    }
}

if (isset($_POST['save_form']) && isset($_POST['metademands_id'])) {
    // Saving a form binds it to the posted meta-demand: enforce the same access check as
    // ajax/createmetademands.php (prevents cross-entity/rights enumeration and writes by id).
    // One id, a plain positive integer, for the checks and the rows written ("12.9" was
    // checked as 129, its group restriction looked up as no row, and stored as 13)
    $_POST['metademands_id'] = Metademand::getPostedId($_POST['metademands_id'] ?? null);
    if (
        !$metademands->getFromDB($_POST['metademands_id'])
        || !($metademands->canCreate() || Group::isUserHaveRight($_POST['metademands_id']))
        || !Session::haveAccessToEntity($metademands->fields['entities_id'], $metademands->fields['is_recursive'])
    ) {
        throw new AccessDeniedHttpException();
    }

    $nblines = 0;
    $KO = false;

    if ($nblines == 0) {
        if (isset($_POST['field'])) {
            $post = $_POST['field'];

            if (isset($_POST['field_plugin_servicecatalog_itilcategories_id_key'])
                && isset($_POST['field_plugin_servicecatalog_itilcategories_id'])) {
                $post[$_POST['field_plugin_servicecatalog_itilcategories_id_key']] = $_POST['field_plugin_servicecatalog_itilcategories_id'];
            }

        } else {
            $post['field'] = [];
        }

        $nblines = 1;
    }

    if ($KO === false) {
        $checks = [];
        $content = [];

        for ($i = 0; $i < $nblines; $i++) {
            if (isset($_POST['_filename']) && is_array($_POST['_filename'])) {
                $meta_id = (int) ($_POST['metademands_id'] ?? 0);
                foreach (array_slice($_POST['_filename'], 0, 20) as $key => $filename) {
                    $_SESSION['plugin_metademands'][$meta_id]['fields']['uploaded_files']['_prefix_filename'][] = $_POST['_prefix_filename'][$key] ?? '';
                    $_SESSION['plugin_metademands'][$meta_id]['fields']['uploaded_files']['_tag_filename'][] = $_POST['_tag_filename'][$key] ?? '';
                    $_SESSION['plugin_metademands'][$meta_id]['fields']['uploaded_files']['_filename'][] = $filename;
                }
            }
            foreach (Wizard::extractRichtextFieldUploads($_POST) as $key => $values) {
                foreach ($values as $value) {
                    $_SESSION['plugin_metademands'][$_POST['metademands_id']]['fields']['uploaded_files'][$key][] = $value;
                }
            }

            //            if (Plugin::isPluginActive('orderfollowup')) {
            //                if (isset($_SESSION['plugin_orderfollowup']['freeinputs'])) {
            //                    $freeinputs = $_SESSION['plugin_orderfollowup']['freeinputs'];
            //                    foreach ($freeinputs as $freeinput) {
            //                        $_POST['freeinputs'][] = $freeinput;
            //                    }
            //                }
            //            }

            if (isset($_SESSION['plugin_metademands'][$_POST['metademands_id']]['freetables'])) {
                $freetables = $_SESSION['plugin_metademands'][$_POST['metademands_id']]['freetables'];
                foreach ($freetables as $field_id => $freetable) {
                    $_POST['freetables'][$field_id] = $freetable;
                }
            }

            $metademands_data = Metademand::constructMetademands($_POST['metademands_id']);

            if (count($metademands_data)) {
                foreach ($metademands_data as $form_step => $data) {
                    $docitem = null;
                    foreach ($data as $form_metademands_id => $line) {
                        foreach ($line['form'] as $id => $value) {
                            // The signature path makes a round trip through the browser, so the
                            // posted value is client controlled and must be filtered before it is
                            // kept in session or persisted: it ends up concatenated to
                            // GLPI_PICTURE_DIR and read from disk by MetademandPdf.
                            if ($value['type'] == 'signature') {
                                $clean_signature = Signature::sanitizeSubmittedValue($post[$id] ?? '', (int) $id);
                                if (isset($post[$id])) {
                                    $post[$id] = $clean_signature;
                                }
                                if (isset($_POST['field'][$id])) {
                                    $_POST['field'][$id] = $clean_signature;
                                }
                            }

                            if (!isset($post[$id])) {
                                if (isset($_SESSION['plugin_metademands'][$_POST['metademands_id']]['fields'][$id])
                                    && $value['plugin_metademands_metademands_id'] != $_POST['form_metademands_id']) {
                                    $post[$id] = $_SESSION['plugin_metademands'][$_POST['metademands_id']]['fields'][$id];
                                }
                            } else {
                                if ($post[$id] != 0) {
                                    $_SESSION['plugin_metademands'][$_POST['metademands_id']]['fields'][$id] = $post[$id];
                                }
                            }

                            if ($value['type'] == 'radio') {
                                if (!isset($post[$id])) {
                                    $post[$id] = null;
                                }
                            }
                            if ($value['type'] == 'checkbox') {
                                if (!isset($post[$id])) {
                                    $post[$id] = 0;
                                }
                            }
                            if (in_array($value['type'], ['informations', 'forminformation', 'contractinformation'])
                                || $value['type'] == 'title'
                                || $value['type'] == 'title-block') {
                                $post[$id] = "";
                            }
                            if ($value['item'] == 'ITILCategory_Metademands') {
                                $post[$id] = $_POST['field_plugin_servicecatalog_itilcategories_id'] ?? 0;
                            }

                            if ($value['type'] == 'basket' && isset($_POST['quantity'])) {
                                $post[$id] = $_POST['quantity'][$id] ?? 0;
                            }

                            if ($value['type'] == 'freetable'
                                && isset($_POST["is_freetable_mandatory"])) {

                                $block_rank = (int) $value['rank'];
                                $meta_id_for_block = (int) ($value['plugin_metademands_metademands_id'] ?? $_POST['metademands_id']);
                                $block_controlled = false;
                                $block_shown = false;

                                $meta_field_for_block = new Field();
                                $meta_field_ids_for_block = array_keys(
                                    // The options of an inactive field show no block
                                    $meta_field_for_block->find(['plugin_metademands_metademands_id' => $meta_id_for_block, 'is_active' => 1]),
                                );

                                if (!empty($meta_field_ids_for_block)) {
                                    // An option on any value but one applies to each other value
                                    $ctrl_opts = FieldOption::findApplied([
                                        'plugin_metademands_fields_id' => $meta_field_ids_for_block,
                                        'hidden_block' => $block_rank,
                                    ]);
                                    $block_controlled = count($ctrl_opts) > 0;
                                    foreach ($ctrl_opts as $ctrl_opt) {
                                        $submitted_cv = $post[$ctrl_opt['plugin_metademands_fields_id']] ?? null;
                                        if (is_object($submitted_cv)) {
                                            $submitted_cv = null;
                                        }
                                        $cv = $ctrl_opt['check_value'];
                                        if ($submitted_cv !== null && is_scalar($submitted_cv) && (string) $submitted_cv !== '0'
                                            && ((string) $submitted_cv === (string) $cv
                                                || (int) $cv === 0
                                                || (int) $cv === -1)) {
                                            $block_shown = true;
                                            break;
                                        } elseif (is_array($submitted_cv) && !empty(array_filter($submitted_cv))
                                            && (in_array((string) $cv, array_map('strval', $submitted_cv))
                                                || (int) $cv === 0
                                                || (int) $cv === -1)) {
                                            $block_shown = true;
                                            break;
                                        }
                                    }
                                }

                                $mandatories = $_POST["is_freetable_mandatory"];
                                foreach ($mandatories as $fm => $mandatory) {
                                    if ($mandatory == 1
                                    && $fm == $id) {
                                        if ($block_controlled && !$block_shown) {
                                            continue;
                                        }
                                        if (!isset($_POST['freetables'][$fm])
                                            || count(
                                                $_POST['freetables'][$fm],
                                            ) == 0) {
                                            $translated = Field::displayField($id, 'name');
                                            $name = $translated !== '' ? $translated : $value['name'];
                                            $msg = sprintf(__("There is no line on the mandatory table %s", "metademands"), $name);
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

                            if ($value['type'] == 'freetable'
                                && isset($_POST['freetables'])
                                && !empty($_POST['freetables'])) {

                                if (isset($_POST['freetables'][$id])) {
                                    $post[$id] = $_POST['freetables'][$id];
                                } else {
                                    $post[$id] = [];
                                }
                            }
                        }
                    }
                }
            }

            $metademands->getFromDB($_POST['metademands_id']);
            if ($KO === false) {
                // Save requester user
                //                $_SESSION['plugin_metademands'][$_POST['metademands_id']]['fields']['_users_id_requester'] = $_POST['_users_id_requester'];
                // Case of simple ticket convertion
                if (isset($_POST['items_id']) && $_POST['itemtype'] == 'Ticket') {
                    $_SESSION['plugin_metademands'][$_POST['metademands_id']]['fields']['tickets_id'] = $_POST['items_id'];
                }
                // Resources id
                $_SESSION['plugin_metademands'][$_POST['metademands_id']]['fields']['resources_id'] = $_POST['resources_id'];
                // Resources step
                $_SESSION['plugin_metademands'][$_POST['metademands_id']]['fields']['resources_step'] = $_POST['resources_step'];

                //Category id if have category field
                $_SESSION['plugin_metademands'][$_POST['metademands_id']]['field_plugin_servicecatalog_itilcategories_id'] = $_POST['field_plugin_servicecatalog_itilcategories_id'] ?? 0;
                $_SESSION['plugin_metademands'][$_POST['metademands_id']]['field_plugin_servicecatalog_itilcategories_id'] =
                    (isset($_POST['basket_plugin_servicecatalog_itilcategories_id'])
                        && $_SESSION['plugin_metademands'][$_POST['metademands_id']]['field_plugin_servicecatalog_itilcategories_id'] == 0) ? $_POST['basket_plugin_servicecatalog_itilcategories_id'] : 0;
            }

            $forms = new Form();

            if (!isset($_POST['form_name']) || (isset($_POST['form_name']) && empty($_POST['form_name']))) {
                Session::addMessageAfterRedirect(__('Form name is required', 'metademands'), false, ERROR);
                break;
            }
            $inputs = [];
            $inputs['name'] = $_POST['form_name'];
            $inputs['users_id'] = Session::getLoginUserID();
            $inputs['plugin_metademands_metademands_id'] = $_POST['metademands_id'];
            $inputs['date'] = date('Y-m-d H:i:s');
            if (isset($_POST['is_model'])) {
                // Both flags come from the client: normalize them to a strict boolean and default a
                // new model to private. Publishing it to every user of the meta-demand stays an
                // explicit action of the owner through ajax/visibility.php.
                $inputs['is_model'] = (int) ((bool) $_POST['is_model']);
                $inputs['is_private'] = isset($_POST['is_private']) ? (int) ((bool) $_POST['is_private']) : 1;
                if (!Form::canPublish()) {
                    // Same rule as ajax/visibility.php and ajax/updateform.php: without the
                    // publishing right the model stays private whatever the client posted.
                    $inputs['is_private'] = 1;
                }
            }

            if (isset($_POST['resources_id']) && $_POST['resources_id'] > 0) {
                $resForm = $forms->find([
                    'plugin_metademands_metademands_id' => $_POST['metademands_id'],
                    'resources_id' => $_POST['resources_id'],
                ]);
                if (count($resForm)) {
                    foreach ($resForm as $res) {
                        $last = $res['id'];
                    }
                } else {
                    $last = 0;
                }
                $_SESSION['plugin_metademands'][$_POST['metademands_id']]['form_to_compare'] = $last;
            }

            // The answers of the blocks a previous actor of the step form filled, as the creation keeps
            // them (Step::prepareCreation()): the history of the forms does not keep the values the
            // browser posted for them
            $md_session        = $_SESSION['plugin_metademands'][$_POST['metademands_id']] ?? [];
            $locked_quantities = [];
            if (!empty($md_session['plugin_metademands_stepforms_id'])) {
                $creation = Step::prepareCreation(
                    $metademands,
                    ['fields' => $post]
                    + (is_array($_POST['quantity'] ?? null) ? ['quantities' => $_POST['quantity']] : [])
                    + $md_session,
                );
                if ($creation['allowed'] && $creation['step_by_step']) {
                    // The quantities of the locked baskets as well, read in session below
                    $locked_quantities = array_intersect_key(
                        is_array($creation['values']['quantities'] ?? null) ? $creation['values']['quantities'] : [],
                        array_flip($creation['locked_fields']),
                    );
                    $locked_values = $creation['values']['fields'] ?? [];
                    foreach ($creation['locked_fields'] as $locked_id) {
                        foreach ([$locked_id, $locked_id . '-2'] as $locked_key) {
                            unset($post[$locked_key]);
                            if (array_key_exists($locked_key, $locked_values)) {
                                $post[$locked_key] = $locked_values[$locked_key];
                            }
                        }
                    }
                }
            }

            if ($form_new_id = $forms->add($inputs)) {
                $_SESSION['plugin_metademands'][$_POST['metademands_id']]['plugin_metademands_forms_id'] = $form_new_id;
                $_SESSION['plugin_metademands'][$_POST['metademands_id']]['plugin_metademands_forms_name'] = $_POST['form_name'];

                $metademands_data = Metademand::constructMetademands($_POST['metademands_id']);

                if ($metademands->fields['is_basket'] == 1
                    && isset($_POST['quantity'])) {
                    $_SESSION['plugin_metademands'][$_POST['form_metademands_id']]['quantities'] = $_POST['quantity'];
                    foreach ($locked_quantities as $locked_id => $quantities) {
                        $_SESSION['plugin_metademands'][$_POST['form_metademands_id']]['quantities'][$locked_id] = $quantities;
                    }
                }

                if (count($metademands_data) && $form_new_id > 0) {
                    foreach ($metademands_data as $form_step => $data) {
                        $docitem = null;
                        foreach ($data as $form_metademands_id => $line) {
                            Form_Value::setFormValues(
                                $_POST['metademands_id'],
                                $line['form'],
                                $post,
                                $form_new_id,
                            );
                        }
                    }
                }
            } else {
                $KO = true;
            }
        }
    }
}
if ($KO === false) {
    echo 0;
} else {
    echo $KO;
}
