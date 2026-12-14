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
use GlpiPlugin\Metademands\Basketline;
use GlpiPlugin\Metademands\Field;
use GlpiPlugin\Metademands\Group;
use GlpiPlugin\Metademands\Metademand;
use GlpiPlugin\Metademands\Wizard;

$metademands_id      = (int) ($_POST['metademands_id'] ?? 0);
$form_metademands_id = (int) ($_POST['form_metademands_id'] ?? 0);

//Add Ajax fields loaded by ulocationUpdate.php etc..
if (isset($_SESSION['plugin_metademands'][$metademands_id]['fields'])) {
    $session_fields = $_SESSION['plugin_metademands'][$metademands_id]['fields'];
    foreach ($session_fields as $name => $session_field) {
        $_POST['field'][$name] = $session_field;
    }
}

$wizard = new Wizard();
$metademands = new Metademand();
$fields = new Field();

if (!$metademands->getFromDB($form_metademands_id) || !$metademands->can($form_metademands_id, READ)
    // The groups the form is restricted to, as on the wizard
    || !($metademands->canCreate() || Group::isUserHaveRight($form_metademands_id))) {
    throw new AccessDeniedHttpException();
}

$KO = false;
$step = Metademand::STEP_SHOW;

$checks = [];
$content = [];
$data = $fields->find([
    'plugin_metademands_metademands_id' => $form_metademands_id,
    // Inactive fields are not in the wizard
    'is_active' => 1,
    //        'is_basket' => 1
]);
//Clean $post & $data & $_POST
//$dataOld = $data;
//$post = $_POST['field'];
// Double appel for prevent order fields
//FieldOption::unsetHidden($data, $post);
//FieldOption::unsetHidden($dataOld, $post);
//$_POST['field'] = $post;

foreach ($data as $id => $value) {
    if ($value['type'] == 'radio') {
        if (!isset($_POST['field'][$id])) {
            $_POST['field'][$id] = null;
        }
    }
    if ($value['type'] == 'checkbox') {
        if (!isset($_POST['field'][$id])) {
            $_POST['field'][$id] = 0;
        }
    }
    if (in_array($value['type'], ['informations', 'forminformation', 'contractinformation'])
        || $value['type'] == 'title') {
        if (!isset($_POST['field'][$id])) {
            $_POST['field'][$id] = 0;
        }
    }
    if ($value['item'] == 'ITILCategory_Metademands') {
        $_POST['field'][$id] = (int) ($_POST['field_plugin_servicecatalog_itilcategories_id'] ?? 0);
        $_SESSION['plugin_metademands'][$form_metademands_id]['fields'][$id] = $_POST['field'][$id];
    }

    $checks[] = Wizard::checkvalues($value, $id, $_POST, 'field');
}

foreach ($checks as $check) {
    if ($check['result'] == true) {
        $KO = true;
    }
    $content = array_merge($content, $check['content']);
}

if ($KO === false && count($content) > 0) {
    $basketline = new Basketline();
    $basketline->addToBasket($content, $form_metademands_id);
} else {
    Session::addMessageAfterRedirect(__("There is a problem with the basket", "metademands"), false, ERROR);
}
echo $KO;
