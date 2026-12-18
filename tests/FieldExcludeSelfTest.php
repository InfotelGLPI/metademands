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
use GlpiPlugin\Metademands\FieldParameter;
use GlpiPlugin\Metademands\Fields\Dropdownobject;
use GlpiPlugin\Metademands\Metademand;
use Session;
use User;

/**
 * "Cannot select oneself" of a user field: the user filling the form is neither offered nor
 * preselected, and dropped when the browser posts him anyway.
 */
class FieldExcludeSelfTest extends DbTestCase
{
    private function createUserField(bool $exclude_self): Field
    {
        $metademand = $this->createItem(Metademand::class, [
            'name'             => 'Exclude self ' . mt_rand(),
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
        $this->createItem(FieldParameter::class, [
            'plugin_metademands_fields_id' => $field->getID(),
            'custom'                       => FieldParameter::_serialize(['exclude_self' => $exclude_self ? '1' : '0']),
        ], ['custom']);

        return $field;
    }

    public function testStorage(): void
    {
        $this->assertTrue(FieldParameter::isSelfExcluded(['exclude_self' => '1']));
        $this->assertTrue(FieldParameter::isSelfExcluded(FieldParameter::_serialize(['exclude_self' => '1', 'user_group' => 0])));
        $this->assertFalse(FieldParameter::isSelfExcluded(['exclude_self' => '0']));
        $this->assertFalse(FieldParameter::isSelfExcluded(['member_groups' => '3']));
        $this->assertFalse(FieldParameter::isSelfExcluded(''));
    }

    public function testTheSubmitterIsDroppedWhenPosted(): void
    {
        $this->login();
        $me    = (int) Session::getLoginUserID();
        $other = (int) getItemByTypeName(User::class, 'tech', true);

        foreach ([true, false] as $exclude_self) {
            $field     = $this->createUserField($exclude_self);
            $parameter = new FieldParameter();
            $this->assertTrue($parameter->getFromDBByCrit(['plugin_metademands_fields_id' => $field->getID()]));
            $definition = $field->fields + ['custom' => $parameter->fields['custom'], 'link_to_user' => 0];

            $this->assertSame($exclude_self ? '' : $me, Metademand::filterOfferedValue($definition, $me));
            $this->assertSame($other, Metademand::filterOfferedValue($definition, $other));
        }
    }

    public function testTheSubmitterIsNotPreselected(): void
    {
        $this->login();
        $field     = $this->createUserField(true);
        $parameter = new FieldParameter();
        $this->assertTrue($parameter->getFromDBByCrit(['plugin_metademands_fields_id' => $field->getID()]));
        $data = $field->fields + [
            'display_type'                        => 0,
            // Contradicts the option: the option wins
            'default_use_id_requester'            => 1,
            'default_use_id_requester_supervisor' => 0,
            'link_to_user'                        => 0,
            'readonly'                            => 0,
            'is_mandatory'                        => 0,
            'custom'                              => $parameter->fields['custom'],
        ];

        ob_start();
        Dropdownobject::showWizardField($data, 'field', 0, false, 0);
        $html = (string) ob_get_clean();

        $this->assertStringNotContainsString('value="' . Session::getLoginUserID() . '" selected', $html);
    }
}
