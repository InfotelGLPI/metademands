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

use CommonITILActor;
use Entity;
use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Exception\RedirectException;
use Glpi\Plugin\Hooks;
use Glpi\Tests\DbTestCase;
use GlpiPlugin\Metademands\Basketobject;
use GlpiPlugin\Metademands\Config;
use GlpiPlugin\Metademands\Configstep;
use GlpiPlugin\Metademands\Field;
use GlpiPlugin\Metademands\FieldCustomvalue;
use GlpiPlugin\Metademands\FieldOption;
use GlpiPlugin\Metademands\FieldParameter;
use GlpiPlugin\Metademands\FieldValidation;
use GlpiPlugin\Metademands\Form_Value;
use GlpiPlugin\Metademands\Freetablefield;
use GlpiPlugin\Metademands\Metademand;
use GlpiPlugin\Metademands\MetademandTask;
use GlpiPlugin\Metademands\Step;
use GlpiPlugin\Metademands\Stepform;
use GlpiPlugin\Metademands\Stepform_Actor;
use GlpiPlugin\Metademands\Stepform_Value;
use GlpiPlugin\Metademands\Task;
use GlpiPlugin\Metademands\Ticket_Field;
use GlpiPlugin\Metademands\TicketTask;
use GlpiPlugin\Metademands\Wizard;
use Group;
use Group_User;
use ITILCategory;
use Location;
use PHPUnit\Framework\Attributes\DataProvider;
use Session;
use Ticket;
use Ticket_User;
use User;

/**
 * Routing of the step by step forms, the model: who holds a request, the values it stores, the blocks of a user and
 * the tabs of a form, when the step by step mode applies
 */
class StepRoutingTest extends DbTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->login();
    }

    public function tearDown(): void
    {
        unset($_SESSION['plugin_metademands'], $_SESSION['plugin_metademands_step']);
        $_POST = [];
        parent::tearDown();
    }

    private function createMetademand(array $input = []): Metademand
    {
        return $this->createItem(Metademand::class, $input + [
            'name'              => 'Step routing ' . mt_rand(),
            'entities_id'       => $this->getTestRootEntity(true),
            'is_recursive'      => 1,
            'is_active'         => 1,
            'object_to_create'  => 'Ticket',
            'type'              => Ticket::DEMAND_TYPE,
            'step_by_step_mode' => 1,
        ]);
    }

    private function createField(Metademand $metademand, int $rank, array $input = []): Field
    {
        return $this->createItem(Field::class, $input + [
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'entities_id'                       => 0,
            'type'                              => 'text',
            'item'                              => '',
            'name'                              => 'Field ' . mt_rand(),
            'rank'                              => $rank,
            'order'                             => 1,
        ], ['item', 'order']);
    }

    private function createInformation(Metademand $metademand): int
    {
        $id = (new Field())->add([
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'entities_id'                       => 0,
            'type'                              => 'forminformation',
            'item'                              => 'forminformation',
            'name'                              => 'Information',
            'comment'                           => '<p>Information</p>',
        ]);
        $this->assertGreaterThan(0, $id);

        return (int) $id;
    }

    private function openBlock(Field $field, int $block, int $same_block = 1): void
    {
        $this->createItem(FieldOption::class, [
            'plugin_metademands_fields_id' => $field->getID(),
            'check_value'                  => 1,
            'hidden_block'                 => $block,
            'hidden_block_same_block'      => $same_block,
        ], ['check_value']);
    }

    private function createStep(Metademand $metademand, int $block, int $groups_id, int $only_by_supervisor = 0): void
    {
        $this->createItem(Step::class, [
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'block_id'                          => $block,
            'groups_id'                         => $groups_id,
            'only_by_supervisor'                => $only_by_supervisor,
        ]);
    }

    /**
     * @param list<string> $logins its direct members
     */
    private function createGroup(string $name, array $logins): int
    {
        $groups_id = $this->createItem(Group::class, [
            'name'         => $name . ' ' . mt_rand(),
            'entities_id'  => $this->getTestRootEntity(true),
            'is_recursive' => 1,
        ])->getID();
        foreach ($logins as $login) {
            $this->createItem(Group_User::class, [
                'groups_id' => $groups_id,
                'users_id'  => self::userId($login),
            ]);
        }

        return $groups_id;
    }

    private static function userId(string $login): int
    {
        return (int) getItemByTypeName(User::class, $login, true);
    }

    private function createStepform(Metademand $metademand, array $input = []): Stepform
    {
        return $this->createItem(Stepform::class, $input + [
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'name'                              => 'Request ' . mt_rand(),
            'users_id'                          => 0,
            'users_id_dest'                     => 0,
            'groups_id_dest'                    => 0,
            'block_id'                          => 2,
            'date'                              => $_SESSION['glpi_currenttime'],
        ], ['date']);
    }

    private function storeValue(Stepform $stepform, int $fields_id, string $value, string $value2 = ''): int
    {
        return $this->createItem(Stepform_Value::class, [
            'plugin_metademands_stepforms_id' => $stepform->getID(),
            'plugin_metademands_fields_id'    => $fields_id,
            'value'                           => $value,
            'value2'                          => $value2,
        ])->getID();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function storedRows(Stepform $stepform): array
    {
        return (new Stepform_Value())->find(['plugin_metademands_stepforms_id' => $stepform->getID()], ['id ASC']);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function form(Metademand $metademand): array
    {
        return Metademand::constructMetademands($metademand->getID())[Metademand::STEP_SHOW][$metademand->getID()]['form'];
    }

    private static function setInterfaceSetting(Metademand $metademand, int $setting): void
    {
        self::setStepSettings($metademand, ['step_by_step_interface' => $setting]);
    }

    private static function setStepSettings(Metademand $metademand, array $settings): void
    {
        global $DB;

        $DB->update(
            Configstep::getTable(),
            $settings,
            ['plugin_metademands_metademands_id' => $metademand->getID()],
        );
    }

    private function addOption(Field $field, int $check_value, int $block): void
    {
        $this->createItem(FieldOption::class, [
            'plugin_metademands_fields_id' => $field->getID(),
            'check_value'                  => $check_value,
            'hidden_block'                 => $block,
        ], ['check_value']);
    }

    /**
     * The route of the user logged in, as Step::getRoute() computes it from his posted values
     */
    private function route(Metademand $metademand, string $login, array $posted, ?Stepform $stepform = null): array
    {
        $this->login($login, $login);
        $route = Step::getRoute(
            $metademand->getID(),
            self::form($metademand),
            $stepform,
            $stepform === null ? [] : Stepform_Value::getStoredValues($stepform->getID()),
            $posted,
            self::userId($login),
        );
        $this->assertTrue($route['valid']);

        return $route;
    }

    private function assertDenied(callable $call): void
    {
        try {
            $call();
        } catch (AccessDeniedHttpException $e) {
            $this->addToAssertionCount(1);
            return;
        }
        $this->fail('The access should be denied');
    }

    private static function setSupervisor(string $login, int $users_id_supervisor): void
    {
        global $DB;

        $DB->update(User::getTable(), ['users_id_supervisor' => $users_id_supervisor], ['id' => self::userId($login)]);
    }

    public static function holderProvider(): iterable
    {
        // recipient user, handed to the group (glpi and normal), user asked, holds it
        yield 'the recipient user' => ['tech', true, 'tech', true];
        yield 'a member of the group handed to a user' => ['tech', true, 'glpi', false];
        yield 'a member of the group without a user' => [null, true, 'normal', true];
        yield 'not a member of the group' => [null, true, 'tech', false];
        yield 'the last sender' => [null, true, 'post-only', false];
        yield 'a former actor' => [null, true, 'jsmith123', false];
        yield 'nobody without a recipient' => [null, false, 'glpi', false];
    }

    #[DataProvider('holderProvider')]
    public function testOnlyTheRecipientHoldsTheStepForm(?string $users_id_dest, bool $to_group, string $login, bool $held): void
    {
        $metademand = $this->createMetademand();
        $group      = $this->createGroup('G2', ['glpi', 'normal']);
        $stepform   = $this->createStepform($metademand, [
            'users_id'       => self::userId('post-only'),
            'users_id_dest'  => $users_id_dest === null ? 0 : self::userId($users_id_dest),
            'groups_id_dest' => $to_group ? $group : 0,
        ]);
        $this->createItem(Stepform_Actor::class, [
            'plugin_metademands_stepforms_id' => $stepform->getID(),
            'users_id'                        => self::userId('jsmith123'),
        ]);

        $this->assertSame($held, $stepform->isHeldBy(self::userId($login)));
        $this->assertSame(
            $held,
            Stepform::getHeldStepform($metademand->getID(), $stepform->getID(), self::userId($login)) !== null,
        );
        $this->assertFalse($stepform->isHeldBy(0), 'no user');
    }

    public function testTheHeldStepFormIsOneOfTheMetademand(): void
    {
        $metademand = $this->createMetademand();
        $other      = $this->createMetademand();
        $stepform   = $this->createStepform($metademand, ['users_id_dest' => Session::getLoginUserID()]);

        // The session user by default
        $held = Stepform::getHeldStepform($metademand->getID(), $stepform->getID());
        $this->assertInstanceOf(Stepform::class, $held);
        $this->assertSame($stepform->getID(), $held->getID());

        $this->assertNull(Stepform::getHeldStepform($other->getID(), $stepform->getID()), 'another meta-demand');
        $this->assertNull(Stepform::getHeldStepform($metademand->getID(), 0), 'no step form');
        $this->assertNull(Stepform::getHeldStepform($metademand->getID(), $stepform->getID() + 1000), 'missing');
        $this->assertNull(
            Stepform::getHeldStepform($metademand->getID(), $stepform->getID(), self::userId('tech')),
            'another user',
        );
    }

    public function testTheFormerActorsStillTakePartWithoutHoldingIt(): void
    {
        $metademand = $this->createMetademand();
        $stepform   = $this->createStepform($metademand, [
            'users_id'      => self::userId('normal'),
            'users_id_dest' => self::userId('tech'),
        ]);

        // Reading, deleting, cancelling (canActOnStepform()) stay open to the last sender, who no longer holds it
        $this->login('normal', 'normal');
        $this->assertTrue(Step::canActOnStepform($stepform->getID()));
        $this->assertFalse($stepform->isHeldBy((int) Session::getLoginUserID()));
        $this->assertNull(Stepform::getHeldStepform($metademand->getID(), $stepform->getID()));
    }

    public function testTheWaitingFormsAreTheHeldOnes(): void
    {
        $this->login('glpi', 'glpi');
        $metademand = $this->createMetademand();
        $group      = $this->createGroup('G2', ['glpi']);
        $glpi       = self::userId('glpi');

        $to_me       = $this->createStepform($metademand, ['users_id_dest' => $glpi, 'date' => '2026-01-01 10:00:00']);
        $to_my_group = $this->createStepform($metademand, ['groups_id_dest' => $group, 'date' => '2026-01-02 10:00:00']);
        // Handed to another user of my group, sent by me to someone else, sent by me to nobody
        $this->createStepform($metademand, ['groups_id_dest' => $group, 'users_id_dest' => self::userId('tech')]);
        $this->createStepform($metademand, ['users_id' => $glpi, 'users_id_dest' => self::userId('tech')]);
        $this->createStepform($metademand, ['users_id' => $glpi]);

        $waiting = Stepform::getWaitingForms();
        $this->assertSame([$to_my_group->getID(), $to_me->getID()], array_keys($waiting), 'the most recent first');
        foreach (array_keys($waiting) as $id) {
            $stepform = new Stepform();
            $this->assertTrue($stepform->getFromDB($id));
            $this->assertTrue($stepform->isHeldBy($glpi));
        }
    }

    public function testStoredValuesTakeTheLatestRow(): void
    {
        $metademand = $this->createMetademand();
        $stepform   = $this->createStepform($metademand);
        $text       = $this->createField($metademand, 1)->getID();
        $list       = $this->createField($metademand, 1, ['type' => 'checkbox'])->getID();
        $range      = $this->createField($metademand, 2)->getID();
        $unstored   = $this->createField($metademand, 2)->getID();

        $this->storeValue($stepform, $text, 'first', 'first second value');
        $this->storeValue($stepform, $range, 'from', 'to');
        $this->storeValue($stepform, $list, '["1","2"]');
        // A later forwarding: the latest row wins, its empty second value clears the former one
        $this->storeValue($stepform, $text, 'latest');

        $stored = Stepform_Value::getStoredValues($stepform->getID());
        $this->assertSame('latest', $stored[$text]);
        $this->assertArrayNotHasKey($text . '-2', $stored);
        $this->assertSame(['1', '2'], $stored[$list], 'the JSON of a list decoded');
        $this->assertSame('from', $stored[$range]);
        $this->assertSame('to', $stored[$range . '-2']);
        $this->assertArrayNotHasKey($unstored, $stored);
        $this->assertSame([], Stepform_Value::getStoredValues(0));

        // Loaded in session the same way, over what the session held
        $_SESSION['plugin_metademands'][$metademand->getID()]['fields'] = [
            $text        => 'stale',
            $text . '-2' => 'stale second value',
            $unstored    => 'kept',
        ];
        Stepform_Value::loadFormValues($metademand->getID(), $stepform->getID());
        $session = $_SESSION['plugin_metademands'][$metademand->getID()];
        $this->assertSame($stepform->getID(), $session['plugin_metademands_stepforms_id']);
        $this->assertSame('latest', $session['fields'][$text]);
        $this->assertArrayNotHasKey($text . '-2', $session['fields']);
        $this->assertSame(['1', '2'], $session['fields'][$list]);
        $this->assertSame('to', $session['fields'][$range . '-2']);
        $this->assertSame('kept', $session['fields'][$unstored]);
    }

    public function testReplaceFormValuesPurgesTheRowsBeforeWriting(): void
    {
        $metademand = $this->createMetademand();
        $stepform   = $this->createStepform($metademand);
        $locked     = $this->createField($metademand, 1)->getID();
        $edited     = $this->createField($metademand, 2)->getID();
        $inherited  = $this->createField($metademand, 3)->getID();

        $locked_row = $this->storeValue($stepform, $locked, 'answer of the previous actor');
        // Rows piled up by the former forwardings, and one of a block after the start
        $this->storeValue($stepform, $edited, 'old');
        $this->storeValue($stepform, $edited, 'older');
        $this->storeValue($stepform, $inherited, 'forged');

        $form = self::form($metademand);
        Stepform_Value::replaceFormValues(
            $metademand->getID(),
            [$edited, $inherited],
            [$edited => $form[$edited]],
            [$edited => 'mine', $locked => 'forged locked value'],
            $stepform->getID(),
        );

        $rows = self::storedRows($stepform);
        $this->assertSame(
            [$locked => 1, $edited => 1],
            array_count_values(array_map('intval', array_column($rows, 'plugin_metademands_fields_id'))),
            'one row per field written, none for a purged field not written',
        );
        $this->assertArrayHasKey($locked_row, $rows, 'the row of the locked block is untouched');
        $this->assertSame('answer of the previous actor', $rows[$locked_row]['value']);
        $this->assertSame(
            [$locked => 'answer of the previous actor', $edited => 'mine'],
            Stepform_Value::getStoredValues($stepform->getID()),
        );
    }

    public function testUserBlocksKeepASharedBlock(): void
    {
        $metademand = $this->createMetademand();
        foreach ([1, 2, 3, 4, 5] as $rank) {
            $this->createField($metademand, $rank);
        }
        $g1 = $this->createGroup('G1', ['tech', 'glpi']);
        $g2 = $this->createGroup('G2', ['normal', 'glpi']);
        // Block 2 shared by G1 and G2, G2 also filling block 3: the former list lost block 2 for a member of G1
        $this->createStep($metademand, 1, $g1);
        $this->createStep($metademand, 2, $g1);
        $this->createStep($metademand, 2, $g2);
        $this->createStep($metademand, 3, $g2);
        $this->createStep($metademand, 4, 0, 1);
        $this->createStep($metademand, 5, 0);

        $this->assertSame([1, 2, 5], Step::getUserBlocks($metademand->getID(), self::userId('tech')));
        $this->assertSame([2, 3, 5], Step::getUserBlocks($metademand->getID(), self::userId('normal')));
        $this->assertSame([1, 2, 3, 5], Step::getUserBlocks($metademand->getID(), self::userId('glpi')));
        // Block 5 belongs to anybody, block 4 to the supervisor
        $this->assertSame([5], Step::getUserBlocks($metademand->getID(), self::userId('post-only')));

        // The list of the wizard (listStepBlock) is the same
        $this->login('tech', 'tech');
        $this->assertSame([1, 2, 5], Step::defineStepblocks($metademand->getID()));
    }

    public function testWithoutStepEveryBlockBelongsToEverybody(): void
    {
        $metademand = $this->createMetademand();
        $this->createField($metademand, 2);
        $this->createField($metademand, 1);
        $this->createField($metademand, 1);
        $this->createField($metademand, 7, ['is_active' => 0]);

        $this->assertSame([1, 2], Step::getUserBlocks($metademand->getID(), self::userId('post-only')));
        $this->assertSame([], Step::getUserBlocks(0, self::userId('glpi')));
    }

    public function testCanStartUsesTheFirstBlock(): void
    {
        $metademand = $this->createMetademand();
        $this->createInformation($metademand);
        $this->createField($metademand, 3);
        $this->createField($metademand, 4);
        $g1 = $this->createGroup('G1', ['tech']);
        $g2 = $this->createGroup('G2', ['normal']);
        // The first block is the block 3: a step on a block 1 without any field does not decide
        $this->createStep($metademand, 1, $g2);
        $this->createStep($metademand, 3, $g1);
        $this->createStep($metademand, 4, $g2);

        $this->assertTrue(Step::canStart($metademand->getID(), self::userId('tech')));
        $this->assertFalse(Step::canStart($metademand->getID(), self::userId('normal')));
        $this->assertFalse(Step::canStart($metademand->getID(), self::userId('post-only')));

        // Step::isUserHaveRight() asks the same question for the session user
        $this->login('normal', 'normal');
        $this->assertFalse(Step::isUserHaveRight($metademand->getID()));
        $this->login('tech', 'tech');
        $this->assertTrue(Step::isUserHaveRight($metademand->getID()));

        // Outside the step by step mode, no restriction
        $this->login();
        $this->assertTrue($metademand->update(['id' => $metademand->getID(), 'step_by_step_mode' => 0]));
        $this->login('normal', 'normal');
        $this->assertTrue(Step::isUserHaveRight($metademand->getID()));
    }

    public function testAFirstBlockForAnyGroupIsOpenToAnybody(): void
    {
        $metademand = $this->createMetademand();
        $this->createField($metademand, 1);
        $this->createField($metademand, 2);
        $this->createStep($metademand, 1, 0);
        $this->createStep($metademand, 2, $this->createGroup('G2', ['normal']));

        $this->assertTrue(Step::canStart($metademand->getID(), self::userId('post-only')));
        // No block at all
        $this->assertTrue(Step::canStart($this->createMetademand()->getID(), self::userId('post-only')));
    }

    public function testTabBlocksWithSubBlocks(): void
    {
        $metademand = $this->createMetademand();
        $this->createInformation($metademand);
        $host  = $this->createField($metademand, 1);
        $sub   = $this->createField($metademand, 2);
        $this->createField($metademand, 3);
        $plain = $this->createField($metademand, 4);
        $self  = $this->createField($metademand, 5);
        $this->createField($metademand, 6);
        // 1 opens 2 within itself, 2 opens 3 (nested), 5 opens itself (never rendered), 4 shows 6 as a block of its own
        $this->openBlock($host, 2);
        $this->openBlock($sub, 3);
        $this->openBlock($self, 5);
        $this->openBlock($plain, 6, 0);

        $form = self::form($metademand);
        $this->assertSame([
            'tabs'  => [0, 1, 4, 6],
            'hosts' => [0 => 0, 1 => 1, 2 => 1, 3 => 1, 4 => 4, 6 => 6],
        ], Step::getTabBlocks($form));

        // A list of fields (the fields of a block, as the wizard passes them) is read the same way
        $this->assertSame(['tabs' => [], 'hosts' => []], Step::getTabBlocks([]));
        $this->assertSame([1], Step::getTabBlocks(array_values(array_filter(
            $form,
            static fn($field) => in_array((int) $field['rank'], [1, 2], true),
        )))['tabs']);
    }

    public static function interfaceProvider(): iterable
    {
        yield 'both, central' => [Configstep::BOTH_INTERFACE, 'central', true];
        yield 'both, helpdesk' => [Configstep::BOTH_INTERFACE, 'helpdesk', true];
        yield 'helpdesk only, central' => [Configstep::ONLY_HELPDESK_INTERFACE, 'central', false];
        yield 'helpdesk only, helpdesk' => [Configstep::ONLY_HELPDESK_INTERFACE, 'helpdesk', true];
        yield 'central only, central' => [Configstep::ONLY_CENTRAL_INTERFACE, 'central', true];
        yield 'central only, helpdesk' => [Configstep::ONLY_CENTRAL_INTERFACE, 'helpdesk', false];
    }

    #[DataProvider('interfaceProvider')]
    public function testIsStepByStepActiveFollowsTheInterface(int $setting, string $interface, bool $active): void
    {
        $metademand = $this->createMetademand();
        self::setInterfaceSetting($metademand, $setting);
        $_SESSION['glpiactiveprofile']['interface'] = $interface;

        $this->assertSame($active, Configstep::isStepByStepActive($metademand));
        // Never in the preview
        $this->assertFalse(Configstep::isStepByStepActive($metademand, true));
    }

    public function testIsStepByStepActiveReadsTheFirstSettingsRow(): void
    {
        global $DB;

        $metademand = $this->createMetademand();
        $_SESSION['glpiactiveprofile']['interface'] = 'central';
        self::setInterfaceSetting($metademand, Configstep::ONLY_HELPDESK_INTERFACE);
        // A duplicate: getFromDBByCrit() threw on it
        $this->createItem(Configstep::class, [
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'step_by_step_interface'            => Configstep::BOTH_INTERFACE,
        ]);

        $row = Configstep::getRow($metademand->getID());
        $this->assertNotNull($row);
        $this->assertSame(Configstep::ONLY_HELPDESK_INTERFACE, (int) $row['step_by_step_interface']);
        $this->assertFalse(Configstep::isStepByStepActive($metademand));

        // Without any settings row, a plain form
        $DB->delete(Configstep::getTable(), ['plugin_metademands_metademands_id' => $metademand->getID()]);
        $this->assertNull(Configstep::getRow($metademand->getID()));
        $this->assertFalse(Configstep::isStepByStepActive($metademand));

        // The step by step mode switched off: a plain form
        $other = $this->createMetademand(['step_by_step_mode' => 0]);
        $this->assertFalse(Configstep::isStepByStepActive($other));
    }

    public function testIsStepByStepActiveKeepsAHeldRequestStepByStep(): void
    {
        $metademand = $this->createMetademand();
        self::setInterfaceSetting($metademand, Configstep::ONLY_HELPDESK_INTERFACE);
        $_SESSION['glpiactiveprofile']['interface'] = 'central';
        $stepform = $this->createStepform($metademand, ['users_id_dest' => Session::getLoginUserID()]);
        $held     = Stepform::getHeldStepform($metademand->getID(), $stepform->getID());
        $this->assertNotNull($held);

        // A request already started stays step by step on the interface where new ones are plain forms
        $this->assertFalse(Configstep::isStepByStepActive($metademand));
        $this->assertTrue(Configstep::isStepByStepActive($metademand, false, $held));
        $this->assertFalse(Configstep::isStepByStepActive($metademand, true, $held), 'the preview');

        // A step form of another meta-demand changes nothing
        $other = $this->createMetademand();
        self::setInterfaceSetting($other, Configstep::ONLY_HELPDESK_INTERFACE);
        $this->assertFalse(Configstep::isStepByStepActive($other, false, $held));

        // The step by step mode switched off: a plain form whatever the request
        $this->assertTrue($metademand->update(['id' => $metademand->getID(), 'step_by_step_mode' => 0]));
        $this->assertFalse(Configstep::isStepByStepActive($metademand, false, $held));
    }

    public function testTheWizardParametersShareTheDefinition(): void
    {
        global $DB;

        $metademand = $this->createMetademand();
        $this->createField($metademand, 1);
        $this->createField($metademand, 2);
        $this->createStep($metademand, 1, 0);
        $this->createStep($metademand, 2, $this->createGroup('G2', ['normal']));
        // Two settings rows, the first one for both interfaces
        $this->createItem(Configstep::class, [
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'step_by_step_interface'            => Configstep::ONLY_HELPDESK_INTERFACE,
        ]);
        $_SESSION['glpiactiveprofile']['interface'] = 'central';

        $params = Wizard::getDefaultParams($metademand, false, 0, 0, 1);
        $this->assertSame(1, $params['use_as_step']);
        $this->assertSame([1], $params['listStepBlocks']);
        $this->assertTrue($params['havenextuser']);
        $this->assertSame(0, Wizard::getDefaultParams($metademand, true, 0, 0, 1)['use_as_step'], 'the preview');

        // The interface excluded: a plain form, unless the request is held
        self::setInterfaceSetting($metademand, Configstep::ONLY_HELPDESK_INTERFACE);
        $this->assertSame(0, Wizard::getDefaultParams($metademand, false, 0, 0, 1)['use_as_step']);
        $stepform = $this->createStepform($metademand, ['users_id_dest' => Session::getLoginUserID()]);
        $held     = Stepform::getHeldStepform($metademand->getID(), $stepform->getID());
        $this->assertSame(1, Wizard::getDefaultParams($metademand, false, 0, 0, 1, $held)['use_as_step']);

        // Without any settings row: a plain form, nobody to forward to
        $DB->delete(Configstep::getTable(), ['plugin_metademands_metademands_id' => $metademand->getID()]);
        $params = Wizard::getDefaultParams($metademand, false, 0, 0, 1);
        $this->assertSame(0, $params['use_as_step']);
        $this->assertFalse($params['havenextuser']);
    }

    public function testTheRouteStopsAtTheNextBlockOfAnotherGroup(): void
    {
        $metademand = $this->createMetademand();
        $fields     = [];
        foreach ([1, 2, 3, 4] as $rank) {
            $fields[$rank] = $this->createField($metademand, $rank)->getID();
        }
        $g1 = $this->createGroup('G1', ['tech', 'glpi']);
        $g2 = $this->createGroup('G2', ['normal']);
        $this->createStep($metademand, 1, $g1);
        $this->createStep($metademand, 2, $g2);
        $this->createStep($metademand, 3, $g1);
        $this->createStep($metademand, 4, $g2);

        $route = $this->route($metademand, 'tech', [
            $fields[1] => 'mine',
            $fields[2] => 'forged',
            $fields[3] => 'forged',
        ]);
        $this->assertSame(1, $route['start']);
        $this->assertSame([1, 2, 3, 4], $route['tabs']);
        $this->assertSame([1, 3], $route['mine']);
        $this->assertSame([1], $route['walked']);
        $this->assertSame([2], $route['targets'], 'only the next block of another group');
        $this->assertSame(2, $route['frontier']);
        $this->assertFalse($route['is_last']);
        $this->assertSame([], $route['locked_tabs']);
        $this->assertSame([$fields[1] => 'mine'], $route['values'], 'the values of the other blocks never count');
        $this->assertSame([$fields[1] => 'mine'], $route['own_values']);

        $this->assertSame([1], Step::getEditableBlocks($route, 2));
        $this->assertSame([
            'values'        => [$fields[1] => 'mine'],
            'fields'        => [$fields[1]],
            'purge'         => array_values($fields),
            'locked_fields' => [],
        ], Step::getSubmittedStepValues($route, self::form($metademand), 2));

        // The group of the block 2 takes the request over from its start
        $stepform = $this->createStepform($metademand, ['groups_id_dest' => $g2, 'block_id' => 2]);
        $this->storeValue($stepform, $fields[1], 'mine');
        $route = $this->route($metademand, 'normal', [$fields[2] => 'his'], $stepform);
        $this->assertSame(2, $route['start']);
        $this->assertSame([1], $route['locked_tabs']);
        $this->assertSame([2], $route['walked']);
        $this->assertSame([3], $route['targets']);
        $this->assertSame(3, $route['frontier']);
        // The block 4 is his as well, yet after the frontier: nothing he posts for it is written
        $this->assertSame([2], Step::getEditableBlocks($route, 3));
    }

    public function testForgedValuesOutsideTheEditableRangeDoNotChangeTheRoute(): void
    {
        $metademand = $this->createMetademand();
        $first      = $this->createField($metademand, 1);
        $upload     = $this->createField($metademand, 1, ['type' => 'upload']);
        $second     = $this->createField($metademand, 2);
        $third      = $this->createField($metademand, 3);
        $fourth     = $this->createField($metademand, 4);
        // The block 2 is shown while the field of the block 3 is empty, the block 3 while the one of the block 1 is
        $this->addOption($third, 0, 2);
        $this->addOption($first, 0, 3);
        $this->createStep($metademand, 1, $this->createGroup('G1', ['tech']));
        $this->createStep($metademand, 2, $this->createGroup('G2', ['normal']));
        $this->createStep($metademand, 3, $this->createGroup('G3', ['post-only']));
        $this->createStep($metademand, 4, $this->createGroup('G4', ['glpi']));

        // A value forged for a later block of another group would hide the block 2: it stays the next step
        $route = $this->route($metademand, 'tech', [$first->getID() => 'filled', $third->getID() => 'forged']);
        $this->assertTrue($route['visibility'][2]);
        $this->assertSame([2], $route['targets']);
        $this->assertArrayNotHasKey($third->getID(), $route['values']);

        // The holder of the block 2 posts the locked block 1 emptied: the stored value counts
        $stepform = $this->createStepform($metademand, ['users_id_dest' => self::userId('normal'), 'block_id' => 2]);
        $this->storeValue($stepform, $first->getID(), 'stored');
        $this->storeValue($stepform, $upload->getID(), 'filename');
        $route = $this->route($metademand, 'normal', [
            $first->getID()  => '',
            $second->getID() => 'his',
        ], $stepform);
        $this->assertSame('stored', $route['values'][$first->getID()]);
        $this->assertArrayNotHasKey($first->getID(), $route['own_values']);
        $this->assertFalse($route['visibility'][3], 'hidden by the stored value');
        $this->assertSame([4], $route['targets']);

        $submitted = Step::getSubmittedStepValues($route, self::form($metademand), 4);
        $this->assertSame([$first->getID() => 'stored', $second->getID() => 'his'], $submitted['values']);
        $this->assertSame([$second->getID()], $submitted['fields']);
        $this->assertSame([$second->getID(), $third->getID(), $fourth->getID()], $submitted['purge']);
        // The upload of the previous actor (its name only) is locked, never written again
        $this->assertEqualsCanonicalizing([$first->getID(), $upload->getID()], $submitted['locked_fields']);
    }

    public function testTheFormInformationBlockIsTheStart(): void
    {
        $metademand = $this->createMetademand();
        $this->createInformation($metademand);
        $first = $this->createField($metademand, 1)->getID();
        $this->createField($metademand, 2);
        $this->createStep($metademand, 2, $this->createGroup('G2', ['normal']));

        // The block 1 has no step: the requester forwards the request at once from the information of the form
        $route = $this->route($metademand, 'tech', [$first => 'forged']);
        $this->assertSame(0, $route['start']);
        $this->assertSame([0, 1, 2], $route['tabs']);
        $this->assertSame([1], $route['targets']);
        $this->assertSame(1, $route['frontier']);
        $this->assertSame([], $route['values']);
        // A block without step whereas the others have one: a setup problem, sent to nobody
        $this->assertNull(Step::getNextDestination($metademand->getID(), 1, 0, 0));
        $this->hasSessionMessages(ERROR, [__('There is a problem with the setup', 'metademands')]);

        // The block 1 of his group: he fills it
        $this->createStep($metademand, 1, $this->createGroup('G1', ['tech']));
        $route = $this->route($metademand, 'tech', [$first => 'mine']);
        $this->assertSame([0, 1], $route['walked']);
        $this->assertSame([2], $route['targets']);
        $this->assertSame([$first => 'mine'], $route['own_values']);
    }

    public function testTheChangeOptionAllowsAnEarlyTransmission(): void
    {
        $metademand = $this->createMetademand();
        $fields     = [];
        foreach ([1, 2, 3, 4, 5] as $rank) {
            $fields[$rank] = $this->createField($metademand, $rank)->getID();
        }
        $g1 = $this->createGroup('G1', ['tech']);
        $g2 = $this->createGroup('G2', ['normal']);
        foreach ([1, 2, 3] as $rank) {
            $this->createStep($metademand, $rank, $g1);
        }
        $this->createStep($metademand, 4, $g2);
        $this->createStep($metademand, 5, $g2);
        $posted = [$fields[1] => 'one', $fields[2] => 'two', $fields[3] => 'three', $fields[4] => 'forged'];

        $this->assertSame([4], $this->route($metademand, 'tech', $posted)['targets'], 'without the option');

        self::setStepSettings($metademand, ['change_step_by_step_option' => 1]);
        $route = $this->route($metademand, 'tech', $posted);
        $this->assertSame([2, 3, 4], $route['targets'], 'any block of his up to the frontier, not beyond');
        $this->assertSame(4, $route['frontier']);
        $this->assertSame([1, 2, 3], $route['walked']);

        // Forwarded at the block 3: the blocks before it only are written
        $submitted = Step::getSubmittedStepValues($route, self::form($metademand), 3);
        $this->assertSame([$fields[1], $fields[2]], $submitted['fields']);
        $this->assertSame([$fields[1] => 'one', $fields[2] => 'two'], $submitted['values']);
        $this->assertSame([$fields[1], $fields[2], $fields[3]], Step::getSubmittedStepValues($route, self::form($metademand), 4)['fields']);
    }

    public function testTheAnswersOfAHiddenOwnBlockAreNotKept(): void
    {
        $metademand = $this->createMetademand();
        $first      = $this->createField($metademand, 1);
        $second     = $this->createField($metademand, 2);
        $sub        = $this->createField($metademand, 4);
        $this->createField($metademand, 3);
        // The block 1 shows the block 2 and, within itself, the block 4
        $this->addOption($first, 1, 2);
        $this->openBlock($first, 4);
        $g1 = $this->createGroup('G1', ['tech']);
        $this->createStep($metademand, 1, $g1);
        $this->createStep($metademand, 2, $g1);
        $this->createStep($metademand, 3, $this->createGroup('G2', ['normal']));

        $route = $this->route($metademand, 'tech', [
            $first->getID()  => '',
            $second->getID() => 'hidden answer',
            $sub->getID()    => 'hidden answer',
        ]);
        $this->assertSame([1], $route['walked'], 'his hidden block is skipped');
        $this->assertSame([1], Step::getEditableBlocks($route, 3));
        $submitted = Step::getSubmittedStepValues($route, self::form($metademand), 3);
        $this->assertSame([$first->getID()], $submitted['fields']);
        $this->assertSame([$first->getID() => ''], $submitted['values']);

        $route = $this->route($metademand, 'tech', [
            $first->getID()  => 'shown',
            $second->getID() => 'answer',
            $sub->getID()    => 'sub answer',
        ]);
        $this->assertSame([1, 2], $route['walked']);
        $this->assertSame([1, 2, 4], Step::getEditableBlocks($route, 3), 'with the sub-block of the block 1');
        $this->assertSame(
            [$first->getID() => 'shown', $second->getID() => 'answer', $sub->getID() => 'sub answer'],
            Step::getSubmittedStepValues($route, self::form($metademand), 3)['values'],
        );
    }

    public function testAnAnyGroupBlockBelongsToEveryone(): void
    {
        $metademand = $this->createMetademand();
        foreach ([1, 2, 3] as $rank) {
            $this->createField($metademand, $rank);
        }
        $this->createStep($metademand, 1, $this->createGroup('G1', ['tech']));
        $this->createStep($metademand, 2, 0);
        $g2 = $this->createGroup('G2', ['normal']);
        $this->createStep($metademand, 3, $g2);

        $route = $this->route($metademand, 'tech', []);
        $this->assertSame([1, 2], $route['walked'], 'not a frontier');
        $this->assertSame([3], $route['targets']);

        // The last block: nothing after it, the request is created
        $stepform = $this->createStepform($metademand, ['groups_id_dest' => $g2, 'block_id' => 3]);
        $route    = $this->route($metademand, 'normal', [], $stepform);
        $this->assertSame([3], $route['walked']);
        $this->assertSame([], $route['targets']);
        $this->assertNull($route['frontier']);
        $this->assertTrue($route['is_last']);
        $this->assertSame([1, 2], $route['locked_tabs']);
    }

    public function testTheSupervisorFillsHisStartBlock(): void
    {
        $metademand = $this->createMetademand();
        foreach ([1, 2, 3] as $rank) {
            $this->createField($metademand, $rank);
        }
        $this->createStep($metademand, 1, $this->createGroup('G1', ['tech']));
        $this->createStep($metademand, 2, 0, 1);
        $this->createStep($metademand, 3, $this->createGroup('G3', ['normal']));

        // The block of the supervisor is nobody's group: the frontier of the requester
        $this->assertSame(2, $this->route($metademand, 'tech', [])['frontier']);

        // The supervisor holds it from his start block, out of the groups of the steps
        $stepform = $this->createStepform($metademand, ['users_id_dest' => self::userId('glpi'), 'block_id' => 2]);
        $route    = $this->route($metademand, 'glpi', [], $stepform);
        $this->assertSame(2, $route['start']);
        $this->assertSame([2], $route['mine']);
        $this->assertSame([3], $route['targets']);
        // A step form sent at a block no tab renders from: the first tab after it
        $stepform = $this->createStepform($metademand, ['users_id_dest' => self::userId('glpi'), 'block_id' => 99]);
        $this->login('glpi', 'glpi');
        $this->assertFalse(Step::getRoute($metademand->getID(), self::form($metademand), $stepform, [], [], self::userId('glpi'))['valid']);
    }

    public function testTheValuesAreFilteredForTheirActor(): void
    {
        $metademand = $this->createMetademand();
        $text       = $this->createField($metademand, 1)->getID();
        $preset     = fn(int $rank) => (int) $this->createItem(FieldParameter::class, [
            'plugin_metademands_fields_id' => $this->createField($metademand, $rank, [
                'type' => 'dropdown_object',
                'item' => User::class,
            ])->getID(),
            'readonly'                     => 1,
            'default_use_id_requester'     => 1,
        ])->fields['plugin_metademands_fields_id'];
        $mine   = $preset(1);
        $theirs = $preset(2);
        $this->createStep($metademand, 1, $this->createGroup('G1', ['tech']));
        $this->createStep($metademand, 2, $this->createGroup('G2', ['normal']));

        // The read-only user field of his block is his, forged or absent; the one of the next block is not filled
        $route = $this->route($metademand, 'tech', [
            $text   => 'answer',
            $mine   => (string) self::userId('normal'),
            $theirs => (string) self::userId('normal'),
        ]);
        $this->assertSame(self::userId('tech'), $route['own_values'][$mine]);
        $this->assertArrayNotHasKey($theirs, $route['own_values']);

        $route = $this->route($metademand, 'tech', [$text => 'answer']);
        $this->assertSame(self::userId('tech'), $route['own_values'][$mine], 'absent from the post');
        $values = Step::getSubmittedStepValues($route, self::form($metademand), 2)['values'];
        ksort($values);
        $this->assertSame([$text => 'answer', $mine => self::userId('tech')], $values);
    }

    public function testTheNextDestinationIsOneTheModalOffers(): void
    {
        $metademand = $this->createMetademand();
        foreach ([1, 2, 3] as $rank) {
            $this->createField($metademand, $rank);
        }
        $g1 = $this->createGroup('G1', ['tech']);
        $g2 = $this->createGroup('G2', ['normal', 'glpi']);
        $g3 = $this->createGroup('G3', ['post-only']);
        $this->createStep($metademand, 1, $g1);
        // Two groups on the block 2, any group on the block 3
        $this->createStep($metademand, 2, $g2);
        $this->createStep($metademand, 2, $g3);
        $this->createStep($metademand, 3, 0);
        $this->login('tech', 'tech');
        $id = $metademand->getID();

        $this->assertSame(['groups_id_dest' => $g3, 'users_id_dest' => 0], Step::getNextDestination($id, 2, $g3, 0));
        $this->assertSame(['groups_id_dest' => $g2, 'users_id_dest' => 0], Step::getNextDestination($id, 2, 0, 0), 'its first group');
        $this->assertDenied(static fn() => Step::getNextDestination($id, 2, $g1, 0));
        // Any group of the active entities for the block 3, none configured when none is chosen
        $this->assertSame(['groups_id_dest' => $g1, 'users_id_dest' => 0], Step::getNextDestination($id, 3, $g1, 0));
        $this->assertNull(Step::getNextDestination($id, 3, 0, 0));
        $this->hasSessionMessages(ERROR, [__('There is a problem with the setup', 'metademands')]);

        // A user chosen without the link_user_block setting: ignored
        $this->assertSame(['groups_id_dest' => $g2, 'users_id_dest' => 0], Step::getNextDestination($id, 2, $g2, self::userId('normal')));
        self::setStepSettings($metademand, ['link_user_block' => 1]);
        $this->assertSame(
            ['groups_id_dest' => $g2, 'users_id_dest' => self::userId('normal')],
            Step::getNextDestination($id, 2, $g2, self::userId('normal')),
        );
        $this->assertDenied(static fn() => Step::getNextDestination($id, 2, $g2, self::userId('post-only')));
    }

    public function testTheSupervisorModeSendsToTheSupervisor(): void
    {
        $metademand = $this->createMetademand();
        $this->createField($metademand, 1);
        $this->createField($metademand, 2);
        $g2 = $this->createGroup('G2', ['normal']);
        $this->createStep($metademand, 2, 0, 1);
        self::setStepSettings($metademand, ['supervisor_validation' => 1]);
        self::setSupervisor('tech', self::userId('glpi'));
        $this->login('tech', 'tech');
        $id = $metademand->getID();

        // Whatever the group posted
        $expected = ['groups_id_dest' => 0, 'users_id_dest' => self::userId('glpi')];
        $this->assertSame($expected, Step::getNextDestination($id, 2, $g2, 0));
        $this->assertSame($expected, Step::getNextDestination($id, 2, 0, self::userId('glpi')));
        $this->assertDenied(static fn() => Step::getNextDestination($id, 2, 0, self::userId('normal')));

        self::setSupervisor('tech', 0);
        $this->assertNull(Step::getNextDestination($id, 2, $g2, 0));
        $this->hasSessionMessages(ERROR, [__("You haven't defined supervisor, you cannot continue this request", 'metademands')]);
    }

    /**
     * A step by step form of a text field per block: the blocks 1 and 3 of G1 (tech), the block 2 of G2 (normal,
     * glpi), the block 4 of G3 (post-only)
     *
     * @return array{Metademand, array<int, int>, array<string, int>} the form, its fields by block, its groups
     */
    private function createForwardedMetademand(): array
    {
        $metademand = $this->createMetademand();
        $fields     = [];
        foreach ([1, 2, 3, 4] as $rank) {
            $fields[$rank] = $this->createField($metademand, $rank)->getID();
        }
        $groups = [
            'G1' => $this->createGroup('G1', ['tech']),
            'G2' => $this->createGroup('G2', ['normal', 'glpi']),
            'G3' => $this->createGroup('G3', ['post-only']),
        ];
        $this->createStep($metademand, 1, $groups['G1']);
        $this->createStep($metademand, 2, $groups['G2']);
        $this->createStep($metademand, 3, $groups['G1']);
        $this->createStep($metademand, 4, $groups['G3']);

        return [$metademand, $fields, $groups];
    }

    /**
     * Values of the wizard by field id, from values by block
     *
     * @param array<int, int>   $fields its fields by block
     * @param array<int, mixed> $values by block
     *
     * @return array<int, mixed>
     */
    private static function byField(array $fields, array $values): array
    {
        $by_field = [];
        foreach ($values as $rank => $value) {
            $by_field[$fields[$rank]] = $value;
        }

        return $by_field;
    }

    /**
     * Step::nextUser() as the user logged in calls it: the request posted, what showStep() staged for the modal
     * (nothing staged by default, as front/nextGroup.form.php drops what it staged whatever happens)
     *
     * @param array<string, mixed> $post
     * @param array<string, mixed> $staged
     */
    private function forward(array $post, array $staged = []): bool
    {
        $_POST = $post + ['action' => 'nextUser', 'form_name' => 'Forwarded request'];
        unset($_SESSION['plugin_metademands_step'][Session::getLoginUserID()]);
        if ($staged !== []) {
            $_SESSION['plugin_metademands_step'][Session::getLoginUserID()] = $staged;
        }
        try {
            return Step::nextUser();
        } finally {
            $_POST = [];
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function stepforms(Metademand $metademand): array
    {
        return (new Stepform())->find(['plugin_metademands_metademands_id' => $metademand->getID()], ['id ASC']);
    }

    /**
     * @return list<int>
     */
    private static function actors(int $stepforms_id): array
    {
        $actors = array_map('intval', array_column(
            (new Stepform_Actor())->find(['plugin_metademands_stepforms_id' => $stepforms_id]),
            'users_id',
        ));
        sort($actors);

        return $actors;
    }

    /**
     * A file of the plugin as the browser calls it, with the given POST, by a user allowed to fill the forms (the
     * page guard of the step entry points)
     *
     * @param array<string, mixed> $post
     */
    private function include(string $file, array $post): string
    {
        /**
         * @var bool $HEADER_LOADED
         * @var bool $FOOTER_LOADED
         */
        global $HEADER_LOADED, $FOOTER_LOADED;

        $_SESSION['glpiactiveprofile']['plugin_metademands_fillform'] = READ;
        // The modal page is rendered again for each call
        $HEADER_LOADED = false;
        $FOOTER_LOADED = false;
        $_POST         = $post;
        ob_start();
        try {
            include dirname(__DIR__) . '/' . $file;
        } finally {
            $output = (string) ob_get_clean();
            $_POST  = [];
        }

        return trim($output);
    }

    public function testTheFirstTransmissionGoesToTheNextBlockOfAnotherGroup(): void
    {
        [$metademand, $fields, $groups] = $this->createForwardedMetademand();
        $this->login('tech', 'tech');
        $id = $metademand->getID();

        $this->assertFalse($this->forward([
            'metademands_id' => $id,
            'block_id'       => 2,
            'field'          => self::byField($fields, [1 => 'one', 2 => 'forged', 3 => 'forged', 4 => 'forged']),
        ]));

        $stepforms = self::stepforms($metademand);
        $this->assertCount(1, $stepforms);
        $stepform = reset($stepforms);
        $this->assertSame(2, (int) $stepform['block_id']);
        $this->assertSame($groups['G2'], (int) $stepform['groups_id_dest'], 'the first group of the block, none chosen');
        $this->assertSame(0, (int) $stepform['users_id_dest']);
        $this->assertSame(self::userId('tech'), (int) $stepform['users_id']);
        $this->assertSame('Forwarded request', $stepform['name']);
        // Only the block he filled is written, once
        $this->assertSame([$fields[1] => 'one'], Stepform_Value::getStoredValues((int) $stepform['id']));
        $this->assertCount(1, self::storedRows($this->getStepform((int) $stepform['id'])));
        $this->assertSame([self::userId('tech')], self::actors((int) $stepform['id']));
    }

    private function getStepform(int $id): Stepform
    {
        $stepform = new Stepform();
        $this->assertTrue($stepform->getFromDB($id));

        return $stepform;
    }

    public static function refusedBlockProvider(): iterable
    {
        yield 'his own next block' => [3];
        yield 'beyond the next step' => [4];
        yield 'his start block' => [1];
        yield 'no such block' => [99];
        yield 'no block' => [0];
        yield 'a sub-block of another group' => [5];
    }

    #[DataProvider('refusedBlockProvider')]
    public function testAPostedBlockOtherThanTheNextStepIsRefused(int $block_id): void
    {
        [$metademand, $fields, $groups] = $this->createForwardedMetademand();
        // The block 1 opens the block 5 within itself: a sub-block, never a step of its own
        $first = new Field();
        $this->assertTrue($first->getFromDB($fields[1]));
        $this->openBlock($first, 5);
        $fields[5] = $this->createField($metademand, 5)->getID();
        $this->createStep($metademand, 5, $groups['G2']);
        $this->login('tech', 'tech');

        $this->assertTrue($this->forward([
            'metademands_id' => $metademand->getID(),
            'block_id'       => $block_id,
            'next_groups_id' => $groups['G2'],
            'field'          => self::byField($fields, [1 => '1', 2 => 'forged', 5 => 'forged']),
        ]));
        $this->hasSessionMessages(ERROR, [__('Error assigning to next group', 'metademands')]);
        $this->assertSame([], self::stepforms($metademand));
    }

    public function testTheFormInformationBlockStartsTheForwarding(): void
    {
        $metademand  = $this->createMetademand();
        $information = $this->createInformation($metademand);
        $first       = $this->createField($metademand, 1)->getID();
        $second      = $this->createField($metademand, 2)->getID();
        $this->createStep($metademand, 1, $this->createGroup('G1', ['tech']));
        $g2 = $this->createGroup('G2', ['normal']);
        $this->createStep($metademand, 2, $g2);
        $this->login('tech', 'tech');
        $post = ['metademands_id' => $metademand->getID(), 'field' => [$first => 'one', $second => 'forged']];

        // From the information of the form, his block 1 is no step
        $this->assertTrue($this->forward(['block_id' => 1] + $post));
        $this->hasSessionMessages(ERROR, [__('Error assigning to next group', 'metademands')]);

        $this->assertFalse($this->forward(['block_id' => 2] + $post));
        $stepforms = self::stepforms($metademand);
        $this->assertCount(1, $stepforms);
        $stepform = reset($stepforms);
        $this->assertSame($g2, (int) $stepform['groups_id_dest']);
        // The information of the form is his start block: written, with its empty value
        $this->assertSame([$information => 0, $first => 'one'], Stepform_Value::getStoredValues((int) $stepform['id']));
    }

    public function testABlockWithoutStepIsASetupProblem(): void
    {
        $metademand = $this->createMetademand();
        $this->createInformation($metademand);
        $first = $this->createField($metademand, 1)->getID();
        $this->createField($metademand, 2);
        $this->createStep($metademand, 2, $this->createGroup('G2', ['normal']));
        $this->login('tech', 'tech');

        // The block 1 has no step whereas the block 2 has one: nobody to send it to, no step form sent to nobody
        $this->assertTrue($this->forward([
            'metademands_id' => $metademand->getID(),
            'block_id'       => 1,
            'field'          => [$first => 'forged'],
        ]));
        $this->hasSessionMessages(ERROR, [__('There is a problem with the setup', 'metademands')]);
        $this->assertSame([], self::stepforms($metademand));
    }

    public function testTheChangeOptionForwardsEarly(): void
    {
        $metademand = $this->createMetademand();
        $fields     = [];
        foreach ([1, 2, 3, 4, 5] as $rank) {
            $fields[$rank] = $this->createField($metademand, $rank)->getID();
        }
        $g1 = $this->createGroup('G1', ['tech']);
        $g2 = $this->createGroup('G2', ['normal']);
        foreach ([1, 2, 3] as $rank) {
            $this->createStep($metademand, $rank, $g1);
        }
        $this->createStep($metademand, 4, $g2);
        $this->createStep($metademand, 5, $g2);
        self::setStepSettings($metademand, ['change_step_by_step_option' => 1]);
        $this->login('tech', 'tech');
        $post = [
            'metademands_id' => $metademand->getID(),
            'field'          => self::byField($fields, [1 => 'one', 2 => 'two', 3 => 'three', 4 => 'forged', 5 => 'forged']),
        ];

        // Beyond the next block of another group
        $this->assertTrue($this->forward(['block_id' => 5] + $post));
        $this->hasSessionMessages(ERROR, [__('Error assigning to next group', 'metademands')]);
        $this->assertSame([], self::stepforms($metademand));

        // One of his own blocks before it: the blocks before that one only are written
        $this->assertFalse($this->forward(['block_id' => 3] + $post));
        $stepforms = self::stepforms($metademand);
        $this->assertCount(1, $stepforms);
        $stepform = reset($stepforms);
        $this->assertSame(3, (int) $stepform['block_id']);
        $this->assertSame($g1, (int) $stepform['groups_id_dest']);
        $this->assertSame(
            self::byField($fields, [1 => 'one', 2 => 'two']),
            Stepform_Value::getStoredValues((int) $stepform['id']),
        );
    }

    public static function forwarderProvider(): iterable
    {
        // login, recipient user (null: the group), forwards
        yield 'the last sender' => ['tech', null, false];
        yield 'a former actor' => ['post-only', null, false];
        yield 'a member of the group handed to a user' => ['glpi', 'normal', false];
        yield 'not a member of the group' => ['jsmith123', null, false];
        yield 'a member of the group' => ['normal', null, true];
        yield 'the recipient user' => ['normal', 'normal', true];
    }

    #[DataProvider('forwarderProvider')]
    public function testOnlyTheHolderForwards(string $login, ?string $users_id_dest, bool $forwards): void
    {
        [$metademand, $fields, $groups] = $this->createForwardedMetademand();
        $stepform = $this->createStepform($metademand, [
            'users_id'       => self::userId('tech'),
            'groups_id_dest' => $groups['G2'],
            'users_id_dest'  => $users_id_dest === null ? 0 : self::userId($users_id_dest),
            'block_id'       => 2,
        ]);
        $this->storeValue($stepform, $fields[1], 'one');
        foreach (['tech', 'post-only'] as $actor) {
            $this->createItem(Stepform_Actor::class, [
                'plugin_metademands_stepforms_id' => $stepform->getID(),
                'users_id'                        => self::userId($actor),
            ]);
        }
        $this->login($login, $login);
        $post = [
            'metademands_id'                  => $metademand->getID(),
            'plugin_metademands_stepforms_id' => $stepform->getID(),
            'block_id'                        => 3,
            'field'                           => self::byField($fields, [1 => 'forged', 2 => 'two']),
        ];

        if (!$forwards) {
            $before = $this->getStepform($stepform->getID())->fields;
            $this->assertDenied(fn() => $this->forward($post));
            $this->assertSame($before, $this->getStepform($stepform->getID())->fields, 'untouched');
            $this->assertSame([$fields[1] => 'one'], Stepform_Value::getStoredValues($stepform->getID()));
            return;
        }

        $this->assertFalse($this->forward($post));
        $forwarded = $this->getStepform($stepform->getID());
        $this->assertSame(3, (int) $forwarded->fields['block_id']);
        $this->assertSame($groups['G1'], (int) $forwarded->fields['groups_id_dest']);
        $this->assertSame(self::userId($login), (int) $forwarded->fields['users_id']);
        $this->assertSame(
            self::byField($fields, [1 => 'one', 2 => 'two']),
            Stepform_Value::getStoredValues($stepform->getID()),
        );
    }

    public function testUsersIdDestIsResetWhenForwardedToAGroup(): void
    {
        [$metademand, $fields, $groups] = $this->createForwardedMetademand();
        self::setStepSettings($metademand, ['link_user_block' => 1]);

        // To the user normal of G2
        $this->login('tech', 'tech');
        $this->assertFalse($this->forward(
            ['metademands_id' => $metademand->getID(), 'block_id' => 2, 'next_groups_id' => $groups['G2']],
            [
                'metademands_id' => $metademand->getID(),
                'block_id'       => 2,
                'field'          => self::byField($fields, [1 => 'one']),
                'users_id_dest'  => self::userId('normal'),
            ],
        ));
        $stepforms = self::stepforms($metademand);
        $this->assertCount(1, $stepforms);
        $stepform = $this->getStepform((int) array_key_first($stepforms));
        $this->assertSame(self::userId('normal'), (int) $stepform->fields['users_id_dest']);
        $this->assertSame([self::userId('tech'), self::userId('normal')], self::actors($stepform->getID()));

        // Then by him to the group of the block 3, nobody chosen: the members of G1 hold it, he no longer does
        $this->login('normal', 'normal');
        $this->assertFalse($this->forward([
            'metademands_id'                  => $metademand->getID(),
            'plugin_metademands_stepforms_id' => $stepform->getID(),
            'block_id'                        => 3,
            'next_groups_id'                  => $groups['G1'],
            'field'                           => self::byField($fields, [2 => 'two']),
        ]));
        $stepform = $this->getStepform($stepform->getID());
        $this->assertSame(0, (int) $stepform->fields['users_id_dest']);
        $this->assertSame($groups['G1'], (int) $stepform->fields['groups_id_dest']);
        $this->assertTrue($stepform->isHeldBy(self::userId('tech')));
        $this->assertFalse($stepform->isHeldBy(self::userId('normal')));
    }

    public function testThePostedUserIsIgnoredWithoutLinkUserBlock(): void
    {
        [$metademand, $fields, $groups] = $this->createForwardedMetademand();
        self::setStepSettings($metademand, ['link_user_block' => 0]);
        $this->login('tech', 'tech');

        $this->assertFalse($this->forward(
            ['metademands_id' => $metademand->getID(), 'block_id' => 2, 'next_groups_id' => $groups['G2']],
            [
                'metademands_id' => $metademand->getID(),
                'block_id'       => 2,
                'field'          => self::byField($fields, [1 => 'one']),
                'users_id_dest'  => self::userId('normal'),
            ],
        ));
        $stepforms = self::stepforms($metademand);
        $this->assertCount(1, $stepforms);
        $stepform = reset($stepforms);
        $this->assertSame(0, (int) $stepform['users_id_dest']);
        $this->assertSame($groups['G2'], (int) $stepform['groups_id_dest']);
        $this->assertSame([self::userId('tech')], self::actors((int) $stepform['id']));
    }

    public function testTheSupervisorModeForwardsToTheSupervisor(): void
    {
        $metademand = $this->createMetademand();
        $first      = $this->createField($metademand, 1)->getID();
        $this->createField($metademand, 2);
        $this->createField($metademand, 3);
        $this->createStep($metademand, 1, $this->createGroup('G1', ['tech']));
        $this->createStep($metademand, 2, 0, 1);
        $g3 = $this->createGroup('G3', ['post-only']);
        $this->createStep($metademand, 3, $g3);
        self::setStepSettings($metademand, ['supervisor_validation' => 1]);
        self::setSupervisor('tech', self::userId('glpi'));
        $this->login('tech', 'tech');
        $post = ['metademands_id' => $metademand->getID(), 'block_id' => 2, 'field' => [$first => 'one']];

        // Whatever the group posted
        $this->assertFalse($this->forward($post + ['next_groups_id' => $g3]));
        $stepforms = self::stepforms($metademand);
        $this->assertCount(1, $stepforms);
        $stepform = reset($stepforms);
        $this->assertSame(self::userId('glpi'), (int) $stepform['users_id_dest']);
        $this->assertSame(0, (int) $stepform['groups_id_dest']);
        $this->assertTrue($this->getStepform((int) $stepform['id'])->isHeldBy(self::userId('glpi')));

        // Another user than the supervisor
        $this->assertDenied(fn() => $this->forward($post, ['users_id_dest' => self::userId('normal')]));

        // Without a supervisor
        self::setSupervisor('tech', 0);
        $this->assertTrue($this->forward($post));
        $this->hasSessionMessages(ERROR, [__("You haven't defined supervisor, you cannot continue this request", 'metademands')]);
        $this->assertCount(1, self::stepforms($metademand));
    }

    public function testTheLockedBlocksKeepTheirStoredValues(): void
    {
        [$metademand, $fields, $groups] = $this->createForwardedMetademand();
        $stepform = $this->createStepform($metademand, [
            'users_id'       => self::userId('tech'),
            'groups_id_dest' => $groups['G2'],
            'block_id'       => 2,
        ]);
        // A step form of the former format: a row for each field of the form
        $locked_row = $this->storeValue($stepform, $fields[1], 'one');
        foreach ([2, 3, 4] as $rank) {
            $this->storeValue($stepform, $fields[$rank], 'legacy');
        }

        $this->login('normal', 'normal');
        $this->assertFalse($this->forward([
            'metademands_id'                  => $metademand->getID(),
            'plugin_metademands_stepforms_id' => $stepform->getID(),
            'block_id'                        => 3,
            'field'                           => self::byField($fields, [1 => 'forged', 2 => 'two', 3 => 'forged', 4 => 'forged']),
        ]));

        $this->assertSame(
            self::byField($fields, [1 => 'one', 2 => 'two']),
            Stepform_Value::getStoredValues($stepform->getID()),
            'the answer of the previous actor, his own; the rows of the blocks after his are purged',
        );
        $rows = self::storedRows($stepform);
        $this->assertCount(2, $rows, 'one row per field');
        $this->assertArrayHasKey($locked_row, $rows, 'the row of the locked block is untouched');
    }

    public function testTheForwardedValuesAreFilteredForTheirActor(): void
    {
        [$metademand, $fields, $groups] = $this->createForwardedMetademand();
        $user_field = function (int $rank, array $parameters) use ($metademand): int {
            $field = $this->createField($metademand, $rank, [
                'type' => 'dropdown_object',
                'item' => User::class,
            ]);
            $this->createItem(FieldParameter::class, $parameters + [
                'plugin_metademands_fields_id' => $field->getID(),
            ], array_keys($parameters));

            return $field->getID();
        };
        $preset       = ['readonly' => 1, 'default_use_id_requester' => 1];
        $my_preset    = $user_field(1, $preset);
        $their_preset = $user_field(2, $preset);
        $my_groups    = $user_field(1, ['custom' => FieldParameter::_serialize(['user_group' => 1])]);
        $this->login('tech', 'tech');
        $post = ['metademands_id' => $metademand->getID(), 'block_id' => 2];

        $this->assertFalse($this->forward($post + ['field' => [
            $fields[1]    => 'one',
            $my_preset    => (string) self::userId('normal'),
            $their_preset => (string) self::userId('normal'),
            // Not a member of his groups (G1)
            $my_groups    => (string) self::userId('normal'),
        ]]));
        $stepforms = self::stepforms($metademand);
        $stored    = Stepform_Value::getStoredValues((int) array_key_last($stepforms));
        $this->assertSame(self::userId('tech'), $stored[$my_preset], 'his read-only user field holds him');
        $this->assertSame('', $stored[$my_groups], 'a user out of his groups emptied');
        $this->assertArrayNotHasKey($their_preset, $stored, 'the preset of the next block is not filled with him');

        // His read-only user field absent from the post
        $this->assertFalse($this->forward($post + ['field' => [$fields[1] => 'one']]));
        $stepforms = self::stepforms($metademand);
        $this->assertCount(2, $stepforms);
        $this->assertSame(
            self::userId('tech'),
            Stepform_Value::getStoredValues((int) array_key_last($stepforms))[$my_preset],
        );
    }

    public function testTheForwardingDoesNotKeepAHiddenOwnBlock(): void
    {
        $metademand = $this->createMetademand();
        $first      = $this->createField($metademand, 1);
        $second     = $this->createField($metademand, 2)->getID();
        $this->createField($metademand, 3);
        // The block 2 is shown once the field of the block 1 is filled
        $this->addOption($first, 1, 2);
        $g1 = $this->createGroup('G1', ['tech']);
        $this->createStep($metademand, 1, $g1);
        $this->createStep($metademand, 2, $g1);
        $this->createStep($metademand, 3, $this->createGroup('G2', ['normal']));
        $this->login('tech', 'tech');

        $this->assertFalse($this->forward([
            'metademands_id' => $metademand->getID(),
            'block_id'       => 3,
            'field'          => [$first->getID() => '', $second => 'hidden answer'],
        ]));
        $stepforms = self::stepforms($metademand);
        $this->assertCount(1, $stepforms);
        $this->assertSame(
            [$first->getID() => ''],
            Stepform_Value::getStoredValues((int) array_key_first($stepforms)),
            'no row for the field of his hidden block',
        );
    }

    public function testTheSessionIsClearedAfterTransmissionOnly(): void
    {
        [$metademand, $fields, $groups] = $this->createForwardedMetademand();
        $stepform = $this->createStepform($metademand, [
            'users_id'       => self::userId('tech'),
            'groups_id_dest' => $groups['G2'],
            'block_id'       => 2,
        ]);
        $this->storeValue($stepform, $fields[1], 'one');
        $before = $this->getStepform($stepform->getID())->fields;
        $other  = $this->createMetademand()->getID();
        $this->login('normal', 'normal');
        $id      = $metademand->getID();
        $session = [
            'fields'                          => self::byField($fields, [2 => 'two']),
            'plugin_metademands_stepforms_id' => $stepform->getID(),
            'block_id'                        => 2,
        ];
        $staged  = [
            'metademands_id'                  => $id,
            'plugin_metademands_stepforms_id' => $stepform->getID(),
            'block_id'                        => 3,
            'field'                           => self::byField($fields, [2 => 'two']),
        ];
        $_SESSION['plugin_metademands'] = [$id => $session, $other => ['fields' => ['kept']]];
        $post = ['metademands_id' => $id, 'plugin_metademands_stepforms_id' => $stepform->getID()];

        // Refused: the session as it was, the step form untouched
        $this->assertTrue($this->forward($post + ['block_id' => 4], ['block_id' => 4] + $staged));
        $this->hasSessionMessages(ERROR, [__('Error assigning to next group', 'metademands')]);
        $this->assertSame($session, $_SESSION['plugin_metademands'][$id]);
        $this->assertSame(['block_id' => 4] + $staged, $_SESSION['plugin_metademands_step'][self::userId('normal')]);
        $this->assertSame($before, $this->getStepform($stepform->getID())->fields);

        // Forwarded: nothing of the request left in his session, but who it was sent to
        $this->assertFalse($this->forward($post + ['block_id' => 3], $staged));
        $this->assertArrayNotHasKey($id, $_SESSION['plugin_metademands']);
        $this->assertSame(['fields' => ['kept']], $_SESSION['plugin_metademands'][$other], 'another meta-demand');
        $this->assertSame(
            ['sent_to' => ['groups_id_dest' => $groups['G1'], 'users_id_dest' => 0]],
            $_SESSION['plugin_metademands_step'][self::userId('normal')],
        );
        $this->assertSame(
            self::byField($fields, [1 => 'one', 2 => 'two']),
            Stepform_Value::getStoredValues($stepform->getID()),
            'the values staged for the modal',
        );
    }

    public function testNextUserWithoutActionFails(): void
    {
        [$metademand, $fields] = $this->createForwardedMetademand();
        $this->login('tech', 'tech');
        $post = ['metademands_id' => $metademand->getID(), 'block_id' => 2, 'field' => [$fields[1] => 'one']];

        $this->assertTrue($this->forward(['action' => ''] + $post));
        $this->assertTrue($this->forward(['action' => 'other'] + $post));
        $_POST = $post;
        try {
            $this->assertTrue(Step::nextUser(), 'no action at all');
        } finally {
            $_POST = [];
        }
        $this->assertSame([], self::stepforms($metademand));
    }

    public function testAFailedTransmissionShowsItsMessage(): void
    {
        [$metademand, $fields, $groups] = $this->createForwardedMetademand();
        $this->login('tech', 'tech');
        $users_id = self::userId('tech');
        // The modal posts its hidden fields and the destination; the values were staged by showStep()
        $post   = ['action' => 'nextUser', 'metademands_id' => $metademand->getID(), 'form_name' => 'Request', 'next_groups_id' => 0];
        $staged = ['metademands_id' => $metademand->getID(), 'field' => self::byField($fields, [1 => 'one'])];

        $_SESSION['plugin_metademands_step'][$users_id] = ['block_id' => 4] + $staged;
        $output = $this->include('front/nextGroup.form.php', $post + ['block_id' => 4]);
        $this->assertStringContainsString(__('A problem occurred, the form was not sent', 'metademands'), $output);
        // Its reason, displayed in the modal by the footer
        $this->assertStringContainsString(__('Error assigning to next group', 'metademands'), $output);
        $this->assertStringNotContainsString('sent to the group', $output);
        $this->assertArrayNotHasKey('redirect_wizard', $_SESSION['plugin_metademands_step'][$users_id]);
        $this->assertSame([], self::stepforms($metademand));

        // Sent: the group actually written, the first of the block, none being chosen
        $_SESSION['plugin_metademands_step'][$users_id] = ['block_id' => 2] + $staged;
        $output = $this->include('front/nextGroup.form.php', $post + ['block_id' => 2]);
        $group  = new Group();
        $this->assertTrue($group->getFromDB($groups['G2']));
        $this->assertStringContainsString(
            sprintf(
                __('The form has been sent to the group %s, you can close the window', 'metademands'),
                htmlspecialchars($group->fields['name']),
            ),
            $output,
        );
        $this->assertSame(['redirect_wizard' => true], $_SESSION['plugin_metademands_step'][$users_id]);
        $this->assertCount(1, self::stepforms($metademand));
    }

    public function testTheModalOpensForTheNextStepOnly(): void
    {
        [$metademand, $fields, $groups] = $this->createForwardedMetademand();
        $this->login('tech', 'tech');
        $users_id = self::userId('tech');
        $post     = [
            'metademands_id' => $metademand->getID(),
            'action'         => 'nextUser',
            'field'          => self::byField($fields, [1 => 'one']),
            'quantity'       => [],
            'forged'         => 'dropped',
        ];

        $_POST = $post + ['block_id' => 3];
        $this->assertStringContainsString(__('There is a problem with the setup', 'metademands'), Step::showStep());
        $this->assertArrayNotHasKey('plugin_metademands_step', $_SESSION, 'nothing staged');

        $_POST = $post + ['block_id' => 2];
        $modal = Step::showStep();
        $this->assertStringContainsString('iframemodalgroup', $modal);
        $this->assertStringNotContainsString(__('There is a problem with the setup', 'metademands'), $modal);
        $staged = $_SESSION['plugin_metademands_step'][$users_id];
        $this->assertSame(2, $staged['block_id']);
        $this->assertSame([$fields[1] => 'one'], $staged['field']);
        $this->assertSame([], $staged['quantity']);
        $this->assertArrayNotHasKey('forged', $staged);

        // A step form held by somebody else
        $stepform = $this->createStepform($metademand, ['groups_id_dest' => $groups['G2'], 'block_id' => 2]);
        $_POST    = $post + ['block_id' => 3, 'plugin_metademands_stepforms_id' => $stepform->getID()];
        $this->assertDenied(static fn() => Step::showStep());
        $_POST = [];
    }

    /**
     * The "next recipient" modal as the browser loads it (front/nextGroup.form.php), and the request it posts back
     *
     * @return array<string, string> its hidden fields
     */
    private function modalHiddenFields(int $block_id): array
    {
        $_GET['block_id'] = $block_id;
        try {
            $html = $this->include('front/nextGroup.form.php', []);
        } finally {
            unset($_GET['block_id']);
        }
        $this->assertGreaterThan(0, preg_match_all("/<input type='hidden' name='([^']+)' value='([^']*)'>/", $html, $matches));

        return array_combine($matches[1], array_map(
            static fn(string $value): string => html_entity_decode($value, ENT_QUOTES | ENT_HTML5),
            $matches[2],
        ));
    }

    public function testTheModalForwardsTheRequestItWasOpenedFor(): void
    {
        $metademand = $this->createMetademand();
        $id         = $metademand->getID();
        $fields     = [];
        foreach ([1, 2, 3] as $rank) {
            $fields[$rank] = $this->createField($metademand, $rank)->getID();
        }
        // normal fills the blocks 1 and 2, the block 3 is of G3
        $groups = [
            'G1' => $this->createGroup('G1', ['tech', 'normal']),
            'G2' => $this->createGroup('G2', ['normal']),
            'G3' => $this->createGroup('G3', ['post-only']),
        ];
        foreach ([1, 2, 3] as $rank) {
            $this->createStep($metademand, $rank, $groups['G' . $rank]);
        }
        // Two requests sent by tech to G2 at the block 2: normal holds both, opened in two tabs
        $requests = [];
        foreach (['first', 'second'] as $name) {
            $requests[$name] = $this->createStepform($metademand, [
                'users_id'       => self::userId('tech'),
                'groups_id_dest' => $groups['G2'],
                'block_id'       => 2,
            ]);
            $this->storeValue($requests[$name], $fields[1], $name . ' one');
        }
        $first  = $requests['first']->getID();
        $second = $requests['second']->getID();
        $this->login('normal', 'normal');
        $users_id = self::userId('normal');

        // The modal opened for the first one, whose page posts its values
        $_SESSION['plugin_metademands'][$id] = ['plugin_metademands_stepforms_id' => $first, 'block_id' => 2];
        $_POST = [
            'metademands_id'                  => $id,
            'plugin_metademands_stepforms_id' => $first,
            'block_id'                        => 3,
            'action'                          => 'nextUser',
            'form_name'                       => 'Request',
            'update_stepform'                 => 1,
            'field'                           => self::byField($fields, [1 => 'first one', 2 => 'first two']),
        ];
        try {
            $this->assertStringContainsString('iframemodalgroup', Step::showStep());
        } finally {
            $_POST = [];
        }
        // The second one loaded in the other tab since
        $_SESSION['plugin_metademands'][$id] = ['plugin_metademands_stepforms_id' => $second, 'block_id' => 2];

        // The modal of the first one posts it, whatever the session of the meta-demand holds now
        $hidden = $this->modalHiddenFields(3);
        $this->assertSame((string) $first, $hidden['plugin_metademands_stepforms_id'] ?? null);

        // The modal of another request than the one staged (an older modal): refused, nothing written
        $output = $this->include('front/nextGroup.form.php', ['plugin_metademands_stepforms_id' => $second] + $hidden);
        $this->assertStringContainsString(__('Error assigning to next group', 'metademands'), $output);
        foreach ([$first, $second] as $stepforms_id) {
            $this->assertSame(2, (int) $this->getStepform($stepforms_id)->fields['block_id']);
        }

        $output = $this->include('front/nextGroup.form.php', ['next_groups_id' => $groups['G3']] + $hidden);
        $this->assertStringNotContainsString(__('A problem occurred, the form was not sent', 'metademands'), $output);
        $forwarded = $this->getStepform($first);
        $this->assertSame(3, (int) $forwarded->fields['block_id']);
        $this->assertSame($groups['G3'], (int) $forwarded->fields['groups_id_dest']);
        $this->assertSame(
            self::byField($fields, [1 => 'first one', 2 => 'first two']),
            Stepform_Value::getStoredValues($first),
        );
        $this->assertSame(2, (int) $this->getStepform($second)->fields['block_id'], 'the other request untouched');
        $this->assertSame([$fields[1] => 'second one'], Stepform_Value::getStoredValues($second));

        // The modal opened for the second one, the session of the forms then cleared (the list of the forms in
        // another tab): the second one is forwarded, no new request
        $_SESSION['plugin_metademands'][$id] = ['plugin_metademands_stepforms_id' => $second, 'block_id' => 2];
        $_POST = [
            'metademands_id'                  => $id,
            'plugin_metademands_stepforms_id' => $second,
            'block_id'                        => 3,
            'action'                          => 'nextUser',
            'form_name'                       => 'Request',
            'update_stepform'                 => 1,
            'field'                           => self::byField($fields, [1 => 'second one', 2 => 'second two']),
        ];
        try {
            $this->assertStringContainsString('iframemodalgroup', Step::showStep());
        } finally {
            $_POST = [];
        }
        unset($_SESSION['plugin_metademands']);
        $hidden = $this->modalHiddenFields(3);
        $this->assertSame((string) $second, $hidden['plugin_metademands_stepforms_id'] ?? null);
        $this->include('front/nextGroup.form.php', ['next_groups_id' => $groups['G3']] + $hidden);
        $this->assertCount(2, self::stepforms($metademand), 'no new request');
        $this->assertSame(3, (int) $this->getStepform($second)->fields['block_id']);
        $this->assertSame(
            self::byField($fields, [1 => 'second one', 2 => 'second two']),
            Stepform_Value::getStoredValues($second),
        );
        $this->assertSame(['redirect_wizard' => true], $_SESSION['plugin_metademands_step'][$users_id]);
    }

    public function testLoadstepformIsForTheHolder(): void
    {
        [$metademand, $fields, $groups] = $this->createForwardedMetademand();
        $stepform = $this->createStepform($metademand, [
            'users_id'       => self::userId('tech'),
            'groups_id_dest' => $groups['G2'],
            'block_id'       => 2,
        ]);
        $this->storeValue($stepform, $fields[1], 'old');
        $this->storeValue($stepform, $fields[1], 'one');
        $this->createItem(Stepform_Actor::class, [
            'plugin_metademands_stepforms_id' => $stepform->getID(),
            'users_id'                        => self::userId('post-only'),
        ]);
        $post = ['plugin_metademands_stepforms_id' => $stepform->getID(), '_users_id_requester' => 0];

        // Its last sender, a former actor
        foreach (['tech', 'post-only'] as $login) {
            $this->login($login, $login);
            $this->assertDenied(fn() => $this->include('ajax/loadstepform.php', $post));
        }

        // Its holder, from the block it was sent at, with the latest values
        $this->login('normal', 'normal');
        $_SESSION['plugin_metademands'][$metademand->getID()]['fields'][$fields[1]] = 'forged';
        $this->assertSame('0', $this->include('ajax/loadstepform.php', $post));
        $session = $_SESSION['plugin_metademands'][$metademand->getID()];
        $this->assertSame(2, (int) $session['block_id']);
        $this->assertSame($stepform->getID(), $session['plugin_metademands_stepforms_id']);
        $this->assertSame('one', $session['fields'][$fields[1]]);

        // On the interface where new requests are plain forms, it goes on step by step
        self::setInterfaceSetting($metademand, $_SESSION['glpiactiveprofile']['interface'] === 'central'
            ? Configstep::ONLY_HELPDESK_INTERFACE
            : Configstep::ONLY_CENTRAL_INTERFACE);
        $this->assertSame('0', $this->include('ajax/loadstepform.php', $post));

        // A form no longer step by step, or become a template
        foreach ([['step_by_step_mode' => 0], ['is_template' => 1]] as $state) {
            global $DB;
            $DB->update(Metademand::getTable(), $state, ['id' => $metademand->getID()]);
            $this->assertDenied(fn() => $this->include('ajax/loadstepform.php', $post));
            $DB->update(Metademand::getTable(), ['step_by_step_mode' => 1, 'is_template' => 0], ['id' => $metademand->getID()]);
        }
    }

    /**
     * The settings the creation of the objects reads (Metademand::formatFields())
     */
    private function setUpCreation(): void
    {
        global $DB;

        (new \ReflectionProperty(Config::class, 'instance'))->setValue(null, null);
        if (!countElementsInTable(Config::getTable())) {
            $DB->insert(Config::getTable(), [
                'id'                    => 1,
                'create_pdf'            => 0,
                'show_form_changes'     => 0,
                'childs_parent_content' => 0,
            ]);
        }
    }

    private static function lastTicketId(): int
    {
        return (int) array_key_first((new Ticket())->find([], ['id DESC'], 1));
    }

    /**
     * @return list<int>
     */
    private static function ticketsAfter(int $last): array
    {
        return array_map('intval', array_keys((new Ticket())->find(['id' => ['>', $last]], ['id ASC'])));
    }

    /**
     * Wizard::createMetademands() as the step create_metademands runs it for the user logged in, from the session of
     * the wizard
     *
     * @param array<string, mixed> $session $_SESSION['plugin_metademands'][id]
     *
     * @return list<int> the tickets created
     */
    private function create(Metademand $metademand, array $session): array
    {
        $last = self::lastTicketId();
        $_SESSION['plugin_metademands'][$metademand->getID()] = $session;
        Wizard::createMetademands($metademand->getID(), $session, ['collect_metademands' => true]);

        return self::ticketsAfter($last);
    }

    /**
     * @return array<int, string> the answers stored with a ticket (Ticket_Field), by field id
     */
    private static function ticketAnswers(int $tickets_id): array
    {
        $answers = [];
        foreach ((new Ticket_Field())->find(['tickets_id' => $tickets_id]) as $row) {
            $answers[(int) $row['plugin_metademands_fields_id']] = (string) $row['value'];
        }

        return $answers;
    }

    private function assertStepformKept(int $stepforms_id, array $values): void
    {
        $this->assertTrue((new Stepform())->getFromDB($stepforms_id), 'the step form is kept');
        $this->assertSame($values, Stepform_Value::getStoredValues($stepforms_id));
    }

    private function assertStepformDeleted(int $stepforms_id): void
    {
        $this->assertFalse((new Stepform())->getFromDB($stepforms_id), 'the step form is deleted');
        $this->assertSame(0, countElementsInTable(Stepform_Value::getTable(), ['plugin_metademands_stepforms_id' => $stepforms_id]));
        $this->assertSame(0, countElementsInTable(Stepform_Actor::getTable(), ['plugin_metademands_stepforms_id' => $stepforms_id]));
    }

    public function testADirectSubmissionIsRefusedInStepMode(): void
    {
        [$metademand, $fields] = $this->createForwardedMetademand();
        $this->setUpCreation();
        $this->login('tech', 'tech');
        $id      = $metademand->getID();
        $session = ['fields' => self::byField($fields, [1 => 'one', 2 => 'forged', 3 => 'three', 4 => 'forged'])];

        // Straight to the step create_metademands, the block 2 of G2 still to fill
        $this->assertSame([], $this->create($metademand, $session));
        $this->hasSessionMessages(ERROR, [__('A problem occurred, the form was not sent', 'metademands')]);
        $this->assertArrayNotHasKey($id, $_SESSION['plugin_metademands'] ?? [], 'the session of the form is cleared');

        // Through the wizard: refused before the step create_metademands
        $_SESSION['plugin_metademands'][$id] = $session;
        $this->assertSame('1', $this->include('ajax/createmetademands.php', [
            'metademands_id'      => $id,
            'form_metademands_id' => $id,
            'step'                => 2,
            'create_metademands'  => 1,
            '_users_id_requester' => self::userId('tech'),
            'tickets_id'          => 0,
            'resources_id'        => 0,
            'resources_step'      => '',
            'field'               => $session['fields'],
        ]));
        $this->hasSessionMessages(ERROR, [__('A problem occurred, the form was not sent', 'metademands')]);
    }

    public static function directCreationProvider(): iterable
    {
        yield 'no step row' => ['no_step'];
        yield 'every block to his group' => ['his_groups'];
        yield 'on the interface of the plain forms' => ['interface'];
        yield 'no settings row' => ['no_settings'];
        yield 'two settings rows' => ['two_settings'];
    }

    #[DataProvider('directCreationProvider')]
    public function testLegitDirectCreation(string $case): void
    {
        global $DB;

        $metademand = $this->createMetademand();
        $first      = $this->createField($metademand, 1)->getID();
        $second     = $this->createField($metademand, 2)->getID();
        if ($case !== 'no_step') {
            $g1 = $this->createGroup('G1', ['tech']);
            $this->createStep($metademand, 1, $g1);
            $this->createStep($metademand, 2, in_array($case, ['his_groups', 'two_settings'], true)
                ? $g1
                : $this->createGroup('G2', ['normal']));
        }
        $this->setUpCreation();
        $this->login('tech', 'tech');
        if ($case === 'interface') {
            self::setInterfaceSetting($metademand, $_SESSION['glpiactiveprofile']['interface'] === 'central'
                ? Configstep::ONLY_HELPDESK_INTERFACE
                : Configstep::ONLY_CENTRAL_INTERFACE);
        } elseif ($case === 'no_settings') {
            $DB->delete(Configstep::getTable(), ['plugin_metademands_metademands_id' => $metademand->getID()]);
        } elseif ($case === 'two_settings') {
            // A duplicate: reading the settings threw on it
            $this->createItem(Configstep::class, [
                'plugin_metademands_metademands_id' => $metademand->getID(),
                'step_by_step_interface'            => Configstep::BOTH_INTERFACE,
            ]);
        }

        $tickets = $this->create($metademand, ['fields' => [$first => 'one', $second => 'two']]);
        $this->assertCount(1, $tickets);
        $this->assertSame([$first => 'one', $second => 'two'], self::ticketAnswers($tickets[0]));
    }

    public function testTheLastHolderCreatesWithTheStoredValues(): void
    {
        $this->setUpCreation();
        $metademand = $this->createMetademand();
        $id         = $metademand->getID();
        $user_field = function (int $rank, array $parameters) use ($metademand): int {
            $field = $this->createField($metademand, $rank, ['type' => 'dropdown_object', 'item' => User::class]);
            $this->createItem(FieldParameter::class, $parameters + [
                'plugin_metademands_fields_id' => $field->getID(),
            ], array_keys($parameters));

            return $field->getID();
        };
        $preset   = ['readonly' => 1, 'default_use_id_requester' => 1];
        $text1    = $this->createField($metademand, 1)->getID();
        $preset1  = $user_field(1, $preset);
        $groups1  = $user_field(1, ['custom' => FieldParameter::_serialize(['user_group' => 1])]);
        $category = $this->createField($metademand, 1, ['type' => 'dropdown', 'item' => 'ITILCategory_Metademands'])->getID();
        $text2    = $this->createField($metademand, 2)->getID();
        $preset2  = $user_field(2, $preset);
        $this->createStep($metademand, 1, $this->createGroup('G1', ['tech']));
        $this->createStep($metademand, 2, $this->createGroup('G2', ['normal']));
        $categories = [];
        foreach (['stored', 'forged'] as $name) {
            $categories[$name] = $this->createItem(ITILCategory::class, [
                'name'         => ucfirst($name) . ' ' . mt_rand(),
                'entities_id'  => 0,
                'is_recursive' => 1,
            ])->getID();
        }

        // The block 1 filled by tech, sent to G2
        $this->login('tech', 'tech');
        $this->assertFalse($this->forward([
            'metademands_id'                                => $id,
            'block_id'                                      => 2,
            'field'                                         => [
                $text1   => 'one',
                $preset1 => (string) self::userId('normal'),
                $groups1 => (string) self::userId('tech'),
            ],
            'field_plugin_servicecatalog_itilcategories_id' => $categories['stored'],
        ]));
        $stepforms_id = (int) array_key_first(self::stepforms($metademand));

        // normal, who holds it, his session forged for the block 1, through the wizard (ajax/addform.php kept the
        // values posted in session)
        $this->login('normal', 'normal');
        $fields = [
            $text1    => 'forged',
            $preset1  => (string) self::userId('normal'),
            $groups1  => (string) self::userId('glpi'),
            $category => $categories['forged'],
            $text2    => 'two',
            $preset2  => (string) self::userId('tech'),
        ];
        $_SESSION['plugin_metademands'][$id] = ['plugin_metademands_stepforms_id' => $stepforms_id, 'fields' => $fields];
        $this->assertSame('0', $this->include('ajax/createmetademands.php', [
            'metademands_id'                                => $id,
            'form_metademands_id'                           => $id,
            'step'                                          => 2,
            'create_metademands'                            => 1,
            '_users_id_requester'                           => self::userId('normal'),
            'tickets_id'                                    => 0,
            'resources_id'                                  => 0,
            'resources_step'                                => '',
            'field'                                         => $fields,
            'field_plugin_servicecatalog_itilcategories_id' => $categories['forged'],
        ]), 'the last holder goes to the creation');
        $tickets = $this->create($metademand, $_SESSION['plugin_metademands'][$id]);
        $this->assertCount(1, $tickets);
        $ticket = new Ticket();
        $this->assertTrue($ticket->getFromDB($tickets[0]));
        $this->assertStringContainsString('one', $ticket->fields['content']);
        $this->assertStringContainsString('two', $ticket->fields['content']);
        $this->assertStringNotContainsString('forged', $ticket->fields['content']);
        $this->assertSame($categories['stored'], (int) $ticket->fields['itilcategories_id'], 'the category of the locked block');

        $answers = self::ticketAnswers($tickets[0]);
        $this->assertSame('one', $answers[$text1]);
        $this->assertSame('two', $answers[$text2]);
        $this->assertSame((string) self::userId('tech'), $answers[$preset1], 'the preset of the previous actor, as stored');
        $this->assertSame((string) self::userId('tech'), $answers[$groups1], 'out of his groups, kept as stored');
        $this->assertSame((string) self::userId('normal'), $answers[$preset2], 'his own preset');
        $this->assertStepformDeleted($stepforms_id);
    }

    public function testAFormerActorCannotCreateFromHisSession(): void
    {
        [$metademand, $fields, $groups] = $this->createForwardedMetademand();
        $this->setUpCreation();
        $stepform = $this->createStepform($metademand, [
            'users_id'       => self::userId('tech'),
            'groups_id_dest' => $groups['G2'],
            'block_id'       => 2,
        ]);
        $this->storeValue($stepform, $fields[1], 'one');
        $this->createItem(Stepform_Actor::class, [
            'plugin_metademands_stepforms_id' => $stepform->getID(),
            'users_id'                        => self::userId('tech'),
        ]);

        // tech sent it to G2, then put its id back in his session
        $this->login('tech', 'tech');
        $this->assertSame([], $this->create($metademand, [
            'plugin_metademands_stepforms_id' => $stepform->getID(),
            'fields'                          => self::byField($fields, [1 => 'one', 2 => 'two', 3 => 'three', 4 => 'four']),
        ]));
        $this->hasSessionMessages(ERROR, [__('You do not have access to the form', 'metademands')]);
        $this->assertStepformKept($stepform->getID(), [$fields[1] => 'one']);
        $this->assertSame([self::userId('tech')], self::actors($stepform->getID()));
        $this->assertArrayNotHasKey($metademand->getID(), $_SESSION['plugin_metademands'] ?? []);
    }

    public function testCreationIsRefusedWhileABlockOfAnotherGroupRemains(): void
    {
        [$metademand, $fields, $groups] = $this->createForwardedMetademand();
        $this->setUpCreation();
        $stepform = $this->createStepform($metademand, [
            'users_id'       => self::userId('tech'),
            'groups_id_dest' => $groups['G2'],
            'block_id'       => 2,
        ]);
        $this->storeValue($stepform, $fields[1], 'one');

        // Its holder fills the block 2: the block 3 of G1 is left
        $this->login('normal', 'normal');
        $this->assertSame([], $this->create($metademand, [
            'plugin_metademands_stepforms_id' => $stepform->getID(),
            'fields'                          => self::byField($fields, [2 => 'two', 3 => 'forged', 4 => 'forged']),
        ]));
        $this->hasSessionMessages(ERROR, [__('A problem occurred, the form was not sent', 'metademands')]);
        $this->assertStepformKept($stepform->getID(), [$fields[1] => 'one']);

        // A block of another group the server cannot judge (a basket with quantities, none told): refused
        $other  = $this->createMetademand();
        $basket = $this->createField($other, 1, ['type' => 'basket', 'item' => '']);
        $this->createItem(FieldParameter::class, [
            'plugin_metademands_fields_id' => $basket->getID(),
            'custom'                       => FieldParameter::_serialize(['1']),
        ], ['custom']);
        $this->createField($other, 2);
        $this->addOption($basket, -1, 2);
        $this->createStep($other, 1, $this->createGroup('G1', ['tech']));
        $this->createStep($other, 2, $this->createGroup('G2', ['normal']));
        $this->login('tech', 'tech');
        $creation = Step::prepareCreation($other, ['fields' => [$basket->getID() => '']]);
        $this->assertFalse($creation['allowed']);
        $this->assertSame(__('A problem occurred, the form was not sent', 'metademands'), $creation['message']);

        // Its quantities told: the block hidden, nothing left to the others
        $creation = Step::prepareCreation($other, [
            'fields'     => [$basket->getID() => ''],
            'quantities' => [$basket->getID() => ['ref' => '0']],
        ]);
        $this->assertTrue($creation['allowed']);
    }

    /**
     * A basket asking for quantities, with an object to choose
     *
     * @return array{Field, int} the field, the object
     */
    private function createQuantityBasket(Metademand $metademand, int $rank): array
    {
        global $DB;

        $DB->insert(Basketobject::getTable(), ['name' => 'Object ' . mt_rand(), 'reference' => 'REF-' . mt_rand(), 'description' => 'Desc']);
        $object = (int) $DB->insertId();
        $basket = $this->createField($metademand, $rank, ['type' => 'basket', 'item' => '']);
        $this->createItem(FieldParameter::class, [
            'plugin_metademands_fields_id' => $basket->getID(),
            'custom'                       => FieldParameter::_serialize(['1']),
        ], ['custom']);

        return [$basket, $object];
    }

    public function testALockedBasketJudgesTheRouteWithItsStoredQuantities(): void
    {
        $metademand = $this->createMetademand();
        $id         = $metademand->getID();
        [$basket, $object] = $this->createQuantityBasket($metademand, 1);
        $fields = [];
        foreach ([2, 3, 4] as $rank) {
            $fields[$rank] = $this->createField($metademand, $rank)->getID();
        }
        // Any quantity shows the block 3 of G3
        $this->addOption($basket, -1, 3);
        $logins = [1 => 'tech', 2 => 'normal', 3 => 'post-only', 4 => 'glpi'];
        foreach ($logins as $rank => $login) {
            $this->createStep($metademand, $rank, $this->createGroup('G' . $rank, [$login]));
        }

        // tech chooses 7 of the object and sends the request to G2: its quantities are stored with the basket
        $this->login('tech', 'tech');
        $this->assertFalse($this->forward([
            'metademands_id' => $id,
            'block_id'       => 2,
            'field'          => [$basket->getID() => [$object => (string) $object]],
            'quantity'       => [$basket->getID() => [$object => '7']],
        ]));
        $stepforms_id = (int) array_key_first(self::stepforms($metademand));
        $this->assertSame([$object => '7'], Stepform_Value::getStoredValues($stepforms_id)[$basket->getID()]);

        // normal, who holds it, posts no quantity for the locked basket: the block 3 of G3 is still to fill
        $this->login('normal', 'normal');
        $forged = [$basket->getID() => [$object => '0']];
        $this->assertTrue($this->forward([
            'metademands_id'                  => $id,
            'plugin_metademands_stepforms_id' => $stepforms_id,
            'block_id'                        => 4,
            'field'                           => [$fields[2] => 'two'],
            'quantity'                        => $forged,
        ]));
        $this->hasSessionMessages(ERROR, [__('Error assigning to next group', 'metademands')]);
        $this->assertSame(2, (int) $this->getStepform($stepforms_id)->fields['block_id']);
        $creation = Step::prepareCreation($metademand, [
            'plugin_metademands_stepforms_id' => $stepforms_id,
            'fields'                          => [$fields[2] => 'two'],
            'quantities'                      => $forged,
        ]);
        $this->assertFalse($creation['allowed'], 'the block 3 of G3 is left');

        // Without the quantities of his own baskets, those of a locked basket still tell
        $route = Step::getRoute($id, self::form($metademand), $this->getStepform($stepforms_id), Stepform_Value::getStoredValues($stepforms_id), [], self::userId('normal'));
        $this->assertSame(3, $route['frontier']);
    }

    public function testALockedBasketIsCreatedWithItsStoredQuantities(): void
    {
        $this->setUpCreation();
        $metademand = $this->createMetademand();
        $id         = $metademand->getID();
        [$basket, $object] = $this->createQuantityBasket($metademand, 1);
        $second = $this->createField($metademand, 2)->getID();
        $this->createStep($metademand, 1, $this->createGroup('G1', ['tech']));
        $this->createStep($metademand, 2, $this->createGroup('G2', ['normal']));

        $this->login('tech', 'tech');
        $this->assertFalse($this->forward([
            'metademands_id' => $id,
            'block_id'       => 2,
            'field'          => [$basket->getID() => [$object => (string) $object]],
            'quantity'       => [$basket->getID() => [$object => '7']],
        ]));
        $stepforms_id = (int) array_key_first(self::stepforms($metademand));

        // normal completes it, his session forged with other quantities for the locked basket
        $this->login('normal', 'normal');
        $session = [
            'plugin_metademands_stepforms_id' => $stepforms_id,
            'fields'                          => [$second => 'two', $basket->getID() => [$object => (string) $object]],
            'quantities'                      => [$basket->getID() => [$object => '9']],
        ];
        $this->assertSame([$object => '7'], Step::prepareCreation($metademand, $session)['values']['quantities'][$basket->getID()]);
        $tickets = $this->create($metademand, $session);
        $this->assertCount(1, $tickets);
        $ticket = new Ticket();
        $this->assertTrue($ticket->getFromDB($tickets[0]));
        $this->assertStringContainsString('black;">7</td>', $ticket->fields['content'], 'the quantity stored');
        $this->assertStringNotContainsString('black;">9</td>', $ticket->fields['content']);
    }

    public function testTheLinesOfALockedFreeTableAreNotCreated(): void
    {
        global $DB;

        $this->setUpCreation();
        $metademand = $this->createMetademand();
        $id         = $metademand->getID();
        $tables     = [];
        foreach ([1, 2] as $rank) {
            $tables[$rank] = $this->createField($metademand, $rank, ['type' => 'freetable', 'item' => ''])->getID();
            $DB->insert(Freetablefield::getTable(), [
                'plugin_metademands_fields_id' => $tables[$rank],
                'internal_name'                => 'col_a',
                'type'                         => Freetablefield::TYPE_TEXT,
                'name'                         => 'Column',
                'rank'                         => 1,
            ]);
        }
        $second = $this->createField($metademand, 2)->getID();
        $g2     = $this->createGroup('G2', ['normal']);
        $this->createStep($metademand, 1, $this->createGroup('G1', ['tech']));
        $this->createStep($metademand, 2, $g2);
        $stepform = $this->createStepform($metademand, [
            'users_id'       => self::userId('tech'),
            'groups_id_dest' => $g2,
            'block_id'       => 2,
        ]);
        $this->storeValue($stepform, $tables[1], '');

        // normal, who holds it, adds lines to the free table of the locked block 1 (ajax/freetable_item.php)
        $this->login('normal', 'normal');
        $tickets = $this->create($metademand, [
            'plugin_metademands_stepforms_id' => $stepform->getID(),
            'fields'                          => [$second => 'two'],
            'freetables'                      => [
                $tables[1] => [1 => ['id' => 1, 'col_a' => 'forged line']],
                $tables[2] => [1 => ['id' => 1, 'col_a' => 'own line']],
            ],
        ]);
        $this->assertCount(1, $tickets);
        $ticket = new Ticket();
        $this->assertTrue($ticket->getFromDB($tickets[0]));
        $this->assertStringContainsString('own line', $ticket->fields['content']);
        $this->assertStringNotContainsString('forged line', $ticket->fields['content']);
    }

    public function testTheStepFormIsDeletedOnlyAfterSuccess(): void
    {
        global $DB;

        $this->setUpCreation();
        $metademand = $this->createMetademand();
        $id         = $metademand->getID();
        $first      = $this->createField($metademand, 1)->getID();
        $second     = $this->createField($metademand, 2)->getID();
        $g2         = $this->createGroup('G2', ['normal']);
        $this->createStep($metademand, 1, $this->createGroup('G1', ['tech']));
        $this->createStep($metademand, 2, $g2);
        $stepform = $this->createStepform($metademand, [
            'users_id'       => self::userId('tech'),
            'groups_id_dest' => $g2,
            'block_id'       => 2,
        ]);
        $stepforms_id = $stepform->getID();
        $this->storeValue($stepform, $first, 'one');
        $this->createItem(Stepform_Actor::class, [
            'plugin_metademands_stepforms_id' => $stepforms_id,
            'users_id'                        => self::userId('tech'),
        ]);
        $session = ['plugin_metademands_stepforms_id' => $stepforms_id, 'fields' => [$second => 'two']];
        $this->login('normal', 'normal');

        // An object the form cannot create
        $DB->update(Metademand::getTable(), ['object_to_create' => 'Computer'], ['id' => $id]);
        $this->assertSame([], $this->create($metademand, $session));
        $this->assertStepformKept($stepforms_id, [$first => 'one']);
        $DB->update(Metademand::getTable(), ['object_to_create' => 'Ticket'], ['id' => $id]);

        // A form out of the entities of the user: refused by a redirection
        $DB->update(Metademand::getTable(), [
            'entities_id'  => getItemByTypeName(Entity::class, '_test_child_2', true),
            'is_recursive' => 0,
        ], ['id' => $id]);
        $this->setEntity('_test_child_1', false);
        $last = self::lastTicketId();
        try {
            $this->create($metademand, $session);
            $this->fail('The creation should be refused by a redirection');
        } catch (RedirectException $e) {
            $this->hasSessionMessages(ERROR, [__('This metademand cannot be used with this entity', 'metademands')]);
        }
        $this->assertSame([], self::ticketsAfter($last));
        $this->assertStepformKept($stepforms_id, [$first => 'one']);
        $DB->update(Metademand::getTable(), ['entities_id' => $this->getTestRootEntity(true), 'is_recursive' => 1], ['id' => $id]);
        $this->setEntity('_test_root_entity', true);

        // Created, a child meta-demand then launched by a redirection: the step form goes with its values and actors
        $child = $this->createMetademand(['step_by_step_mode' => 0]);
        $task  = $this->createItem(Task::class, [
            'plugin_metademands_metademands_id' => $id,
            'name'                              => 'Next',
            'type'                              => Task::METADEMAND_TYPE,
            'level'                             => 1,
            'entities_id'                       => $this->getTestRootEntity(true),
        ]);
        $this->createItem(MetademandTask::class, [
            'plugin_metademands_tasks_id'       => $task->getID(),
            'plugin_metademands_metademands_id' => $child->getID(),
            'entities_id'                       => $this->getTestRootEntity(true),
        ]);
        $last = self::lastTicketId();
        try {
            $this->create($metademand, $session);
            $this->fail('The child meta-demand should be launched by a redirection');
        } catch (RedirectException $e) {
            $this->assertStringContainsString('metademands_id=' . $child->getID(), $e->getResponse()->getTargetUrl());
        } finally {
            unset($_SESSION['metademands_child_meta']);
        }
        $this->assertCount(1, self::ticketsAfter($last));
        $this->assertStepformDeleted($stepforms_id);
        // Nothing of it left in session: the form opened again is a new request, not a step form refused
        $this->assertArrayNotHasKey($id, $_SESSION['plugin_metademands'] ?? []);
    }

    public function testTheStepFormGoesOnceItsTicketIsCreated(): void
    {
        global $PLUGIN_HOOKS;

        $this->setUpCreation();
        $metademand = $this->createMetademand();
        $id         = $metademand->getID();
        $first      = $this->createField($metademand, 1)->getID();
        $second     = $this->createField($metademand, 2)->getID();
        $g2         = $this->createGroup('G2', ['normal']);
        $this->createStep($metademand, 1, $this->createGroup('G1', ['tech']));
        $this->createStep($metademand, 2, $g2);
        // A child ticket created with the request
        $task = $this->createItem(Task::class, [
            'plugin_metademands_metademands_id' => $id,
            'plugin_metademands_tasks_id'       => 0,
            'name'                              => 'Refused child',
            'type'                              => Task::TICKET_TYPE,
            'level'                             => 1,
            'entities_id'                       => $this->getTestRootEntity(true),
        ]);
        $this->createItem(TicketTask::class, [
            'plugin_metademands_tasks_id' => $task->getID(),
            'content'                     => 'Refused child',
            'entities_id'                 => $this->getTestRootEntity(true),
        ]);
        $stepform = $this->createStepform($metademand, [
            'users_id'       => self::userId('tech'),
            'groups_id_dest' => $g2,
            'block_id'       => 2,
        ]);
        $stepforms_id = $stepform->getID();
        $this->storeValue($stepform, $first, 'one');
        $this->createItem(Stepform_Actor::class, [
            'plugin_metademands_stepforms_id' => $stepforms_id,
            'users_id'                        => self::userId('tech'),
        ]);
        $session = ['plugin_metademands_stepforms_id' => $stepforms_id, 'fields' => [$second => 'two']];
        $this->login('normal', 'normal');

        // The child ticket refused once the ticket of the request is created, as a plugin refuses it: the hook of
        // a plugin of the tests, the plugins not being loaded as active by them
        $activated   = new \ReflectionProperty(\Plugin::class, 'activated_plugins');
        $initialized = new \ReflectionProperty(\Plugin::class, 'plugins_initialized');
        $state       = [$activated->getValue(), $initialized->getValue()];
        $activated->setValue(null, array_merge($state[0], ['mdsteptest']));
        $initialized->setValue(null, true);
        $PLUGIN_HOOKS[Hooks::PRE_ITEM_ADD]['mdsteptest'][Ticket::class] = static function (Ticket $ticket): void {
            if (is_array($ticket->input) && str_contains((string) ($ticket->input['name'] ?? ''), 'Refused child')) {
                $ticket->input = false;
            }
        };
        try {
            $tickets = $this->create($metademand, $session);
        } finally {
            unset($PLUGIN_HOOKS[Hooks::PRE_ITEM_ADD]['mdsteptest']);
            $activated->setValue(null, $state[0]);
            $initialized->setValue(null, $state[1]);
        }
        $this->assertContains(__('Demand add failed', 'metademands'), $_SESSION['MESSAGE_AFTER_REDIRECT'][INFO] ?? []);
        unset($_SESSION['MESSAGE_AFTER_REDIRECT'][INFO]);
        $this->assertCount(1, $tickets, 'the ticket of the request, without its child');

        // The request exists: its step form is gone, it cannot be created a second time
        $this->assertStepformDeleted($stepforms_id);
        $this->assertSame([], $this->create($metademand, $session));
        $this->hasSessionMessages(ERROR, [__('You do not have access to the form', 'metademands')]);
    }

    public function testAddUserAsRequesterUsesTheVerifiedStepForm(): void
    {
        $this->setUpCreation();
        $metademand = $this->createMetademand();
        $first      = $this->createField($metademand, 1)->getID();
        $second     = $this->createField($metademand, 2)->getID();
        $g2         = $this->createGroup('G2', ['normal']);
        $this->createStep($metademand, 1, $this->createGroup('G1', ['tech']));
        $this->createStep($metademand, 2, $g2);
        self::setStepSettings($metademand, ['add_user_as_requester' => 1]);
        $stepform = $this->createStepform($metademand, [
            'users_id'       => self::userId('tech'),
            'groups_id_dest' => $g2,
            'block_id'       => 2,
        ]);
        $this->storeValue($stepform, $first, 'one');
        $actors = [self::userId('tech'), self::userId('post-only')];
        foreach ($actors as $users_id) {
            $this->createItem(Stepform_Actor::class, [
                'plugin_metademands_stepforms_id' => $stepform->getID(),
                'users_id'                        => $users_id,
            ]);
        }
        sort($actors);
        $session = ['plugin_metademands_stepforms_id' => $stepform->getID(), 'fields' => [$second => 'two']];

        // An id the session carries, the step form held by others: none of its actors read
        $this->login('glpi', 'glpi');
        $creation = Step::prepareCreation($metademand, $session);
        $this->assertFalse($creation['allowed']);
        $this->assertSame([], $creation['requesters']);

        // Its holder: its actors become the requesters
        $this->login('normal', 'normal');
        $creation   = Step::prepareCreation($metademand, $session);
        $requesters = $creation['requesters'];
        sort($requesters);
        $this->assertTrue($creation['allowed']);
        $this->assertSame($actors, $requesters);

        $tickets = $this->create($metademand, $session);
        $this->assertCount(1, $tickets);
        $ticket_requesters = array_map('intval', array_column((new Ticket_User())->find([
            'tickets_id' => $tickets[0],
            'type'       => CommonITILActor::REQUESTER,
        ]), 'users_id'));
        sort($ticket_requesters);
        $this->assertSame($actors, $ticket_requesters);
    }

    public function testValidatorsAreJudgedPerField(): void
    {
        global $DB;

        $this->login('glpi', 'glpi');
        $DB->update(User::getTable(), ['users_id_supervisor' => 0], ['id' => self::userId('glpi')]);
        $metademand = $this->createMetademand(['step_by_step_mode' => 0]);
        $id         = $metademand->getID();
        $equipment  = $this->createField($metademand, 1, ['type' => 'yesno', 'item' => '']);
        $validator  = $this->createField($metademand, 1, ['type' => 'dropdown_object', 'item' => User::class]);
        $this->createItem(FieldParameter::class, [
            'plugin_metademands_fields_id'        => $validator->getID(),
            'readonly'                            => 1,
            'default_use_id_requester_supervisor' => 1,
        ], ['readonly', 'default_use_id_requester_supervisor']);
        // The child ticket of "yes" waits for the user of the validator field
        $task = $this->createItem(Task::class, [
            'plugin_metademands_metademands_id' => $id,
            'plugin_metademands_tasks_id'       => 0,
            'name'                              => 'Held',
            'type'                              => Task::TICKET_TYPE,
            'level'                             => 1,
            'entities_id'                       => 0,
        ]);
        $this->createItem(TicketTask::class, [
            'plugin_metademands_tasks_id' => $task->getID(),
            'content'                     => 'Held child',
            'entities_id'                 => 0,
        ]);
        $this->createItem(FieldOption::class, [
            'plugin_metademands_fields_id' => $equipment->getID(),
            'check_value'                  => 2,
            'plugin_metademands_tasks_id'  => $task->getID(),
            'validation_fields_ids'        => json_encode([$validator->getID()]),
        ], ['check_value']);
        $values = [$equipment->getID() => 2, $validator->getID() => (string) self::userId('tech')];

        // Chosen in a locked block of a step by step request: accepted as its actor stored it
        $this->assertTrue(FieldValidation::checkSubmittedValidators($id, $values, [$validator->getID()]));

        // The submitter's own field holds his preset: without a supervisor, nobody validates
        $this->assertFalse(FieldValidation::checkSubmittedValidators($id, $values));
        $this->hasSessionMessages(ERROR, [sprintf(
            __('Choose who validates the requested items in: %s', 'metademands'),
            $validator->fields['name'],
        )]);
        // His supervisor, whatever was posted
        $DB->update(User::getTable(), ['users_id_supervisor' => self::userId('normal')], ['id' => self::userId('glpi')]);
        $this->assertTrue(FieldValidation::checkSubmittedValidators($id, $values));
    }

    /**
     * The wizard as Wizard::showWizardSteps() renders it for the user logged in, from the session of the
     * meta-demand
     */
    private function renderWizard(Metademand $metademand): string
    {
        // A redirection leaves the buffer of Wizard::showMetademands() open
        $level = ob_get_level();
        ob_start();
        try {
            Wizard::showWizardSteps(Metademand::STEP_SHOW, $metademand->getID());
        } finally {
            $html = '';
            while (ob_get_level() > $level) {
                $html = (string) ob_get_clean() . $html;
            }
        }

        return $html;
    }

    /**
     * The parameters the field form adds with any field (front/field.form.php), which the wizard reads
     *
     * @param array<int, int> $fields
     */
    private function addParameters(array $fields): void
    {
        foreach ($fields as $fields_id) {
            $this->createItem(FieldParameter::class, ['plugin_metademands_fields_id' => $fields_id, 'is_mandatory' => 0]);
        }
    }

    /**
     * @return array<string, mixed> the parameters the wizard hands to its scripts (wizard/form_params.html.twig)
     */
    private function wizardParams(string $html): array
    {
        $this->assertSame(1, preg_match('/data-metademands-wizard-params="([^"]*)"/', $html, $matches));
        $params = json_decode(html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5), true);
        $this->assertIsArray($params);

        return $params;
    }

    public function testTheWizardLocksThePreviousBlocks(): void
    {
        $this->setUpCreation();
        [$metademand, $fields, $groups] = $this->createForwardedMetademand();
        $this->addParameters($fields);
        $id = $metademand->getID();
        // The blocks shown as tabs: their tab bar marks the locked ones
        self::setStepSettings($metademand, ['see_blocks_as_tab' => 1]);
        // A user field preset with the requester in the locked block 1, stored empty, another in the block 2
        $user_field = function (int $rank) use ($metademand): int {
            $field = $this->createField($metademand, $rank, ['type' => 'dropdown_object', 'item' => User::class]);
            $this->createItem(FieldParameter::class, [
                'plugin_metademands_fields_id' => $field->getID(),
                'default_use_id_requester'     => 1,
            ], ['default_use_id_requester']);

            return $field->getID();
        };
        $locked_user = $user_field(1);
        $own_user    = $user_field(2);
        // A multiple list of users of the block 1 restricted to the members of G2, which tech is not
        $locked_users = $this->createField($metademand, 1, ['type' => 'dropdown_multiple', 'item' => User::class])->getID();
        $this->createItem(FieldParameter::class, [
            'plugin_metademands_fields_id' => $locked_users,
            'display_type'                 => 0,
            'default_use_id_requester'     => 1,
            'custom'                       => FieldParameter::_serialize([
                'member_groups' => FieldParameter::formatMemberGroups([$groups['G2']]),
            ]),
        ], ['custom']);

        // Sent by tech to G2 at the block 2: normal holds it
        $stepform = $this->createStepform($metademand, [
            'users_id'       => self::userId('tech'),
            'groups_id_dest' => $groups['G2'],
            'block_id'       => 2,
        ]);
        $this->storeValue($stepform, $fields[1], 'stored one');
        $this->storeValue($stepform, $locked_user, '0');
        $this->storeValue($stepform, $locked_users, json_encode([(string) self::userId('tech')]));

        $this->login('normal', 'normal');
        $normal = self::userId('normal');
        // A session forged for the locked block, a tab asked by the request
        $_SESSION['plugin_metademands'][$id] = [
            'plugin_metademands_stepforms_id' => $stepform->getID(),
            'block_id'                        => 2,
            'fields'                          => [$fields[1] => 'forged one', $locked_user => (string) $normal],
        ];
        $_REQUEST['block_id'] = 4;
        try {
            $html = $this->renderWizard($metademand);
        } finally {
            unset($_REQUEST['block_id']);
        }

        // The block 1, before the start, in place but read only; the block 2 and the next ones are not
        $this->assertMatchesRegularExpression('/<div class="tab-step" data-md-locked><div bloc-id="bloc1"/', $html);
        $this->assertMatchesRegularExpression('/bloc-hideid="bloc1" inert>/', $html);
        foreach ([2, 3, 4] as $rank) {
            $this->assertMatchesRegularExpression('/<div class="tab-step"><div bloc-id="bloc' . $rank . '"/', $html);
            $this->assertStringNotContainsString('bloc-hideid="bloc' . $rank . '" inert', $html);
        }
        $this->assertSame(1, substr_count($html, 'md-step-locked-note'));
        // Its tab stays clickable, marked
        $this->assertMatchesRegularExpression('/class="nav-link tablinks md-tab-locked"[^>]*id="ablock1"/s', $html);
        $this->assertDoesNotMatchRegularExpression('/md-tab-locked"[^>]*id="ablock2"/s', $html);

        // The start is the block of the step form, not the one the request names
        $this->assertStringContainsString('data-metademands-block-id="2"', $html);
        $params = $this->wizardParams($html);
        $this->assertSame('2', $params['block_id']);
        $this->assertSame(2, $params['step_start_block']);
        $this->assertSame([1], $params['locked_blocks']);
        $this->assertSame([2], $params['listStepBlock']);
        $this->assertSame('1', $params['updatestepform']);
        $this->assertStringContainsString('name="plugin_metademands_stepforms_id" value="' . $stepform->getID() . '"', $html);

        // The answers of the block 1 as stored, the dialog included, never the session
        $this->assertStringContainsString('value="stored one"', $html);
        $this->assertStringNotContainsString('forged one', $html);
        $dialog = strpos($html, 'data-metademands-previous-dialog');
        $this->assertNotFalse($dialog);
        $this->assertNotFalse(strpos($html, 'stored one', $dialog), 'the dialog shows the stored answer');

        // A user field locked empty stays empty, its own block gets the reader
        $this->assertDoesNotMatchRegularExpression(
            '/name="field\[' . $locked_user . '\]"[^>]*>\s*<option value="' . $normal . '"/',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '/name="field\[' . $own_user . '\]"[^>]*>\s*<option value="' . $normal . '"/',
            $html,
        );
        // The users stored in a locked multiple list stay listed and selected, even out of what the reader is offered
        $this->assertMatchesRegularExpression(
            '/name=[\'"]field\[' . $locked_users . '\]\[\][\'"].*?<option value=[\'"]' . self::userId('tech') . '[\'"][^>]*selected/s',
            $html,
        );

        // Reloaded: the session of the fields was emptied once rendered, the stored answers come back
        $this->assertArrayNotHasKey('fields', $_SESSION['plugin_metademands'][$id]);
        $html = $this->renderWizard($metademand);
        $this->assertStringContainsString('value="stored one"', $html);
        $this->assertMatchesRegularExpression('/<div class="tab-step" data-md-locked><div bloc-id="bloc1"/', $html);

        // Its last sender does not hold it: sent back, his session of the meta-demand cleared
        $this->login('tech', 'tech');
        $_SESSION['plugin_metademands'][$id] = [
            'plugin_metademands_stepforms_id' => $stepform->getID(),
            'block_id'                        => 2,
            'fields'                          => [$fields[1] => 'forged one'],
        ];
        try {
            $this->renderWizard($metademand);
            $this->fail('A step form the user does not hold is not rendered');
        } catch (RedirectException $e) {
            $this->addToAssertionCount(1);
        }
        $this->hasSessionMessages(ERROR, [__('You do not have access to the form', 'metademands')]);
        $this->assertArrayNotHasKey($id, $_SESSION['plugin_metademands']);
    }

    /**
     * @param array<string, int> $values name => is_default
     *
     * @return array<string, int> the values, by name
     */
    private function createValues(Field $field, array $values): array
    {
        $ids  = [];
        $rank = 0;
        foreach ($values as $name => $is_default) {
            $ids[$name] = $this->createItem(FieldCustomvalue::class, [
                'plugin_metademands_fields_id' => $field->getID(),
                'name'                         => $name,
                'rank'                         => $rank++,
                'is_default'                   => $is_default,
            ])->getID();
        }

        return $ids;
    }

    public function testTheLockedBlocksShowTheirStoredValuesOnly(): void
    {
        $this->setUpCreation();
        $metademand  = $this->createMetademand();
        $id          = $metademand->getID();
        $information = $this->createInformation($metademand);
        // The block 1: a checkbox whose value checked by default shows the block 3, lists with default values,
        // a long text, a location linked to a user field
        $checkbox = $this->createField($metademand, 1, ['type' => 'checkbox', 'item' => 'other']);
        $boxes    = $this->createValues($checkbox, ['A' => 1, 'B' => 0]);
        $multiple = $this->createField($metademand, 1, ['type' => 'dropdown_multiple', 'item' => 'other']);
        $this->createValues($multiple, ['X' => 1, 'Y' => 0]);
        $list     = $this->createField($metademand, 1, ['type' => 'dropdown_meta', 'item' => 'other']);
        $choices  = $this->createValues($list, ['D' => 1, 'E' => 0]);
        $long     = $this->createField($metademand, 1, ['type' => 'textarea', 'item' => ''])->getID();
        $user     = $this->createField($metademand, 1, ['type' => 'dropdown_object', 'item' => User::class])->getID();
        $location = $this->createField($metademand, 1, ['type' => 'dropdown', 'item' => Location::class])->getID();
        $group    = $this->createField($metademand, 1, ['type' => 'dropdown_object', 'item' => Group::class])->getID();
        $fields   = [];
        foreach ([2, 3, 4] as $rank) {
            $fields[$rank] = $this->createField($metademand, $rank)->getID();
        }
        $this->addParameters(array_merge([$information, $checkbox->getID(), $multiple->getID(), $list->getID(), $user], array_values($fields)));
        $this->createItem(FieldParameter::class, ['plugin_metademands_fields_id' => $long, 'use_richtext' => 0]);
        foreach ([$location, $group] as $linked) {
            $this->createItem(FieldParameter::class, [
                'plugin_metademands_fields_id' => $linked,
                'link_to_user'                 => $user,
            ], ['link_to_user']);
        }
        $this->addOption($checkbox, $boxes['A'], 3);
        foreach ([1 => 'tech', 2 => 'normal', 3 => 'post-only', 4 => 'glpi'] as $rank => $login) {
            $this->createStep($metademand, $rank, $this->createGroup('G' . $rank, [$login]));
        }
        // A location of an entity the holder does not work in
        $elsewhere = $this->createItem(Location::class, [
            'name'         => 'Elsewhere ' . mt_rand(),
            'entities_id'  => getItemByTypeName(Entity::class, '_test_child_2', true),
            'is_recursive' => 0,
        ]);
        $other_group = $this->createItem(Group::class, [
            'name'         => 'Elsewhere ' . mt_rand(),
            'entities_id'  => getItemByTypeName(Entity::class, '_test_child_2', true),
            'is_recursive' => 0,
        ]);

        // Sent by tech at the block 2: he unchecked the default box, emptied the lists, wrote a long answer
        $stepform = $this->createStepform($metademand, [
            'users_id'       => self::userId('tech'),
            'groups_id_dest' => $this->getStepformGroup($metademand, 2),
            'block_id'       => 2,
        ]);
        $answer = implode("\n", array_fill(0, 12, 'A line of the answer'));
        $this->storeValue($stepform, $checkbox->getID(), json_encode([$boxes['B'] => (string) $boxes['B']]));
        $this->storeValue($stepform, $multiple->getID(), '');
        $this->storeValue($stepform, $list->getID(), '0');
        $this->storeValue($stepform, $long, $answer);
        $this->storeValue($stepform, $user, (string) self::userId('tech'));
        $this->storeValue($stepform, $location, (string) $elsewhere->getID());
        $this->storeValue($stepform, $group, (string) $other_group->getID());

        $this->login('normal', 'normal');
        $this->setEntity('_test_child_1', true);
        // The block 3 hidden as stored: the request goes to G4 next
        $this->assertSame(4, $this->route($metademand, 'normal', [], $this->getStepform($stepform->getID()))['frontier']);
        $this->setEntity('_test_child_1', true);
        $_SESSION['plugin_metademands'][$id] = ['plugin_metademands_stepforms_id' => $stepform->getID(), 'block_id' => 2];
        $html = $this->renderWizard($metademand);

        // The box he unchecked stays unchecked, the browser hides the block 3 as the server does
        $box = static fn(int $key): string => "/id='field\\[" . $checkbox->getID() . "\\]\\[$key\\]'\\s*value='$key'[^>]*checked/";
        $this->assertDoesNotMatchRegularExpression($box($boxes['A']), $html);
        $this->assertMatchesRegularExpression($box($boxes['B']), $html);
        // The lists emptied show no default value
        $this->assertSame(1, preg_match('/name=[\'"]field\[' . $multiple->getID() . '\]\[\][\'"].*?<\/select>/s', $html, $select));
        $this->assertStringNotContainsString('selected', $select[0]);
        $this->assertDoesNotMatchRegularExpression('/<option value=[\'"]' . $choices['D'] . '[\'"][^>]*selected/', $html);
        // The whole long answer is shown, nothing scrolls in an inert block
        $this->assertSame(1, preg_match("/<textarea[^>]*rows='(\\d+)'[^>]*name='field\\[$long\\]'/s", $html, $textarea));
        $this->assertGreaterThanOrEqual(12, (int) $textarea[1]);
        // The location and the group stored, not computed again for the reader
        foreach ([$location => $elsewhere->getID(), $group => $other_group->getID()] as $linked => $items_id) {
            $this->assertMatchesRegularExpression(
                '/<select name=[\'"]field\[' . $linked . '\][\'"][^>]*><option value=[\'"]' . $items_id . '[\'"] selected/',
                $html,
            );
        }

        // The information of the form is no block a previous actor filled
        $this->assertStringNotContainsString('data-md-locked><div bloc-id="bloc0"', $html);
        $this->assertStringNotContainsString('bloc-hideid="bloc0" inert', $html);
        $this->assertMatchesRegularExpression('/<div class="tab-step" data-md-locked><div bloc-id="bloc1"/', $html);
        $this->assertSame(1, substr_count($html, 'md-step-locked-note'));
        $this->assertSame([1], $this->wizardParams($html)['locked_blocks']);
    }

    private function getStepformGroup(Metademand $metademand, int $block): int
    {
        return (int) array_column((new Step())->find([
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'block_id'                          => $block,
        ]), 'groups_id')[0];
    }

    public function testANewRequestStartsAtTheFirstTab(): void
    {
        $this->setUpCreation();
        [$metademand, $fields] = $this->createForwardedMetademand();
        $this->addParameters($fields);
        $this->login('tech', 'tech');
        $_REQUEST['block_id'] = 3;
        try {
            $html = $this->renderWizard($metademand);
        } finally {
            unset($_REQUEST['block_id']);
        }

        // Nothing locked, no step form, the first tab whatever the request names
        $this->assertStringNotContainsString('data-md-locked', $html);
        $this->assertStringNotContainsString(' inert', $html);
        $params = $this->wizardParams($html);
        $this->assertSame('1', $params['block_id']);
        $this->assertSame(1, $params['step_start_block']);
        $this->assertSame([], $params['locked_blocks']);
        $this->assertSame([1, 3], $params['listStepBlock']);
        $this->assertSame('0', $params['updatestepform']);
        $this->assertStringNotContainsString('name="plugin_metademands_stepforms_id"', $html);
    }

    public function testTheFormHistoryKeepsTheStoredValues(): void
    {
        $this->setUpCreation();
        $metademand = $this->createMetademand();
        $id         = $metademand->getID();
        $fields     = [];
        foreach ([1, 2] as $rank) {
            $fields[$rank] = $this->createField($metademand, $rank)->getID();
        }
        $this->addParameters($fields);
        $groups = [
            'G1' => $this->createGroup('G1', ['tech']),
            'G2' => $this->createGroup('G2', ['normal']),
        ];
        $this->createStep($metademand, 1, $groups['G1']);
        $this->createStep($metademand, 2, $groups['G2']);
        // Sent by tech to G2 at the block 2, its last one: normal completes it
        $stepform = $this->createStepform($metademand, [
            'users_id'       => self::userId('tech'),
            'groups_id_dest' => $groups['G2'],
            'block_id'       => 2,
        ]);
        $this->storeValue($stepform, $fields[1], 'stored one');

        // The browser of normal posts a value forged for the locked block 1 (ajax/addform.php, before the creation)
        $this->login('normal', 'normal');
        $_SESSION['plugin_metademands'][$id] = ['plugin_metademands_stepforms_id' => $stepform->getID()];
        $this->assertSame('0', $this->include('ajax/addform.php', [
            'metademands_id'      => $id,
            'form_metademands_id' => $id,
            'step'                => 2,
            'save_form'           => 1,
            'form_name'           => 'Step form history',
            '_users_id_requester' => self::userId('normal'),
            'resources_id'        => 0,
            'resources_step'      => '',
            'field'               => self::byField($fields, [1 => 'forged one', 2 => 'two']),
        ]));

        // The history of the forms keeps the answer stored for the locked block, his own for his block
        $forms_id = (int) ($_SESSION['plugin_metademands'][$id]['plugin_metademands_forms_id'] ?? 0);
        $this->assertGreaterThan(0, $forms_id);
        $saved = [];
        foreach ((new Form_Value())->find(['plugin_metademands_forms_id' => $forms_id]) as $row) {
            $saved[(int) $row['plugin_metademands_fields_id']] = (string) $row['value'];
        }
        $this->assertSame('stored one', $saved[$fields[1]] ?? null);
        $this->assertSame('two', $saved[$fields[2]] ?? null);
    }
}
