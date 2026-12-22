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
use GlpiPlugin\Metademands\Config;
use GlpiPlugin\Metademands\Field;
use GlpiPlugin\Metademands\FieldParameter;
use GlpiPlugin\Metademands\Metademand;
use ITILValidationTemplate;
use ITILValidationTemplate_Target;
use Ticket;
use TicketValidation;
use User;
use ValidationStep;

/**
 * Validation template of an "Approver" field: the approval requested from the chosen user gets
 * the approval step and the comment of the template.
 */
class ApproverTemplateTest extends DbTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        // Config read by formatFields(), reloaded for each test
        $ref = new \ReflectionProperty(Config::class, 'instance');
        $ref->setValue(null, null);
        global $DB;
        if (!countElementsInTable(Config::getTable())) {
            $DB->insert(Config::getTable(), [
                'id'                    => 1,
                'create_pdf'            => 0,
                'show_form_changes'     => 0,
                'childs_parent_content' => 0,
            ]);
        }
    }

    private function createTemplate(): ITILValidationTemplate
    {
        $step = $this->createItem(ValidationStep::class, [
            'name'                                => 'Finance',
            'minimal_required_validation_percent' => 100,
        ]);
        $template = $this->createItem(ITILValidationTemplate::class, [
            'name'               => 'Purchase approval',
            'content'            => '<p>Please approve the purchase {{ ticket.id }}</p>',
            'validationsteps_id' => $step->getID(),
            'entities_id'        => 0,
            'is_recursive'       => 1,
        ]);
        // A user of the template: not asked, the template only shapes the approval of the field
        $this->createItem(ITILValidationTemplate_Target::class, [
            'itilvalidationtemplates_id' => $template->getID(),
            'itemtype'                   => User::class,
            'items_id'                   => getItemByTypeName(User::class, 'tech', true),
        ]);

        return $template;
    }

    /**
     * @return array{0: Metademand, 1: Field, 2: Field}
     */
    private function createForm(int $templates_id): array
    {
        $metademand = $this->createItem(Metademand::class, [
            'name'                 => 'Purchase',
            'entities_id'          => 0,
            'object_to_create'     => 'Ticket',
            'type'                 => Ticket::DEMAND_TYPE,
            'is_order'             => 0,
            'force_create_tasks'   => 0,
            'validation_subticket' => 0,
        ]);
        $text = $this->createItem(Field::class, [
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'type'                              => 'text',
            'name'                              => 'Object',
            'rank'                              => 1,
            'order'                             => 1,
            'entities_id'                       => 0,
        ]);
        $approver = $this->createItem(Field::class, [
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'type'                              => 'dropdown_object',
            'item'                              => User::class,
            'name'                              => 'Head of unit',
            'rank'                              => 1,
            'order'                             => 2,
            'entities_id'                       => 0,
        ]);
        $parameter = new FieldParameter();
        $this->assertGreaterThan(0, $parameter->add([
            'plugin_metademands_fields_id' => $approver->getID(),
            'used_by_ticket'               => FieldParameter::APPROVER_TICKET_FIELD,
            'itilvalidationtemplates_id'   => $templates_id,
        ]));

        return [$metademand, $text, $approver];
    }

    /**
     * @return array<int, array<string, mixed>> validations of the ticket, by approver
     */
    private function getValidations(int $tickets_id): array
    {
        global $DB;

        $validations = [];
        foreach ((new TicketValidation())->find(['tickets_id' => $tickets_id]) as $validation) {
            $step = $DB->request([
                'SELECT' => ['validationsteps_id'],
                'FROM'   => 'glpi_itils_validationsteps',
                'WHERE'  => ['id' => $validation['itils_validationsteps_id']],
            ])->current();
            $validation['validationsteps_id'] = (int) ($step['validationsteps_id'] ?? 0);
            $validations[(int) $validation['items_id_target']] = $validation;
        }

        return $validations;
    }

    public function testTheApproverGetsTheStepAndTheCommentOfTheTemplate(): void
    {
        $this->login('glpi', 'glpi');
        $template = $this->createTemplate();
        [$metademand, $text, $approver] = $this->createForm($template->getID());
        $users_id = getItemByTypeName(User::class, 'normal', true);

        $result = Metademand::addObjects($metademand->getID(), ['fields' => [
            $text->getID()     => 'Laptop',
            $approver->getID() => $users_id,
        ]]);
        $this->assertGreaterThan(0, $result['id'] ?? 0);

        $validations = $this->getValidations((int) $result['id']);
        $this->assertSame([$users_id], array_keys($validations));
        $this->assertSame($template->fields['validationsteps_id'], $validations[$users_id]['validationsteps_id']);
        // The placeholders of the template, rendered for the created ticket
        $this->assertStringContainsString('Please approve the purchase ' . $result['id'], (string) $validations[$users_id]['comment_submission']);
    }

    public function testWithoutTemplateTheApproverGetsTheDefaultStep(): void
    {
        $this->login('glpi', 'glpi');
        [$metademand, $text, $approver] = $this->createForm(0);
        $users_id = getItemByTypeName(User::class, 'normal', true);

        $result = Metademand::addObjects($metademand->getID(), ['fields' => [
            $text->getID()     => 'Laptop',
            $approver->getID() => $users_id,
        ]]);

        $validations = $this->getValidations((int) $result['id']);
        $this->assertSame([$users_id], array_keys($validations));
        $this->assertSame(ValidationStep::getDefault()->getID(), $validations[$users_id]['validationsteps_id']);
        $this->assertEmpty($validations[$users_id]['comment_submission']);
    }

    public function testTheTemplateIsOfferedOnAnApproverFieldOnly(): void
    {
        $this->login('glpi', 'glpi');
        $template = $this->createTemplate();
        [, , $approver] = $this->createForm($template->getID());
        $params = Field::getAllParamsFromField($approver);
        $this->assertSame($template->getID(), $params['itilvalidationtemplates_id']);

        $html = FieldParameter::showGlobalParameters($params);
        $this->assertStringContainsString('name="itilvalidationtemplates_id"', $html);

        // The same user field as requester: no template
        $params['used_by_ticket'] = 4;
        $this->assertStringNotContainsString('itilvalidationtemplates_id', FieldParameter::showGlobalParameters($params));
    }

    public function testAnUnknownTemplateIsNotKept(): void
    {
        $this->login('glpi', 'glpi');
        [, , $approver] = $this->createForm(999999);

        $parameter = new FieldParameter();
        $this->assertTrue($parameter->getFromDBByCrit(['plugin_metademands_fields_id' => $approver->getID()]));
        $this->assertSame(0, (int) $parameter->fields['itilvalidationtemplates_id']);
    }
}
