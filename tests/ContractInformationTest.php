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
use GlpiPlugin\Metademands\Fields\Contractinformation;
use GlpiPlugin\Metademands\Metademand;
use Plugin;

/**
 * The contract information of the customer (type "contractinformation",
 * Fields/Contractinformation.php): the contract badges of the Manageentities plugin, shown
 * only to a customer of that plugin with an ongoing contract, never part of the request.
 */
class ContractInformationTest extends DbTestCase
{
    public function tearDown(): void
    {
        unset($_SESSION['plugin_metademands']);

        parent::tearDown();
    }

    /**
     * The field in the wizard, as Wizard::displayBlockFields() gives it its data
     */
    private function render(bool $preview, array $data = []): string
    {
        $metademand = $this->createItem(Metademand::class, [
            'name'             => 'Contract ' . mt_rand(),
            'entities_id'      => $this->getTestRootEntity(true),
            'object_to_create' => 'Ticket',
            'type'             => 0,
        ]);

        $data += [
            'id'                                => 987655,
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'type'                              => Contractinformation::TYPE,
            'item'                              => Contractinformation::TYPE,
            'name'                              => 'CONTRACTTITLE',
            'rank'                              => 1,
            'comment'                           => '',
            'label2'                            => '',
            'hide_title'                        => 1,
            'hidden'                            => 0,
            'is_mandatory'                      => 0,
            'row_display'                       => 1,
            'use_richtext'                      => 1,
            'icon'                              => '',
        ];

        ob_start();
        Field::displayFieldByType($metademand, $metademand->fields, $data, $preview);

        return (string) ob_get_clean();
    }

    private function requireManageentities(): void
    {
        if (!Contractinformation::isAvailable()) {
            $this->markTestSkipped('The Manageentities plugin is not active in the test environment');
        }
    }

    public function testTheTypeIsADisplayOnlyFixedType(): void
    {
        $this->assertContains(Contractinformation::TYPE, Field::$field_types);
        $this->assertSame(Contractinformation::class, Field::getClassFromType(Contractinformation::TYPE));
        $this->assertSame('Contract information', Field::getFieldTypesName(Contractinformation::TYPE));
        $this->assertSame('layout', Field::getFieldTypeFamily(Contractinformation::TYPE));
        // Never mandatory, never prefilled, never switched to or from a title
        $this->assertContains(Contractinformation::TYPE, FieldParameter::NOT_MANDATORY_TYPES);
        $this->assertContains(Contractinformation::TYPE, FieldParameter::NOT_PREFILLABLE_TYPES);
        $this->assertNotContains(Contractinformation::TYPE, Field::$field_title_types);
    }

    public function testItIsOfferedOnlyWithManageentities(): void
    {
        $this->login();

        $options = Field::getFieldTypesOptions(Field::$field_types, 0);
        $this->assertSame(Contractinformation::isAvailable(), array_key_exists(Contractinformation::TYPE, $options));
        if (!Plugin::isPluginActive('manageentities')) {
            $this->assertFalse(Contractinformation::isAvailable());
            $this->assertNull(Contractinformation::getDisplayableEntity());
        }
    }

    public function testANewFieldTakesTheWholeRowAndIsNeverMandatory(): void
    {
        $this->login();
        $metademand = $this->createItem(Metademand::class, [
            'name'             => 'Contract ' . mt_rand(),
            'entities_id'      => 0,
            'object_to_create' => 'Ticket',
            'type'             => 0,
        ]);
        $field = $this->createItem(Field::class, [
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'entities_id'                       => 0,
            'type'                              => Contractinformation::TYPE,
            'item'                              => Contractinformation::TYPE,
            'name'                              => 'Contract',
            'rank'                              => 1,
        ], ['rank']);
        $parameter = $this->createItem(FieldParameter::class, ['plugin_metademands_fields_id' => $field->getID(), 'is_mandatory' => 0]);

        $this->assertSame([1, 1], [(int) $parameter->fields['row_display'], (int) $parameter->fields['hide_title']]);
    }

    public function testNothingIsShownWithoutAContractToShow(): void
    {
        $this->login();
        // The root entity is no customer of Manageentities, if that plugin is there at all
        $this->setEntity('_test_root_entity', true);

        // Not even the wrapper of the field: no empty column in the block
        $this->assertSame('', $this->render(false));

        // The designer sees where the badges go, and why they are not there
        $html = $this->render(true);
        $this->assertStringContainsString('md-contract-information', $html);
        $this->assertStringContainsString('alert alert-secondary', $html);
        $this->assertStringNotContainsString('me-contract-badges', $html);
        $this->assertStringContainsString(
            Contractinformation::isAvailable() ? 'with an ongoing contract' : 'The Manageentities plugin is not active',
            $html,
        );
    }

    public function testNothingIsShownInTheBasket(): void
    {
        ob_start();
        Contractinformation::showWizardField(['id' => 1, 'name' => 'Contract', 'hide_title' => 0], 'field', '', true, true, '');
        $this->assertSame('', (string) ob_get_clean());
    }

    public function testItLeavesNoBlockShownInTheTicket(): void
    {
        $result = [];
        Contractinformation::displayFieldItems($result, true, '', 'Contract', ['rank' => 2], '', 'en_GB');
        $this->assertSame([2 => ['display' => false]], $result);

        // Another field of the block already shown keeps it shown
        $result = [2 => ['display' => true]];
        Contractinformation::displayFieldItems($result, true, '', 'Contract', ['rank' => 2], '', 'en_GB');
        $this->assertTrue($result[2]['display']);
    }

    public function testTheBadgesOfACustomerWithAnOngoingContractAreShown(): void
    {
        global $DB;

        $this->requireManageentities();
        $this->login();

        // A customer: a leaf under the customers entity of Manageentities
        $root     = $this->getTestRootEntity(true);
        $customer = (int) $this->createItem(\Entity::class, [
            'name'        => 'Customer ' . $this->getUniqueString(),
            'entities_id' => $root,
        ])->getID();
        $DB->update(\GlpiPlugin\Manageentities\Config::getTable(), [
            'wizard_default_entities_id' => $root,
            'wizard_archive_entities_id' => 0,
            'contract_states'            => null,
            'use_editorsubscriptions'    => 1,
        ], ['id' => 1]);
        (new \ReflectionProperty(\GlpiPlugin\Manageentities\Config::class, 'instance'))->setValue(null, null);

        // Created after the login: not yet among the entities of the session
        $_SESSION['glpiactiveentities'] = [$customer => $customer];
        $_SESSION['glpiactive_entity']  = $customer;
        $_SESSION['glpiactiveprofile']['plugin_manageentities'] = READ;

        // A customer without an ongoing contract: nothing
        $this->assertNull(Contractinformation::getDisplayableEntity());
        $this->assertSame('', $this->render(false));

        $contracts_id = (int) $this->createItem(\Contract::class, ['name' => 'Ongoing', 'entities_id' => $customer])->getID();
        $DB->insert(\GlpiPlugin\Manageentities\Contract::getTable(), ['contracts_id' => $contracts_id, 'entities_id' => $customer]);
        $this->createItem(\GlpiPlugin\Manageentities\ContractDay::class, [
            'name'                                    => 'Period',
            'entities_id'                             => $customer,
            'contracts_id'                            => $contracts_id,
            'plugin_manageentities_contractstates_id' => $this->createItem(
                \GlpiPlugin\Manageentities\ContractState::class,
                ['name' => 'Open ' . $this->getUniqueString(), 'is_closed' => 0],
            )->getID(),
            'nbday'                                   => 5,
        ]);

        $this->assertSame($customer, Contractinformation::getDisplayableEntity());
        $html = $this->render(false, ['hide_title' => 0]);
        // The badges of Manageentities, as in the summary card of the service catalog
        $this->assertStringContainsString('me-contract-badges', $html);
        $this->assertStringContainsString('ti-file-contract', $html);
        $this->assertStringContainsString('ti-certificate', $html);
        $this->assertStringContainsString('CONTRACTTITLE', $html);
        $this->assertStringNotContainsString('alert alert-secondary', $html);

        // Without the right to see the contracts: nothing
        $_SESSION['glpiactiveprofile']['plugin_manageentities'] = 0;
        $this->assertNull(Contractinformation::getDisplayableEntity());
        $this->assertSame('', $this->render(false));
        $_SESSION['glpiactiveprofile']['plugin_manageentities'] = READ;

        // An archived customer: nothing
        $DB->update(\GlpiPlugin\Manageentities\Config::getTable(), ['wizard_archive_entities_id' => $customer], ['id' => 1]);
        (new \ReflectionProperty(\GlpiPlugin\Manageentities\Config::class, 'instance'))->setValue(null, null);
        $this->assertNull(Contractinformation::getDisplayableEntity());
    }
}
