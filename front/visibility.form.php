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

use GlpiPlugin\Metademands\Metademand;
use GlpiPlugin\Metademands\Visibility;

$visibility = new Visibility();

if (isset($_POST['add_visibilities'])) {
    // One plain positive integer, as the groups (front/group.form.php)
    $_POST['plugin_metademands_metademands_id'] = Metademand::getPostedId(
        $_POST['plugin_metademands_metademands_id'] ?? null,
    );
    // The right on the parent meta-demand and its entity
    $visibility->check(-1, UPDATE, $_POST);

    // check() authorises the parent, not the posted values: existing profiles only, and users
    // the dropdown offers (a profile in the entities of the session)
    $posted_profiles = array_map('intval', (array) ($_POST['profiles_id'] ?? []));
    $posted_users    = array_map('intval', (array) ($_POST['users_id'] ?? []));
    $posted_profiles = array_values(array_unique(array_filter($posted_profiles)));
    $posted_users    = array_values(array_unique(array_filter($posted_users)));

    $profiles = Visibility::filterExistingProfiles($posted_profiles);
    $users    = Visibility::filterReachableUsers($posted_users);
    if (count($profiles) < count($posted_profiles) || count($users) < count($posted_users)) {
        Session::addMessageAfterRedirect($visibility->getErrorMessage(ERROR_RIGHT), false, ERROR);
    }

    $items = array_merge(
        array_map(static fn(int $id): array => ['itemtype' => Profile::class, 'items_id' => $id], $profiles),
        array_map(static fn(int $id): array => ['itemtype' => User::class, 'items_id' => $id], $users),
    );
    foreach ($items as $item) {
        $visibility->add($item + [
            'plugin_metademands_metademands_id' => $_POST['plugin_metademands_metademands_id'],
        ]);
    }
}

Html::back();
