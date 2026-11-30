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
use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Tests\DbTestCase;
use GlpiPlugin\Metademands\Configstep;
use GlpiPlugin\Metademands\Field;
use GlpiPlugin\Metademands\FieldOption;
use GlpiPlugin\Metademands\FieldParameter;
use GlpiPlugin\Metademands\Group as MetademandGroup;
use GlpiPlugin\Metademands\Interticketfollowup;
use GlpiPlugin\Metademands\Metademand;
use GlpiPlugin\Metademands\Step;
use GlpiPlugin\Metademands\Ticket_Task;
use GlpiPlugin\Metademands\Wizard;
use Group;
use PHPUnit\Framework\Attributes\DataProvider;
use Ticket;

/**
 * Third security review: the forms the generic route ajax/viewsubitem.php renders for a posted parent, the value of
 * a parent field, the forms no longer available (#377) and the groups a step by step form is started by
 */
class SecurityReport3FixesTest extends DbTestCase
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

    private function createMetademand(string $entity = '_test_root_entity', array $input = []): Metademand
    {
        return $this->createItem(Metademand::class, $input + [
            'name'              => 'Security ' . mt_rand(),
            'entities_id'       => getItemByTypeName(Entity::class, $entity, true),
            'is_recursive'      => 1,
            'is_active'         => 1,
            'object_to_create'  => 'Ticket',
            'type'              => Ticket::DEMAND_TYPE,
            'itilcategories_id' => '[]',
        ], ['itilcategories_id']);
    }

    private function createField(Metademand $metademand, array $input): Field
    {
        return $this->createItem(Field::class, $input + [
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'name'                              => 'Field ' . mt_rand(),
            'rank'                              => 1,
            'order'                             => 1,
            'entities_id'                       => 0,
        ], ['order']);
    }

    private function render(callable $display): string
    {
        ob_start();
        try {
            $display();
        } finally {
            $html = (string) ob_get_clean();
        }

        return $html;
    }

    public function testTheFollowupFormIsOnlyBuiltForAReadableTicket(): void
    {
        $foreign = $this->createItem(Ticket::class, [
            'name'        => 'Of another entity',
            'content'     => 'Of another entity',
            'entities_id' => getItemByTypeName(Entity::class, '_test_child_2', true),
        ]);
        $this->setEntity('_test_child_1', false);
        $_SESSION['glpiactiveprofile'][Interticketfollowup::$rightname] = ALLSTANDARDRIGHT;
        $readable = $this->createItem(Ticket::class, [
            'name'        => 'Readable',
            'content'     => 'Readable',
            'entities_id' => getItemByTypeName(Entity::class, '_test_child_1', true),
        ]);
        $this->assertFalse($foreign->can($foreign->getID(), READ), 'out of the active entity');

        // As ajax/viewsubitem.php calls it, with the parent it loads unchecked
        $followup = new Interticketfollowup();
        $this->assertFalse($followup->showForm(0, ['parent' => $foreign]));
        $this->assertSame('', $this->render(fn() => $followup->showForm(0, ['parent' => $foreign])));
        $this->assertFalse($followup->showForm(0, ['parent' => $this->createMetademand()]), 'not a ticket');

        $this->assertStringContainsString('interticketfollowup.form.php', $this->render(fn() => $followup->showForm(0, ['parent' => $readable])));

        // Who may not write a followup
        $_SESSION['glpiactiveprofile'][Interticketfollowup::$rightname] = READ;
        $this->assertFalse($followup->showForm(0, ['parent' => $readable]));
    }

    public function testTheStepFormShowsTheMetademandOfTheStep(): void
    {
        $this->setEntity('_test_child_1', false);
        $own     = $this->createMetademand('_test_child_1', ['is_recursive' => 0, 'step_by_step_mode' => 1]);
        $foreign = $this->createMetademand('_test_child_2', ['is_recursive' => 0, 'step_by_step_mode' => 1]);

        $this->createField($own, ['type' => 'text', 'rank' => 1]);
        $this->createField($foreign, ['type' => 'text', 'rank' => 7]);
        $secret = $this->createItem(Group::class, [
            'name'         => 'SECRET-' . mt_rand(),
            'entities_id'  => getItemByTypeName(Entity::class, '_test_child_2', true),
            'is_recursive' => 0,
        ]);
        $this->createItem(MetademandGroup::class, [
            'plugin_metademands_metademands_id' => $foreign->getID(),
            'groups_id'                         => $secret->getID(),
            'entities_id'                       => getItemByTypeName(Entity::class, '_test_child_2', true),
        ]);
        $this->createItem(Configstep::class, [
            'plugin_metademands_metademands_id' => $foreign->getID(),
            'supervisor_validation'             => 0,
        ]);
        $step = $this->createItem(Step::class, [
            'plugin_metademands_metademands_id' => $own->getID(),
            'block_id'                          => 1,
            'groups_id'                         => 0,
        ]);

        // The step of its own meta-demand, the parent of another entity posted along
        $html = $this->render(fn() => (new Step())->showForm($step->getID(), ['parent' => $foreign]));
        $this->assertStringNotContainsString($secret->fields['name'], $html);
        $this->assertStringNotContainsString('Block 7', $html);
        $this->assertStringContainsString('Block 1', $html);
        $this->assertMatchesRegularExpression('/name="plugin_metademands_metademands_id"[^>]*value="' . $own->getID() . '"/', $html);

        // Opened without its meta-demand (front/step.form.php): nothing, instead of a fatal error
        $this->assertFalse((new Step())->showForm(-1, []));
    }

    public function testTheValueOfAParentFieldIsOnlyNamedWhenOffered(): void
    {
        $this->setEntity('_test_child_1', false);
        $parent       = $this->createMetademand();
        $child        = $this->createMetademand();
        $parent_field = $this->createField($parent, ['type' => 'dropdown_object', 'item' => Group::class]);
        $this->createItem(FieldParameter::class, ['plugin_metademands_fields_id' => $parent_field->getID()]);
        $child_field  = $this->createField($child, ['type' => 'parent_field', 'item' => '']);
        $this->createItem(FieldOption::class, [
            'plugin_metademands_fields_id' => $child_field->getID(),
            'check_value'                  => 0,
            'parent_field_id'              => $parent_field->getID(),
        ], ['check_value']);

        $here  = $this->createItem(Group::class, [
            'name'        => 'HERE-' . mt_rand(),
            'entities_id' => getItemByTypeName(Entity::class, '_test_child_1', true),
        ]);
        $there = $this->createItem(Group::class, [
            'name'         => 'THERE-' . mt_rand(),
            'entities_id'  => getItemByTypeName(Entity::class, '_test_child_2', true),
            'is_recursive' => 0,
        ]);

        $render = function (int $groups_id) use ($parent, $parent_field, $child, $child_field): string {
            // Saved raw by ajax/addform.php when the parent form was sent
            $_SESSION['plugin_metademands'][$parent->getID()]['fields'][$parent_field->getID()] = (string) $groups_id;
            $data = Metademand::constructMetademands($child->getID());
            $line = $data[Metademand::STEP_SHOW][$child->getID()]['form'][$child_field->getID()];

            return $this->render(fn() => Field::getFieldInput($data, $line));
        };

        $html = $render($there->getID());
        $this->assertStringNotContainsString($there->fields['name'], $html);
        $this->assertStringNotContainsString('value="' . $there->getID() . '"', $html);

        $this->assertStringContainsString($here->fields['name'], $render($here->getID()));
    }

    public function testTheFollowupActionNeedsTheRightTheFormNeeds(): void
    {
        $ticket = $this->createItem(Ticket::class, ['name' => 'First', 'content' => 'First', 'entities_id' => 0]);
        $son    = $this->createItem(Ticket::class, ['name' => 'Son', 'content' => 'Son', 'entities_id' => 0]);
        $this->createItem(Ticket_Task::class, [
            'tickets_id'        => $son->getID(),
            'parent_tickets_id' => $ticket->getID(),
            'level'             => 1,
        ]);

        // Who may only read the followups: no answer action opening an empty form
        $_SESSION['glpiactiveprofile'][Interticketfollowup::$rightname] = READ;
        $this->assertSame([], Interticketfollowup::addToTimeline(['item' => $ticket]));

        $_SESSION['glpiactiveprofile'][Interticketfollowup::$rightname] = ALLSTANDARDRIGHT;
        $this->assertArrayHasKey('interticketfollowup', Interticketfollowup::addToTimeline(['item' => $ticket]));
    }

    public function testTheValueOfAUserOrAMetaParentFieldIsNamed(): void
    {
        $parent      = $this->createMetademand();
        $child       = $this->createMetademand();
        $user_field  = $this->createField($parent, ['type' => 'dropdown_object', 'item' => \User::class]);
        $meta_field  = $this->createField($parent, ['type' => 'dropdown_meta', 'item' => 'urgency', 'rank' => 2]);
        $this->createItem(FieldParameter::class, ['plugin_metademands_fields_id' => $user_field->getID()]);
        $this->createItem(FieldParameter::class, ['plugin_metademands_fields_id' => $meta_field->getID()]);

        $render = function (Field $parent_field, $value) use ($parent, $child): string {
            $child_field = $this->createField($child, ['type' => 'parent_field', 'item' => '']);
            $this->createItem(FieldOption::class, [
                'plugin_metademands_fields_id' => $child_field->getID(),
                'check_value'                  => 0,
                'parent_field_id'              => $parent_field->getID(),
            ], ['check_value']);
            $_SESSION['plugin_metademands'][$parent->getID()]['fields'][$parent_field->getID()] = $value;
            $data = Metademand::constructMetademands($child->getID());

            return $this->render(fn() => Field::getFieldInput(
                $data,
                $data[Metademand::STEP_SHOW][$child->getID()]['form'][$child_field->getID()],
            ));
        };

        // The submitter, as the user fields offer him (a fatal error before: no item was given)
        $this->assertStringContainsString(
            getUserName(\Session::getLoginUserID(), 0, true),
            $render($user_field, (string) \Session::getLoginUserID()),
        );
        // Dropdownmeta::getFieldValue() also takes the language
        $this->assertStringContainsString(Ticket::getUrgencyName(4), $render($meta_field, '4'));
    }

    public function testNoObjectIsCreatedFromAnUnavailableMetademand(): void
    {
        global $DB;

        foreach (['is_deleted' => 1, 'is_active' => 0, 'is_template' => 1] as $flag => $value) {
            $metademand = $this->createMetademand();
            $DB->update(Metademand::getTable(), [$flag => $value], ['id' => $metademand->getID()]);
            // Its designers included, the "Preview" of which stages the values in the session
            $_SESSION['glpiactiveprofile'][Metademand::$rightname] = ALLSTANDARDRIGHT;
            $_SESSION['plugin_metademands'][$metademand->getID()] = ['fields' => ['_filename' => []]];

            $tickets = countElementsInTable(Ticket::getTable());
            Wizard::createMetademands(
                $metademand->getID(),
                $_SESSION['plugin_metademands'][$metademand->getID()],
                ['collect_metademands' => true],
            );
            $this->assertSame($tickets, countElementsInTable(Ticket::getTable()), $flag);
            $this->hasSessionMessages(ERROR, ['This form is not available']);
        }
    }

    /**
     * @return iterable<string, array{array<string, int>, bool}>
     */
    public static function unavailableStepFormProvider(): iterable
    {
        yield 'in the trashbin, still active' => [['is_deleted' => 1], false];
        yield 'a template' => [['is_template' => 1], false];
        yield 'out of the groups of the first block' => [[], true];
    }

    /**
     * @param array<string, int> $state
     */
    #[DataProvider('unavailableStepFormProvider')]
    public function testANewStepFormIsNotStartedOnAnUnavailableMetademand(array $state, bool $start_group): void
    {
        global $DB;

        $metademand = $this->createMetademand('_test_root_entity', ['step_by_step_mode' => 1]);
        // The first block of the form: Step::canStart() reads its groups
        $this->createField($metademand, ['type' => 'text', 'rank' => 1]);
        if ($state !== []) {
            $DB->update(Metademand::getTable(), $state, ['id' => $metademand->getID()]);
        }
        if ($start_group) {
            $first = $this->createItem(Group::class, ['name' => 'First block ' . mt_rand(), 'entities_id' => 0, 'is_recursive' => 1]);
            $this->createItem(Step::class, [
                'plugin_metademands_metademands_id' => $metademand->getID(),
                'block_id'                          => 1,
                'groups_id'                         => $first->getID(),
            ]);
        }

        $_POST = [
            'action'         => 'nextUser',
            'metademands_id' => $metademand->getID(),
            'block_id'       => 2,
            'form_name'      => 'Step form',
        ];
        try {
            $this->expectException(AccessDeniedHttpException::class);
            Step::nextUser();
        } finally {
            $_POST = [];
        }
    }
}
