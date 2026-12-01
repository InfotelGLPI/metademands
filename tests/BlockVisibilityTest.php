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
use GlpiPlugin\Metademands\FieldOption;
use GlpiPlugin\Metademands\FieldParameter;
use GlpiPlugin\Metademands\Metademand;
use GlpiPlugin\Metademands\Step;
use Group;
use Group_User;
use PHPUnit\Framework\Attributes\DataProvider;
use Session;
use Ticket;
use User;

/**
 * The blocks the server judges shown, as the block triggers of the wizard show them: the configuration of the
 * triggers shared with their rendering, the rules of each type, the cascades, what the server cannot tell
 */
class BlockVisibilityTest extends DbTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->login('glpi', 'glpi');
    }

    /**
     * A field as the wizard renders it, with one rule per kind of value
     *
     * @return array<string, mixed>
     */
    private static function data(array $data): array
    {
        return $data + [
            'id'                                => 42,
            'plugin_metademands_metademands_id' => 0,
            'item'                              => '',
            'display_type'                      => 0,
            'use_richtext'                      => 0,
            'custom_values'                     => [],
            'default_values'                    => [],
            'options'                           => [
                1     => ['hidden_block' => [9001], 'check_type_value' => 1],
                2     => ['hidden_block' => [9002], 'check_type_value' => 1],
                0     => ['hidden_block' => [9003], 'check_type_value' => 1],
                -1    => ['hidden_block' => [9004], 'check_type_value' => 1],
                'abc' => ['hidden_block' => [9005], 'check_type_value' => 2],
            ],
        ];
    }

    /**
     * The configuration a block trigger marker carries
     *
     * @return array<string, mixed>
     */
    private function rendered(callable $render): array
    {
        ob_start();
        $render();
        $html = (string) ob_get_clean();
        $this->assertStringNotContainsString('<script', $html);
        $this->assertSame(1, preg_match('/data-md-block-trigger="([^"]*)"/', $html, $matches));

        return json_decode(html_entity_decode($matches[1], ENT_QUOTES), true);
    }

    public static function triggerProvider(): iterable
    {
        $prefix = ['name' => 'field[42]', 'match' => 'prefix'];
        $exact  = ['name' => 'field[42]', 'match' => 'exact'];
        $category = ['name' => 'field_plugin_servicecatalog_itilcategories_id', 'match' => 'exact'];
        // Value 1: shown when filled, any other one when empty
        foreach (['text', 'tel', 'email', 'url', 'textarea'] as $type) {
            yield $type => [['type' => $type, 'value' => 'kept'], $prefix, 'filled', ['negate' => [2, 0, -1, 'abc']]];
        }
        yield 'dropdown' => [['type' => 'dropdown', 'item' => 'Location', 'value' => 3], $exact, 'select', ['any' => [0, -1]]];
        yield 'dropdown of the category' => [
            ['type' => 'dropdown', 'item' => 'ITILCategory_Metademands', 'value' => 3],
            $category,
            'select',
            ['any' => [0, -1]],
        ];
        // Value 0 is not "any value" for the blocks of an object list
        yield 'dropdown_object' => [['type' => 'dropdown_object', 'item' => 'User', 'value' => 3], $exact, 'select', ['any' => [-1]]];
        yield 'dropdown_meta' => [['type' => 'dropdown_meta', 'item' => 'other', 'value' => 3], $exact, 'select', ['any' => [0, -1]]];
        yield 'dropdown_meta of the category' => [
            ['type' => 'dropdown_meta', 'item' => 'ITILCategory_Metademands', 'value' => 3],
            $category,
            'select',
            ['any' => [0, -1]],
        ];
        yield 'dropdown_multiple' => [
            ['type' => 'dropdown_multiple', 'item' => 'other', 'value' => [3, 4]],
            $prefix,
            'options',
            ['any' => [0], 'regex_literal' => true],
        ];
        yield 'dropdown_multiple, double column' => [
            ['type' => 'dropdown_multiple', 'item' => 'other', 'display_type' => 1, 'value' => [3]],
            ['id' => 'multiselect42_to'],
            'listed',
            [],
        ];
        yield 'checkbox' => [['type' => 'checkbox', 'value' => [3]], $prefix, 'checked', ['any' => [-1]]];
        yield 'radio' => [['type' => 'radio', 'value' => 3], $prefix, 'checked', ['any' => [0, -1]]];
        yield 'yesno' => [['type' => 'yesno', 'value' => 2], $prefix, 'select', []];
        // The switch is rendered in its state, value 1 (no) shown when it is off
        yield 'yesno, switch' => [['type' => 'yesno', 'display_type' => 1, 'value' => 2], $prefix, 'switch', ['negate' => [1]]];
        yield 'basket' => [['type' => 'basket', 'value' => [3]], $prefix, 'checked', ['any' => [-1]]];
        yield 'basket with quantities' => [
            ['type' => 'basket', 'custom_values' => ['1'], 'value' => 3],
            ['name' => 'quantity[42]', 'match' => 'prefix'],
            'quantity',
            [],
        ];
    }

    /**
     * The server reads the trigger the wizard renders: blocksHiddenScript() passes the configuration of
     * getBlockTriggerConfig() as is, the value kept in session aside
     */
    #[DataProvider('triggerProvider')]
    public function testBlockTriggerConfigParity(array $data, array $source, string $mode, array $options): void
    {
        $data   = self::data($data);
        $config = FieldOption::getBlockTriggerConfig($data);
        $this->assertSame(['source' => $source, 'mode' => $mode, 'options' => $options], $config);

        $rendered = $this->rendered(static fn() => FieldOption::blocksHiddenScript($data, 0));
        unset($rendered['restore']);
        $this->assertSame(
            $this->rendered(static fn() => FieldOption::displayBlockTrigger($data, $config['source'], $config['mode'], $config['options'])),
            $rendered,
        );

        $this->assertSame($source, $rendered['source']);
        $this->assertSame($mode, $rendered['mode']);
        $this->assertCount(5, $rendered['rules']);
        foreach ($rendered['rules'] as $rule) {
            $this->assertSame(in_array($rule['value'], $options['any'] ?? []), $rule['any'], $rule['value']);
            $this->assertSame(in_array($rule['value'], $options['negate'] ?? []), $rule['negate'], $rule['value']);
            $this->assertSame(!empty($options['regex_literal']), $rule['literal']);
        }
    }

    public function testTheTypesWithoutTriggerHaveNoConfiguration(): void
    {
        foreach (['date', 'datetime', 'number', 'range', 'upload', 'link', 'title', 'title-block', 'informations', 'freetable', 'signature', 'dropdown_ldap', 'parent_field', 'type_of_a_plugin'] as $type) {
            $this->assertNull(FieldOption::getBlockTriggerConfig(self::data(['type' => $type])), $type);
        }
        // A rich text editor fires no change event
        $this->assertNull(FieldOption::getBlockTriggerConfig(self::data(['type' => 'textarea', 'use_richtext' => 1])));
    }

    private function createMetademand(): Metademand
    {
        return $this->createItem(Metademand::class, [
            'name'              => 'Block visibility ' . mt_rand(),
            'entities_id'       => $this->getTestRootEntity(true),
            'is_recursive'      => 1,
            'is_active'         => 1,
            'object_to_create'  => 'Ticket',
            'type'              => Ticket::DEMAND_TYPE,
            'step_by_step_mode' => 1,
        ]);
    }

    private function createField(Metademand $metademand, int $rank, string $type = 'text', string $item = '', array $parameter = []): Field
    {
        $field = $this->createItem(Field::class, [
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'entities_id'                       => 0,
            'type'                              => $type,
            'item'                              => $item,
            'name'                              => 'Field ' . mt_rand(),
            'rank'                              => $rank,
            'order'                             => 1,
        ], ['item', 'order']);
        if ($parameter !== []) {
            $this->createItem(FieldParameter::class, ['plugin_metademands_fields_id' => $field->getID()] + $parameter, array_keys($parameter));
        }

        return $field;
    }

    private function createValue(Field $field, string $name, int $rank): int
    {
        return $this->createItem(FieldCustomvalue::class, [
            'plugin_metademands_fields_id' => $field->getID(),
            'name'                         => $name,
            'rank'                         => $rank,
            'is_default'                   => 0,
        ])->getID();
    }

    private function addOption(Field $field, int $check_value, int $hidden_block, array $input = []): void
    {
        $this->createItem(FieldOption::class, $input + [
            'plugin_metademands_fields_id' => $field->getID(),
            'check_value'                  => $check_value,
            'hidden_block'                 => $hidden_block,
        ], array_merge(['check_value', 'childs_blocks'], array_keys($input)));
    }

    private function createStep(Metademand $metademand, int $block, int $groups_id): void
    {
        $this->createItem(Step::class, [
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'block_id'                          => $block,
            'groups_id'                         => $groups_id,
        ]);
    }

    private function createGroup(string $login): int
    {
        $groups_id = $this->createItem(Group::class, [
            'name'         => 'Group ' . mt_rand(),
            'entities_id'  => $this->getTestRootEntity(true),
            'is_recursive' => 1,
        ])->getID();
        $this->createItem(Group_User::class, [
            'groups_id' => $groups_id,
            'users_id'  => (int) getItemByTypeName(User::class, $login, true),
        ]);

        return $groups_id;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function form(Metademand $metademand): array
    {
        return Metademand::constructMetademands($metademand->getID())[Metademand::STEP_SHOW][$metademand->getID()]['form'];
    }

    /**
     * @return array<int, bool|null>
     */
    private static function visibility(Metademand $metademand, array $values, array $context = []): array
    {
        $form = self::form($metademand);

        return FieldOption::getBlockVisibility($form, $values, Step::getTabBlocks($form)['hosts'], $context);
    }

    /**
     * The source field of the block 1 (type, item, parameters, its custom values), the value its option on the
     * block 2 checks ("value:<n>" for its n-th custom value, ['regex' => ...]), the value posted, the block 2 shown
     */
    public static function hiddenBlockProvider(): iterable
    {
        yield 'yes / no list, yes' => ['yesno', '', ['display_type' => 0], [], 2, '2', true];
        yield 'yes / no list, no' => ['yesno', '', ['display_type' => 0], [], 2, '1', false];
        yield 'yes / no switch, on' => ['yesno', '', ['display_type' => 1], [], 2, '2', true];
        yield 'yes / no switch, off' => ['yesno', '', ['display_type' => 1], [], 2, '1', false];
        yield 'yes / no switch, the "no" option off' => ['yesno', '', ['display_type' => 1], [], 1, '1', true];
        yield 'yes / no switch, the "no" option on' => ['yesno', '', ['display_type' => 1], [], 1, '2', false];
        yield 'radio, any value' => ['radio', 'radio', [], ['A', 'B'], 0, 'value:1', true];
        yield 'radio, nothing checked' => ['radio', 'radio', [], ['A', 'B'], 0, '', false];
        yield 'radio, another value' => ['radio', 'radio', [], ['A', 'B'], 'value:0', 'value:1', false];
        yield 'dropdown, any value' => ['dropdown', 'Location', [], [], -1, '5', true];
        yield 'dropdown, nothing selected' => ['dropdown', 'Location', [], [], -1, '0', false];
        yield 'category, the one checked' => ['dropdown', 'ITILCategory_Metademands', [], [], 7, '7', true];
        yield 'category, another one' => ['dropdown', 'ITILCategory_Metademands', [], [], 7, '8', false];
        yield 'dropdown object, value 0 never met' => ['dropdown_object', 'User', [], [], 0, '2', false];
        yield 'dropdown object, any value' => ['dropdown_object', 'User', [], [], -1, '2', true];
        yield 'checkbox, the value checked' => ['checkbox', 'checkbox', [], ['A', 'B'], 'value:0', ['value:0', 'value:1'], true];
        yield 'checkbox, another value checked' => ['checkbox', 'checkbox', [], ['A', 'B'], 'value:0', ['value:1'], false];
        yield 'checkbox, nothing checked' => ['checkbox', 'checkbox', [], ['A', 'B'], 'value:0', '0', false];
        yield 'text, filled' => ['text', '', [], [], 1, 'abc', true];
        yield 'text, empty' => ['text', '', [], [], 1, '  ', false];
        // Any other value is a negation: shown while the field is empty
        yield 'text, shown when empty' => ['text', '', [], [], 0, '', true];
        yield 'text, filled, shown when empty' => ['text', '', [], [], 0, 'abc', false];
        yield 'multiple list, one of the options' => ['dropdown_multiple', 'other', ['display_type' => 0], ['A', 'B'], 'value:0', ['value:1', 'value:0'], true];
        yield 'multiple list, other options' => ['dropdown_multiple', 'other', ['display_type' => 0], ['A', 'B'], 'value:0', ['value:1'], false];
        yield 'double column list, listed' => ['dropdown_multiple', 'other', ['display_type' => 1], ['A', 'B'], 'value:0', ['value:0'], true];
        yield 'double column list, not listed' => ['dropdown_multiple', 'other', ['display_type' => 1], ['A', 'B'], 'value:0', [], false];
        yield 'regex on a custom label' => ['dropdown_meta', 'other', [], ['Alpha', 'Beta'], ['regex' => '^Al'], 'value:0', true];
        yield 'regex on another label' => ['dropdown_meta', 'other', [], ['Alpha', 'Beta'], ['regex' => '^Al'], 'value:1', false];
        yield 'regex literal of a multiple list' => ['dropdown_multiple', 'other', ['display_type' => 0], ['Alpha', 'Beta'], ['regex' => '/^al/i'], ['value:0'], true];
        yield 'regex on the yes / no label' => ['yesno', '', ['display_type' => 0], [], ['regex' => '^' . 'Yes' . '$'], '2', true];
    }

    /**
     * The block 2 (another group) is shown by an option of the field of the block 1, the block 3 (another group)
     * by none: the route stops at the block 2 when it is shown, skips it otherwise
     */
    #[DataProvider('hiddenBlockProvider')]
    public function testAHiddenBlockIsSkipped(
        string $type,
        string $item,
        array $parameter,
        array $values,
        int|string|array $check,
        string|array $posted,
        bool $shown
    ): void {
        $metademand = $this->createMetademand();
        $source     = $this->createField($metademand, 1, $type, $item, $parameter);
        $ids        = [];
        foreach ($values as $rank => $name) {
            $ids[] = $this->createValue($source, $name, $rank);
        }
        $resolve = static fn($value) => is_string($value) && str_starts_with($value, 'value:')
            ? (string) $ids[(int) substr($value, 6)]
            : $value;

        $this->addOption(
            $source,
            is_array($check) ? 0 : (int) $resolve($check),
            2,
            is_array($check) ? ['check_type_value' => 2, 'check_value_regex' => $check['regex']] : [],
        );
        $this->createField($metademand, 2);
        $this->createField($metademand, 3);
        $this->createStep($metademand, 1, $this->createGroup('glpi'));
        $others = $this->createGroup('tech');
        $this->createStep($metademand, 2, $others);
        $this->createStep($metademand, 3, $others);

        $posted = is_array($posted) ? array_map($resolve, $posted) : $resolve($posted);
        $route  = Step::getRoute(
            $metademand->getID(),
            self::form($metademand),
            null,
            [],
            [$source->getID() => $posted],
            (int) Session::getLoginUserID(),
        );

        $this->assertTrue($route['valid']);
        $this->assertSame($shown, $route['visibility'][2]);
        $this->assertSame($shown ? 2 : 3, $route['frontier']);
        $this->assertSame([$shown ? 2 : 3], $route['targets'], 'the block forwarded to');
        $this->assertSame([], $route['unknown']);
    }

    public function testChildBlocksOpenOrCloseWithTheirValue(): void
    {
        $metademand = $this->createMetademand();
        $text       = $this->createField($metademand, 1);
        $radio      = $this->createField($metademand, 1, 'radio', 'radio');
        $yes        = $this->createValue($radio, 'Yes', 0);
        foreach ([2, 3, 4] as $rank) {
            $this->createField($metademand, $rank);
        }
        // The text shows the block 4 with its children 2 (no option targets it) and 3 (the radio shows it)
        $this->addOption($text, 1, 4, ['childs_blocks' => '[[2,3]]']);
        $this->addOption($radio, $yes, 3);

        $this->assertSame(
            [1 => true, 2 => true, 3 => false, 4 => true],
            self::visibility($metademand, [$text->getID() => 'filled']),
            'a child block no option targets opens with its parent value, not the other one',
        );
        $this->assertSame(
            [1 => true, 2 => false, 3 => true, 4 => false],
            self::visibility($metademand, [$text->getID() => '', $radio->getID() => (string) $yes]),
            'closed with the parent value, unless another field shows it',
        );
        $this->assertSame(
            [1 => true, 2 => false, 3 => false, 4 => false],
            self::visibility($metademand, [$text->getID() => '']),
        );
    }

    public function testASubBlockIsHiddenWithItsHost(): void
    {
        $metademand = $this->createMetademand();
        $text       = $this->createField($metademand, 1);
        $yesno      = $this->createField($metademand, 2, 'yesno', '', ['display_type' => 0]);
        $this->createField($metademand, 3);
        $this->createField($metademand, 4);
        $this->addOption($text, 1, 2);
        // The yes / no of the block 2 opens the block 4 within its own block
        $this->addOption($yesno, 2, 4, ['hidden_block_same_block' => 1]);

        $blocks = Step::getTabBlocks(self::form($metademand));
        $this->assertSame([1, 2, 3], $blocks['tabs']);
        $this->assertSame(2, $blocks['hosts'][4]);

        $this->assertSame(
            [1 => true, 2 => true, 3 => true, 4 => true],
            self::visibility($metademand, [$text->getID() => 'filled', $yesno->getID() => '2']),
        );
        $this->assertSame(
            [1 => true, 2 => false, 3 => true, 4 => false],
            self::visibility($metademand, [$text->getID() => '', $yesno->getID() => '2']),
            'the sub-block and the value of its hidden host',
        );
        $this->assertSame(
            [1 => true, 2 => true, 3 => true, 4 => false],
            self::visibility($metademand, [$text->getID() => 'filled', $yesno->getID() => '1']),
        );
    }

    public function testAFieldOfAHiddenBlockCountsAsEmpty(): void
    {
        $metademand = $this->createMetademand();
        $first      = $this->createField($metademand, 1);
        $filled     = $this->createField($metademand, 2);
        $empty      = $this->createField($metademand, 2);
        $this->createField($metademand, 3);
        $this->createField($metademand, 4);
        $this->addOption($first, 1, 2);
        // Shown when the field of the block 2 is filled, when the other one is empty
        $this->addOption($filled, 1, 3);
        $this->addOption($empty, 0, 4);

        $values = [$filled->getID() => 'stale', $empty->getID() => 'stale'];
        $this->assertSame(
            [1 => true, 2 => false, 3 => false, 4 => true],
            self::visibility($metademand, [$first->getID() => ''] + $values),
            'the wizard empties the fields of a hidden block',
        );
        $this->assertSame(
            [1 => true, 2 => true, 3 => true, 4 => false],
            self::visibility($metademand, [$first->getID() => 'shown'] + $values),
        );
    }

    public function testWhatTheServerCannotTellIsUnknown(): void
    {
        $metademand = $this->createMetademand();
        $list       = $this->createField($metademand, 1, 'dropdown_meta', 'other');
        $alpha      = $this->createValue($list, 'Alpha', 0);
        $basket     = $this->createField($metademand, 1, 'basket', '', ['custom' => FieldParameter::_serialize(['1'])]);
        foreach ([2, 3, 4] as $rank) {
            $this->createField($metademand, $rank);
        }
        // A pattern PCRE does not read
        $this->addOption($list, 0, 2, ['check_type_value' => 2, 'check_value_regex' => '(']);
        $this->addOption($basket, -1, 3);

        $values = [$list->getID() => (string) $alpha, $basket->getID() => ''];
        $this->assertSame([1 => true, 2 => null, 3 => null, 4 => true], self::visibility($metademand, $values));
        // The quantities of the basket, when given
        $this->assertTrue(self::visibility($metademand, $values, ['quantities' => [$basket->getID() => ['ref' => '2']]])[3]);
        $this->assertFalse(self::visibility($metademand, $values, ['quantities' => [$basket->getID() => ['ref' => '0']]])[3]);

        // A field of another plugin: its blocks cannot be told either
        $form = self::form($metademand);
        $form[$list->getID()]['type'] = 'type_of_a_plugin';
        $this->assertNull(FieldOption::getBlockVisibility($form, $values, Step::getTabBlocks($form)['hosts'])[2]);

        // An unknown block of another group is a target the route goes on after, not the frontier
        $others = $this->createGroup('tech');
        $this->createStep($metademand, 1, $this->createGroup('glpi'));
        foreach ([2, 3, 4] as $rank) {
            $this->createStep($metademand, $rank, $others);
        }
        $route = Step::getRoute($metademand->getID(), self::form($metademand), null, [], $values, (int) Session::getLoginUserID());
        $this->assertSame([2, 3, 4], $route['targets']);
        $this->assertSame([2, 3], $route['unknown']);
        $this->assertSame(4, $route['frontier']);
    }

    public function testInactiveFieldsAndLinkedUserFieldsShowNothing(): void
    {
        $metademand = $this->createMetademand();
        $text       = $this->createField($metademand, 1);
        $inactive   = $this->createField($metademand, 1);
        $this->createField($metademand, 2);
        $this->createField($metademand, 3);
        $this->addOption($text, 1, 2);
        $this->addOption($inactive, 1, 3);
        $this->assertTrue($inactive->update(['id' => $inactive->getID(), 'is_active' => 0]));

        // The option of an inactive field controls nothing: its block is always shown
        $this->assertSame(
            [1 => true, 2 => false, 3 => true],
            self::visibility($metademand, [$text->getID() => '', $inactive->getID() => '']),
        );

        // A field linked to a user field has no option in the wizard: its block is always shown
        $user   = $this->createField($metademand, 1, 'dropdown_object', User::class);
        $linked = $this->createField($metademand, 1, 'text', '', ['link_to_user' => $user->getID()]);
        $this->createField($metademand, 4);
        $this->addOption($linked, 1, 4);
        $form = self::form($metademand);
        $this->assertArrayNotHasKey('options', $form[$linked->getID()]);
        $form[$linked->getID()]['options'] = [1 => ['hidden_block' => [4], 'check_type_value' => 1]];
        $this->assertTrue(
            FieldOption::getBlockVisibility($form, [$linked->getID() => ''], Step::getTabBlocks($form)['hosts'])[4],
        );
    }
}
