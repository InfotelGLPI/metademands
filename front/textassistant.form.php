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
use GlpiPlugin\Metademands\Menu;
use GlpiPlugin\Metademands\Metademand;
use GlpiPlugin\Metademands\TextAssistant;

// Fields added to an existing meta-demand, or a new meta-demand
$metademand     = null;
$metademands_id = (int) ($_POST['plugin_metademands_metademands_id'] ?? $_GET['plugin_metademands_metademands_id'] ?? 0);
if ($metademands_id > 0) {
    $metademand = new Metademand();
    $metademand->check($metademands_id, UPDATE);
} elseif (!Metademand::canCreate()) {
    throw new AccessDeniedHttpException();
}

$input = [
    'name'             => (string) ($_POST['name'] ?? ''),
    'object_to_create' => (string) ($_POST['object_to_create'] ?? 'Ticket'),
    'type'             => (int) ($_POST['type'] ?? Ticket::DEMAND_TYPE),
    'is_recursive'     => (int) ($_POST['is_recursive'] ?? 0),
    'description'      => (string) ($_POST['description'] ?? ''),
    'mode'             => TextAssistant::getMode((string) ($_POST['mode'] ?? '')),
];

$assistant_url = TextAssistant::getFormURL()
    . ($metademand !== null ? '?plugin_metademands_metademands_id=' . $metademand->getID() : '');

if (isset($_POST['create'])) {
    $first_rank = $metademand !== null ? TextAssistant::getFirstFreeBlock($metademand->getID()) : 1;
    $decoded    = json_decode((string) ($_POST['structure'] ?? ''), true);
    $normalized = TextAssistant::normalizeStructure($decoded, $first_rank);
    if ($normalized['structure']['blocks'] === []) {
        Session::addMessageAfterRedirect(__s('There is nothing to create. Analyze a description first.', 'metademands'), false, ERROR);
        Html::redirect($assistant_url);
    }

    if ($metademand !== null) {
        $created = TextAssistant::createFields($metademand, $normalized['structure']);
        Session::addMessageAfterRedirect(htmlescape(sprintf(__('%d fields were added.', 'metademands'), $created)));
        Html::redirect(Metademand::getFormURLWithID($metademand->getID()));
    }

    $id = TextAssistant::createMetademand($input, $normalized['structure']);
    if ($id > 0) {
        Html::redirect(Metademand::getFormURLWithID($id));
    }
    Html::redirect($assistant_url);
}

$params = ['metademand' => $metademand, 'input' => $input];

if (isset($_POST['analyze'])) {
    // The provider call releases the session lock: the result is displayed now, no redirect
    $first_rank = $metademand !== null ? TextAssistant::getFirstFreeBlock($metademand->getID()) : 1;
    $params     = array_merge($params, TextAssistant::analyze($input['description'], $input['mode'], $first_rank, $metademand));
}

Html::header(TextAssistant::getTypeName(), '', 'helpdesk', Menu::class);
TextAssistant::showForm($params);
Html::footer();
