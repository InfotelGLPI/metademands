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
use GlpiPlugin\Metademands\Config;
use GlpiPlugin\Metademands\Field;
use GlpiPlugin\Metademands\Group;
use GlpiPlugin\Metademands\Menu;
use GlpiPlugin\Metademands\Metademand;
use GlpiPlugin\Metademands\Stepform;
use GlpiPlugin\Metademands\Wizard;
use GlpiPlugin\Resources\Resource;
use GlpiPlugin\Servicecatalog\Main;
use GlpiPlugin\Metademands\Profile;

// Page guard. The menu entry (setup.php) and the helpdesk tile
// (MetademandPageTile::isAvailable()) gate on the first two rights, and
// ajax/set_session.php already replays them; the third one covers the other way in,
// Stepform::showPendingForm() redirecting here to fill a step (src/Stepform.php:875),
// whose own entry point front/stepform.php accepts plugin_metademands_fillform alone.
// Without this check the wizard was reachable by direct URL with no plugin right at
// all: Wizard::showWizard() only replays Group::isUserHaveRight(), which returns true
// by default when no group is set on the meta-demand, so a profile deliberately
// created without any right could still list, open and submit meta-demands.
Session::checkSeveralRightsOr([
    'plugin_metademands' => READ,
    'plugin_metademands_createmeta' => READ,
    'plugin_metademands_fillform' => READ,
]);

global $CFG_GLPI;

$wizard = new Wizard();
$metademands = new Metademand();
$fields = new Field();

// Fix for parameter display_type 0
if (!empty($_POST)) {
    $_GET = $_POST;
}

if (empty($_POST['metademands_id'])) {
    $_POST['metademands_id'] = 0;
}

if (empty($_GET['metademands_id'])) {
    $_GET['metademands_id'] = 0;
}

if (!isset($_GET['meta_type'])) {
    $_GET['meta_type'] = 0;
}

// Both identifiers end up in the session and are replayed by the ajax endpoints, so they are
// reduced to an integer here; whether the session may read that ticket is decided at the sink
// by Metademand::canReadTicket().
if (empty($_GET['tickets_id']) || !is_scalar($_GET['tickets_id'])) {
    $_GET['tickets_id'] = 0;
} else {
    $_GET['tickets_id'] = (int) $_GET['tickets_id'];
}

if (empty($_GET['ancestor_tickets_id']) || !is_scalar($_GET['ancestor_tickets_id'])) {
    $_GET['ancestor_tickets_id'] = 0;
} else {
    $_GET['ancestor_tickets_id'] = (int) $_GET['ancestor_tickets_id'];
}

$ancestor_tickets_id = $_GET['ancestor_tickets_id'];

if (empty($_GET['resources_id']) || !is_scalar($_GET['resources_id'])) {
    $_GET['resources_id'] = 0;
    if (isset($_SESSION['plugin_metademands'][$_GET['metademands_id']]['fields']['resources_id'])
        && !empty($_SESSION['plugin_metademands'][$_GET['metademands_id']]['fields']['resources_id'])) {
        $_GET['resources_id'] = $_SESSION['plugin_metademands'][$_GET['metademands_id']]['fields']['resources_id'];
    } elseif (isset($_SESSION['plugin_metademands'][$_GET['metademands_id']]['fields'])) {
        foreach ($_SESSION['plugin_metademands'][$_GET['metademands_id']]['fields'] as $fieldKey => $field) {
            // Only the field ids: the other keys (_users_id_requester...) are no field
            if (!is_array($field) && is_int($field) && (int) $fieldKey > 0) {
                $metademandsField = new Field();
                $metademandsField->getFromDB($fieldKey);
                if ($metademandsField->getField('item') == Resource::class) {
                    $_GET['resources_id'] = $field;
                    $_SESSION['plugin_metademands'][$_GET['metademands_id']]['fields']['resources_id'] = $field;
                }
            }
        }
    }
} else {
    $_GET['resources_id'] = (int) $_GET['resources_id'];
    $_SESSION['plugin_metademands'][$_GET['metademands_id']]['fields']['resources_id'] = $_GET['resources_id'];
}

if (empty($_GET['resources_step'])) {
    $_GET['resources_step'] = '';
}

if (!empty($_POST['step'])) {
    $_GET['step'] = $_POST['step'];
}

if (empty($_GET['step'])) {
    $_GET['step'] = Metademand::STEP_INIT;
}

$config = new Config();
$config->getFromDB(1);

//unactivate because   ../index.php?redirect=GlpiPlugin\Metademands\Wizard_X is broken
//if (Session::getCurrentInterface() != 'central'
//    && Plugin::isPluginActive('servicecatalog')
//    && ($_GET['step'] == Metademand::STEP_INIT || $_GET['step'] == Metademand::STEP_LIST)
//    && $config->getField('display_buttonlist_servicecatalog') == 0
//    && Session::haveRight(Profile::RIGHT_SERVICECATALOG, READ)) {
//
//    Html::redirect(PLUGIN_SERVICECATALOG_WEBDIR . "/front/main.form.php");
//
//}

// Url Redirect case
if (isset($_GET['id'])) {
    $_GET['metademands_id'] = $_GET['id'];
    $_GET['step'] = Metademand::STEP_SHOW;
    $_GET['tickets_id'] = "0";
}

// One id, an integer, for the entity check below and the form the wizard then loads: "5x7" was
// checked as the meta-demand 57 (getFromDB() keeps every digit) while the fields of the 5 were
// displayed, and an id matching no row skipped the check
$_GET['metademands_id'] = is_scalar($_GET['metademands_id'] ?? null) ? (int) $_GET['metademands_id'] : 0;
$_POST['metademands_id'] = is_scalar($_POST['metademands_id'] ?? null) ? (int) $_POST['metademands_id'] : 0;

if ($_GET['metademands_id'] > 0) {
    if ($metademands->getFromDB($_GET['metademands_id'])) {
        // Inactive, in the trashbin or a template (#377): neither displayed nor created, but rendered by the "Preview"
        // button of its designers (render). The creation itself (step create_metademands) also comes through here:
        // refused to everybody, a render posted along included (Wizard::createMetademands() checks it again).
        $is_unavailable = !$metademands->canBeFilled(
            !empty($_GET['render']) && ($_GET['step'] ?? null) !== Metademand::STEP_CREATE,
        );
        if ($is_unavailable || !Session::haveAccessToEntity($metademands->fields['entities_id'], $metademands->fields['is_recursive'])) {
            $message = $is_unavailable
                ? __('This form is not available', 'metademands')
                : __('This metademand cannot be used with this entity', 'metademands');
            Session::addMessageAfterRedirect($message, false, ERROR);


            if (Session::getCurrentInterface() != 'central'
                && Plugin::isPluginActive('servicecatalog')) {
                Html::redirect(PLUGIN_SERVICECATALOG_WEBDIR . "/front/main.form.php");
            } else {
                Html::redirect($wizard->getFormURL() . "?step=" . Metademand::STEP_INIT);
            }
        }
    }
}

// The basket actions below read the fields of the posted meta-demand, key the session with it
// and put it in the redirection: both identifiers are reduced to an integer, and the entity
// boundary checked above on the displayed meta-demand is replayed on each of them.
$basket_actions = ['update_basket_line', 'delete_basket_line', 'delete_basket_file', 'clear_basket', 'clean_form'];
if (array_intersect_key($_POST, array_flip($basket_actions)) !== []) {
    foreach (['metademands_id', 'form_metademands_id'] as $key) {
        if (!isset($_POST[$key])) {
            continue;
        }
        $_POST[$key] = is_scalar($_POST[$key]) ? (int) $_POST[$key] : 0;
        if ($_POST[$key] === 0) {
            continue;
        }
        $posted_meta = new Metademand();
        if (!$posted_meta->getFromDB($_POST[$key])
            || !Session::haveAccessToEntity($posted_meta->fields['entities_id'], $posted_meta->fields['is_recursive'])
            // Checking the values of a line reads the fields of the form: restricted to its groups, as the
            // wizard. Deleting or clearing the own lines of the caller stays possible.
            || (isset($_POST['update_basket_line'])
                && !(Metademand::canCreate() || Group::isUserHaveRight($posted_meta->getID())))) {
            throw new AccessDeniedHttpException();
        }
    }
    $_POST['step'] = isset($_POST['step']) && is_scalar($_POST['step']) ? (int) $_POST['step'] : Metademand::STEP_SHOW;
}

if (isset($_POST['update_basket_line'])) {

    $line = $_POST['update_basket_line'];
    $KO = false;
    $checks = [];

    if (isset($_POST['field_basket_' . $line])) {

        $content = [];
        // Inactive fields are not in the wizard
        $data = $fields->find(['plugin_metademands_metademands_id' => $_POST['metademands_id'], 'is_active' => 1]);

        foreach ($data as $id => $value) {
            if ($value['type'] == 'radio') {
                if (!isset($_POST['field_basket_' . $line][$id])) {
                    $_POST['field_basket_' . $line][$id] = null;
                }
            }
            if ($value['type'] == 'checkbox') {
                if (!isset($_POST['field_basket_' . $line][$id])) {
                    $_POST['field_basket_' . $line][$id] = "";
                }
            }
            //            if ($value['type'] == 'informations'
            //                || $value['type'] == 'title') {
            //               if (!isset($_POST['field_basket_' . $line][$id])) {
            //                  $_POST['field_basket_' . $line][$id] = "";
            //               }
            //            }
            if ($value['item'] == 'ITILCategory_Metademands') {
                $_POST['field_basket_' . $line][$id] = $_POST['basket_plugin_servicecatalog_itilcategories_id'] ?? 0;
                $_SESSION['plugin_metademands'][$_POST['form_metademands_id']]['fields'][$id] = $_POST['field_basket_' . $line][$id];
            }
            $fieldname = 'field_basket_' . $line;

            $checks[] = Wizard::checkvalues($value, $id, $_POST, $fieldname, true);
        }
    }
    foreach ($checks as $check) {
        if ($check['result'] == true) {
            $KO = true;
        }
        //not used
        $content = array_merge($content, $check['content']);
    }

    if ($KO === false) {
        $basketline = new Basketline();
        $basketline->updateFromBasket($_POST, $line);
    }

    Html::redirect(
        $wizard->getFormURL(
        ) . "?metademands_id=" . $_POST['metademands_id'] . "&step=" . Metademand::STEP_SHOW,
    );
} elseif (isset($_POST['delete_basket_line'])) {
    $basketline = new Basketline();
    $basketline->deleteFromBasket($_POST);

    Html::redirect(
        $wizard->getFormURL(
        ) . "?metademands_id=" . $_POST['metademands_id'] . "&step=" . Metademand::STEP_SHOW,
    );
} elseif (isset($_POST['delete_basket_file'])) {
    $basketline = new Basketline();
    $basketline->deleteFileFromBasket($_POST);

    Html::redirect(
        $wizard->getFormURL(
        ) . "?metademands_id=" . $_POST['metademands_id'] . "&step=" . Metademand::STEP_SHOW,
    );
} elseif (isset($_POST['clear_basket'])) {
    $basketline = new Basketline();
    $basketline->deleteByCriteria([
        'plugin_metademands_metademands_id' => $_POST['metademands_id'],
        'users_id' => Session::getLoginUserID(),
    ]);

    Html::redirect(
        $wizard->getFormURL(
        ) . "?metademands_id=" . $_POST['metademands_id'] . "&step=" . Metademand::STEP_SHOW,
    );
} elseif (isset($_POST['clean_form'])) {
    unset($_SESSION['plugin_metademands']);
    Html::redirect($wizard->getFormURL() . "?metademands_id=" . $_POST['metademands_id'] . "&step=" . $_POST['step']);
} else {
    // A step with a single choice skips to the next page: redirect before the header, which
    // displays and clears the messages of the session (the success message of a creation
    // was lost on the way to the only type or the only meta-demand).
    $auto_redirect = Wizard::getAutoRedirectUrl($_GET['step'], $_GET['meta_type']);
    if ($auto_redirect !== null) {
        Html::redirect($auto_redirect);
    }

    $name = __('Create a metademand', 'metademands');
    if ($metademands->getFromDB($_GET['metademands_id'])) {
        $name = Wizard::getMetademandTypeName(
            $metademands->fields['object_to_create'],
            $metademands->fields['type'],
        );
    }

    //Default wizard
    if (Session::getCurrentInterface() == 'central') {
        Html::header($name, '', "helpdesk", Menu::class, "wizard");
    } else {
        if (Plugin::isPluginActive('servicecatalog')
            && Session::haveRight(Profile::RIGHT_SERVICECATALOG, READ)) {
            Main::showDefaultHeaderHelpdesk($name);
        } else {
            Html::helpHeader($name);
        }
    }

    if (isset($_SESSION['metademands_hide'])) {
        unset($_SESSION['metademands_hide']);
    }
    if (isset($_SESSION['metademands_child_meta'])) {
        unset($_SESSION['metademands_child_meta']);
    }
    $itilcategories_id = 0;
    if (isset($_GET['itilcategories_id']) && $_GET['itilcategories_id'] > 0) {
        $itilcategories_id = $_GET['itilcategories_id'];
    }
    //      if (!isset($_GET['itilcategories_id']) && isset($_SESSION['servicecatalog']['sc_itilcategories_id'])) {
    //         $itilcategories_id = $_SESSION['servicecatalog']['sc_itilcategories_id'];
    //      }


    $options = [
        'step' => $_GET['step'],
        'metademands_id' => $_GET['metademands_id'],
        'preview' => false,
        'tickets_id' => $_GET['tickets_id'],
        'ancestor_tickets_id' => $_GET['ancestor_tickets_id'],
        'resources_id' => $_GET['resources_id'],
        'resources_step' => $_GET['resources_step'],
        'itilcategories_id' => $itilcategories_id,
        'defaultvalues' =>  $_GET['field'] ?? [],
        // "Preview" button of the "Wizard creation" tab (Wizard::showWizard() checks the right)
        'render' => !empty($_GET['render']),
    ];

    if (isset($_GET['see_form']) && $_GET['see_form'] > 0) {
        $options['seeform'] = true;
    }
    // Cast before the comparison, not after: in PHP 8 a non-numeric string compared with
    // an integer is compared AS A STRING, so a payload starting with a digit is > 0 and
    // this guard filtered nothing. The value reaches a JavaScript literal through
    // Wizard::getDefaultParams(). Same normalization as src/Basketline.php:160 and
    // src/Fields/Basket.php:1457, which build the very same query string.
    $current_ticket_id = (int) ($_GET['current_ticket_id'] ?? 0);
    if ($current_ticket_id > 0) {
        $options['current_ticket_id'] = $current_ticket_id;
    }
    if (isset($_GET['meta_validated'])) {
        if ($_GET['meta_validated'] > 0) {
            $options['meta_validated'] = true;
        } else {
            $options['meta_validated'] = false;
        }
    }
    if (isset($_GET['meta_type'])) {
        $options['meta_type'] = $_GET['meta_type'];
    }
    if (!isset($_GET['step'])) {
        $options['step'] = Metademand::STEP_INIT;
    }

    // The step form being filled (ajax/loadstepform.php) is not announced as waiting
    Stepform::showWaitingWarning(
        (int) ($_SESSION['plugin_metademands'][(int) $_GET['metademands_id']]['plugin_metademands_stepforms_id'] ?? 0),
    );

    $wizard->showWizard($options);

    if (Session::getCurrentInterface() != 'central'
        && Plugin::isPluginActive('servicecatalog')
        && Session::haveRight(Profile::RIGHT_SERVICECATALOG, READ)) {
        Main::showNavBarFooter('metademands');
    }


    if (Session::getCurrentInterface() == 'central') {
        Html::footer();
    } else {
        Html::helpFooter();
    }
}
