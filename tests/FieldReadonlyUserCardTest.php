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

namespace GlpiPlugin\Metademands\Tests;

use Glpi\Tests\DbTestCase;
use GlpiPlugin\Metademands\Field;
use GlpiPlugin\Metademands\Fields\Dropdownobject;
use GlpiPlugin\Metademands\Metademand;
use User;

/**
 * A read-only user field shows a name and posts a hidden input: its identity card follows that
 * hidden input, which an option of another field may fill (public/scripts/wizard_form.js).
 */
class FieldReadonlyUserCardTest extends DbTestCase
{
    public function testTheCardFollowsTheHiddenInput(): void
    {
        $this->login();
        $metademand = $this->createItem(Metademand::class, [
            'name'             => 'Readonly card ' . mt_rand(),
            'entities_id'      => 0,
            'is_recursive'     => 1,
            'object_to_create' => 'Ticket',
            'type'             => 0,
        ]);
        $field = $this->createItem(Field::class, [
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'type'                              => 'dropdown_object',
            'item'                              => User::class,
            'name'                              => 'Approver',
            'rank'                              => 1,
            'order'                             => 1,
            'entities_id'                       => 0,
        ], ['order']);
        $data = $field->fields + [
            'display_type'                        => 1,
            'default_use_id_requester'            => 0,
            'default_use_id_requester_supervisor' => 0,
            'link_to_user'                        => 0,
            'readonly'                            => 1,
            'is_mandatory'                        => 0,
            'custom'                              => '',
        ];

        ob_start();
        Dropdownobject::showWizardField($data, 'field', 0, false, 0);
        $html = (string) ob_get_clean();

        // The hidden input carries an id, its name is marked as a read-only display
        $this->assertMatchesRegularExpression('/id=["\'](readonly_field_' . $field->getID() . '_?\d+)["\']/', $html);
        preg_match('/id=["\'](readonly_field_' . $field->getID() . '_?\d+)["\']/', $html, $match);
        $hidden_id = $match[1];
        $this->assertStringContainsString('data-md-readonly-display="field[' . $field->getID() . ']"', $html);

        // The card is loaded from it and reloaded when it changes, never from a missing dropdown
        $this->assertStringContainsString('$("#' . $hidden_id . '").val()', $html);
        $this->assertStringContainsString("$('#" . $hidden_id . "').on('change'", $html);
        $this->assertStringContainsString('tooltip_user' . $field->getID(), $html);
        $this->assertStringNotContainsString('dropdown_field', $html);
    }
}
