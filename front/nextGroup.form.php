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

use GlpiPlugin\Metademands\Step;

// This entry point mutates the workflow state of a step form and echoes a confirmation,
// so it carries the same gate as front/stepform.php, the entry point of that surface.
// The step form itself is then bound to its holder by Step::nextUser() (Stepform::isHeldBy()).
// It replaces a Session::checkLoginUser() that was dead code on a routed GLPI 11 entry point,
// authentication being enforced by the framework.
Session::checkSeveralRightsOr([
    'plugin_metademands' => READ,
    'plugin_metademands_fillform' => READ,
]);

// We manage the display of the drop-down lists of the groups of the next
// and/or the display of the drop-down lists of the users linked to the group
$user_id = Session::getLoginUserID();

if (isset($_POST['action']) && $_POST['action'] == 'nextUser') {
    // The user chosen in the modal: Step::nextUser() reads it back from the session to check it
    if (isset($_POST['next_users_id'])
        && $_POST['next_users_id'] != 0) {
        $_SESSION['plugin_metademands_step'][$user_id]['users_id_dest'] = $_POST['next_users_id'];
    }
    // The user posted above is staged in the session because nextUser() reads it back
    // from there to validate it. Drop the staged destination whatever happens, so a
    // destination rejected by nextUser() cannot outlive the request it came with.
    // Only the destination keys are dropped: clearing the whole namespace also
    // threw away the wizard context of every other meta-demand, which is keyed by
    // metademands_id in the same array and may be open in another tab.
    try {
        $KO = Step::nextUser();
    } finally {
        foreach (['update_stepform', 'groups_id_dest', 'users_id_dest'] as $staged_key) {
            unset($_SESSION['plugin_metademands_step'][$user_id][$staged_key]);
        }
    }

    if ($KO === false) {
        // Who the request was actually sent to (Step::nextUser()), not what was posted: the first
        // group of the block when none was chosen, the supervisor in the supervisor mode
        $sent_to = $_SESSION['plugin_metademands_step'][$user_id]['sent_to'] ?? [];
        unset($_SESSION['plugin_metademands_step'][$user_id]['sent_to']);
        $_SESSION['plugin_metademands_step'][$user_id]['redirect_wizard'] = true;

        // Group and user names are stored unescaped (GLPI 10+/11); this legacy echo path
        // is not Twig-autoescaped, so neutralize them before they are embedded in the
        // confirmation alert to prevent stored XSS. A miss leaves the name empty rather
        // than reading the fields of an unloaded object.
        $group_name = '';
        $group      = new Group();
        if ((int) ($sent_to['groups_id_dest'] ?? 0) > 0 && $group->getFromDB((int) $sent_to['groups_id_dest'])) {
            $group_name = htmlspecialchars((string) $group->fields['name'], ENT_QUOTES, 'UTF-8');
        }
        if ((int) ($sent_to['users_id_dest'] ?? 0) > 0) {
            $user_name = htmlspecialchars((string) getUserName((int) $sent_to['users_id_dest']), ENT_QUOTES, 'UTF-8');
            $msg       = sprintf(
                __('The form has been sent to user %s from group %s, you can close the window', 'metademands'),
                $user_name,
                $group_name,
            );
        } else {
            $msg = sprintf(
                __('The form has been sent to the group %s, you can close the window', 'metademands'),
                $group_name,
            );
        }
        $level = 'alert-info';
    } else {
        // The reason (Step::nextUser()) follows, the messages after redirect being displayed by the footer
        $msg   = __('A problem occurred, the form was not sent', 'metademands');
        $level = 'alert-danger';
    }

    Html::popHeader(__('Next recipient', 'metademands'), '', true);
    echo "<div class='alert $level d-flex'>$msg</div>";
    Html::popFooter();

} else {
    Html::popHeader(__('Next recipient', 'metademands'));
    Step::showModalForm();
    Html::popFooter();
}
