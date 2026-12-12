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
use GlpiPlugin\Metademands\FieldCustomvalue;
use GlpiPlugin\Metademands\FieldParameter;
use GlpiPlugin\Metademands\Metademand;
use GlpiPlugin\Metademands\TextAssistant;
use Session;
use User;

/**
 * Text assistant: the structure answered by the AI provider (or posted back by the preview) is
 * checked, then created as the new field form does. The provider itself is not called here.
 */
class TextAssistantTest extends DbTestCase
{
    public function testNormalizeKeepsTheValidFieldsAndExplainsTheOthers(): void
    {
        $result = TextAssistant::normalizeStructure([
            'name'   => '  Arrivée   d\'un collaborateur ',
            'blocks' => [
                [
                    'title'  => 'Identité',
                    'fields' => [
                        ['label' => 'Nom', 'type' => 'text', 'mandatory' => true, 'help' => '', 'values' => [], 'default_values' => []],
                        ['label' => '', 'type' => 'text', 'mandatory' => false, 'help' => '', 'values' => [], 'default_values' => []],
                        ['label' => 'Script', 'type' => 'php', 'mandatory' => false, 'help' => '', 'values' => [], 'default_values' => []],
                        [
                            'label'          => 'Service',
                            'type'           => 'list',
                            'mandatory'      => true,
                            'help'           => '',
                            'values'         => ['RH', 'Compta', 'RH', ' ', 'DSI'],
                            'default_values' => ['DSI', 'Compta', 'Inconnu'],
                        ],
                        ['label' => 'Matériel', 'type' => 'checkbox', 'mandatory' => false, 'help' => '', 'values' => [], 'default_values' => []],
                        ['label' => 'À lire', 'type' => 'information', 'mandatory' => true, 'help' => 'Texte', 'values' => ['x'], 'default_values' => []],
                    ],
                ],
                ['title' => '', 'fields' => []],
                'not a block',
            ],
        ]);

        $structure = $result['structure'];
        $this->assertSame("Arrivée d'un collaborateur", $structure['name']);
        $this->assertCount(1, $structure['blocks']);

        $fields = $structure['blocks'][0]['fields'];
        $this->assertSame(['Nom', 'Service', 'À lire'], array_column($fields, 'label'));
        // Duplicates and empty values dropped, one default value for a single choice
        $this->assertSame(['RH', 'Compta', 'DSI'], $fields[1]['values']);
        $this->assertSame(['DSI'], $fields[1]['default_values']);
        // An information is never mandatory and takes no values
        $this->assertFalse($fields[2]['mandatory']);
        $this->assertSame([], $fields[2]['values']);

        // Empty label, unknown type, choices without values
        $this->assertCount(3, $result['warnings']);
    }

    public function testParseSyntax(): void
    {
        $parsed = TextAssistant::parseSyntax(implode("\n", [
            'Nom : Arrivée',
            '- texte Matricule',
            '',
            'Bloc 1 : Identité',
            '- texte Nom *',
            '- Zone de texte Adresse (obligatoire) | Adresse postale',
            '- texte Heure: début',
            '- liste Service : RH, Compta (défaut), DSI (défaut)',
            '* cases à cocher Logiciels : Office (défaut); VPN (default)',
            '// commentaire',
            '# Matériel',
            '- oui/non Besoin d\'un PC',
            '- date et heure Arrivée',
            '- info Attention : délai de 5 jours',
            '- couleur Préférée',
            'phrase libre',
        ]));

        $structure = $parsed['structure'];
        $this->assertSame('Arrivée', $structure['name']);
        $this->assertSame(['', 'Identité', 'Matériel'], array_column($structure['blocks'], 'title'));

        $identity = $structure['blocks'][1]['fields'];
        $this->assertSame(
            [
                ['Nom', 'text', true],
                ['Adresse', 'textarea', true],
                ['Heure: début', 'text', false],
                ['Service', 'list', false],
                ['Logiciels', 'checkbox', false],
            ],
            array_map(static fn(array $f): array => [$f['label'], $f['type'], $f['mandatory']], $identity),
        );
        $this->assertSame('Adresse postale', $identity[1]['help']);
        $this->assertSame(['RH', 'Compta', 'DSI'], $identity[3]['values']);
        $this->assertSame(['Compta', 'DSI'], $identity[3]['default_values']);
        $this->assertSame(['Office', 'VPN'], $identity[4]['default_values']);

        $equipment = $structure['blocks'][2]['fields'];
        $this->assertSame(['yesno', 'datetime', 'information'], array_column($equipment, 'type'));
        $this->assertSame('Attention', $equipment[2]['label']);
        $this->assertSame('délai de 5 jours', $equipment[2]['help']);

        // Unknown type and line without bullet
        $this->assertCount(2, $parsed['warnings']);

        // A single choice keeps one default value once normalized
        $normalized = TextAssistant::normalizeStructure($structure);
        $this->assertSame(['Compta'], $normalized['structure']['blocks'][1]['fields'][3]['default_values']);
    }

    public function testAnalyzeWithTheSyntaxNeedsNoAi(): void
    {
        $result = TextAssistant::analyze("Bloc A\n- texte Nom", TextAssistant::MODE_SYNTAX, 1);
        $this->assertSame([], $result['errors']);
        $this->assertSame('Nom', $result['structure']['blocks'][0]['fields'][0]['label']);

        $result = TextAssistant::analyze('rien à lire', TextAssistant::MODE_SYNTAX, 1);
        $this->assertCount(1, $result['errors']);
    }

    public function testFormAndPreviewAreRendered(): void
    {
        $this->loginWithMetademandRights();

        ob_start();
        TextAssistant::showForm();
        $form = ob_get_clean();
        $this->assertStringContainsString('name="description"', $form);
        $this->assertStringContainsString('name="object_to_create"', $form);
        $this->assertStringContainsString('cases à cocher', $form);
        $this->assertStringNotContainsString('name="create"', $form);

        $result = TextAssistant::analyze("Bloc <b>Identité</b>\n- liste Service : RH, <script>x</script> (défaut)", TextAssistant::MODE_SYNTAX, 1);
        ob_start();
        TextAssistant::showForm(['input' => ['mode' => TextAssistant::MODE_SYNTAX]] + $result);
        $preview = ob_get_clean();
        $this->assertStringContainsString('name="create"', $preview);
        $this->assertStringContainsString('name="structure"', $preview);
        $this->assertStringContainsString('&lt;b&gt;Identité&lt;/b&gt;', $preview);
        $this->assertStringNotContainsString('<script>x</script>', $preview);
    }

    public function testNormalizeLimitsTheBlocksToTheFreeNumbers(): void
    {
        $block = ['title' => 'B', 'fields' => []];
        $result = TextAssistant::normalizeStructure(['name' => '', 'blocks' => [$block, $block, $block]], Field::MAX_FIELDS - 1);

        $this->assertCount(2, $result['structure']['blocks']);
        $this->assertCount(1, $result['warnings']);
    }

    public function testNormalizeRejectsWhatIsNotAStructure(): void
    {
        $result = TextAssistant::normalizeStructure('{"blocks": 1}');
        $this->assertSame(['name' => '', 'blocks' => []], $result['structure']);
    }

    private function loginWithMetademandRights(): void
    {
        $this->login();
        $_SESSION['glpiactiveprofile']['plugin_metademands'] = ALLSTANDARDRIGHT;
    }

    public function testCreateMetademandWithItsBlocksAndFields(): void
    {
        $this->loginWithMetademandRights();

        $structure = TextAssistant::normalizeStructure([
            'name'   => 'Arrivée',
            'blocks' => [
                [
                    'title'  => 'Identité',
                    'fields' => [
                        ['label' => 'Nom', 'type' => 'text', 'mandatory' => true, 'help' => 'Nom de naissance', 'values' => [], 'default_values' => []],
                        ['label' => 'Service', 'type' => 'list', 'mandatory' => false, 'help' => '', 'values' => ['RH', 'DSI'], 'default_values' => ['DSI']],
                        ['label' => 'Manager', 'type' => 'user', 'mandatory' => false, 'help' => '', 'values' => [], 'default_values' => []],
                    ],
                ],
                [
                    'title'  => '',
                    'fields' => [
                        ['label' => 'Logiciels', 'type' => 'checkbox', 'mandatory' => false, 'help' => '', 'values' => ['Office', 'VPN'], 'default_values' => ['Office', 'VPN']],
                    ],
                ],
            ],
        ])['structure'];

        $id = TextAssistant::createMetademand(['name' => '', 'object_to_create' => 'Ticket', 'type' => \Ticket::DEMAND_TYPE], $structure);
        $this->assertGreaterThan(0, $id);

        $metademand = new Metademand();
        $this->assertTrue($metademand->getFromDB($id));
        // The name suggested by the assistant when none is typed
        $this->assertSame('Arrivée', $metademand->fields['name']);

        $fields = array_values((new Field())->find(['plugin_metademands_metademands_id' => $id], ['rank', 'order']));
        $this->assertSame(
            [
                [1, 1, 'title-block', 'Identité'],
                [1, 2, 'text', 'Nom'],
                [1, 3, 'dropdown_meta', 'Service'],
                [1, 4, 'dropdown_object', 'Manager'],
                [2, 1, 'checkbox', 'Logiciels'],
            ],
            array_map(static fn(array $f): array => [(int) $f['rank'], (int) $f['order'], $f['type'], $f['name']], $fields),
        );
        $this->assertSame('other', $fields[2]['item']);
        $this->assertSame(User::class, $fields[3]['item']);
        $this->assertSame('Nom de naissance', $fields[1]['comment']);

        $parameter = new FieldParameter();
        $this->assertTrue($parameter->getFromDBByCrit(['plugin_metademands_fields_id' => $fields[1]['id']]));
        $this->assertSame(1, (int) $parameter->fields['is_mandatory']);
        $this->assertTrue($parameter->getFromDBByCrit(['plugin_metademands_fields_id' => $fields[3]['id']]));
        $this->assertSame('["full_name"]', $parameter->fields['informations_to_display']);

        $values = (new FieldCustomvalue())->find(['plugin_metademands_fields_id' => $fields[2]['id']], ['rank']);
        $this->assertSame(['RH' => 0, 'DSI' => 1], array_column($values, 'is_default', 'name'));
        $values = (new FieldCustomvalue())->find(['plugin_metademands_fields_id' => $fields[4]['id']], ['rank']);
        $this->assertSame(['Office' => 1, 'VPN' => 1], array_column($values, 'is_default', 'name'));
    }

    public function testNoFieldIsCreatedWithoutTheRight(): void
    {
        $this->login();
        $metademand = $this->createItem(Metademand::class, [
            'name'             => 'Read only',
            'entities_id'      => Session::getActiveEntity(),
            'object_to_create' => 'Ticket',
            'type'             => \Ticket::DEMAND_TYPE,
        ]);
        $_SESSION['glpiactiveprofile']['plugin_metademands'] = READ;

        $created = TextAssistant::createFields($metademand, TextAssistant::normalizeStructure([
            'name'   => '',
            'blocks' => [['title' => 'Bloc', 'fields' => [
                ['label' => 'Nom', 'type' => 'text', 'mandatory' => false, 'help' => '', 'values' => [], 'default_values' => []],
            ]]],
        ])['structure']);

        $this->assertSame(0, $created);
        $this->assertSame(0, countElementsInTable(Field::getTable(), ['plugin_metademands_metademands_id' => $metademand->getID()]));
    }

    public function testCreateFieldsAfterTheExistingBlocks(): void
    {
        $this->loginWithMetademandRights();

        $metademand = $this->createItem(Metademand::class, [
            'name'             => 'Existing',
            'entities_id'      => Session::getActiveEntity(),
            'object_to_create' => 'Ticket',
            'type'             => \Ticket::DEMAND_TYPE,
        ]);
        $this->createItem(Field::class, [
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'name'                              => 'Old field',
            'type'                              => 'text',
            'rank'                              => 3,
        ]);
        $this->assertSame(4, TextAssistant::getFirstFreeBlock($metademand->getID()));

        $created = TextAssistant::createFields($metademand, TextAssistant::normalizeStructure([
            'name'   => '',
            'blocks' => [
                ['title' => 'Nouveau', 'fields' => [
                    ['label' => 'Date', 'type' => 'date', 'mandatory' => false, 'help' => '', 'values' => [], 'default_values' => []],
                ]],
            ],
        ], 4)['structure']);

        $this->assertSame(2, $created);
        $this->assertSame(2, countElementsInTable(Field::getTable(), [
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'rank'                              => 4,
        ]));
    }
}
