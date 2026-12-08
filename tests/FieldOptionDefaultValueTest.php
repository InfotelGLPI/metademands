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
use GlpiPlugin\Metademands\Export;
use GlpiPlugin\Metademands\Field;
use GlpiPlugin\Metademands\FieldCustomvalue;
use GlpiPlugin\Metademands\FieldOption;
use GlpiPlugin\Metademands\Metademand;
use User;

/**
 * "Set a default value" action of the field options: the field it gives a value (default_field_id)
 * and that value (default_value), saved, listed, applied by the wizard
 * (FieldOption::displayDefaultValueTrigger()), copied and imported.
 */
class FieldOptionDefaultValueTest extends DbTestCase
{
    /** @var array<string, int> */
    private array $ids = [];

    /**
     * A company list (UM, UGO) and the fields it may give a value: a user, a radio, a text, a
     * date, an inactive text.
     */
    private function createForm(): void
    {
        $metademand = $this->createItem(Metademand::class, [
            'name'             => 'Default values ' . mt_rand(),
            'entities_id'      => $this->getTestRootEntity(true),
            'object_to_create' => 'Ticket',
            'type'             => 0,
        ]);
        $this->ids['metademand'] = $metademand->getID();
        $order = 0;
        $field = function (string $name, string $type, string $item = '', int $is_active = 1) use (&$order): int {
            return $this->createItem(Field::class, [
                'plugin_metademands_metademands_id' => $this->ids['metademand'],
                'type'                              => $type,
                'item'                              => $item,
                'name'                              => $name,
                'rank'                              => 1,
                'order'                             => ++$order,
                'is_active'                         => $is_active,
                'entities_id'                       => $this->getTestRootEntity(true),
            ], ['order', 'item'])->getID();
        };
        $this->ids['company']  = $field('Company', 'dropdown_meta', 'other');
        $this->ids['manager']  = $field('Manager', 'dropdown_object', User::class);
        $this->ids['kind']     = $field('Kind', 'radio');
        $this->ids['comment']  = $field('Comment', 'text');
        $this->ids['date']     = $field('Date', 'date');
        $this->ids['inactive'] = $field('Old', 'text', '', 0);

        foreach (['UM' => 'company', 'UGO' => 'company', 'NEW' => 'kind', 'MOVE' => 'kind'] as $name => $key) {
            $this->ids[$name] = $this->createItem(FieldCustomvalue::class, [
                'plugin_metademands_fields_id' => $this->ids[$key],
                'name'                         => $name,
                'rank'                         => 0,
            ])->getID();
        }
        $this->ids['tech'] = getItemByTypeName(User::class, 'tech', true);
        // Named by his name and first name, not by his login
        global $DB;
        $DB->update(User::getTable(), ['realname' => 'Martin', 'firstname' => 'Alice'], ['id' => $this->ids['tech']]);
    }

    private function addOption(string $value, string $target, string $default): FieldOption
    {
        return $this->createItem(FieldOption::class, [
            'plugin_metademands_fields_id' => $this->ids['company'],
            'check_value'                  => $this->ids[$value],
            'default_field_id'             => $this->ids[$target],
            'default_value'                => $default,
        ], ['check_value', 'default_value']);
    }

    /**
     * Config of the marker the wizard reads, null when the field has none.
     */
    private function getTrigger(int $metademands_id, int $fields_id): ?array
    {
        $form = Metademand::constructMetademands($metademands_id)[Metademand::STEP_SHOW][$metademands_id]['form'];
        ob_start();
        FieldOption::displayDefaultValueTrigger($form[$fields_id]);
        $html = (string) ob_get_clean();
        if (!preg_match('/data-md-default-trigger="([^"]*)"/', $html, $matches)) {
            return null;
        }

        return json_decode(html_entity_decode($matches[1], ENT_QUOTES), true);
    }

    public function testOnlyAFieldOfTheFormWhoseValueTheWizardSetsIsKept(): void
    {
        $this->login();
        $this->createForm();

        // Offered: the other active fields of a type the wizard sets
        $this->assertSame(
            [0, $this->ids['manager'], $this->ids['kind'], $this->ids['comment']],
            array_keys(FieldOption::getDefaultValueTargets($this->ids['metademand'], $this->ids['company'])),
        );

        $option = $this->addOption('UM', 'manager', (string) $this->ids['tech']);
        $this->assertSame($this->ids['manager'], (int) $option->fields['default_field_id']);
        $this->assertSame((string) $this->ids['tech'], $option->fields['default_value']);

        // A custom value of the radio only, a text as typed
        $this->assertSame((string) $this->ids['NEW'], $this->addOption('UM', 'kind', (string) $this->ids['NEW'])->fields['default_value']);
        $this->assertSame('', $this->addOption('UM', 'kind', (string) $this->ids['UGO'])->fields['default_value']);
        $this->assertSame('Paris', $this->addOption('UGO', 'comment', ' Paris ')->fields['default_value']);

        // A date, the field itself or a field of another form: nothing
        $other = $this->createItem(Field::class, [
            'plugin_metademands_metademands_id' => $this->createItem(Metademand::class, [
                'name'             => 'Other',
                'entities_id'      => $this->getTestRootEntity(true),
                'object_to_create' => 'Ticket',
                'type'             => 0,
            ])->getID(),
            'type'        => 'text',
            'name'        => 'Elsewhere',
            'rank'        => 1,
            'order'       => 1,
            'entities_id' => $this->getTestRootEntity(true),
        ], ['order']);
        $this->ids['other'] = $other->getID();
        foreach (['date', 'company', 'other'] as $target) {
            $option = $this->createItem(FieldOption::class, [
                'plugin_metademands_fields_id' => $this->ids['company'],
                'check_value'                  => $this->ids['UM'],
                'default_field_id'             => $this->ids[$target],
                'default_value'                => 'x',
            ], ['check_value', 'default_field_id', 'default_value']);
            $this->assertSame(0, (int) $option->fields['default_field_id'], $target);
            $this->assertNull($option->fields['default_value'], $target);
        }

        // Switched off in the form: its resets empty it
        $option = $this->addOption('UGO', 'manager', (string) $this->ids['tech']);
        $this->updateItem(FieldOption::class, $option->getID(), ['default_field_id' => 0, 'default_value' => ''], ['default_value']);
        $this->assertTrue($option->getFromDB($option->getID()));
        $this->assertSame(0, (int) $option->fields['default_field_id']);
    }

    public function testTheWizardGivesTheValuesOfTheValueChosen(): void
    {
        $this->login();
        $this->createForm();
        $this->addOption('UM', 'manager', (string) $this->ids['tech']);
        $this->addOption('UM', 'kind', (string) $this->ids['MOVE']);
        $this->addOption('UGO', 'comment', 'Paris');
        // An inactive field is not in the wizard
        global $DB;
        $DB->insert(FieldOption::getTable(), [
            'plugin_metademands_fields_id' => $this->ids['company'],
            'check_value'                  => $this->ids['UGO'],
            'default_field_id'             => $this->ids['inactive'],
            'default_value'                => 'Old',
        ]);

        $config = $this->getTrigger($this->ids['metademand'], $this->ids['company']);
        $this->assertNotNull($config);
        $this->assertSame(['name' => 'field[' . $this->ids['company'] . ']', 'match' => 'exact'], $config['source']);
        $this->assertSame('select', $config['mode']);
        $rules = array_column($config['rules'], null, 'value');
        $this->assertSame([
            ['id' => $this->ids['manager'], 'value' => (string) $this->ids['tech'], 'label' => 'Martin Alice'],
            ['id' => $this->ids['kind'], 'value' => (string) $this->ids['MOVE'], 'label' => 'MOVE'],
        ], $rules[(string) $this->ids['UM']]['targets']);
        $this->assertNotSame('', $rules[(string) $this->ids['UM']]['targets'][0]['label']);
        $this->assertSame(
            [['id' => $this->ids['comment'], 'value' => 'Paris', 'label' => 'Paris']],
            $rules[(string) $this->ids['UGO']]['targets'],
        );

        // A field without such an option has no marker
        $this->assertNull($this->getTrigger($this->ids['metademand'], $this->ids['kind']));
    }

    public function testTheFormAndTheListShowTheAction(): void
    {
        $this->login();
        $this->createForm();
        $_SESSION['glpiactiveprofile'][Field::$rightname] = ALLSTANDARDRIGHT;
        $option = $this->addOption('UM', 'manager', (string) $this->ids['tech']);
        $company = Field::getById($this->ids['company']);

        ob_start();
        (new FieldOption())->showForm($option->getID(), ['parent' => $company]);
        $html = (string) ob_get_clean();
        $this->assertMatchesRegularExpression('/data-md-action="default" aria-pressed="true"/', $html);
        $this->assertMatchesRegularExpression("/<select name='default_field_id'/", $html);
        $this->assertMatchesRegularExpression("/<option value='" . $this->ids['manager'] . "' selected>1 - Manager</", $html);
        // The users of the value, the user saved selected
        $this->assertMatchesRegularExpression('/<select[^>]*name=["\']default_value["\']/', $html);
        // The widget of the value follows the field chosen (slashes escaped in the script)
        $this->assertStringContainsString('ajax\/defaultvalue.php', $html);
        $this->assertStringContainsString(
            '<input type="hidden" name="default_field_id" value="0">',
            $html,
        );

        // A new option: switched off; a text given by default is typed
        ob_start();
        (new FieldOption())->showForm(-1, ['parent' => $company]);
        $html = (string) ob_get_clean();
        $this->assertMatchesRegularExpression('/data-md-action="default" aria-pressed="false"/', $html);
        ob_start();
        FieldOption::showDefaultValueWidget($this->ids['comment'], 'A "text"');
        $this->assertStringContainsString('name="default_value" value="A &quot;text&quot;"', (string) ob_get_clean());

        // The rule of the list: the field and its value
        ob_start();
        FieldOption::showOptions($company);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString(
            'Manager : Martin Alice',
            $html,
        );
    }

    public function testTheCopyAndTheImportKeepTheFieldAndItsValue(): void
    {
        $this->login();
        $this->createForm();
        $this->addOption('UM', 'manager', (string) $this->ids['tech']);
        $this->addOption('UGO', 'kind', (string) $this->ids['MOVE']);
        $name = Metademand::getById($this->ids['metademand'])->fields['name'];

        $check = function (int $metademands_id): void {
            $field = fn(string $name): Field => current(array_filter(
                [new Field()],
                fn(Field $field) => $field->getFromDBByCrit(['plugin_metademands_metademands_id' => $metademands_id, 'name' => $name]),
            ));
            $company = $field('Company');
            $options = (new FieldOption())->find(['plugin_metademands_fields_id' => $company->getID()], ['id']);
            $this->assertCount(2, $options);
            [$um, $ugo] = array_values($options);
            $this->assertSame($field('Manager')->getID(), (int) $um['default_field_id']);
            $this->assertSame((string) $this->ids['tech'], $um['default_value']);
            $kind = $field('Kind');
            $this->assertSame($kind->getID(), (int) $ugo['default_field_id']);
            $move = new FieldCustomvalue();
            $this->assertTrue($move->getFromDBByCrit(['plugin_metademands_fields_id' => $kind->getID(), 'name' => 'MOVE']));
            $this->assertSame((string) $move->getID(), $ugo['default_value']);
        };

        $this->assertTrue((new Metademand())->executeDuplicate(['metademands_id' => $this->ids['metademand']]));
        $copies = (new Metademand())->find(['name' => $name, 'NOT' => ['id' => $this->ids['metademand']]]);
        $this->assertCount(1, $copies);
        $check((int) array_key_first($copies));

        $export = Export::exportAsXMLForMetademands($this->ids['metademand']);
        $file = GLPI_TMP_DIR . '/md_export_default_values.xml';
        rename($export['path'], $file);
        $import = new \ReflectionMethod(Export::class, 'importXmlFile');
        $new_id = (int) $import->invoke(null, $file);
        @unlink($file);
        $check($new_id);
    }

    public function testAPurgedFieldIsNoLongerGivenAValue(): void
    {
        $this->login();
        $this->createForm();
        $option = $this->addOption('UGO', 'comment', 'Paris');

        $this->assertTrue((new Field())->delete(['id' => $this->ids['comment']], true));
        $this->assertTrue($option->getFromDB($option->getID()));
        $this->assertSame(0, (int) $option->fields['default_field_id']);
        $this->assertNull($option->fields['default_value']);
    }
}
