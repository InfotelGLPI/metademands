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

use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Exception\RedirectException;
use Glpi\Tests\DbTestCase;
use GlpiPlugin\Metademands\Field;
use GlpiPlugin\Metademands\FieldOption;
use GlpiPlugin\Metademands\MailTask;
use GlpiPlugin\Metademands\Metademand;
use GlpiPlugin\Metademands\MetademandTask;
use GlpiPlugin\Metademands\Task;

/**
 * Child metademand of a metademand, edited from the "Child creation" tab: the linked
 * metademand and the destination entity change in place, so the task keeps its id and the
 * field options that launch it.
 */
class ChildMetademandEditTest extends DbTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        $this->login();
        // A fresh test install does not grant the plugin rights to the profile
        $_SESSION['glpiactiveprofile'][Metademand::$rightname] = ALLSTANDARDRIGHT;
    }

    public function tearDown(): void
    {
        $_POST = [];
        parent::tearDown();
    }

    private function createMetademand(string $name, array $input = []): Metademand
    {
        return $this->createItem(Metademand::class, $input + [
            'name'             => $name,
            'entities_id'      => $this->getTestRootEntity(true),
            'is_recursive'     => 1,
            'is_active'        => 1,
            'object_to_create' => 'Ticket',
            'type'             => 0,
        ]);
    }

    /**
     * A metademand in maintenance mode (its children are editable) whose yes/no field launches
     * a child metademand.
     *
     * @return array{Metademand, Task, MetademandTask, FieldOption}
     */
    private function createParentWithChild(Metademand $child): array
    {
        $parent = $this->createMetademand('Parent', ['maintenance_mode' => 1]);
        $task = $this->createItem(Task::class, [
            'plugin_metademands_metademands_id' => $parent->getID(),
            'type'                              => Task::METADEMAND_TYPE,
            'level'                             => 1,
            'entities_id'                       => $this->getTestRootEntity(true),
            'block_use'                         => '[]',
        ]);
        $link = $this->createItem(MetademandTask::class, [
            'plugin_metademands_tasks_id'       => $task->getID(),
            'plugin_metademands_metademands_id' => $child->getID(),
            'entities_id'                       => $this->getTestRootEntity(true),
            'destination_entities_id'           => $this->getTestRootEntity(true),
        ]);
        $field = $this->createItem(Field::class, [
            'plugin_metademands_metademands_id' => $parent->getID(),
            'type'                              => 'yesno',
            'name'                              => 'Launch',
            'rank'                              => 1,
            'order'                             => 1,
            'entities_id'                       => $this->getTestRootEntity(true),
        ]);
        $option = $this->createItem(FieldOption::class, [
            'plugin_metademands_fields_id' => $field->getID(),
            'check_value'                  => 2,
            'plugin_metademands_tasks_id'  => $task->getID(),
        ], ['check_value']);

        return [$parent, $task, $link, $option];
    }

    private function postUpdate(array $post): void
    {
        $_POST = $post + ['update' => 1];
        include dirname(__DIR__) . '/front/task.form.php';
    }

    /**
     * The update, redirected back to the tab.
     */
    private function update(array $post): void
    {
        try {
            $this->postUpdate($post);
            $this->fail('The update should end by a redirection');
        } catch (RedirectException) {
            // Html::back()
        }
    }

    public function testTheRowOfAChildMetademandOpensItsSettings(): void
    {
        $child = $this->createMetademand('Child');
        [$parent, $task] = $this->createParentWithChild($child);

        ob_start();
        Task::displayTabContentForItem($parent);
        $html = (string) ob_get_clean();

        $this->assertMatchesRegularExpression(
            '/data-md-subitem-params="[^"]*&quot;id&quot;:' . $task->getID() . '[,}]/',
            $html,
        );
        // Its name still leads to the form of the child metademand
        $this->assertMatchesRegularExpression(
            '/<a href="[^"]*metademand\.form\.php\?id=' . $child->getID() . '"[^>]*data-md-subitem-noopen>/',
            $html,
        );
    }

    public function testTheSettingsShowTheCurrentLink(): void
    {
        $child = $this->createMetademand('Child');
        [$parent, $task] = $this->createParentWithChild($child);

        ob_start();
        (new Task())->showForm($task->getID(), ['parent' => $parent]);
        $html = (string) ob_get_clean();

        $this->assertStringNotContainsString('data-md-child-card', $html);
        $this->assertMatchesRegularExpression(
            '/name=["\x27]link_metademands_id["\x27].*?<option value=["\x27]' . $child->getID() . '["\x27][^>]*selected/s',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '/name=["\x27]destination_entities_id["\x27].*?<option value=["\x27]'
            . $this->getTestRootEntity(true) . '["\x27][^>]*selected/s',
            $html,
        );
        $this->assertStringContainsString('name="update"', $html);
    }

    public function testTheLinkChangesInPlaceAndKeepsTheConditions(): void
    {
        $child = $this->createMetademand('Child');
        $other = $this->createMetademand('Other');
        [, $task, $link, $option] = $this->createParentWithChild($child);

        $this->update([
            'id'                      => $task->getID(),
            'link_metademands_id'     => $other->getID(),
            'destination_entities_id' => -1,
        ]);

        $this->assertTrue($link->getFromDB($link->getID()));
        $this->assertSame($other->getID(), (int) $link->fields['plugin_metademands_metademands_id']);
        $this->assertSame($task->getID(), (int) $link->fields['plugin_metademands_tasks_id']);
        // -1: the active entity of the requester
        $this->assertNull($link->fields['destination_entities_id']);
        $this->assertSame(1, countElementsInTable(MetademandTask::getTable(), ['plugin_metademands_tasks_id' => $task->getID()]));

        // Same child object: the answer of the field still launches it
        $this->assertTrue($task->getFromDB($task->getID()));
        $this->assertSame(Task::METADEMAND_TYPE, (int) $task->fields['type']);
        $this->assertTrue($option->getFromDB($option->getID()));
        $this->assertSame($task->getID(), (int) $option->fields['plugin_metademands_tasks_id']);
    }

    public function testTheCurrentLinkIsKeptWhenOnlyTheEntityChanges(): void
    {
        // No longer offered by the dropdown, but still the linked one
        $child = $this->createMetademand('Child');
        [, $task, $link] = $this->createParentWithChild($child);
        $this->updateItem(Metademand::class, $child->getID(), ['is_active' => 0]);

        $this->update([
            'id'                      => $task->getID(),
            'link_metademands_id'     => $child->getID(),
            'destination_entities_id' => -1,
        ]);

        $this->assertTrue($link->getFromDB($link->getID()));
        $this->assertSame($child->getID(), (int) $link->fields['plugin_metademands_metademands_id']);
        $this->assertNull($link->fields['destination_entities_id']);
    }

    public function testTheMetademandItselfCannotBeLinked(): void
    {
        $child = $this->createMetademand('Child');
        [$parent, $task, $link] = $this->createParentWithChild($child);

        try {
            $this->postUpdate([
                'id'                      => $task->getID(),
                'link_metademands_id'     => $parent->getID(),
                'destination_entities_id' => -1,
            ]);
            $this->fail('A metademand cannot launch itself');
        } catch (AccessDeniedHttpException) {
            // Refused
        }

        $this->assertTrue($link->getFromDB($link->getID()));
        $this->assertSame($child->getID(), (int) $link->fields['plugin_metademands_metademands_id']);
    }

    public function testTheLinkedMetademandIsMandatory(): void
    {
        $child = $this->createMetademand('Child');
        [, $task, $link] = $this->createParentWithChild($child);

        $this->update([
            'id'                      => $task->getID(),
            'link_metademands_id'     => 0,
            'destination_entities_id' => -1,
        ]);

        $this->hasSessionMessages(ERROR, [
            htmlescape(sprintf(__('Mandatory fields are not filled. Please correct: %s'), Metademand::getTypeName(1))),
        ]);
        $this->assertTrue($link->getFromDB($link->getID()));
        $this->assertSame($child->getID(), (int) $link->fields['plugin_metademands_metademands_id']);
        $this->assertSame($this->getTestRootEntity(true), (int) $link->fields['destination_entities_id']);
    }

    public function testAMailChildIsSavedWithItsStoredType(): void
    {
        // The form of an existing child posts no type: the mail child was handled as a ticket
        $parent = $this->createMetademand('Parent', ['maintenance_mode' => 1]);
        $task = $this->createItem(Task::class, [
            'plugin_metademands_metademands_id' => $parent->getID(),
            'name'                              => 'Mail',
            'type'                              => Task::MAIL_TYPE,
            'level'                             => 1,
            'entities_id'                       => $this->getTestRootEntity(true),
            'formatastable'                     => 1,
            'useBlock'                          => 0,
            'block_use'                         => '[]',
        ]);
        $mail = $this->createItem(MailTask::class, [
            'plugin_metademands_tasks_id' => $task->getID(),
            'content'                     => '<p>Before</p>',
            'users_id_recipient'          => 0,
            'groups_id_recipient'         => 0,
            'email'                       => '',
            'itilcategories_id'           => 0,
        ]);

        $this->update([
            'id'                => $task->getID(),
            'mailtask_id'       => $mail->getID(),
            'name'              => 'Mail renamed',
            'content'           => '<p>After</p>',
            'itilcategories_id' => 0,
            'formatastable'     => 1,
        ]);

        $this->assertTrue($mail->getFromDB($mail->getID()));
        $this->assertSame('<p>After</p>', $mail->fields['content']);
        $this->assertTrue($task->getFromDB($task->getID()));
        $this->assertSame(Task::MAIL_TYPE, (int) $task->fields['type']);
        $this->assertSame('Mail renamed', $task->fields['name']);
    }
}
