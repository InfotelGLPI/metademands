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
use GlpiPlugin\Metademands\Group;
use GlpiPlugin\Metademands\GroupConfig;
use GlpiPlugin\Metademands\Metademand;
use GlpiPlugin\Metademands\Visibility;

/**
 * Access rights of a meta-demand by profile and by user, beside the groups (issue #379): the
 * visibility of the meta-demand applies to the three, the user being concerned when named,
 * member of a group, or with the active profile listed, as the forms of the core judge it.
 */
class VisibilityTest extends DbTestCase
{
    private function createMetademand(): Metademand
    {
        $this->login();
        $_SESSION['glpiactiveprofile'][Group::$rightname] = ALLSTANDARDRIGHT;

        return $this->createItem(Metademand::class, [
            'name'             => 'Access ' . mt_rand(),
            'entities_id'      => $this->getTestRootEntity(true),
            'object_to_create' => 'Ticket',
            'type'             => \Ticket::DEMAND_TYPE,
        ]);
    }

    private function allow(Metademand $metademand, string $itemtype, int $items_id): Visibility
    {
        return $this->createItem(Visibility::class, [
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'itemtype'                          => $itemtype,
            'items_id'                          => $items_id,
        ]);
    }

    private function exclude(Metademand $metademand): void
    {
        $this->createItem(GroupConfig::class, [
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'visibility'                        => 1,
        ]);
    }

    public function testNothingListedRestrictsNothing(): void
    {
        $metademand = $this->createMetademand();
        $this->assertTrue(Group::isUserHaveRight($metademand->getID()));
    }

    public function testAUserListedIsTheOnlyOneAllowed(): void
    {
        $metademand = $this->createMetademand();
        $tech = getItemByTypeName(\User::class, 'tech', true);
        $this->allow($metademand, \User::class, $tech);

        $this->login('tech', 'tech');
        $this->assertTrue(Group::isUserHaveRight($metademand->getID()));
        $this->login('normal', 'normal');
        $this->assertFalse(Group::isUserHaveRight($metademand->getID()));
    }

    public function testTheActiveProfileIsChecked(): void
    {
        $metademand = $this->createMetademand();
        $this->allow($metademand, \Profile::class, getItemByTypeName(\Profile::class, 'Technician', true));

        $this->login('tech', 'tech');
        $this->assertTrue(Group::isUserHaveRight($metademand->getID()));

        // Another profile of the same user: the active one is judged, as by the forms of the core
        $_SESSION['glpiactiveprofile']['id'] = getItemByTypeName(\Profile::class, 'Self-Service', true);
        $this->assertFalse(Group::isUserHaveRight($metademand->getID()));
    }

    public function testGroupsProfilesAndUsersAddUp(): void
    {
        $metademand = $this->createMetademand();
        $group = $this->createItem(\Group::class, ['name' => 'Access group ' . mt_rand(), 'entities_id' => 0, 'is_recursive' => 1]);
        $this->createItem(Group::class, [
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'groups_id'                         => $group->getID(),
        ]);
        $normal = getItemByTypeName(\User::class, 'normal', true);
        $this->createItem(\Group_User::class, ['groups_id' => $group->getID(), 'users_id' => $normal]);
        $this->allow($metademand, \User::class, getItemByTypeName(\User::class, 'tech', true));

        // By the group, by the user, and neither
        $this->login('normal', 'normal');
        $this->assertTrue(Group::isUserHaveRight($metademand->getID()));
        $this->login('tech', 'tech');
        $this->assertTrue(Group::isUserHaveRight($metademand->getID()));
        $this->login('post-only', 'postonly');
        $this->assertFalse(Group::isUserHaveRight($metademand->getID()));
    }

    public function testTheExcludedProfilesAndUsersAreLeftOut(): void
    {
        $metademand = $this->createMetademand();
        $this->exclude($metademand);
        $this->allow($metademand, \User::class, getItemByTypeName(\User::class, 'tech', true));
        $this->allow($metademand, \Profile::class, getItemByTypeName(\Profile::class, 'Self-Service', true));

        $this->login('tech', 'tech');
        $this->assertFalse(Group::isUserHaveRight($metademand->getID()));
        $this->login('post-only', 'postonly');
        $this->assertFalse(Group::isUserHaveRight($metademand->getID()));
        $this->login('normal', 'normal');
        $this->assertTrue(Group::isUserHaveRight($metademand->getID()));
    }

    public function testOnlyProfilesAndUsersAreAddedOnce(): void
    {
        $metademand = $this->createMetademand();
        $tech = getItemByTypeName(\User::class, 'tech', true);
        $this->allow($metademand, \User::class, $tech);

        $visibility = new Visibility();
        $input = ['plugin_metademands_metademands_id' => $metademand->getID()];
        $this->assertFalse($visibility->add($input + ['itemtype' => \User::class, 'items_id' => $tech]));
        $this->assertFalse($visibility->add($input + ['itemtype' => \Computer::class, 'items_id' => 1]));
        $this->assertFalse($visibility->add($input + ['itemtype' => \Profile::class, 'items_id' => 0]));
        $this->assertSame(1, countElementsInTable(Visibility::getTable(), $input));
    }

    public function testThePostedProfilesAndUsersAreChecked(): void
    {
        $this->login();
        $tech = getItemByTypeName(\User::class, 'tech', true);
        $this->assertSame([$tech], Visibility::filterReachableUsers([$tech, 999999, 0]));
        $profile = getItemByTypeName(\Profile::class, 'Technician', true);
        $this->assertSame([$profile], Visibility::filterExistingProfiles([$profile, 999999]));
    }

    public function testAPurgedUserOrProfileLeavesTheList(): void
    {
        $metademand = $this->createMetademand();
        $user = $this->createItem(\User::class, ['name' => 'access' . mt_rand()]);
        $profile = $this->createItem(\Profile::class, ['name' => 'Access ' . mt_rand()]);
        $this->allow($metademand, \User::class, $user->getID());
        $this->allow($metademand, \Profile::class, $profile->getID());

        // The test environment does not activate the plugin (see PendingAutoSolveBlockedTest):
        // it is for the test, its hooks registered without a logged-in user, as for the
        // automatic actions (LDAP synchronization...)
        global $PLUGIN_HOOKS;
        $state = [];
        foreach (['activated_plugins', 'plugins_initialized'] as $property) {
            $state[$property] = (new \ReflectionProperty(\Plugin::class, $property))->getValue();
        }
        $hooks = $PLUGIN_HOOKS ?? [];
        try {
            (new \ReflectionProperty(\Plugin::class, 'activated_plugins'))
                ->setValue(null, array_merge($state['activated_plugins'], ['metademands']));
            (new \ReflectionProperty(\Plugin::class, 'plugins_initialized'))->setValue(null, true);
            $this->logOut();
            plugin_init_metademands();
            $this->assertSame(
                [Visibility::class, 'cleanForItem'],
                $PLUGIN_HOOKS[\Glpi\Plugin\Hooks::PRE_ITEM_PURGE]['metademands']['User'] ?? null,
            );

            $this->login();
            $this->assertTrue($user->delete(['id' => $user->getID()], true));
            $this->assertTrue($profile->delete(['id' => $profile->getID()], true));
        } finally {
            foreach ($state as $property => $value) {
                (new \ReflectionProperty(\Plugin::class, $property))->setValue(null, $value);
            }
            $PLUGIN_HOOKS = $hooks;
        }
        $this->assertSame(0, countElementsInTable(Visibility::getTable(), [
            'plugin_metademands_metademands_id' => $metademand->getID(),
        ]));
    }

    public function testTheTabListsThemAndOffersTheOthers(): void
    {
        $metademand = $this->createMetademand();
        $user = $this->createItem(\User::class, ['name' => 'access' . mt_rand(), 'realname' => 'Access <b>user</b>']);
        $link = $this->allow($metademand, \User::class, $user->getID());

        $this->assertStringContainsString('Access rights', (string) (new Group())->getTabNameForItem($metademand));

        ob_start();
        Group::displayTabContentForItem($metademand);
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('Only these groups, profiles and users', $html);
        $this->assertMatchesRegularExpression('/name=[\'"]profiles_id\[\][\'"]/', $html);
        $this->assertMatchesRegularExpression('/name=[\'"]users_id\[\][\'"]/', $html);
        $this->assertStringContainsString('Profiles and users allowed to enter a demand', $html);
        $this->assertStringContainsString('item[' . Visibility::class . '][' . $link->getID() . ']', $html);
        $this->assertStringNotContainsString('Access <b>user</b>', $html);
    }

    public function testADuplicateKeepsThemAndTheVisibility(): void
    {
        global $DB;

        $metademand = $this->createMetademand();
        $this->createItem(Field::class, [
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'entities_id'                       => $this->getTestRootEntity(true),
            'type'                              => 'text',
            'item'                              => '',
            'name'                              => 'Text',
            'rank'                              => 1,
            'order'                             => 1,
        ], ['order', 'item']);
        $this->exclude($metademand);
        $this->allow($metademand, \User::class, getItemByTypeName(\User::class, 'tech', true));

        $this->assertTrue((new Metademand())->executeDuplicate(['metademands_id' => $metademand->getID()]));
        $copy = (int) $DB->request([
            'SELECT' => ['MAX' => 'id AS id'],
            'FROM'   => Metademand::getTable(),
        ])->current()['id'];
        $this->assertNotSame($metademand->getID(), $copy);

        $this->assertSame(['profiles' => [], 'users' => [getItemByTypeName(\User::class, 'tech', true)]], Visibility::getItemsIds($copy));
        $config = new GroupConfig();
        $this->assertTrue($config->getFromDBByCrit(['plugin_metademands_metademands_id' => $copy]));
        $this->assertSame(1, (int) $config->fields['visibility']);
    }

    public function testTheFormsExportAllowsThemByName(): void
    {
        $metademand = $this->createMetademand();
        $this->createItem(Field::class, [
            'plugin_metademands_metademands_id' => $metademand->getID(),
            'entities_id'                       => $this->getTestRootEntity(true),
            'type'                              => 'text',
            'item'                              => '',
            'name'                              => 'Text',
            'rank'                              => 1,
            'order'                             => 1,
        ], ['order', 'item']);
        $this->allow($metademand, \User::class, getItemByTypeName(\User::class, 'tech', true));
        $this->allow($metademand, \Profile::class, getItemByTypeName(\Profile::class, 'Technician', true));

        $export = function () use ($metademand): array {
            $target = Export::exportAsJSONForGLPIForm($metademand->getID());
            $json = json_decode((string) file_get_contents($target['path']), true);
            @unlink($target['path']);
            return $json['forms'][0];
        };

        $form = $export();
        $this->assertCount(1, $form['policies']);
        $this->assertSame(['tech'], $form['policies'][0]['config']['user_ids']);
        $this->assertSame(['Technician'], $form['policies'][0]['config']['profile_ids']);
        $this->assertContains(['itemtype' => 'User', 'name' => 'tech'], $form['data_requirements']);

        // "Everyone except": no allow list for the excluded ones
        $this->exclude($metademand);
        $this->assertSame([], $export()['policies']);
    }
}
