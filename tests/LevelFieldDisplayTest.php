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
use GlpiPlugin\Metademands\Fields\Dropdownmeta;
use GlpiPlugin\Metademands\Metademand;

/**
 * Urgency, impact and priority fields: classic dropdown or one block per level, each level
 * with an optional comment (parameter level_comments).
 */
class LevelFieldDisplayTest extends DbTestCase
{
    /**
     * A meta-demand with one specific dropdown bound to $item, and its parameters.
     *
     * @param array<string, mixed> $parameters
     *
     * @return array{0: Field, 1: FieldParameter}
     */
    private function createLevelField(string $item, array $parameters = []): array
    {
        $metademand = $this->createItem(Metademand::class, [
            'name'             => 'Levels',
            'entities_id'      => $this->getTestRootEntity(true),
            'object_to_create' => 'Ticket',
            'type'             => 0,
        ]);
        $field = $this->createItem(Field::class, [
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'type'                              => 'dropdown_meta',
            'item'                              => $item,
            'name'                              => 'Level',
            'rank'                              => 1,
            'entities_id'                       => $this->getTestRootEntity(true),
        ], ['item']);

        $parameter = new FieldParameter();
        if ($parameter->getFromDBByCrit(['plugin_metademands_fields_id' => $field->getID()])) {
            $this->assertTrue($parameter->update(['id' => $parameter->getID()] + $parameters));
        } else {
            $this->assertGreaterThan(0, $parameter->add(['plugin_metademands_fields_id' => $field->getID()] + $parameters));
        }
        $this->assertTrue($parameter->getFromDB($parameter->getID()));

        return [$field, $parameter];
    }

    /**
     * The input of the field in the wizard, as Field::displayFieldByType() gives it its data.
     */
    private function renderWizardField(Field $field, mixed $value = null): string
    {
        $data = Field::getAllParamsFromField($field);
        $data['id'] = $field->getID();
        ob_start();
        Dropdownmeta::showWizardField($data, 'field', $value, false, 0);

        return (string) ob_get_clean();
    }

    public function testLevelChoicesFollowTheConfiguration(): void
    {
        global $CFG_GLPI;

        $this->login();

        $mask = $CFG_GLPI['urgency_mask'];
        // Urgencies 4 and 2 allowed: the medium one is always offered
        $CFG_GLPI['urgency_mask'] = (1 << 4) | (1 << 2);
        try {
            $this->assertSame([4, 3, 2], array_keys(Dropdownmeta::getLevelChoices('urgency')));
        } finally {
            $CFG_GLPI['urgency_mask'] = $mask;
        }

        $this->assertSame([5, 4, 3, 2, 1], array_keys(Dropdownmeta::getLevelChoices('priority')));
        $this->assertSame(\Ticket::getPriorityName(5), Dropdownmeta::getLevelChoices('priority')[5]);
        $this->assertTrue(Dropdownmeta::isLevelItem('impact'));
        $this->assertFalse(Dropdownmeta::isLevelItem('other'));
    }

    public function testPostedCommentsKeepOnlyTheOfferedLevelsAsPlainText(): void
    {
        $this->login();

        $json = Dropdownmeta::encodeLevelComments('priority', [
            5   => ' <b>Production</b> stopped ',
            3   => '',
            9   => 'Not a level',
            'x' => 'Not a level either',
        ]);

        $this->assertSame(['5' => 'Production stopped'], json_decode((string) $json, true));
        $this->assertNull(Dropdownmeta::encodeLevelComments('priority', [5 => '  ']));
        $this->assertNull(Dropdownmeta::encodeLevelComments('priority', 'not an array'));
    }

    public function testParametersStoreTheCommentsAsPlainText(): void
    {
        $this->login();

        [, $parameter] = $this->createLevelField('urgency', [
            'level_comments' => json_encode([4 => '<script>alert(1)</script>Blocked', 2 => '']),
        ]);
        $this->assertSame(['4' => 'alert(1)Blocked'], json_decode($parameter->fields['level_comments'], true));

        // Every comment emptied: nothing stored
        $this->assertTrue($parameter->update(['id' => $parameter->getID(), 'level_comments' => json_encode([4 => ' '])]));
        $this->assertTrue($parameter->getFromDB($parameter->getID()));
        $this->assertNull($parameter->fields['level_comments']);
    }

    public function testBlockDisplayOffersOneBlockPerLevelWithItsComment(): void
    {
        $this->login();

        [$field] = $this->createLevelField('priority', [
            'display_type'   => Dropdownmeta::BLOCK_DISPLAY,
            'is_mandatory'   => 1,
            'icon'           => 'ti-flame',
            'default'        => FieldParameter::_serialize([1 => 4]),
            'level_comments' => json_encode([5 => 'Production stopped', 4 => 'Team blocked']),
        ]);

        $html = $this->renderWizardField($field);
        $name = 'field[' . $field->getID() . ']';

        $this->assertStringNotContainsString('<select', $html);
        $this->assertSame(5, substr_count($html, "type='radio'"));
        $this->assertSame(5, substr_count($html, "name='" . $name . "'"));
        $this->assertSame(5, substr_count($html, ' required class='));
        // The cards of the block display of a radio button field: two per row
        $this->assertSame(5, substr_count($html, "class='col-12 col-lg-6 mb-2'"));
        $this->assertStringNotContainsString('col-xxl-4', $html);
        // The icon of the field on each card, as for a radio button field
        $this->assertSame(5, substr_count($html, "class='ti ti-flame text-secondary'"));
        $this->assertStringContainsString(\Ticket::getPriorityName(5), $html);
        $this->assertStringContainsString('Production stopped', $html);
        $this->assertStringContainsString('Team blocked', $html);
        // The default value is checked
        $this->assertMatchesRegularExpression("/value='4'\s+checked/", $html);
        $this->assertSame(1, substr_count($html, 'checked'));

        // A value posted before wins over the default one
        $html = $this->renderWizardField($field, '2');
        $this->assertMatchesRegularExpression("/value='2'\s+checked/", $html);
        $this->assertSame(1, substr_count($html, 'checked'));
    }

    public function testClassicDisplayKeepsTheCoreDropdown(): void
    {
        $this->login();

        [$field] = $this->createLevelField('impact', [
            'display_type'   => Dropdownmeta::CLASSIC_DISPLAY,
            'default'        => FieldParameter::_serialize([1 => 2]),
            'level_comments' => json_encode([5 => 'Whole company']),
        ]);

        $html = $this->renderWizardField($field);

        $this->assertMatchesRegularExpression('/<select[^>]*name=[\'"]field\[' . $field->getID() . '\][\'"]/', $html);
        $this->assertMatchesRegularExpression('/<option value=[\'"]2[\'"][^>]*selected/', $html);
        $this->assertStringNotContainsString("type='radio'", $html);
        $this->assertStringNotContainsString('Whole company', $html);
    }

    public function testSpecificParametersOfferTheBlockDisplay(): void
    {
        $this->login();

        foreach (Dropdownmeta::LEVEL_ITEMS as $item) {
            $html = Dropdownmeta::showFieldParameters([
                'id'                                => 12,
                'plugin_metademands_metademands_id' => 5,
                'type'                              => 'dropdown_meta',
                'item'                              => $item,
                'used_by_child'                     => 0,
                'display_type'                      => Dropdownmeta::BLOCK_DISPLAY,
                'link_to_user'                      => 0,
                'readonly'                          => 0,
                'hidden'                            => 0,
            ]);

            $this->assertMatchesRegularExpression('/name=[\'"]display_type[\'"]/', $html, $item);
            $this->assertStringContainsString(__('Block display', 'metademands'), $html, $item);
            $this->assertMatchesRegularExpression(
                '/<option value=[\'"]' . Dropdownmeta::BLOCK_DISPLAY . '[\'"][^>]*selected/',
                $html,
                $item,
            );
        }
    }

    public function testCustomValuesTabOffersOneCommentPerLevel(): void
    {
        $this->login();

        [$field] = $this->createLevelField('priority', [
            'display_type'   => Dropdownmeta::BLOCK_DISPLAY,
            'level_comments' => json_encode([5 => 'Production "stopped"']),
        ]);

        $params = Field::getAllParamsFromField($field);
        ob_start();
        Dropdownmeta::showFieldCustomValues($params);
        $html = (string) ob_get_clean();

        foreach ([5, 4, 3, 2, 1] as $level) {
            $this->assertStringContainsString('name="level_comments[' . $level . ']"', $html);
        }
        $this->assertStringContainsString('value="Production &quot;stopped&quot;"', $html);
        // Block display: no warning that the comments are not shown
        $this->assertStringNotContainsString('alert-info', $html);
        // One form: the default value and the comments are saved together
        $this->assertSame(1, substr_count($html, '<form'));
        $this->assertMatchesRegularExpression('/name=[\'"]default\[1\][\'"]/', $html);

        // Classic display: the comments are offered, with a warning
        $parameter = new FieldParameter();
        $this->assertTrue($parameter->getFromDBByCrit(['plugin_metademands_fields_id' => $field->getID()]));
        $this->assertTrue($parameter->update(['id' => $parameter->getID(), 'display_type' => Dropdownmeta::CLASSIC_DISPLAY]));
        ob_start();
        Dropdownmeta::showFieldCustomValues(Field::getAllParamsFromField($field));
        $this->assertStringContainsString('alert-info', (string) ob_get_clean());
    }
}
