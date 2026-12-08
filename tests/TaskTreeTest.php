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
use GlpiPlugin\Metademands\MailTask;
use GlpiPlugin\Metademands\Metademand;
use GlpiPlugin\Metademands\MetademandTask;
use GlpiPlugin\Metademands\Task;
use GlpiPlugin\Metademands\TaskTree;
use GlpiPlugin\Metademands\TicketField;
use GlpiPlugin\Metademands\TicketTask;
use Group;
use User;

/**
 * "Tree" tab of a metademand (TaskTree): what its ticket launches, when, assigned to whom and
 * validated by whom, child metademands and loops included, read only.
 */
class TaskTreeTest extends DbTestCase
{
    /** @var array<string, int> */
    private array $ids = [];

    private function createMetademand(string $name, int $validation_subticket = 0): Metademand
    {
        return $this->createItem(Metademand::class, [
            'name'                 => $name,
            'entities_id'          => $this->getTestRootEntity(true),
            'object_to_create'     => 'Ticket',
            'type'                 => 0,
            'validation_subticket' => $validation_subticket,
        ]);
    }

    private function createField(Metademand $metademand, string $name, string $type, string $item, int $is_active = 1): int
    {
        return $this->createItem(Field::class, [
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'type'                              => $type,
            'item'                              => $item,
            'name'                              => $name,
            'rank'                              => 1,
            'order'                             => 1,
            'is_active'                         => $is_active,
            'entities_id'                       => $this->getTestRootEntity(true),
        ], ['order', 'item'])->getID();
    }

    /**
     * @param array<string, mixed> $tickettask
     */
    private function createTask(Metademand $metademand, int $type, string $name, int $parent = 0, array $tickettask = []): int
    {
        $task = $this->createItem(Task::class, [
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'plugin_metademands_tasks_id'       => $parent,
            'type'                              => $type,
            'name'                              => $name,
            'level'                             => $parent > 0 ? 2 : 1,
            'entities_id'                       => $this->getTestRootEntity(true),
            'block_use'                         => '[]',
        ], ['level', 'completename']);
        if (in_array($type, [Task::TICKET_TYPE, Task::TASK_TYPE], true)) {
            $this->createItem(TicketTask::class, $tickettask + [
                'plugin_metademands_tasks_id' => $task->getID(),
                'content'                     => '<p>' . $name . '</p>',
                'entities_id'                 => 0,
            ]);
        }

        return $task->getID();
    }

    private function launchChild(Metademand $parent, Metademand $child, int $parent_task = 0): int
    {
        $tasks_id = $this->createTask($parent, Task::METADEMAND_TYPE, '', $parent_task);
        $this->createItem(MetademandTask::class, [
            'plugin_metademands_tasks_id'       => $tasks_id,
            'plugin_metademands_metademands_id' => $child->getID(),
            'entities_id'                       => $this->getTestRootEntity(true),
            // The active entity of the requester
            'destination_entities_id'           => -1,
        ], ['destination_entities_id']);

        return $tasks_id;
    }

    /**
     * The arrival of a collaborator: an account, a badge once the account is created, a laptop
     * for one of the companies (its manager validates it), a mail, and the equipment, a child
     * metademand which relaunches the arrival.
     */
    private function createArrival(): Metademand
    {
        $arrival = $this->createMetademand('<b>Arrival</b>', 1);
        $this->ids['group'] = $this->createItem(Group::class, ['name' => 'Support N1', 'entities_id' => 0, 'is_recursive' => 1])->getID();
        $this->ids['tech']  = getItemByTypeName(User::class, 'tech', true);
        global $DB;
        $DB->update(User::getTable(), ['realname' => 'Martin', 'firstname' => 'Alice'], ['id' => $this->ids['tech']]);

        // Assigned to the group by the predefined fields of its ticket
        $num = array_search('_groups_id_assign', \TicketTemplate::getAllowedFields(true, true), true);
        $this->createItem(TicketField::class, [
            'plugin_metademands_metademands_id' => $arrival->getID(),
            'entities_id'                       => 0,
            'num'                               => $num,
            'value'                             => $this->ids['group'],
        ]);

        $company   = $this->createField($arrival, 'Company', 'dropdown_meta', 'other');
        $manager   = $this->createField($arrival, 'Manager', 'dropdown_object', User::class);
        $former    = $this->createField($arrival, 'Former', 'yesno', 'yesno', 0);
        $values    = [];
        foreach (['UM', 'UGO'] as $rank => $name) {
            $values[$name] = $this->createItem(FieldCustomvalue::class, [
                'plugin_metademands_fields_id' => $company,
                'name'                         => $name,
                'rank'                         => $rank,
            ])->getID();
        }

        $this->ids['account'] = $this->createTask($arrival, Task::TICKET_TYPE, 'Account', 0, [
            'groups_id_assign' => $this->ids['group'],
            'users_id_assign'  => $this->ids['tech'],
        ]);
        $this->ids['badge']  = $this->createTask($arrival, Task::TICKET_TYPE, 'Badge #requester.name# #12#', $this->ids['account']);
        $this->ids['laptop'] = $this->createTask($arrival, Task::TICKET_TYPE, 'Laptop');
        $this->ids['old']    = $this->createTask($arrival, Task::TICKET_TYPE, 'Old account');
        $mail                = $this->createTask($arrival, Task::MAIL_TYPE, 'Welcome');
        $this->createItem(MailTask::class, [
            'plugin_metademands_tasks_id' => $mail,
            'content'                     => '<p>Welcome</p>',
            'users_id_recipient'          => 0,
            'groups_id_recipient'         => $this->ids['group'],
            'email'                       => 'hr@example.com',
            'itilcategories_id'           => 0,
        ]);

        // The laptop for UM, held by the manager chosen; a validation of the ticket for UGO
        $option = fn(int $fields_id, int $value, array $input) => $this->createItem(FieldOption::class, $input + [
            'plugin_metademands_fields_id' => $fields_id,
            'check_value'                  => $value,
        ], ['check_value', 'validation_fields_ids']);
        $option($company, $values['UM'], ['plugin_metademands_tasks_id' => $this->ids['laptop']]);
        $option($company, $values['UM'], ['validation_fields_ids' => [$manager]]);
        $option($company, $values['UGO'], ['users_id_validate' => $this->ids['tech']]);
        // An inactive field is never answered
        $option($former, 2, ['plugin_metademands_tasks_id' => $this->ids['old']]);

        $equipment = $this->createMetademand('Equipment');
        $this->createTask($equipment, Task::TICKET_TYPE, 'Delivery');
        $this->launchChild($equipment, $arrival);
        $this->launchChild($arrival, $equipment);

        return $arrival;
    }

    /**
     * @param array{nodes: list<array<string, mixed>>, edges: list<array<string, string>>} $graph
     *
     * @return array<string, mixed> the node of that title
     */
    private function node(array $graph, string $title, string $kind = ''): array
    {
        foreach ($graph['nodes'] as $node) {
            if ($node['title'] === $title && ($kind === '' || $node['kind'] === $kind)) {
                return $node;
            }
        }
        $this->fail('No node ' . $title);
    }

    /**
     * @param array{nodes: list<array<string, mixed>>, edges: list<array<string, string>>} $graph
     *
     * @return array<string, string> the link to that node
     */
    private function edgeTo(array $graph, array $node): array
    {
        foreach ($graph['edges'] as $edge) {
            if ($edge['target'] === $node['id']) {
                return $edge;
            }
        }
        $this->fail('No link to ' . $node['title']);
    }

    /**
     * @param array<string, mixed> $node
     *
     * @return array<string, list<string>> label => values
     */
    private function details(array $node): array
    {
        return array_column($node['details'], 'values', 'label');
    }

    public function testTheTreeSaysWhatIsLaunchedWhenToWhomAndWhoValidates(): void
    {
        $this->login();
        $_SESSION['glpiactiveprofile'][Metademand::$rightname] = ALLSTANDARDRIGHT;
        $arrival = $this->createArrival();

        $graph = TaskTree::getGraph($arrival);

        // The metademand: its group, its validations
        $root = $graph['nodes'][0];
        $this->assertSame('metademand', $root['kind']);
        $this->assertSame("<b>Arrival</b>\n→ Support N1", $root['label']);
        $this->assertTrue($root['validation']);
        $this->assertSame(
            [__('Need validation to create subticket', 'metademands'), 'Martin Alice (Company = UGO)'],
            $this->details($root)[__('Launch a validation', 'metademands')],
        );

        // Created for any answer, assigned to the group and to the technician
        $account = $this->node($graph, 'Account');
        $this->assertSame('ticket', $account['kind']);
        $this->assertSame("Account\n→ Support N1, Martin Alice", $account['label']);
        $this->assertSame(['id' => $this->edgeTo($graph, $account)['id'], 'source' => $root['id'], 'target' => $account['id'], 'kind' => 'always'], $this->edgeTo($graph, $account));
        $this->assertSame([__('For any answer', 'metademands')], $this->details($account)[__('Launched', 'metademands')]);
        $this->assertFalse($account['validation']);
        $this->assertStringContainsString('task.form.php?id=' . $this->ids['account'], $account['url']);

        // Created after the account
        $badge = $this->node($graph, 'Badge #requester.name# #12#');
        // The tags of the answers are left out of the node, kept in its panel
        $this->assertSame('Badge', $badge['label']);
        $this->assertSame(['source' => $account['id'], 'kind' => 'after'], array_intersect_key($this->edgeTo($graph, $badge), ['source' => 1, 'kind' => 1]));

        // For UM only, once the manager chosen validates it
        $laptop = $this->node($graph, 'Laptop');
        $this->assertSame('condition', $this->edgeTo($graph, $laptop)['kind']);
        // The condition is written on the child, the whole of it in its panel
        $this->assertSame("Laptop\nif Company = UM", $laptop['label']);
        $this->assertSame(['Company = UM'], $this->details($laptop)[__('Launched', 'metademands')]);
        $this->assertTrue($laptop['validation']);
        $this->assertSame(
            ['Manager (Company = UM)'],
            $this->details($laptop)[__('Validation of the child tickets by the user of a field', 'metademands')],
        );

        // Never: its field is inactive
        $this->assertSame("Old account\nif Former = " . __('Yes') . ' (' . __('Inactive') . ')', $this->node($graph, 'Old account')['label']);

        // The mail and its recipients
        $mail = $this->node($graph, 'Welcome', 'mail');
        $this->assertSame(['Support N1', 'hr@example.com'], $this->details($mail)[__('Recipients', 'metademands')]);

        // The child metademand, its children, and the loop back to the arrival
        $equipment = $this->node($graph, 'Equipment', 'child');
        $this->assertSame($root['id'], $this->edgeTo($graph, $equipment)['source']);
        $this->assertSame([__('Active entity', 'metademands')], $this->details($equipment)[__('Destination entity', 'metademands')]);
        $this->assertSame($equipment['id'], $this->edgeTo($graph, $this->node($graph, 'Delivery'))['source']);
        $loop = $this->node($graph, '<b>Arrival</b>', 'loop');
        $this->assertSame($equipment['id'], $this->edgeTo($graph, $loop)['source']);
        $this->assertCount(9, $graph['nodes']);
        $this->assertCount(8, $graph['edges']);
    }

    public function testTheTabDrawsTheGraphAndItsPanelsWithoutScript(): void
    {
        $this->login();
        $_SESSION['glpiactiveprofile'][Metademand::$rightname] = ALLSTANDARDRIGHT;
        $arrival = $this->createArrival();

        $this->assertSame(
            TaskTree::createTabEntry(TaskTree::getTypeName(1), 0, null, TaskTree::getIcon()),
            (new TaskTree())->getTabNameForItem($arrival),
        );
        ob_start();
        $this->assertTrue(TaskTree::displayTabContentForItem($arrival));
        $html = (string) ob_get_clean();

        $this->assertMatchesRegularExpression('/<div class="md-task-tree" data-md-task-tree="[^"]*cytoscape\.js[^"]*">/', $html);
        $this->assertSame(9, substr_count($html, 'data-md-task-tree-panel="n'));
        // The titles are escaped, in the panels and in the data of the graph
        $this->assertStringContainsString('&lt;b&gt;Arrival&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>Arrival</b>', $html);
        $this->assertStringNotContainsString('<script', $html);
    }

    public function testNoTreeWithoutTheRightToReadTheMetademand(): void
    {
        $this->login();
        $_SESSION['glpiactiveprofile'][Metademand::$rightname] = ALLSTANDARDRIGHT;
        $arrival = $this->createArrival();

        $_SESSION['glpiactiveprofile'][Metademand::$rightname] = 0;
        $this->assertSame('', (new TaskTree())->getTabNameForItem($arrival));
        ob_start();
        $this->assertFalse(TaskTree::showForMetademand($arrival));
        $this->assertSame('', ob_get_clean());
    }

    public function testNoTabForAMetademandLaunchingNoChild(): void
    {
        $this->login();
        $_SESSION['glpiactiveprofile'][Metademand::$rightname] = ALLSTANDARDRIGHT;
        $metademand = $this->createMetademand('Alone');

        $this->assertSame('', (new TaskTree())->getTabNameForItem($metademand));

        // Its first child brings the tab
        $this->createTask($metademand, Task::TICKET_TYPE, 'First');
        $this->assertNotSame('', (new TaskTree())->getTabNameForItem($metademand));
    }
}
