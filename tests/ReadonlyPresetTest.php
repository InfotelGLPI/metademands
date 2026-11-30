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
use GlpiPlugin\Metademands\FieldOption;
use GlpiPlugin\Metademands\FieldParameter;
use GlpiPlugin\Metademands\Metademand;
use GlpiPlugin\Metademands\Ticket_Field;
use Group;
use Group_User;
use ReflectionMethod;
use Ticket;
use TicketValidation;
use User;

/**
 * The values a form is submitted with, as its fields offer them to the submitter: the read-only user fields the server
 * presets (submitter, his supervisor), the lines of a basket, the "only users of my groups" restriction
 */
class ReadonlyPresetTest extends DbTestCase
{
    public function setUp(): void
    {
        global $DB;

        parent::setUp();

        // Reset Config singleton so each test reloads config from DB (formatFields())
        $ref = new \ReflectionProperty(Config::class, 'instance');
        $ref->setValue(null, null);
        if (!countElementsInTable(Config::getTable())) {
            $DB->insert(Config::getTable(), [
                'id'                    => 1,
                'create_pdf'            => 0,
                'show_form_changes'     => 0,
                'childs_parent_content' => 0,
            ]);
        }
    }

    private function createMetademand(array $input = []): Metademand
    {
        return $this->createItem(Metademand::class, $input + [
            'name'                 => 'Read-only presets ' . mt_rand(),
            'entities_id'          => 0,
            'is_recursive'         => 1,
            'object_to_create'     => 'Ticket',
            'type'                 => Ticket::DEMAND_TYPE,
            'is_order'             => 0,
            'force_create_tasks'   => 0,
            'validation_subticket' => 0,
        ]);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function createField(Metademand $metademand, array $input, array $parameters = []): Field
    {
        $field = $this->createItem(Field::class, $input + [
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'name'                              => 'Field ' . mt_rand(),
            'rank'                              => 1,
            'order'                             => 1,
            'entities_id'                       => 0,
        ], ['order']);
        $this->createItem(FieldParameter::class, $parameters + [
            'plugin_metademands_fields_id' => $field->getID(),
        ], array_keys($parameters));

        return $field;
    }

    private function setSupervisor(string $login, string $supervisor): int
    {
        global $DB;

        $users_id = getItemByTypeName(User::class, $supervisor, true);
        $DB->update(User::getTable(), ['users_id_supervisor' => $users_id], ['id' => getItemByTypeName(User::class, $login, true)]);

        return $users_id;
    }

    private static function invoke(string $method, ...$arguments)
    {
        return (new ReflectionMethod(Metademand::class, $method))->invoke(null, ...$arguments);
    }

    public function testAReadOnlyUserFieldHoldsWhatTheServerPresets(): void
    {
        $this->login('glpi', 'glpi');
        $submitter  = (int) \Session::getLoginUserID();
        $supervisor = $this->setSupervisor('glpi', 'tech');
        $other      = getItemByTypeName(User::class, 'normal', true);
        $field      = [
            'type'                                => 'dropdown_object',
            'item'                                => User::class,
            'readonly'                            => 1,
            'default_use_id_requester_supervisor' => 1,
        ];

        $this->assertSame($supervisor, Metademand::filterReadonlyPreset($field, (string) $supervisor, []));
        // Another user posted, the submitter himself, nothing: the supervisor, as the server presets it
        $this->assertSame($supervisor, Metademand::filterReadonlyPreset($field, (string) $other, []), 'another user');
        $this->assertSame($supervisor, Metademand::filterReadonlyPreset($field, (string) $submitter, []), 'the submitter');
        $this->assertSame($supervisor, Metademand::filterReadonlyPreset($field, '', []), 'nothing');
        $this->assertSame([$supervisor], Metademand::filterReadonlyPreset($field, [$other, $supervisor], []));

        // Preset with the submitter: a public model of another user loaded
        $requester = ['default_use_id_requester' => 1, 'default_use_id_requester_supervisor' => 0] + $field;
        $this->assertSame($submitter, Metademand::filterReadonlyPreset($requester, (string) $submitter, []));
        $this->assertSame($submitter, Metademand::filterReadonlyPreset($requester, (string) $other, []));

        // Without any supervisor: nothing to preset
        global $DB;
        $DB->update(User::getTable(), ['users_id_supervisor' => 0], ['id' => $submitter]);
        $this->assertSame('', Metademand::filterReadonlyPreset($field, (string) $other, []));

        // Not read-only, or not preset: as posted
        $this->assertSame((string) $other, Metademand::filterReadonlyPreset(['readonly' => 0] + $field, (string) $other, []));
        $this->assertSame((string) $other, Metademand::filterReadonlyPreset(
            ['default_use_id_requester_supervisor' => 0] + $field,
            (string) $other,
            [],
        ));
    }

    public function testTheSupervisorOfTheUserOfTheLinkedFieldIsKeptWhateverTheOrder(): void
    {
        $this->login('glpi', 'glpi');
        $submitter  = (int) \Session::getLoginUserID();
        $metademand = $this->createMetademand();
        $user_field = $this->createField($metademand, ['type' => 'dropdown_object', 'item' => User::class]);
        $manager    = $this->createField($metademand, ['type' => 'dropdown_object', 'item' => User::class, 'rank' => 2], [
            'readonly'                            => 1,
            'default_use_id_requester_supervisor' => 1,
            'link_to_user'                        => $user_field->getID(),
        ]);
        $form = self::invoke('getFieldsWithParameters', [
            $manager->getID()    => $manager->fields,
            $user_field->getID() => $user_field->fields,
        ]);

        // The submitter fills the form for one of his team (ajax/umanagerUpdate.php shows him)
        $member = getItemByTypeName(User::class, 'normal', true);
        $this->setSupervisor('normal', 'glpi');
        $values = self::invoke('filterSubmittedValues', $form, [
            $manager->getID()    => (string) $submitter,
            $user_field->getID() => (string) $member,
        ], true);
        $this->assertSame($submitter, $values[$manager->getID()]);

        // Another user posted in the read-only field, listed before the linked one
        $tech = $this->setSupervisor('normal', 'tech');
        $values = self::invoke('filterSubmittedValues', $form, [
            $manager->getID()    => (string) getItemByTypeName(User::class, 'post-only', true),
            $user_field->getID() => (string) $member,
        ], true);
        $this->assertSame($tech, $values[$manager->getID()]);
    }

    public function testAReadOnlySupervisorApproverIsTheSupervisorOfTheSubmitter(): void
    {
        $this->login('glpi', 'glpi');
        $supervisor = $this->setSupervisor('glpi', 'tech');
        $other      = getItemByTypeName(User::class, 'normal', true);
        $metademand = $this->createMetademand();
        $text       = $this->createField($metademand, ['type' => 'text', 'item' => '']);
        $approver   = $this->createField($metademand, [
            'type' => 'dropdown_object',
            'item' => User::class,
            'rank' => 1,
        ], [
            'readonly'                            => 1,
            'default_use_id_requester_supervisor' => 1,
            'used_by_ticket'                      => 59,
        ]);

        $cases = [
            'the hidden input replaced by another user' => (string) $other,
            'as preset'                                 => (string) $supervisor,
            'the hidden input emptied'                  => '0',
            'the hidden input removed'                  => null,
        ];
        foreach ($cases as $case => $posted) {
            $fields = [$text->getID() => 'Text'];
            if ($posted !== null) {
                $fields[$approver->getID()] = $posted;
            }
            $result = Metademand::addObjects($metademand->getID(), ['fields' => $fields]);
            $this->assertGreaterThan(0, $result['id'] ?? 0, $case);
            $this->assertSame([$supervisor], array_map(
                static fn(array $row) => (int) $row['items_id_target'],
                array_values((new TicketValidation())->find(['tickets_id' => $result['id'], 'itemtype_target' => User::class])),
            ), $case);
            $stored = (new Ticket_Field())->find(['tickets_id' => $result['id'], 'plugin_metademands_fields_id' => $approver->getID()]);
            $this->assertSame((string) $supervisor, (string) (reset($stored)['value'] ?? ''), $case . ': the stored answer');
        }
    }

    public function testAReadOnlyApproverAnOptionHidesIsNotAdded(): void
    {
        $this->login('glpi', 'glpi');
        $this->setSupervisor('glpi', 'tech');
        $metademand = $this->createMetademand();
        $choice     = $this->createField($metademand, ['type' => 'yesno', 'item' => '']);
        $approver   = $this->createField($metademand, ['type' => 'dropdown_object', 'item' => User::class, 'rank' => 2], [
            'readonly'                            => 1,
            'default_use_id_requester_supervisor' => 1,
            'used_by_ticket'                      => 59,
        ]);
        // Its block shown on "yes" only: missing, it was hidden
        $this->createItem(FieldOption::class, [
            'plugin_metademands_fields_id' => $choice->getID(),
            'check_value'                  => 2,
            'hidden_block'                 => 2,
        ], ['check_value']);

        $result = Metademand::addObjects($metademand->getID(), ['fields' => [$choice->getID() => '1']]);
        $this->assertGreaterThan(0, $result['id'] ?? 0);
        $this->assertSame(0, countElementsInTable(TicketValidation::getTable(), ['tickets_id' => $result['id']]));

        $form = self::invoke('getFieldsWithParameters', [
            $choice->getID()   => $choice->fields,
            $approver->getID() => $approver->fields,
        ]);
        $this->assertSame([], self::invoke('getAlwaysShownReadonlyPresets', $form));
    }

    public function testAPresetSupervisorValidatesOutsideMyGroups(): void
    {
        $this->login('glpi', 'glpi');
        $supervisor = $this->setSupervisor('glpi', 'tech');
        $_SESSION['glpigroups'] = [];
        $metademand = $this->createMetademand();
        $validator  = $this->createField($metademand, ['type' => 'dropdown_object', 'item' => User::class], [
            'readonly'                            => 1,
            'default_use_id_requester_supervisor' => 1,
            'custom'                              => FieldParameter::_serialize(['user_group' => 1]),
        ]);

        // Not chosen in the list "only users of my groups": the supervisor the server presets, kept by the
        // submission (filterOfferedValue()) as by the check of the validators
        $this->assertSame(
            [$supervisor],
            Metademand::getAcceptedValidators([$validator->getID()], [$validator->getID() => (string) $supervisor]),
        );
    }

    public function testTheValidatorsOfTheValuesAlreadySubmittedAreNotRecomputed(): void
    {
        $this->login('glpi', 'glpi');
        $metademand = $this->createMetademand();
        $validator  = $this->createField($metademand, ['type' => 'dropdown_object', 'item' => User::class], [
            'readonly'                            => 1,
            'default_use_id_requester_supervisor' => 1,
        ]);
        // Stored when the submitter sent the form: his supervisor, whoever creates the children now
        // (the validator of the meta-demand, MetademandValidation::validateMeta())
        $stored = getItemByTypeName(User::class, 'tech', true);
        $values = [$validator->getID() => (string) $stored];

        $this->assertSame([$stored], Metademand::getAcceptedValidators([$validator->getID()], $values, [], false));
        // Posted by the submitter: his own supervisor
        $supervisor = $this->setSupervisor('glpi', 'normal');
        $this->assertSame([$supervisor], Metademand::getAcceptedValidators([$validator->getID()], $values));
    }

    public function testTheLinesOfABasketHoldTheOfferedValues(): void
    {
        $this->login();
        $this->setEntity('_test_child_1', false);
        $metademand = $this->createMetademand(['is_order' => 1]);
        $single     = $this->createField($metademand, ['type' => 'dropdown_object', 'item' => Group::class]);
        $multiple   = $this->createField($metademand, ['type' => 'dropdown_multiple', 'item' => Group::class, 'rank' => 2]);
        $here       = $this->createItem(Group::class, ['name' => 'Here', 'entities_id' => getItemByTypeName(Entity::class, '_test_child_1', true)]);
        $there      = $this->createItem(Group::class, [
            'name'         => 'There',
            'entities_id'  => getItemByTypeName(Entity::class, '_test_child_2', true),
            'is_recursive' => 0,
        ]);
        $form = self::invoke('getFieldsWithParameters', [
            $single->getID()   => $single->fields,
            $multiple->getID() => $multiple->fields,
        ]);

        // As Basketline::updateFromBasket() stores them: a multiple field serialized
        $line = self::invoke('filterSubmittedBasketValues', $form, [
            $single->getID()   => (string) $there->getID(),
            $multiple->getID() => FieldParameter::_serialize([(string) $here->getID(), (string) $there->getID()]),
        ], true);
        $this->assertSame('', $line[$single->getID()]);
        $this->assertSame([(string) $here->getID()], FieldParameter::_unserialize($line[$multiple->getID()]));

        // Whatever the stored string holds: no error, nothing kept
        foreach (['Array', json_encode([[$here->getID()]]), '{"a":{"b":1}}'] as $stored) {
            $line = self::invoke('filterSubmittedBasketValues', $form, [$multiple->getID() => $stored], true);
            $this->assertSame('', $line[$multiple->getID()], $stored);
        }
    }

    public function testTheLinesOfABasketHoldTheReadOnlyPresets(): void
    {
        $this->login('glpi', 'glpi');
        $supervisor = $this->setSupervisor('glpi', 'tech');
        $metademand = $this->createMetademand(['is_order' => 1]);
        $approver   = $this->createField($metademand, ['type' => 'dropdown_object', 'item' => User::class], [
            'readonly'                            => 1,
            'default_use_id_requester_supervisor' => 1,
        ]);
        $form = self::invoke('getFieldsWithParameters', [$approver->getID() => $approver->fields]);

        $line = self::invoke('filterSubmittedBasketValues', $form, [
            $approver->getID() => (string) getItemByTypeName(User::class, 'normal', true),
        ], true);
        $this->assertSame($supervisor, $line[$approver->getID()]);
    }

    public function testOnlyTheUsersOfMyGroupsAreKeptAtSubmission(): void
    {
        $this->login();
        $mine = $this->createItem(Group::class, ['name' => 'Mine', 'entities_id' => 0, 'is_recursive' => 1]);
        $tech = getItemByTypeName(User::class, 'tech', true);
        $this->createItem(Group_User::class, ['groups_id' => $mine->getID(), 'users_id' => $tech]);
        $_SESSION['glpigroups'] = [$mine->getID()];
        $normal = getItemByTypeName(User::class, 'normal', true);

        $metademand = $this->createMetademand();
        $field      = $this->createField($metademand, ['type' => 'dropdown_object', 'item' => User::class], [
            'custom' => FieldParameter::_serialize(['user_group' => 1]),
        ]);
        $form = self::invoke('getFieldsWithParameters', [$field->getID() => $field->fields]);

        $this->assertSame([$field->getID() => $tech], self::invoke('filterSubmittedValues', $form, [$field->getID() => (string) $tech], true));
        $this->assertSame(
            [$field->getID() => ''],
            self::invoke('filterSubmittedValues', $form, [$field->getID() => (string) $normal], true),
            'not a member of my groups',
        );

        // A choice of somebody else (a locked field of a step by step request): his own groups are left aside
        $form = self::invoke('getFieldsWithParameters', [$field->getID() => $field->fields], false);
        $this->assertSame([$field->getID() => $normal], self::invoke('filterSubmittedValues', $form, [$field->getID() => (string) $normal], false));
    }
}
