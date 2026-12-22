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
use GlpiPlugin\Metademands\Fields\Date;
use GlpiPlugin\Metademands\Fields\Datetime;
use GlpiPlugin\Metademands\Metademand;
use GlpiPlugin\Metademands\Wizard;

/**
 * A date field compared with another date field of the form (Fields\Date): its parameters,
 * the check of the wizard, the purge, the duplication and the clone of the form.
 */
class DateCompareTest extends DbTestCase
{
    /**
     * @return array{0: Metademand, 1: array<string, Field>}
     */
    private function createForm(int $is_template = 0): array
    {
        $metademand = $this->createItem(Metademand::class, [
            'name'             => 'Trip',
            'entities_id'      => $this->getTestRootEntity(true),
            'object_to_create' => 'Ticket',
            'type'             => 0,
            'is_template'      => $is_template,
        ]);
        $fields = [];
        foreach (['departure' => 'date', 'return' => 'date', 'meeting' => 'datetime', 'comment' => 'text'] as $name => $type) {
            $fields[$name] = $this->createItem(Field::class, [
                'plugin_metademands_metademands_id' => $metademand->getID(),
                'type'                              => $type,
                'name'                              => ucfirst($name),
                'rank'                              => 1,
                'order'                             => count($fields) + 1,
                'entities_id'                       => $this->getTestRootEntity(true),
            ], ['order']);
        }

        return [$metademand, $fields];
    }

    private function compare(Field $field, int $reference_id, string $operator = '>='): FieldParameter
    {
        $parameter = new FieldParameter();
        $id = $parameter->add([
            'plugin_metademands_fields_id' => $field->getID(),
            'date_compare_fields_id'       => $reference_id,
            'date_compare_operator'        => $operator,
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($parameter->getFromDB($id));

        return $parameter;
    }

    /**
     * @param array<int|string, string> $answers field id => date
     * @return bool true when the wizard refuses the answer of the field
     */
    private function isRefused(Field $field, int $metademands_id, array $answers): bool
    {
        $post = ['form_metademands_id' => $metademands_id, 'metademands_id' => $metademands_id, 'field' => $answers];
        $result = Wizard::checkvalues($field->fields, $field->getID(), $post, 'field');

        return $result['result'];
    }

    public function testOnlyAnotherDateFieldOfTheFormCanBeTheReference(): void
    {
        $this->login();
        [, $fields] = $this->createForm();
        [, $other] = $this->createForm();

        $this->assertSame($fields['departure']->getID(), (int) $this->compare($fields['return'], $fields['departure']->getID(), '>')->fields['date_compare_fields_id']);
        $this->assertSame($fields['departure']->getID(), (int) $this->compare($fields['meeting'], $fields['departure']->getID())->fields['date_compare_fields_id']);

        // A text field, the field itself, a date field of another form: no comparison
        $this->assertSame(0, (int) $this->compare($fields['departure'], $fields['comment']->getID())->fields['date_compare_fields_id']);
        $this->assertSame(0, (int) $this->compare($other['return'], $other['return']->getID())->fields['date_compare_fields_id']);
        $this->assertSame(0, (int) $this->compare($other['departure'], $fields['departure']->getID())->fields['date_compare_fields_id']);
        // A text field cannot be compared
        $this->assertSame(0, (int) $this->compare($fields['comment'], $fields['departure']->getID())->fields['date_compare_fields_id']);
        // An unknown operator is the default one
        $this->assertSame(Date::DEFAULT_COMPARE_OPERATOR, $this->compare($other['meeting'], $other['departure']->getID(), 'x')->fields['date_compare_operator']);
    }

    public function testDatesAreComparedByDayWhenOneHasNoHour(): void
    {
        $this->assertTrue(Date::isCompareOk('2026-12-22', '2026-12-22', '>='));
        $this->assertFalse(Date::isCompareOk('2026-12-22', '2026-12-22', '>'));
        $this->assertTrue(Date::isCompareOk('2026-12-21', '2026-12-22', '<'));
        $this->assertFalse(Date::isCompareOk('2026-12-23', '2026-12-22', '<='));
        // Nothing to compare with an empty date
        $this->assertTrue(Date::isCompareOk('', '2026-12-22', '>'));
        $this->assertTrue(Date::isCompareOk('2026-12-22', 'NULL', '<'));
        // Date & hour with date: the day only
        $this->assertTrue(Date::isCompareOk('2026-12-22 08:00:00', '2026-12-22', '>='));
        $this->assertFalse(Date::isCompareOk('2026-12-22 23:00:00', '2026-12-22', '>'));
        // Two dates & hours: the hour counts
        $this->assertTrue(Date::isCompareOk('2026-12-22 10:01:00', '2026-12-22 10:00:00', '>'));
        $this->assertFalse(Date::isCompareOk('2026-12-22 09:59:00', '2026-12-22 10:00:00', '>='));
    }

    public function testTheWizardRefusesADateNotRespectingItsComparison(): void
    {
        $this->login();
        [$metademand, $fields] = $this->createForm();
        $this->compare($fields['return'], $fields['departure']->getID());
        $return = new Field();
        $return->getFromDB($fields['return']->getID());
        $return->fields = Field::getAllParamsFromField($return);
        $departure_id = $fields['departure']->getID();
        $return_id    = $fields['return']->getID();
        $metademands_id = $metademand->getID();
        unset($_SESSION['plugin_metademands'][$metademands_id]);

        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        $this->assertTrue($this->isRefused($return, $metademands_id, [$departure_id => '2026-12-22', $return_id => '2026-12-21']));
        $this->assertSame(
            ['Return cannot be earlier than Departure'],
            $_SESSION['MESSAGE_AFTER_REDIRECT'][ERROR] ?? [],
        );
        $this->assertFalse($this->isRefused($return, $metademands_id, [$departure_id => '2026-12-22', $return_id => '2026-12-22']));
        $this->assertFalse($this->isRefused($return, $metademands_id, [$departure_id => '', $return_id => '2026-12-21']));
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];

        // The departure answered at a previous step
        $_SESSION['plugin_metademands'][$metademands_id]['fields'][$departure_id] = '2026-12-22';
        $this->assertTrue($this->isRefused($return, $metademands_id, [$return_id => '2026-12-21']));

        // The departure in a hidden block is not part of the answer
        $_SESSION['plugin_metademands'][$metademands_id]['hidden_blocks'] = [1];
        $this->assertFalse($this->isRefused($return, $metademands_id, [$departure_id => '2026-12-22', $return_id => '2026-12-21']));
        unset($_SESSION['plugin_metademands'][$metademands_id]);
        // The messages of the refused answers, checked above
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
    }

    public function testTheWizardWidgetAndTheParametersCarryTheComparison(): void
    {
        $this->login();
        [, $fields] = $this->createForm();
        $this->compare($fields['meeting'], $fields['departure']->getID(), '<');
        $meeting = new Field();
        $meeting->getFromDB($fields['meeting']->getID());
        $data = Field::getAllParamsFromField($meeting);

        ob_start();
        Datetime::showWizardField($data, 'field', '', false);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('data-md-date-compare-field="' . $fields['departure']->getID() . '"', $html);
        $this->assertStringContainsString('data-md-date-compare-operator="&lt;"', $html);

        $html = Datetime::showFieldParameters($data);
        $this->assertMatchesRegularExpression('/<option[^>]*value=[\'"]' . $fields['departure']->getID() . '[\'"][^>]*selected/', $html);
        $this->assertStringContainsString('>Return<', $html);
        $this->assertStringNotContainsString('>Comment<', $html);
        $this->assertStringNotContainsString('>Meeting<', $html);
    }

    public function testPurgingTheReferenceRemovesTheComparison(): void
    {
        $this->login();
        [, $fields] = $this->createForm();
        $parameter = $this->compare($fields['return'], $fields['departure']->getID());

        $this->assertTrue($fields['departure']->delete(['id' => $fields['departure']->getID()], true));
        $this->assertTrue($parameter->getFromDB($parameter->getID()));
        $this->assertSame(0, (int) $parameter->fields['date_compare_fields_id']);
    }

    public function testTheCopiesOfTheFormCompareWithTheCopyOfTheReference(): void
    {
        $this->login();
        [$metademand, $fields] = $this->createForm();
        $this->compare($fields['return'], $fields['departure']->getID(), '>');

        // Duplication (massive action)
        $copy = new Metademand();
        $copy->executeDuplicate(['metademands_id' => $metademand->getID()]);
        // New form from a template: read on the template required
        $_SESSION['glpiactiveprofile'][Metademand::$rightname] = ALLSTANDARDRIGHT;
        [$template, $template_fields] = $this->createForm(1);
        $this->compare($template_fields['return'], $template_fields['departure']->getID(), '>');
        $clone_id = (new Metademand())->add([
            'name'             => 'From the template',
            'entities_id'      => $this->getTestRootEntity(true),
            'object_to_create' => 'Ticket',
            'type'             => 0,
            'id_template'      => $template->getID(),
        ]);
        $this->assertGreaterThan(0, $clone_id);

        foreach ([(int) $copy->getID(), (int) $clone_id] as $new_metademands_id) {
            $this->assertNotContains($new_metademands_id, [$metademand->getID(), $template->getID()]);
            $field = new Field();
            $this->assertTrue($field->getFromDBByCrit(['plugin_metademands_metademands_id' => $new_metademands_id, 'name' => 'Return']));
            $reference = new Field();
            $this->assertTrue($reference->getFromDBByCrit(['plugin_metademands_metademands_id' => $new_metademands_id, 'name' => 'Departure']));
            $parameter = new FieldParameter();
            $this->assertTrue($parameter->getFromDBByCrit(['plugin_metademands_fields_id' => $field->getID()]));
            $this->assertSame($reference->getID(), (int) $parameter->fields['date_compare_fields_id']);
            $this->assertSame('>', $parameter->fields['date_compare_operator']);
        }
    }
}
