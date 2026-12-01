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

use CommonITILObject_CommonITILObject;
use Glpi\Tests\DbTestCase;
use GlpiPlugin\Metademands\Field;
use GlpiPlugin\Metademands\FieldParameter;
use GlpiPlugin\Metademands\Metademand;
use GlpiPlugin\Metademands\Ticket_Field;
use GlpiPlugin\Metademands\Ticket_Metademand;
use GlpiPlugin\Metademands\Ticket_Task;
use Ticket;
use Ticket_Ticket;

/**
 * The tickets chosen in a "Ticket" field used as linked tickets are linked to the ticket of the form
 * (Metademand::linkTickets()) and to its sons, those of the later levels included.
 */
class LinkedTicketsSonsTest extends DbTestCase
{
    private function createTicket(string $name): Ticket
    {
        return $this->createItem(Ticket::class, [
            'name'        => $name,
            'content'     => $name,
            'entities_id' => $this->getTestRootEntity(true),
        ]);
    }

    /**
     * A "Ticket" field of the meta-demand, used as linked tickets or not
     */
    private function createTicketField(Metademand $metademand, int $used_by_ticket): Field
    {
        $field = $this->createItem(Field::class, [
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'type'                              => 'dropdown_object',
            'item'                              => Ticket::class,
            'name'                              => 'Ticket ' . $used_by_ticket,
            'rank'                              => 1,
            'order'                             => 1,
            'entities_id'                       => 0,
        ], ['order']);
        $this->createItem(FieldParameter::class, [
            'plugin_metademands_fields_id' => $field->getID(),
            'used_by_ticket'               => $used_by_ticket,
        ]);

        return $field;
    }

    private function link(Ticket $ticket_1, Ticket $ticket_2, int $link): void
    {
        // Not createItem(): a "parent of" link is saved as a "son of" one, the other way round
        $this->assertGreaterThan(0, (new Ticket_Ticket())->add([
            'tickets_id_1' => $ticket_1->getID(),
            'tickets_id_2' => $ticket_2->getID(),
            'link'         => $link,
        ]));
    }

    /**
     * Links between two tickets, whatever their direction
     *
     * @return int[] link types
     */
    private function getLinks(Ticket $ticket_1, Ticket $ticket_2): array
    {
        $links = [];
        foreach ((new Ticket_Ticket())->find([
            'OR' => [
                ['tickets_id_1' => $ticket_1->getID(), 'tickets_id_2' => $ticket_2->getID()],
                ['tickets_id_1' => $ticket_2->getID(), 'tickets_id_2' => $ticket_1->getID()],
            ],
        ]) as $row) {
            $links[] = (int) $row['link'];
        }

        return $links;
    }

    public function testSonsAreLinkedToTheTicketsChosenInTheForm(): void
    {
        $this->login();
        $metademand = $this->createItem(Metademand::class, [
            'name'             => 'Linked tickets',
            'entities_id'      => $this->getTestRootEntity(true),
            'object_to_create' => 'Ticket',
            'type'             => 0,
        ]);
        $single   = $this->createTicketField($metademand, Metademand::LINKED_TICKETS_OPTION);
        $multiple = $this->createTicketField($metademand, Metademand::LINKED_TICKETS_OPTION);
        $other    = $this->createTicketField($metademand, 0);

        $form       = $this->createTicket('Ticket of the form');
        $chosen     = $this->createTicket('Chosen');
        $chosen_2   = $this->createTicket('Chosen in the multiple field');
        $chosen_3   = $this->createTicket('Chosen in the multiple field, already linked to the son');
        $refused    = $this->createTicket('Chosen, refused when the form was sent (no read right)');
        $not_linked = $this->createTicket('Chosen in a field not used as linked tickets');

        // Saved by the submission (Ticket_Field::setTicketFieldsValues(), Metademand::linkTickets())
        foreach ([
            $single->getID()   => (string) $chosen->getID(),
            $multiple->getID() => json_encode([(string) $chosen_2->getID(), (string) $chosen_3->getID(), (string) $refused->getID()]),
            $other->getID()    => (string) $not_linked->getID(),
        ] as $fields_id => $value) {
            $this->createItem(Ticket_Field::class, [
                'tickets_id'                   => $form->getID(),
                'plugin_metademands_fields_id' => $fields_id,
                'value'                        => $value,
                'value2'                       => '',
            ]);
        }
        foreach ([$chosen, $chosen_2, $chosen_3] as $linked) {
            $this->link($form, $linked, CommonITILObject_CommonITILObject::LINK_TO);
        }
        $this->link($form, $not_linked, CommonITILObject_CommonITILObject::LINK_TO);

        // First level son (Metademand::createSonsTickets())
        $son = $this->createTicket('Son');
        $this->link($form, $son, CommonITILObject_CommonITILObject::PARENT_OF);
        $this->link($chosen_3, $son, CommonITILObject_CommonITILObject::DUPLICATE_WITH);
        $this->createItem(Ticket_Task::class, [
            'tickets_id'        => $son->getID(),
            'parent_tickets_id' => $form->getID(),
            'level'             => 1,
        ]);

        $this->assertSame([CommonITILObject_CommonITILObject::LINK_TO], $this->getLinks($son, $chosen));
        $this->assertSame([CommonITILObject_CommonITILObject::LINK_TO], $this->getLinks($son, $chosen_2));
        $this->assertSame([CommonITILObject_CommonITILObject::DUPLICATE_WITH], $this->getLinks($son, $chosen_3), 'already linked');
        $this->assertSame([], $this->getLinks($son, $refused), 'not linked to the ticket of the form');
        $this->assertSame([], $this->getLinks($son, $not_linked), 'field not used as linked tickets');
        $this->assertSame([CommonITILObject_CommonITILObject::SON_OF], $this->getLinks($son, $form));

        // Son of the next level, created when the first one is closed: its parent is the son (addSonTickets())
        $grandson = $this->createTicket('Son of the next level');
        $this->createItem(Ticket_Task::class, [
            'tickets_id'        => $grandson->getID(),
            'parent_tickets_id' => $son->getID(),
            'level'             => 2,
        ]);

        $this->assertSame([CommonITILObject_CommonITILObject::LINK_TO], $this->getLinks($grandson, $chosen));
        $this->assertSame([CommonITILObject_CommonITILObject::LINK_TO], $this->getLinks($grandson, $chosen_2));
        $this->assertSame([CommonITILObject_CommonITILObject::LINK_TO], $this->getLinks($grandson, $chosen_3));
        $this->assertSame([], $this->getLinks($grandson, $refused));

        // Ticket of a sub meta-demand: a son of the ticket of the form, without task row (Metademand::addObjects())
        $sub_metademand_ticket = $this->createTicket('Ticket of a sub meta-demand');
        Metademand::linkSonTickets($sub_metademand_ticket->getID(), $form->getID());
        $this->assertSame([CommonITILObject_CommonITILObject::LINK_TO], $this->getLinks($sub_metademand_ticket, $chosen));
        $this->assertSame([], $this->getLinks($sub_metademand_ticket, $refused));
    }

    public function testTheSonsOfASubMetademandGetTheTicketsOfTheFormThatLaunchedIt(): void
    {
        $this->login();
        $metademand = $this->createItem(Metademand::class, [
            'name'             => 'Linked tickets',
            'entities_id'      => $this->getTestRootEntity(true),
            'object_to_create' => 'Ticket',
            'type'             => 0,
        ]);
        $field  = $this->createTicketField($metademand, Metademand::LINKED_TICKETS_OPTION);
        $form   = $this->createTicket('Ticket of the form');
        $chosen = $this->createTicket('Chosen');
        $this->createItem(Ticket_Field::class, [
            'tickets_id'                   => $form->getID(),
            'plugin_metademands_fields_id' => $field->getID(),
            'value'                        => (string) $chosen->getID(),
            'value2'                       => '',
        ]);
        $this->link($form, $chosen, CommonITILObject_CommonITILObject::LINK_TO);
        $this->createItem(Ticket_Metademand::class, [
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'tickets_id'                        => $form->getID(),
            'parent_tickets_id'                 => $form->getID(),
        ]);

        // The first ticket of the sub meta-demand (Metademand::addObjects()): a meta-demand row of its own, a son of
        // the ticket that launched it
        $sub = $this->createTicket('First ticket of a sub meta-demand');
        $this->createItem(Ticket_Metademand::class, [
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'tickets_id'                        => $sub->getID(),
            'parent_tickets_id'                 => $sub->getID(),
        ]);
        $this->link($sub, $form, CommonITILObject_CommonITILObject::SON_OF);
        Metademand::linkSonTickets($sub->getID(), $form->getID(), true);
        $this->assertSame([CommonITILObject_CommonITILObject::LINK_TO], $this->getLinks($sub, $chosen));

        // A son of one of its tasks
        $son = $this->createTicket('Son of the sub meta-demand');
        $this->createItem(Ticket_Task::class, [
            'tickets_id'        => $son->getID(),
            'parent_tickets_id' => $sub->getID(),
            'level'             => 1,
        ]);
        $this->assertSame([CommonITILObject_CommonITILObject::LINK_TO], $this->getLinks($son, $chosen));
    }

    public function testATicketItsSubmitterCreatesIsOnlyLinkedToTheTicketsHeMayRead(): void
    {
        $this->login();
        $metademand = $this->createItem(Metademand::class, [
            'name'             => 'Linked tickets',
            'entities_id'      => $this->getTestRootEntity(true),
            'object_to_create' => 'Ticket',
            'type'             => 0,
        ]);
        $field    = $this->createTicketField($metademand, Metademand::LINKED_TICKETS_OPTION);
        $form     = $this->createTicket('Ticket of the form');
        $readable = $this->createItem(Ticket::class, [
            'name'        => 'Readable',
            'content'     => 'Readable',
            'entities_id' => getItemByTypeName(\Entity::class, '_test_child_1', true),
        ]);
        $hidden   = $this->createItem(Ticket::class, [
            'name'        => 'Of another entity',
            'content'     => 'Of another entity',
            'entities_id' => getItemByTypeName(\Entity::class, '_test_child_2', true),
        ]);
        $this->createItem(Ticket_Field::class, [
            'tickets_id'                   => $form->getID(),
            'plugin_metademands_fields_id' => $field->getID(),
            'value'                        => json_encode([(string) $readable->getID(), (string) $hidden->getID()]),
            'value2'                       => '',
        ]);
        $this->link($form, $readable, CommonITILObject_CommonITILObject::LINK_TO);
        $this->link($form, $hidden, CommonITILObject_CommonITILObject::LINK_TO);

        $this->setEntity('_test_child_1', true);
        $sub = $this->createTicket('Sub meta-demand of its submitter');
        Metademand::linkSonTickets($sub->getID(), $form->getID(), true);
        $this->assertSame([CommonITILObject_CommonITILObject::LINK_TO], $this->getLinks($sub, $readable));
        $this->assertSame([], $this->getLinks($sub, $hidden), 'a ticket the submitter may not read');
    }

    public function testALinkRemovedFromTheTicketOfTheFormIsNotGivenToItsSons(): void
    {
        $this->login();
        $metademand = $this->createItem(Metademand::class, [
            'name'             => 'Linked tickets',
            'entities_id'      => $this->getTestRootEntity(true),
            'object_to_create' => 'Ticket',
            'type'             => 0,
        ]);
        $field  = $this->createTicketField($metademand, Metademand::LINKED_TICKETS_OPTION);
        $form   = $this->createTicket('Ticket of the form');
        $chosen = $this->createTicket('Chosen, unlinked since');
        $this->createItem(Ticket_Field::class, [
            'tickets_id'                   => $form->getID(),
            'plugin_metademands_fields_id' => $field->getID(),
            'value'                        => (string) $chosen->getID(),
            'value2'                       => '',
        ]);

        $son = $this->createTicket('Son');
        $this->createItem(Ticket_Task::class, [
            'tickets_id'        => $son->getID(),
            'parent_tickets_id' => $form->getID(),
            'level'             => 1,
        ]);

        $this->assertSame([], $this->getLinks($son, $chosen));
    }
}
