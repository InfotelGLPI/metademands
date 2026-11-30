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
use GlpiPlugin\Metademands\Metademand;
use GlpiPlugin\Metademands\Stepform;
use GlpiPlugin\Metademands\Stepform_Value;
use GlpiPlugin\Metademands\Wizard;

header("Content-Type: application/json; charset=UTF-8");

Html::header_nocache();

// Page guard. Gate on the same rights as the wizard entry point
// (front/wizard.form.php), the only way in to this route, exactly as the
// neighbouring ajax/condition.php does.
// Filling a step is precisely what plugin_metademands_fillform covers; the
// ownership test below binds the request to one step-form, not to a profile.
Session::checkSeveralRightsOr([
    'plugin_metademands' => READ,
    'plugin_metademands_createmeta' => READ,
    'plugin_metademands_fillform' => READ,
]);

$metademands = new Metademand();
$wizard      = new Wizard();
$form        = new Stepform();

// A step-form may only be loaded by its holder (Stepform::isHeldBy()): its direct
// destinee, or a member of the destination group when not assigned to a specific
// user. Neither its last sender nor its former actors, who may still read or cancel
// it. Mirrors Stepform::getWaitingForms() and prevents IDOR by id enumeration.
$form_id  = (int) ($_POST['plugin_metademands_stepforms_id'] ?? 0);
$users_id = (int) Session::getLoginUserID();

$can_load = $form->getFromDB($form_id) && $form->isHeldBy($users_id);
if (!$can_load) {
    throw new AccessDeniedHttpException();
}

// The meta-demand is derived from the step-form itself instead of being taken
// from the client: the two ids arrive as separate POST fields and nothing tied
// them together, so a legitimate owner of one step-form could key the session
// state of an unrelated meta-demand. Entity access is required on it as well,
// like ajax/loadform.php and ajax/loaddraft.php already do.
$metademands_id = (int) $form->fields['plugin_metademands_metademands_id'];
if (
    !$metademands->getFromDB($metademands_id)
    || !Session::haveAccessToEntity(
        $metademands->fields['entities_id'],
        $metademands->fields['is_recursive'],
    )
    // A request of a form still filled step by step, which did not become a template. Whatever the
    // interface: a request already started stays step by step (Configstep::isStepByStepActive())
    || (int) $metademands->fields['step_by_step_mode'] !== 1
    || (int) ($metademands->fields['is_template'] ?? 0) !== 0
) {
    throw new AccessDeniedHttpException();
}

unset($_SESSION['plugin_metademands']);
Stepform_Value::loadFormValues($metademands_id, $form_id);
$form_name = $form->getField('name');

$_SESSION['plugin_metademands'][$metademands_id]['fields']['_users_id_requester'] = $_POST['_users_id_requester'];
// Case of simple ticket convertion

// Resources id
if (isset($_POST['resources_id'])) {
    $_SESSION['plugin_metademands'][$metademands_id]['fields']['resources_id'] = $_POST['resources_id'];
    // Resources step
    $_SESSION['plugin_metademands'][$metademands_id]['fields']['resources_step'] = $_POST['resources_step'];
}

//Category id if have category field
$_SESSION['plugin_metademands'][$metademands_id]['field_plugin_servicecatalog_itilcategories_id'] = $_POST['field_plugin_servicecatalog_itilcategories_id'] ?? 0;
$_SESSION['plugin_metademands'][$metademands_id]['field_plugin_servicecatalog_itilcategories_id'] =
    (isset($_POST['basket_plugin_servicecatalog_itilcategories_id'])
        && $_SESSION['plugin_metademands'][$metademands_id]['field_plugin_servicecatalog_itilcategories_id'] == 0) ? $_POST['basket_plugin_servicecatalog_itilcategories_id'] : 0;
//    $_SESSION['plugin_metademands'][$metademands_id]['field_type']                                    = $metademands->fields['type'];
$_SESSION['plugin_metademands'][$metademands_id]['plugin_metademands_stepforms_id']               = $form_id;
$_SESSION['plugin_metademands'][$metademands_id]['block_id']                                      = $form->fields['block_id'];

echo 0;
