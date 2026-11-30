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
use GlpiPlugin\Metademands\Group;
use GlpiPlugin\Metademands\Metademand;
use GlpiPlugin\Metademands\Step;

if (strpos($_SERVER['PHP_SELF'], "getNextMessage.php")) {
    header("Content-Type: text/html; charset=UTF-8");
    Html::header_nocache();
}

// Reading a step message is a wizard operation: gate it like ajax/set_session.php, and bind it
// to a meta-demand the caller may actually reach, so the identifier cannot be enumerated to
// harvest the step messages of other entities.
Session::checkSeveralRightsOr([
    'plugin_metademands' => READ,
    'plugin_metademands_createmeta' => READ,
]);

$metademands = new Metademand();
if (
    !$metademands->getFromDB((int) $_POST['plugin_metademands_metademands_id'])
    || !Session::haveAccessToEntity($metademands->fields['entities_id'], $metademands->fields['is_recursive'])
    // The groups the form is restricted to, as the wizard; the next actors of a step form (loaded by
    // ajax/loadstepform.php, which checks them) need not be in them
    || !(
        Metademand::canCreate()
        || Group::isUserHaveRight($metademands->getID())
        || ($_SESSION['plugin_metademands'][$metademands->getID()]['plugin_metademands_stepforms_id'] ?? 0) > 0
    )
) {
    throw new AccessDeniedHttpException();
}
$block_id = (int) $_POST['block_id'];

if ($metademands->fields['step_by_step_mode'] == 1
) {
    $submitmsg = $submitstepmsg =  __('Your form will be redirected to another group of people who will complete the following information.', 'metademands');

    $msg = Step::getMsgForNextBlock($metademands->getID(), $block_id);
    if ($msg) {
        $submitmsg = $msg;
        $submitstepmsg = $msg;
        // The step message is a plain-text field (see step_form.html.twig, enable_richtext=false)
        // configured by a form manager and shown to end users: escape it to prevent stored XSS.
        echo htmlspecialchars((string) $msg, ENT_QUOTES, 'UTF-8');
    } else {
        echo "";
    }
}
