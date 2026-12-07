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

use Entity;
use Glpi\Tests\DbTestCase;
use GlpiPlugin\Metademands\Config;
use GlpiPlugin\Metademands\Field;
use GlpiPlugin\Metademands\Metademand;
use GlpiPlugin\Metademands\MetademandTask;
use GlpiPlugin\Metademands\Task;
use GlpiPlugin\Metademands\Ticket_Metademand;
use ReflectionProperty;
use Ticket;

/**
 * Entity of the ticket of a child metademand launched after its parent: the destination entity
 * of the link of that parent, the same child metademand being linked by several metademands.
 */
class ChildMetademandDestinationTest extends DbTestCase
{
    public function setUp(): void
    {
        global $DB;

        parent::setUp();

        // Config singleton reloaded, and its row present (required by addObjects())
        (new ReflectionProperty(Config::class, 'instance'))->setValue(null, null);
        if (!countElementsInTable(Config::getTable())) {
            $DB->insert(Config::getTable(), [
                'id'                    => 1,
                'create_pdf'            => 0,
                'show_form_changes'     => 0,
                'childs_parent_content' => 0,
            ]);
        }

        $this->login();
        // A fresh test install does not grant the plugin rights to the profile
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

    /**
     * A child metademand launched by a task of a parent metademand, its ticket created in an
     * entity (null: the active one).
     */
    private function linkChild(Metademand $parent, Metademand $child, ?int $destination): void
    {
        $task = $this->createItem(Task::class, [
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
            'destination_entities_id'           => $destination ?? -1,
        ], ['destination_entities_id']);
    }

    /**
     * Ticket of a metademand, as addObjects() leaves it for the child metademands it launches.
     */
    private function createAncestorTicket(?Metademand $metademand): int
    {
        $ticket = $this->createItem(Ticket::class, [
            'name'        => 'Ancestor',
            'content'     => 'Ancestor',
            'entities_id' => $this->getTestRootEntity(true),
        ]);
        if ($metademand !== null) {
            $this->createItem(Ticket_Metademand::class, [
                'plugin_metademands_metademands_id' => $metademand->getID(),
                'tickets_id'                        => $ticket->getID(),
            ]);
        }

        return $ticket->getID();
    }

    /**
     * Fill the child metademand after the ticket of its parent: the entity of its ticket.
     */
    private function createChildTicket(Metademand $child, int $ancestor_tickets_id): int
    {
        $field = $this->createItem(Field::class, [
            'plugin_metademands_metademands_id' => $child->getID(),
            'type'                              => 'text',
            'name'                              => 'Text',
            'rank'                              => 1,
            'order'                             => 1,
            'entities_id'                       => $this->getTestRootEntity(true),
        ]);
        $_SESSION['plugin_metademands'][$child->getID()]['ancestor_tickets_id'] = $ancestor_tickets_id;

        Metademand::addObjects($child->getID(), ['fields' => [$field->getID() => 'Value']]);

        $links = (new Ticket_Metademand())->find(['plugin_metademands_metademands_id' => $child->getID()]);
        $this->assertCount(1, $links);
        $ticket = new Ticket();
        $this->assertTrue($ticket->getFromDB((int) current($links)['tickets_id']));

        return (int) $ticket->fields['entities_id'];
    }

    public function testChildLinkedBySeveralMetademandsTakesTheEntityOfItsParent(): void
    {
        $child_1 = getItemByTypeName(Entity::class, '_test_child_1', true);
        $child_2 = getItemByTypeName(Entity::class, '_test_child_2', true);
        $child   = $this->createMetademand('Child');
        $parents = [];
        foreach ([null, $child_1, $child_2] as $i => $destination) {
            $parents[$i] = $this->createMetademand('Parent ' . $i);
            $this->linkChild($parents[$i], $child, $destination);
        }

        $this->assertSame($child_1, $this->createChildTicket($child, $this->createAncestorTicket($parents[1])));
    }

    public function testChildOfAParentWithoutDestinationStaysInTheActiveEntity(): void
    {
        $child   = $this->createMetademand('Child');
        $parent  = $this->createMetademand('Parent');
        $this->linkChild($parent, $child, null);
        $this->linkChild($this->createMetademand('Other parent'), $child, getItemByTypeName(Entity::class, '_test_child_2', true));

        $this->assertSame($this->getTestRootEntity(true), $this->createChildTicket($child, $this->createAncestorTicket($parent)));
    }

    public function testUnknownParentOfAChildLinkedSeveralTimesKeepsTheActiveEntity(): void
    {
        $child = $this->createMetademand('Child');
        $this->linkChild($this->createMetademand('Parent 1'), $child, getItemByTypeName(Entity::class, '_test_child_1', true));
        $this->linkChild($this->createMetademand('Parent 2'), $child, getItemByTypeName(Entity::class, '_test_child_2', true));

        $this->assertSame($this->getTestRootEntity(true), $this->createChildTicket($child, $this->createAncestorTicket(null)));
    }

    public function testChildLinkedOnceKeepsItsDestination(): void
    {
        $child_1 = getItemByTypeName(Entity::class, '_test_child_1', true);
        $child   = $this->createMetademand('Child');
        $this->linkChild($this->createMetademand('Parent'), $child, $child_1);

        // Ticket of the parent not known as one of its requests: the only link is used, as before
        $this->assertSame($child_1, $this->createChildTicket($child, $this->createAncestorTicket(null)));
    }
}
