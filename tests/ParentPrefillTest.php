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
use GlpiPlugin\Metademands\FieldCustomvalue;
use GlpiPlugin\Metademands\FieldParameter;
use GlpiPlugin\Metademands\Metademand;
use GlpiPlugin\Metademands\MetademandTask;
use GlpiPlugin\Metademands\Task;
use Ticket;

/**
 * A field of a child metademand prefilled with the value of a field of its parent (session only).
 */
class ParentPrefillTest extends DbTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->login();
        $_SESSION['glpiactiveprofile'][Metademand::$rightname] = ALLSTANDARDRIGHT;
    }

    public function tearDown(): void
    {
        unset($_SESSION['plugin_metademands']);
        parent::tearDown();
    }

    private function createMetademand(string $name): Metademand
    {
        return $this->createItem(Metademand::class, [
            'name'             => $name,
            'entities_id'      => $this->getTestRootEntity(true),
            'is_recursive'     => 1,
            'is_active'        => 1,
            'object_to_create' => 'Ticket',
            'type'             => Ticket::DEMAND_TYPE,
        ]);
    }

    private function createField(Metademand $meta, string $type, string $name): Field
    {
        return $this->createItem(Field::class, [
            'plugin_metademands_metademands_id' => $meta->getID(),
            'type'                              => $type,
            'name'                              => $name,
            'rank'                              => 1,
            'order'                             => 1,
            'entities_id'                       => $this->getTestRootEntity(true),
        ]);
    }

    /**
     * @return array{0: Metademand, 1: Metademand}
     */
    private function createParentAndChild(): array
    {
        $parent = $this->createMetademand('Parent');
        $child  = $this->createMetademand('Child');
        $task   = $this->createItem(Task::class, [
            'plugin_metademands_metademands_id' => $parent->getID(),
            'type'                              => Task::METADEMAND_TYPE,
            'level'                             => 1,
            'entities_id'                       => $this->getTestRootEntity(true),
            'block_use'                         => '[]',
        ]);
        $this->createItem(MetademandTask::class, [
            'plugin_metademands_tasks_id'       => $task->getID(),
            'plugin_metademands_metademands_id' => $child->getID(),
            'entities_id'                       => $this->getTestRootEntity(true),
            'destination_entities_id'           => -1,
        ], ['destination_entities_id']);

        return [$parent, $child];
    }

    /** The definition of a child field as the wizard gives it to getParentPrefillValue() */
    private function definition(Field $child_field, Field $parent_field): array
    {
        $this->createItem(FieldParameter::class, [
            'plugin_metademands_fields_id' => $child_field->getID(),
            'parent_fields_id'             => $parent_field->getID(),
        ]);

        return $child_field->fields + ['parent_fields_id' => $parent_field->getID()];
    }

    public function testTextValueIsTakenFromTheSession(): void
    {
        [$parent, $child] = $this->createParentAndChild();
        $parent_field = $this->createField($parent, 'text', 'Name');
        $child_field  = $this->createField($child, 'text', 'Name');
        $data         = $this->definition($child_field, $parent_field);

        $_SESSION['plugin_metademands'][$parent->getID()]['fields'][$parent_field->getID()] = 'Alice';

        $this->assertSame(['value' => 'Alice'], Field::getParentPrefillValue($data));
    }

    public function testNothingWithoutSessionOfTheParent(): void
    {
        [$parent, $child] = $this->createParentAndChild();
        $parent_field = $this->createField($parent, 'text', 'Name');
        $child_field  = $this->createField($child, 'text', 'Name');

        $this->assertNull(Field::getParentPrefillValue($this->definition($child_field, $parent_field)));
    }

    public function testFieldOfAnotherTypeIsIgnored(): void
    {
        [$parent, $child] = $this->createParentAndChild();
        $parent_field = $this->createField($parent, 'textarea', 'Name');
        $child_field  = $this->createField($child, 'text', 'Name');
        $data         = $this->definition($child_field, $parent_field);
        $_SESSION['plugin_metademands'][$parent->getID()]['fields'][$parent_field->getID()] = 'Alice';

        $this->assertNull(Field::getParentPrefillValue($data));
    }

    public function testCustomValuesAreMatchedByLabel(): void
    {
        [$parent, $child] = $this->createParentAndChild();
        $parent_field = $this->createField($parent, 'radio', 'Choice');
        $child_field  = $this->createField($child, 'radio', 'Choice');
        $ids = [];
        foreach (['parent' => [$parent_field, ['Red', 'Blue']], 'child' => [$child_field, ['Blue', 'Green']]] as $key => [$field, $names]) {
            foreach ($names as $rank => $name) {
                $ids[$key][$name] = $this->createItem(FieldCustomvalue::class, [
                    'plugin_metademands_fields_id' => $field->getID(),
                    'name'                         => $name,
                    'rank'                         => $rank,
                ])->getID();
            }
        }
        $data = $this->definition($child_field, $parent_field);

        $_SESSION['plugin_metademands'][$parent->getID()]['fields'][$parent_field->getID()] = $ids['parent']['Blue'];
        $this->assertSame(['value' => $ids['child']['Blue']], Field::getParentPrefillValue($data));

        // No equivalent in the child
        $_SESSION['plugin_metademands'][$parent->getID()]['fields'][$parent_field->getID()] = $ids['parent']['Red'];
        $this->assertNull(Field::getParentPrefillValue($data));
    }
}
