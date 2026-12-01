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

namespace GlpiPlugin\Metademands;

use Ajax;
use CommonDBChild;
use CommonGLPI;
use DBConnection;
use DbUtils;
use Glpi\Application\View\TemplateRenderer;
use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\RichText\RichText;
use GlpiPlugin\Metademands\Fields\Basket;
use GlpiPlugin\Metademands\Fields\Signature;
use Group_User;
use Html;
use Migration;
use Plugin;
use Session;
use Throwable;
use User;

/**
 * Step Class
 *
 **/
class Step extends CommonDBChild
{
    public static $rightname = 'plugin_metademands';

    public static $itemtype = Metademand::class;
    public static $items_id = 'plugin_metademands_metademands_id';

    /**
     * Return the localized name of the current Type
     * Should be overloaded in each new class
     *
     * @param int $nb Number of items
     *
     * @return string
     **/
    public static function getTypeName($nb = 0)
    {
        return _n('Step-by-Step block', 'Step-by-Step blocks', $nb, 'metademands');
    }

    public static function canView(): bool
    {
        return Session::haveRight(self::$rightname, READ);
    }

    /**
     * @return bool
     */
    public static function canCreate(): bool
    {
        return Session::haveRightsOr(self::$rightname, [CREATE, UPDATE, DELETE]);
    }

    public static function canUpdate(): bool
    {
        return Session::haveRightsOr(self::$rightname, [CREATE, UPDATE, DELETE]);
    }

    public static function getIcon()
    {
        return "ti ti-device-ipad-pause";
    }

    public static function install(Migration $migration)
    {
        global $DB;

        $default_charset   = DBConnection::getDefaultCharset();
        $default_collation = DBConnection::getDefaultCollation();
        $default_key_sign  = DBConnection::getDefaultPrimaryKeySignOption();
        $table  = self::getTable();

        if (!$DB->tableExists($table)) {
            $query = "CREATE TABLE `$table` (
                        `id` int {$default_key_sign} NOT NULL auto_increment,
                        `plugin_metademands_metademands_id` int {$default_key_sign} NOT NULL           DEFAULT '0',
                        `block_id`                          int {$default_key_sign} NOT NULL           DEFAULT '0',
                        `groups_id`                         int {$default_key_sign} NOT NULL           DEFAULT '0',
                        `only_by_supervisor`                tinyint      NOT NULL           DEFAULT '0',
                        `reminder_delay`                    text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                        `message`                           text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                        PRIMARY KEY (`id`),
                        KEY `plugin_metademands_metademands_id` (`plugin_metademands_metademands_id`)
               ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC;";

            $DB->doQuery($query);
        }

        //version 3.3.0
        if (!isIndex($table, "plugin_metademands_metademands_id")) {
            $migration->addKey($table, "plugin_metademands_metademands_id");
        }
        $migration->migrationOneTable($table);

        //version 3.3.24
        if (!$DB->fieldExists($table, "only_by_supervisor")) {
            $migration->addField($table, "only_by_supervisor", "tinyint NOT NULL DEFAULT '0'");
            $migration->migrationOneTable($table);
        }
    }

    public static function uninstall()
    {
        global $DB;

        $DB->dropTable(self::getTable(), true);
    }

    /**
     * Get the standard massive actions which are forbidden
     *
     * @return array an array of massive actions
     **@since version 0.84
     *
     * This should be overloaded in Class
     *
     */
    public function getForbiddenStandardMassiveAction()
    {
        $forbidden = parent::getForbiddenStandardMassiveAction();
        $forbidden[] = 'update';
        return $forbidden;
    }

    /**
     * @param CommonGLPI $item
     * @param int $withtemplate
     *
     * @return array|string
     * @see CommonGLPI::getTabNameForItem()
     */
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        switch ($item->getType()) {
            case Metademand::getType():
                if ($item->fields['step_by_step_mode'] == 1) {
                    return self::createTabEntry(self::getTypeName(2));
                } else {
                    return false;
                }

                break;
        }
    }

    /**
     * @param $item            CommonGLPI object
     * @param $tabnum (default 1)
     * @param $withtemplate (default 0)
     **
     *
     * @return bool
     */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        switch ($item->getType()) {
            case Metademand::getType():
                self::showStepByBlock($item);
                break;
        }
        return true;
    }

    /**
     * The blocks of the current user (listStepBlock of the wizard), see getUserBlocks(): the
     * wizard and the server checks of the steps share the same answer.
     *
     * @param int|string $plugin_metademands_metademands_id
     *
     * @return list<int>
     */
    public static function defineStepblocks($plugin_metademands_metademands_id)
    {
        return self::getUserBlocks((int) $plugin_metademands_metademands_id, (int) Session::getLoginUserID());
    }

    /**
     * The blocks a user fills in a step by step meta-demand.
     *
     * - Without any step row, every block belongs to everybody: the ranks of its active fields.
     * - Otherwise the blocks having a step row for anybody (groups_id 0) or for one of the
     *   groups the user is a direct member of, as long as no row of the block reserves it to
     *   the supervisor (only_by_supervisor): the supervisor fills such a block as the holder
     *   of the request, not as a member of a group.
     *
     * A block configured for several groups belongs to the members of any of them: the former
     * list removed it from the member of one group as soon as another of its groups had two
     * blocks or more (it counted the removals per occurrence).
     *
     * @param int $metademands_id
     * @param int $users_id
     *
     * @return list<int> ranks, ascending
     */
    public static function getUserBlocks(int $metademands_id, int $users_id): array
    {
        if ($metademands_id <= 0) {
            return [];
        }

        $steps = (new self())->find(['plugin_metademands_metademands_id' => $metademands_id]);
        if (count($steps) === 0) {
            // A block of inactive fields only is not a step
            $ranks = array_column((new Field())->find([
                'plugin_metademands_metademands_id' => $metademands_id,
                'is_active'                         => 1,
            ]), 'rank');
            $blocks = array_values(array_unique(array_map('intval', $ranks)));
            sort($blocks);

            return $blocks;
        }

        $groups     = array_flip(self::getUserGroupIds($users_id));
        $mine       = [];
        $supervised = [];
        foreach ($steps as $step) {
            $block_id = (int) $step['block_id'];
            if ((int) $step['only_by_supervisor'] === 1) {
                $supervised[$block_id] = true;
                continue;
            }
            $groups_id = (int) $step['groups_id'];
            if ($groups_id === 0 || isset($groups[$groups_id])) {
                $mine[$block_id] = true;
            }
        }

        $blocks = array_keys(array_diff_key($mine, $supervised));
        sort($blocks);

        return $blocks;
    }

    /**
     * Whether a user may start a new request of a step by step meta-demand: its first block
     * (the first tab of rank > 0, see getTabBlocks(), the information of the form aside) is
     * open to anybody when no step row gives it a group, to the direct members of one of its
     * groups otherwise. The first block used to be read as the block 1, whatever the ranks.
     *
     * @param int $metademands_id
     * @param int $users_id
     *
     * @return bool
     */
    public static function canStart(int $metademands_id, int $users_id): bool
    {
        $fields = (new Field())->find([
            'plugin_metademands_metademands_id' => $metademands_id,
            'is_active'                         => 1,
        ]);
        // The lists of meta-demands ask it for each one: their options in one query
        FieldOption::preloadForFields(array_keys($fields));
        $first_block = null;
        foreach (self::getTabBlocks($fields)['tabs'] as $tab) {
            if ($tab > 0) {
                $first_block = $tab;
                break;
            }
        }
        if ($first_block === null) {
            return true;
        }

        $groups = array_values(array_unique(array_map('intval', array_column((new self())->find([
            'plugin_metademands_metademands_id' => $metademands_id,
            'block_id'                          => $first_block,
            'groups_id'                         => ['>', 0],
        ]), 'groups_id'))));
        if ($groups === []) {
            return true;
        }

        return array_intersect($groups, self::getUserGroupIds($users_id)) !== [];
    }

    /**
     * The blocks of a form as the wizard steps through them.
     *
     * - tabs: the ranks of its fields, ascending, the information of the form (rank 0)
     *   included, except the sub-blocks: the blocks an option opens inside the block of its
     *   field (hidden_block_same_block), rendered within that block (Wizard::constructForm()).
     * - hosts: each rank and the tab rendering it, itself for a tab; a sub-block, even nested
     *   in another sub-block, belongs to the first tab it is rendered in. A sub-block no tab
     *   leads to (opened by itself, or by a cycle of sub-blocks) is not rendered: no host.
     *
     * @param array<array-key, array<string, mixed>> $form the active fields, as
     *        Metademand::constructMetademands() builds $line['form'] (id and rank read)
     *
     * @return array{tabs: list<int>, hosts: array<int, int>}
     */
    public static function getTabBlocks(array $form): array
    {
        $ranks     = [];
        $opened_by = [];
        $subblocks = [];
        foreach ($form as $field) {
            if (!is_array($field) || !isset($field['id'], $field['rank'])) {
                continue;
            }
            $rank         = (int) $field['rank'];
            $ranks[$rank] = true;

            $options = FieldOption::getFromStaticCache((int) $field['id']);
            if ($options === false) {
                // Not preloaded: the options opening a sub-block only
                $options = (new FieldOption())->find([
                    'plugin_metademands_fields_id' => (int) $field['id'],
                    'hidden_block_same_block'      => 1,
                ]);
            }
            foreach ($options as $option) {
                $target = (int) ($option['hidden_block'] ?? 0);
                if ((int) ($option['hidden_block_same_block'] ?? 0) !== 1 || $target <= 0) {
                    continue;
                }
                $subblocks[$target]        = true;
                $opened_by[$rank][$target] = $target;
            }
        }
        ksort($ranks);

        $tabs  = [];
        $hosts = [];
        foreach (array_keys($ranks) as $rank) {
            if (!isset($subblocks[$rank])) {
                $tabs[]       = $rank;
                $hosts[$rank] = $rank;
            }
        }

        // The sub-blocks each tab renders, nested ones included: each rank is visited once
        // per tab, the walk ends even on a cycle
        foreach ($tabs as $tab) {
            $visited = [$tab => true];
            $pending = array_values($opened_by[$tab] ?? []);
            while (($subblock = array_shift($pending)) !== null) {
                if (isset($visited[$subblock])) {
                    continue;
                }
                $visited[$subblock] = true;
                if (isset($ranks[$subblock]) && !isset($hosts[$subblock])) {
                    $hosts[$subblock] = $tab;
                }
                foreach ($opened_by[$subblock] ?? [] as $next) {
                    $pending[] = $next;
                }
            }
        }
        ksort($hosts);

        return ['tabs' => $tabs, 'hosts' => $hosts];
    }

    /**
     * The route of a request through the tabs of its form, as the wizard steps through it, computed
     * on the server from what the actor may legitimately write only.
     *
     * - start: the first tab for a new request (the information of the form included); the tab
     *   rendering Stepform.block_id, or the first tab from it, for a request forwarded. Not valid
     *   when no tab fits.
     * - mine: the blocks of the actor (getUserBlocks()) and his start tab, which he fills as the
     *   holder of the request whatever his groups (the supervisor among others).
     * - The tabs before the start are locked: the values the previous actors stored for them count,
     *   those posted never do. The actor's values (Metademand::filterValuesForActor()) are read for
     *   his start tab, then for each tab of his he walks through.
     * - Walking forward, each tab after the start is judged with these values only
     *   (FieldOption::getBlockVisibility()): a hidden tab is skipped; a tab of somebody else is a
     *   target of the forwarding, the frontier where the walk stops when it is surely shown, an
     *   unknown target the walk goes on after when the server cannot tell; a tab of the actor is a
     *   target with the change_step_by_step_option setting only, his values for it are kept.
     *
     * The values posted for a tab of somebody else, or beyond the frontier, never count: a value
     * forged in a later block cannot hide the block of another group in between. The quantities of
     * a basket, posted outside field[], likewise: those stored for a basket of a locked tab (its value,
     * a quantity by reference), those posted for a basket of a tab the actor walks through only.
     *
     * @param int                                     $metademands_id
     * @param array<int|string, array<string, mixed>> $form     the active fields (Metademand::constructMetademands())
     * @param Stepform|null                           $stepform the step form the actor holds, null for a new request
     * @param array<int|string, mixed>                $stored   values of the step form (Stepform_Value::getStoredValues())
     * @param array<int|string, mixed>                $posted   values the actor posted by field id, "<id>-2" keys and
     *                                                          the category in the field of the category included
     * @param int                                     $users_id the actor
     * @param array<string, mixed>                    $context  quantities: those the actor posted, by basket field id
     *                                                          (see FieldOption::getBlockVisibility())
     *
     * @return array{valid: bool, start: int, tabs: list<int>, hosts: array<int, int>, mine: list<int>, walked: list<int>, targets: list<int>, frontier: int|null, unknown: list<int>, is_last: bool, locked_tabs: list<int>, values: array<int|string, mixed>, own_values: array<int|string, mixed>, visibility: array<int, bool|null>, visibility_at: array<int, array<int, bool|null>>}
     *         values: the locked values and the actor's ones; visibility: the blocks shown with all of them;
     *         visibility_at: by tab after the start, the blocks shown with the values of the tabs before it
     */
    public static function getRoute(
        int $metademands_id,
        array $form,
        ?Stepform $stepform,
        array $stored,
        array $posted,
        int $users_id,
        array $context = []
    ): array {
        $blocks = self::getTabBlocks($form);
        $route  = [
            'valid'         => false,
            'start'         => 0,
            'tabs'          => $blocks['tabs'],
            'hosts'         => $blocks['hosts'],
            'mine'          => [],
            'walked'        => [],
            'targets'       => [],
            'frontier'      => null,
            'unknown'       => [],
            'is_last'       => true,
            'locked_tabs'   => [],
            'values'        => [],
            'own_values'    => [],
            'visibility'    => [],
            'visibility_at' => [],
        ];

        $start = null;
        if ($stepform === null) {
            $start = $route['tabs'][0] ?? null;
        } else {
            // The tab rendering the block it was sent at, otherwise the first tab from it
            $block_id = (int) ($stepform->fields['block_id'] ?? 0);
            $start    = $route['hosts'][$block_id] ?? null;
            if ($start === null) {
                foreach ($route['tabs'] as $tab) {
                    if ($tab >= $block_id) {
                        $start = $tab;
                        break;
                    }
                }
            }
        }
        if ($start === null) {
            return $route;
        }

        $fields_by_tab = [];
        foreach ($form as $key => $field) {
            if (is_array($field) && isset($field['rank'], $route['hosts'][(int) $field['rank']])) {
                $fields_by_tab[$route['hosts'][(int) $field['rank']]][(int) ($field['id'] ?? $key)] = $field;
            }
        }

        $mine = self::getUserBlocks($metademands_id, $users_id);
        $mine[] = $start;
        $mine = array_values(array_unique($mine));
        sort($mine);
        $configstep = Configstep::getRow($metademands_id);
        $change     = (int) ($configstep['change_step_by_step_option'] ?? 0) === 1;

        // The locked tabs: what the previous actors stored
        $values            = [];
        $baskets           = self::getQuantityBaskets($form);
        $posted_quantities = is_array($context['quantities'] ?? null) ? $context['quantities'] : null;
        $quantities        = [];
        foreach ($route['tabs'] as $tab) {
            if ($tab >= $start) {
                break;
            }
            $route['locked_tabs'][] = $tab;
            foreach (array_keys($fields_by_tab[$tab] ?? []) as $fields_id) {
                foreach ([$fields_id, $fields_id . '-2'] as $key) {
                    if (array_key_exists($key, $stored)) {
                        $values[$key] = $stored[$key];
                    }
                }
                // A basket stores its quantities as its value
                if (isset($baskets[$fields_id]) && array_key_exists($fields_id, $stored)) {
                    $quantities[$fields_id] = is_array($stored[$fields_id]) ? $stored[$fields_id] : [];
                }
            }
        }

        $own        = self::getActorTabValues($fields_by_tab[$start] ?? [], $posted, $values);
        $values     = $own + $values;
        $quantities = self::getActorTabQuantities($fields_by_tab[$start] ?? [], $baskets, $posted_quantities) + $quantities;
        $walked     = [$start];

        // The quantities the server judges with replace those of the caller
        $visibility_context = ['quantities' => $quantities, 'triggers' => FieldOption::getBlockTriggers($form)] + $context;
        $visibility         = null;
        foreach ($route['tabs'] as $tab) {
            if ($tab <= $start) {
                continue;
            }
            // Judged with the values of the tabs before it only
            $visibility ??= FieldOption::getBlockVisibility($form, $values, $route['hosts'], $visibility_context);
            $route['visibility_at'][$tab] = $visibility;
            $state = array_key_exists($tab, $visibility) ? $visibility[$tab] : true;
            if ($state === false) {
                continue;
            }
            if (!in_array($tab, $mine, true)) {
                $route['targets'][] = $tab;
                if ($state === true) {
                    $route['frontier'] = $tab;
                    break;
                }
                $route['unknown'][] = $tab;
                continue;
            }
            if ($change) {
                $route['targets'][] = $tab;
            }
            $tab_values = self::getActorTabValues($fields_by_tab[$tab] ?? [], $posted, $values);
            $own        = $tab_values + $own;
            $values     = $tab_values + $values;
            $walked[]   = $tab;
            $visibility = null;
            $visibility_context['quantities'] = self::getActorTabQuantities($fields_by_tab[$tab] ?? [], $baskets, $posted_quantities)
                + $visibility_context['quantities'];
        }

        $route['valid']      = true;
        $route['start']      = $start;
        $route['mine']       = $mine;
        $route['walked']     = $walked;
        $route['is_last']    = $route['frontier'] === null;
        $route['values']     = $values;
        $route['own_values'] = $own;
        $route['visibility'] = $visibility ?? FieldOption::getBlockVisibility($form, $values, $route['hosts'], $visibility_context);

        return $route;
    }

    /**
     * The values an actor posted for the fields of one of his tabs, as they are offered to him
     * (Metademand::filterValuesForActor()): the fields of the other tabs are not his.
     *
     * @param array<int, array<string, mixed>> $tab_fields the fields of the tab, by id
     * @param array<int|string, mixed>         $posted
     * @param array<int|string, mixed>         $context    the values kept so far (linked fields)
     *
     * @return array<int|string, mixed>
     */
    private static function getActorTabValues(array $tab_fields, array $posted, array $context): array
    {
        if ($tab_fields === []) {
            return [];
        }

        $values = [];
        foreach (array_keys($tab_fields) as $fields_id) {
            foreach ([$fields_id, $fields_id . '-2'] as $key) {
                if (array_key_exists($key, $posted)) {
                    $values[$key] = $posted[$key];
                }
            }
        }

        return Metademand::filterValuesForActor($tab_fields, $values, $context);
    }

    /**
     * The quantities an actor posted for the baskets of one of his tabs: those of another basket are
     * not his. None at all when the caller was told none, the server cannot tell them then.
     *
     * @param array<int, array<string, mixed>> $tab_fields the fields of the tab, by id
     * @param array<int, int>                  $baskets    the baskets asking for quantities (getQuantityBaskets())
     * @param array<int|string, mixed>|null    $posted     the quantities posted, by basket field id
     *
     * @return array<int, mixed>
     */
    private static function getActorTabQuantities(array $tab_fields, array $baskets, ?array $posted): array
    {
        if ($posted === null) {
            return [];
        }

        $quantities = [];
        foreach (array_keys($tab_fields) as $fields_id) {
            if (isset($baskets[$fields_id])) {
                $quantities[$fields_id] = is_array($posted[$fields_id] ?? null) ? $posted[$fields_id] : [];
            }
        }

        return $quantities;
    }

    /**
     * The basket fields of a form asking for quantities ("With quantity"): the quantities travel outside
     * field[] (quantity[<id>][<reference>]), the references with a quantity only in it.
     *
     * @param array<int|string, array<string, mixed>> $form the active fields (Metademand::constructMetademands())
     *
     * @return array<int, int> the rank of each, by field id
     */
    private static function getQuantityBaskets(array $form): array
    {
        $baskets = [];
        foreach ($form as $key => $field) {
            if (!is_array($field) || ($field['type'] ?? '') !== 'basket' || !isset($field['rank'])) {
                continue;
            }
            $object         = new Field();
            $object->fields = $field;
            $config         = Basket::getBlockTriggerConfig(array_merge($field, Field::getAllParamsFromField($object)));
            if (($config['mode'] ?? '') === 'quantity') {
                $baskets[(int) ($field['id'] ?? $key)] = (int) $field['rank'];
            }
        }

        return $baskets;
    }

    /**
     * The quantities posted for a basket as its value is stored: the references with a quantity above
     * zero, and their quantity.
     *
     * @param mixed $quantities quantity[<id>] as posted
     *
     * @return array<int, string>
     */
    private static function getPositiveQuantities(mixed $quantities): array
    {
        $positive = [];
        foreach (is_array($quantities) ? $quantities : [] as $reference => $quantity) {
            if ((int) $reference > 0 && is_numeric($quantity) && (float) $quantity > 0) {
                $positive[(int) $reference] = (string) $quantity;
            }
        }

        return $positive;
    }

    /**
     * The blocks the actor writes when he forwards the request at a target (getRoute()), or when he
     * creates it (null): the tabs he walked through before it, with the sub-blocks they render,
     * except the blocks hidden with the values of the tabs before the target.
     *
     * @param array<string, mixed> $route  see getRoute()
     * @param int|null             $target the tab the request is forwarded at, null to create it
     *
     * @return list<int> ranks, ascending
     */
    public static function getEditableBlocks(array $route, ?int $target): array
    {
        $visibility = self::getRouteVisibility($route, $target);
        $tabs       = [];
        foreach ($route['walked'] ?? [] as $tab) {
            if ($target === null || $tab < $target) {
                $tabs[(int) $tab] = true;
            }
        }

        $editable = [];
        foreach ($route['hosts'] ?? [] as $rank => $host) {
            if (isset($tabs[$host]) && ($visibility[$rank] ?? true) !== false) {
                $editable[] = (int) $rank;
            }
        }
        sort($editable);

        return $editable;
    }

    /**
     * The blocks shown when the request is forwarded at a target, or created (null).
     *
     * @param array<string, mixed> $route see getRoute()
     *
     * @return array<int, bool|null>
     */
    private static function getRouteVisibility(array $route, ?int $target): array
    {
        if ($target !== null && isset($route['visibility_at'][$target])) {
            return $route['visibility_at'][$target];
        }

        return $route['visibility'] ?? [];
    }

    /**
     * What a forwarding at a target (or the creation, null) writes:
     *
     * - fields: the fields the actor fills, those of his editable blocks (getEditableBlocks());
     * - values: the values the previous actors stored for the locked blocks still shown (an upload,
     *   stored as its name only, aside), and the actor's ones for his fields, "<id>-2" keys included;
     * - purge: the fields of the tabs from the start, whose stored rows are replaced (the step forms
     *   stored the whole form at each forwarding before);
     * - locked_fields: the fields of the tabs before the start.
     *
     * @param array<string, mixed>                    $route  see getRoute()
     * @param array<int|string, array<string, mixed>> $form   the active fields (Metademand::constructMetademands())
     * @param int|null                                $target the tab the request is forwarded at, null to create it
     *
     * @return array{values: array<int|string, mixed>, fields: list<int>, purge: list<int>, locked_fields: list<int>}
     */
    public static function getSubmittedStepValues(array $route, array $form, ?int $target): array
    {
        $editable   = array_flip(self::getEditableBlocks($route, $target));
        $visibility = self::getRouteVisibility($route, $target);
        $start      = (int) ($route['start'] ?? 0);
        $locked     = $route['values'] ?? [];
        $own        = $route['own_values'] ?? [];

        $submitted = ['values' => [], 'fields' => [], 'purge' => [], 'locked_fields' => []];
        foreach ($form as $key => $field) {
            if (!is_array($field) || !isset($field['rank'])) {
                continue;
            }
            $fields_id = (int) ($field['id'] ?? $key);
            $rank      = (int) $field['rank'];
            $host      = $route['hosts'][$rank] ?? null;

            if ($host !== null && $host < $start) {
                $submitted['locked_fields'][] = $fields_id;
                if (($visibility[$rank] ?? true) === false || ($field['type'] ?? '') === 'upload') {
                    continue;
                }
                foreach ([$fields_id, $fields_id . '-2'] as $value_key) {
                    if (array_key_exists($value_key, $locked)) {
                        $submitted['values'][$value_key] = $locked[$value_key];
                    }
                }
                continue;
            }

            $submitted['purge'][] = $fields_id;
            if (!isset($editable[$rank])) {
                continue;
            }
            $submitted['fields'][] = $fields_id;
            foreach ([$fields_id, $fields_id . '-2'] as $value_key) {
                if (array_key_exists($value_key, $own)) {
                    $submitted['values'][$value_key] = $own[$value_key];
                }
            }
        }

        return $submitted;
    }

    /**
     * Who a request forwarded at a block goes to.
     *
     * - With the supervisor validation: the supervisor of the current user, as the "next recipient"
     *   modal offers him only; the group posted is left aside. Another user staged is refused, as
     *   none without a supervisor (a message, then null).
     * - Otherwise the group posted, one of those the modal offers for the block
     *   (getNextGroupsForBlock()), or else the first group a step row gives the block: none is a
     *   setup problem (a message, then null), no step form is sent to nobody. A user is kept with
     *   the link_user_block setting only, a member of the group; none otherwise (0, written as such).
     *
     * @param int $metademands_id
     * @param int $block_id         the block the request is forwarded at
     * @param int $posted_groups_id the group chosen in the modal, 0 for none
     * @param int $staged_users_id  the user chosen in the modal, 0 for none
     *
     * @return array{groups_id_dest: int, users_id_dest: int}|null null when it goes to nobody
     */
    public static function getNextDestination(
        int $metademands_id,
        int $block_id,
        int $posted_groups_id,
        int $staged_users_id
    ): ?array {
        $configstep = Configstep::getRow($metademands_id) ?? [];

        if ((int) ($configstep['supervisor_validation'] ?? 0) === 1) {
            $user          = new User();
            $supervisor_id = $user->getFromDB((int) Session::getLoginUserID())
                ? (int) $user->fields['users_id_supervisor']
                : 0;
            if ($staged_users_id > 0 && $staged_users_id !== $supervisor_id) {
                throw new AccessDeniedHttpException('You are not allowed to forward this step form to this user.');
            }
            if ($supervisor_id <= 0) {
                Session::addMessageAfterRedirect(
                    __("You haven't defined supervisor, you cannot continue this request", 'metademands'),
                    false,
                    ERROR,
                );
                return null;
            }

            return ['groups_id_dest' => 0, 'users_id_dest' => $supervisor_id];
        }

        if ($posted_groups_id > 0) {
            if (!isset(self::getNextGroupsForBlock($metademands_id, $block_id)[$posted_groups_id])) {
                throw new AccessDeniedHttpException('You are not allowed to forward this step form to this group.');
            }
            $groups_id = $posted_groups_id;
        } else {
            $groups_id = 0;
            foreach ((new self())->find([
                'plugin_metademands_metademands_id' => $metademands_id,
                'block_id'                          => $block_id,
                'groups_id'                         => ['>', 0],
            ], ['id ASC'], 1) as $step) {
                $groups_id = (int) $step['groups_id'];
            }
            if ($groups_id <= 0) {
                Session::addMessageAfterRedirect(
                    __('There is a problem with the setup', 'metademands'),
                    false,
                    ERROR,
                );
                return null;
            }
        }

        $users_id = 0;
        if ($staged_users_id > 0 && (int) ($configstep['link_user_block'] ?? 0) === 1) {
            if (!self::isAllowedNextUser($staged_users_id, $groups_id, $metademands_id)) {
                throw new AccessDeniedHttpException('You are not allowed to forward this step form to this user.');
            }
            $users_id = $staged_users_id;
        }

        return ['groups_id_dest' => $groups_id, 'users_id_dest' => $users_id];
    }

    /**
     * The groups a user is a direct member of, as the steps read them.
     *
     * @param int $users_id
     *
     * @return list<int>
     */
    private static function getUserGroupIds(int $users_id): array
    {
        if ($users_id <= 0) {
            return [];
        }

        return array_values(array_unique(array_map(
            'intval',
            array_column((new Group_User())->find(['users_id' => $users_id]), 'groups_id'),
        )));
    }

    /**
     * @param $plugin_metademands_metademands_id
     * @param $block_id
     *
     * @return false|mixed
     */
    public static function getGroupForNextBlock($plugin_metademands_metademands_id, $block_id)
    {
        $self = new self();
        $condition = [
            'block_id' => $block_id,
            'plugin_metademands_metademands_id' => $plugin_metademands_metademands_id,
        ];

        $steps = $self->find($condition);
        if (count($steps) > 0) {
            foreach ($steps as $step) {
                if (isset($step['groups_id'])) {
                    return $step['groups_id'];
                }
            }
        }
        return false;
    }

    /**
     * @param $plugin_metademands_metademands_id
     * @param $block_id
     *
     * @return false|mixed
     */
    public static function getMsgForNextBlock($plugin_metademands_metademands_id, $block_id)
    {
        global $DB;

        $rank = 0;
        $ranks = $DB->request([
            'SELECT' => ['MAX' => 'rank AS maxblock'],
            'FROM' => 'glpi_plugin_metademands_fields',
            // Last block shown: inactive fields left out
            'WHERE' => ['plugin_metademands_metademands_id' => $plugin_metademands_metademands_id, 'is_active' => 1],
        ]);

        foreach ($ranks as $data) {
            $rank = $data['maxblock'];
        }

        $self = new self();
        $condition = [
            'block_id' => $block_id,
            'NOT' => ['block_id' => $rank],
            'plugin_metademands_metademands_id' => $plugin_metademands_metademands_id,
        ];

        $steps = $self->find($condition);
        if (count($steps) > 0) {
            foreach ($steps as $step) {
                if (isset($step['message'])) {
                    return $step['message'];
                }
            }
        }
        return false;
    }

    /**
     * Display all translated field for a dropdown
     *
     * @param $item a Dropdown item
     *
     * @return bool
     **/
    public static function showStepByBlock($item)
    {
        global $DB, $CFG_GLPI;

        $rand = mt_rand();
        $canedit = $item->can($item->getID(), UPDATE);

        $viewstep_div_id = "viewstepbybloc" . $item->getID() . $rand;
        // Loads the visibility editor of a step into the container above the list,
        // through public/scripts/metademands_reload.js (id -1: a new visibility).
        $editor_reload = static fn(int $id): array => [[
            'target' => $viewstep_div_id,
            'url'    => $CFG_GLPI["root_doc"] . "/ajax/viewsubitem.php",
            'params' => [
                'type' => __CLASS__,
                'parenttype' => get_class($item),
                $item->getForeignKeyField() => $item->getID(),
                'id' => $id,
            ],
        ]];
        $iterator = $DB->request([
            'FROM' => getTableForItemType(__CLASS__),
            'WHERE' => [
                'plugin_metademands_metademands_id' => $item->getID(),
            ],
            'ORDER' => [
                'block_id ASC',
            ],
        ]);

        $field = new Field();
        // Not the block of the information of the form, which has nothing to fill
        $fields = $field->find([
            'plugin_metademands_metademands_id' => $item->getID(),
            'NOT'                               => ['type' => 'forminformation'],
        ]);
        $blocks = [];
        $self = new self();
        foreach ($fields as $f) {
            $steps = $self->find([
                'plugin_metademands_metademands_id' => $item->getID(),
                'block_id' => intval($f['rank']),
            ]);

            foreach ($steps as $step) {
                if (!isset($blocks[$f['rank']])
                    && (!$self->getFromDBByCrit([
                        'plugin_metademands_metademands_id' => $item->getID(),
                        'block_id' => intval($f['rank']),
                        'id' => $step['id'],
                    ]))) {
                    $blocks[intval($f['rank'])] = sprintf(__("Block %s", 'metademands'), $f["rank"]);
                }
            }
        }
        ksort($blocks);
        $warning_blocks = count($blocks) > 0;

        $fields = new Field();
        $cond['plugin_metademands_metademands_id'] = $item->getID();
        $cond['NOT'] = ['type' => 'forminformation'];
        $dataf = $fields->find(
            $cond,
            ['rank', 'order'],
        );
        $databyblocks = [];
        $blocks = [];
        $subblocks = [];
        foreach ($dataf as $id => $value) {
            $databyblocks[$value['rank']][] = $dataf[$id];
        }

        foreach ($databyblocks as $blockid => $blockfields) {
            $i = 0;
            foreach ($blockfields as $value) {
                if ($value['type'] == 'title-block' && $value['rank'] == $blockid) {
                    $i++;
                    if ($i > 0) {
                        $name = $value['name'];
                        $blocks[$blockid] = $name;
                    }
                }
                if ($i == 0) {
                    $title = __('Block', 'metademands') . " " . $value['rank'];
                    $blocks[$blockid] = $title;
                }

                $fieldopt = new FieldOption();
                if ($opts = $fieldopt->find(
                    [
                        "plugin_metademands_fields_id" => $value['id'],
                        "hidden_block_same_block" => 1,
                    ],
                )) {
                    foreach ($opts as $opt) {
                        $subblocks[] = $opt['hidden_block'];
                    }
                }
            }
        }
        $all_blocks = [];
        if (count($iterator)) {
            foreach ($iterator as $data) {
                $all_blocks[$data['block_id']][] = $data;
            }
        }


        $configStep = new Configstep();
        $configStep->getFromDBByCrit([
            'plugin_metademands_metademands_id' => $item->getID(),
        ]);
        $added = [];
        $cards = [];
        if (count($all_blocks)) {
            $multiple_blocks = [];
            $already_see = [];

            foreach ($all_blocks as $blockid => $blockdata) {

                if (count($blockdata) > 1) {
                    foreach ($blockdata as $blockdataid => $multipleblockdata) {
                        $multiple_blocks[$multipleblockdata['block_id']][] = $multipleblockdata['groups_id'];
                    }
                }

                foreach ($blockdata as $data) {

                    if (in_array($blockid, $already_see)) {
                        continue;
                    }
                    $added[] = $blockid;


                    if (in_array($blockid, $subblocks)) {
                        $block_type_label = __("Sub Block", 'metademands');
                    } else {
                        $block_type_label = __("Block", 'metademands');
                    }

                    if (isset($blocks[$data['block_id']])) {
                        $block_label = $blocks[$data['block_id']];
                    } else {
                        $block_label = $data['block_id'];
                    }

                    // Visibility of the block: the groups it is restricted to, its
                    // supervisor, or everybody. The legacy code built this fragment with
                    // echo, and gated the multiple-groups branch on count($multiple_blocks)
                    // instead of on the block being in it: a block restricted to a single
                    // group showed no visibility at all as soon as another block of the
                    // same metademand was restricted to several.
                    $visibility = ['mode' => 'all', 'groups' => [], 'message' => ''];
                    if ($data['only_by_supervisor'] != 0 || $data['groups_id'] != 0) {
                        $visibility['mode'] = 'none';
                        if (isset($configStep->fields['supervisor_validation'])
                            && $configStep->fields['supervisor_validation'] == 0) {
                            if (isset($multiple_blocks[$data['block_id']])) {
                                foreach ($multiple_blocks[$data['block_id']] as $gdata) {
                                    $visibility['groups'][] = \Dropdown::getDropdownName(
                                        \Group::getTable(),
                                        $gdata,
                                    );
                                    $already_see[] = $data['block_id'];
                                }
                            } elseif ($data['groups_id'] != 0) {
                                $visibility['groups'][] = \Dropdown::getDropdownName(
                                    \Group::getTable(),
                                    $data['groups_id'],
                                );
                            }
                            if (count($visibility['groups']) > 0) {
                                $visibility['mode'] = 'groups';
                            }
                        } elseif ($data['only_by_supervisor'] != 0) {
                            $visibility['mode'] = 'supervisor';
                        }
                    }

                    if (!empty($data['message'])) {
                        $visibility['message'] = RichText::getTextFromHtml($data['message']);
                    }

                    // The request of Html::showSimpleForm(), without its inline onclick that
                    // the CSP blocks: the template gives it to the delegated listener of
                    // public/scripts/csp_handlers.js, which posts it with submitGetLink(); the
                    // CSRF token is the one Html::getSimpleForm() added
                    $delete_form = [
                        'url'    => PLUGIN_METADEMANDS_WEBDIR . "/front/step.form.php",
                        'fields' => [
                            'delete'            => 'delete',
                            'id'                => (int) $data['id'],
                            '_glpi_csrf_token'  => Session::getNewCSRFToken(),
                            '_glpi_simple_form' => 1,
                        ],
                    ];

                    $cards[] = [
                        'edit_reload'      => $canedit ? $editor_reload((int) $data['id']) : [],
                        'block_type_label' => $block_type_label,
                        'block_label'       => $block_label,
                        'visibility'       => $visibility,
                        'delete_form'      => $delete_form,
                    ];
                }
            }
        }

        $ko = 0;
        foreach ($blocks as $k => $block) {
            if (!in_array($k, $added)) {
                $ko++;
            }
        }
        $setup_problem = count($blocks) > 0 && count($added) > 0 && $ko > 0;

        TemplateRenderer::getInstance()->display('@metademands/forms/step_by_block.html.twig', [
            'canedit'         => $canedit,
            'viewstep_div_id' => $viewstep_div_id,
            'add_reload'      => $canedit ? $editor_reload(-1) : [],
            'warning_blocks'  => $warning_blocks,
            'has_blocks'      => count($all_blocks) > 0,
            'cards'           => $cards,
            'setup_problem'   => $setup_problem,
        ]);

        return true;
    }

    /**
     * Display translation form
     *
     * @param int $ID field (default -1)
     * @param     $options   array
     *
     * @return bool
     */
    public function showForm($ID = -1, $options = [])
    {
        if (isset($options['parent']) && !empty($options['parent'])) {
            $item = $options['parent'];
        }
        if ($ID > 0) {
            $this->check($ID, UPDATE);
            // The meta-demand of the step, not the posted parent (ajax/viewsubitem.php loads it
            // unchecked): the form lists its blocks and the names of its groups
            $item = new Metademand();
            if (!$item->getFromDB((int) $this->fields['plugin_metademands_metademands_id'])) {
                return false;
            }
        } else {
            // Opened without its meta-demand (front/step.form.php)
            if (!isset($item) || !$item instanceof Metademand) {
                return false;
            }
            $options['itemtype'] = get_class($item);
            $options['items_id'] = $item->getID();
            $options['plugin_metademands_metademands_id'] = $options['items_id'];

            // Create item
            $this->check(-1, CREATE, $options);
        }

        $configStep = new Configstep();
        $configStep->getFromDBByCrit([
            'plugin_metademands_metademands_id' => $item->getID(),
        ]);

        $field  = new Field();
        // Not the block of the information of the form, which has nothing to fill
        $fields = $field->find([
            'plugin_metademands_metademands_id' => $item->getID(),
            'NOT'                               => ['type' => 'forminformation'],
        ]);
        $blocks = [];
        $self   = new self();

        if (isset($configStep->fields['multiple_link_groups_blocks'])
            && $configStep->fields['multiple_link_groups_blocks'] == 1) {
            foreach ($fields as $f) {
                $blocks[intval($f['rank'])] = sprintf(__("Block %s", 'metademands'), $f['rank']);
            }
        } else {
            foreach ($fields as $f) {
                if (!isset($blocks[$f['rank']])
                    && (!$self->getFromDBByCrit([
                        'plugin_metademands_metademands_id' => $item->getID(),
                        'block_id' => intval($f['rank']),
                    ])
                        || $self->getFromDBByCrit([
                            'plugin_metademands_metademands_id' => $item->getID(),
                            'block_id' => intval($f['rank']),
                            'id' => $ID,
                        ]))) {
                    $blocks[intval($f['rank'])] = sprintf(__("Block %s", 'metademands'), $f['rank']);
                }
            }
        }
        ksort($blocks);

        // A saved step targets one block, a new one may target several
        if ($this->fields['block_id']) {
            $block_options = [
                'value'  => $this->fields['block_id'],
                'width'  => '100%',
                'entity' => $_SESSION['glpiactiveentities'],
            ];
        } else {
            $block_options = [
                'values'   => [$this->fields['block_id']],
                'width'    => '100%',
                'multiple' => true,
                'entity'   => $_SESSION['glpiactiveentities'],
            ];
        }

        $supervisor_validation = isset($configStep->fields['supervisor_validation'])
            ? (int) $configStep->fields['supervisor_validation']
            : null;

        $groups = [];
        if ($supervisor_validation === 0) {
            $meta_group  = new Group();
            $meta_groups = $meta_group->find(['plugin_metademands_metademands_id' => $item->getID()]);
            foreach ($meta_groups as $group) {
                $gr = new \Group();
                $gr->getFromDB($group['groups_id']);
                $groups[$group['groups_id']] = $gr->getFriendlyName();
            }
        }

        TemplateRenderer::getInstance()->display('@metademands/step_form.html.twig', [
            'action'                   => PLUGIN_METADEMANDS_WEBDIR . '/front/step.form.php',
            'metademand_id'            => $item->getID(),
            'step_id'                  => $this->fields['id'] ?? 0,
            'is_new'                   => $ID <= 0,
            'blocks'                   => $blocks,
            'block_options'            => $block_options,
            'supervisor_validation'    => $supervisor_validation,
            'groups'                   => $groups,
            'groups_id'                => $this->fields['groups_id'],
            'active_entities'          => $_SESSION['glpiactiveentities'],
            'only_by_supervisor'       => $this->fields['only_by_supervisor'],
            'message'                  => $this->fields['message'] ?? '',
        ]);

        return true;
    }

    /**
     * Whether the current user may start a new request of the meta-demand, as far as its
     * steps are concerned: canStart() in step by step mode, no restriction otherwise.
     *
     * @param int|string $metademands_id
     *
     * @return bool
     */
    public static function isUserHaveRight($metademands_id)
    {
        $metademand = new Metademand();
        if (!$metademand->getFromDB((int) $metademands_id)
            || (int) $metademand->fields['step_by_step_mode'] !== 1) {
            return true;
        }

        return self::canStart((int) $metademands_id, (int) Session::getLoginUserID());
    }

    /**
     * @param $metademands_id
     * @param $block_id
     * @param $user_id
     *
     *
     * @return bool
     */
    public static function canSeeBlock($metademand_id, $block_id)
    {
        $return = false;
        $user_id = Session::getLoginUserID();
        $metademandStep = new self();
        $steps = $metademandStep->find(
            [
                'plugin_metademands_metademands_id' => $metademand_id,
                'block_id' => $block_id,
            ],
        );
        $groups_id = [];
        foreach ($steps as $step) {
            $groups_id[] = $step['groups_id'];
        }
        $groupsUser = Group_User::getUserGroups($user_id);
        foreach ($groupsUser as $gu) {
            if (in_array($gu['id'], $groups_id)) {
                $return = true;
            }
        }

        $steps = $metademandStep->find(
            [
                'plugin_metademands_metademands_id' => $metademand_id,
                'only_by_supervisor' => 1,
            ],
        );
        if (count($steps) > 0) {
            $return = true;
        }

        if (!$return && count($groups_id) > 0 && ($groups_id[0] === 0 || $groups_id[0] === '0')) {
            $return = true;
        }

        return $return;
    }

    public static function checkSupervisorForUser($metademand_id)
    {
        $metademandStep = new self();
        $steps = $metademandStep->find(
            [
                'plugin_metademands_metademands_id' => $metademand_id,
                'only_by_supervisor' => 1,
            ],
        );
        if (isset($_SESSION['plugin_metademands'][$metademand_id]['plugin_metademands_stepforms_id'])
            && $_SESSION['plugin_metademands'][$metademand_id]['plugin_metademands_stepforms_id'] > 0) {
            $stepform = new Stepform();
            $stepforms = $stepform->find([
                'plugin_metademands_metademands_id' => $metademand_id,
                'users_id_dest' => Session::getLoginUserID(),
                'id' => $_SESSION['plugin_metademands'][$metademand_id]['plugin_metademands_stepforms_id'],
            ]);

            $msg = self::getMsgForNextBlock(
                $metademand_id,
                $_SESSION['plugin_metademands'][$metademand_id]['block_id'],
            );
            if ($msg) {
                // Same plain-text step message as ajax/getNextMessage.php: the template escapes
                // it, otherwise this parallel path stays exploitable.
                TemplateRenderer::getInstance()->display('@metademands/wizard/step_supervisor.html.twig', [
                    'step_message' => (string) $msg,
                ]);
            }

            if (count($stepforms) > 0) {
                return true;
            }
        }

        if (count($steps) > 0) {
            $users_id_supervisor = 0;
            $user = new User();
            if ($user->getFromDB(Session::getLoginUserID())) {
                $users_id_supervisor = $user->fields['users_id_supervisor'];
            }

            // getUserName() returns the raw realname/firstname columns in GLPI 11; the template
            // escapes them. An empty supervisor is a blocking condition, not a warning.
            TemplateRenderer::getInstance()->display('@metademands/wizard/step_supervisor.html.twig', [
                'has_supervisor'  => (bool) $users_id_supervisor,
                'supervisor_name' => $users_id_supervisor ? getUserName($users_id_supervisor) : '',
            ]);

            if (!$users_id_supervisor) {
                return false;
            }
        }
        return true;
    }

    public function prepareInputForAdd($input)
    {
        $steps = new Step();
        $condition = [
            'block_id' => $input['block_id'],
            'groups_id' => $input['groups_id'],
            'plugin_metademands_metademands_id' => $input['plugin_metademands_metademands_id'],
        ];
        $result = $steps->getFromDBByCrit($condition);
        if ($result) {
            Session::addMessageAfterRedirect(
                __('This group is already assigned to this block', 'metademands'),
                false,
                ERROR,
            );
            $input = [];
        }
        return $input;
    }

    /**
     * Keys of the wizard payload the step flow actually reads back from the session
     * (see showModalForm() and nextUser(), getForwarding()). Anything else posted to
     * ajax/showStep.php is dropped instead of being stored as-is.
     *
     * @var string[]
     */
    private const STEP_SESSION_KEYS = [
        'metademands_id',
        'form_metademands_id',
        'plugin_metademands_stepforms_id',
        'tickets_id',
        'resources_id',
        'resources_step',
        'block_id',
        'form_name',
        '_users_id_requester',
        'create_metademands',
        'step',
        'action',
        'update_stepform',
        'users_id_dest',
        'groups_id_dest',
        'field',
        // Posted outside field[]: the category of a category field, the quantities of a basket,
        // both reading the blocks they show
        'field_plugin_servicecatalog_itilcategories_id',
        'quantity',
    ];

    /**
     * Days before the reminder of a step form waiting for its next actor
     */
    private const STEPFORM_REMINDER_DAYS = 7;

    /**
     * display the next group modal
     *
     * The modal opens for a block the request may be forwarded at only, as nextUser() will judge
     * it from the same values (getForwarding()): its holder, or the requester of a new request,
     * forwarding it at the next block of somebody else. Otherwise the setup alert, nothing staged.
     *
     * @return string
     *
     * @throws AccessDeniedHttpException
     */
    public static function showStep()
    {
        global $CFG_GLPI;
        $config = new Config();

        $user_id = Session::getLoginUserID();

        $block_id = (int) ($_POST['block_id'] ?? 0);
        $route    = $block_id > 0 ? self::getForwarding($_POST, [], (int) $user_id)['route'] : null;
        if ($route !== null && $route['valid'] && in_array($block_id, $route['targets'], true)) {
            // A session key of its own: under plugin_metademands, the slot of the user id was
            // also the slot of the meta-demand of that id, whose submission read the staged
            // step form id back
            $_SESSION['plugin_metademands_step'][$user_id] = array_intersect_key(
                $_POST,
                array_flip(self::STEP_SESSION_KEYS),
            );
            $_SESSION['plugin_metademands_step'][$user_id]['block_id'] = $block_id;

            $url = PLUGIN_METADEMANDS_WEBDIR . '/front/nextGroup.form.php?block_id=' . $block_id;
            $return = Ajax::createIframeModalWindow(
                'modalgroup',
                $url,
                [
                    'title' => __('Next recipient', 'metademands'),
                    'display' => false,
                    'reloadonclose' => !$config->fields['redirect_to_ticket_list_when_change_user_step_by_step'],
                    'autoopen' => true,
                    'width' => 400,
                    'height' => 400,
                ],
            );

            if ($config->fields['redirect_to_ticket_list_when_change_user_step_by_step']) {
                // PLUGIN_METADEMANDS_WEBDIR already starts with root_doc: the legacy
                // code prefixed it a second time and redirected to a 404 on any
                // instance not served from the web root.
                if (Plugin::isPluginActive('servicecatalog')
                    && Session::haveRight("plugin_servicecatalog", READ)) {
                    $redirect_url = PLUGIN_METADEMANDS_WEBDIR . "/front/stepform.php";
                } else {
                    $redirect_url = $CFG_GLPI['root_doc'] . '/front/ticket.php';
                }

                $return .= TemplateRenderer::getInstance()->render(
                    '@metademands/forms/step_modal_redirect.html.twig',
                    [
                        'modal_id'     => 'modalgroup',
                        'redirect_url' => $redirect_url,
                    ],
                );
            }
        } else {
            $return = TemplateRenderer::getInstance()->render('@metademands/alert.html.twig', [
                'level'   => 'danger',
                'message' => __('There is a problem with the setup', 'metademands'),
            ]);
        }

        return $return;
    }

    /**
     * Create and display the form inside next group modal
     *
     * @return string
     */
    public static function showModalForm()
    {
        $conf = new Configstep();
        $step = new Step();
        $groupUser = new Group_User();
        $user_id = Session::getLoginUserID();

        $nextGroups = [];
        //        $rand = mt_rand();
        if (isset($_SESSION['plugin_metademands_step'][$user_id])) {
            $meta_id = $_SESSION['plugin_metademands_step'][$user_id]['metademands_id'];
            $conf->getFromDBByCrit(['plugin_metademands_metademands_id' => $meta_id]);
        }
        $block_id = 0;
        if (isset($_GET['block_id']) && !empty($_GET['block_id'])) {
            $block_id = $_GET['block_id'];
        }

        $form_action = PLUGIN_METADEMANDS_WEBDIR . "/front/nextGroup.form.php";
        $session_set = isset($_SESSION['plugin_metademands_step'][$user_id]);

        // Hidden fields shared by both branches, only emitted when a session payload exists
        $common_hidden = [];
        $post          = [];
        if ($session_set) {
            $post = $_SESSION['plugin_metademands_step'][$user_id];
            // The step form showStep() judged and staged: the session of the meta-demand may have been
            // cleared (the list of the forms) or given another step form (loaded in another tab) since
            if (!empty($post['plugin_metademands_stepforms_id'])) {
                $common_hidden['plugin_metademands_stepforms_id'] = $post['plugin_metademands_stepforms_id'];
            }
            foreach (
                [
                    'tickets_id', 'resources_id', 'resources_step', 'block_id', 'form_name',
                    '_users_id_requester', 'form_metademands_id', 'metademands_id',
                    'create_metademands', 'step', 'action', 'update_stepform',
                ] as $key
            ) {
                // A key the posted form lacks (step, for instance) kept its empty value
                $common_hidden[$key] = $post[$key] ?? '';
            }
        }

        if ($conf->fields['supervisor_validation']) {
            $has_supervisor      = false;
            $supervisor_name     = '';
            $users_id_supervisor = 0;
            if ($session_set) {
                $user = new User();
                if ($user->getFromDB($user_id)) {
                    $users_id_supervisor = $user->fields['users_id_supervisor'];
                }

                if ($users_id_supervisor) {
                    $has_supervisor  = true;
                    $supervisor_name = getUserName($users_id_supervisor);
                }
            }

            TemplateRenderer::getInstance()->display('@metademands/forms/step_modal_supervisor.html.twig', [
                'form_action'          => $form_action,
                'session_set'          => $session_set,
                'common_hidden'        => $common_hidden,
                'has_supervisor'       => $has_supervisor,
                'supervisor_name'      => $supervisor_name,
                'users_id_supervisor'  => $users_id_supervisor,
            ]);
        } else {
            if ($session_set) {
                $block_id = $post['block_id'];
            }

            $steps = $step->find([
                'plugin_metademands_metademands_id' => $meta_id,
                'block_id' => $block_id,
            ]);

            // Single source of truth with the sink: nextUser() validates the posted
            // destination against this very list.
            $nextGroups = self::getNextGroupsForBlock($meta_id ?? 0, $block_id);

            $has_groups          = count($steps) > 0;
            $group_dropdown_html = '';
            if ($has_groups) {
                $group_dropdown_html = \Dropdown::showFromArray(
                    'next_groups_id',
                    $nextGroups,
                    [
                        'display_emptychoice' => true,
                        'display'             => false,
                    ],
                );
            }

            // Picking a group reloads its users (public/scripts/metademands_reload.js).
            $group_reload = [[
                'target' => 'show_users_by_group',
                'url'    => PLUGIN_METADEMANDS_WEBDIR . "/ajax/dropdownNextUser.php",
                'params' => [
                    'action'         => 'reloadUser',
                    'next_groups_id' => '__VALUE__',
                ],
            ]];

            TemplateRenderer::getInstance()->display('@metademands/forms/step_modal_nextgroup.html.twig', [
                'form_action'         => $form_action,
                'common_hidden'       => $common_hidden,
                'has_groups'          => $has_groups,
                'group_label'         => __('Select the next group', 'metademands'),
                'group_dropdown_html' => $group_dropdown_html,
                'group_reload'        => $group_reload,
                'link_user_block'     => $has_groups && $conf->fields['link_user_block'],
            ]);
        }
    }

    /**
     * Display drop-down list of users groups
     *
     * @param $groupUsers
     */
    public static function displayNextUser($groupUsers)
    {
        $user = new User();
        $users = [];
        foreach ($groupUsers as $grpUsr) {
            $res = $user->getFromDBByCrit(['id' => $grpUsr['users_id']]);
            // The accounts a step can be forwarded to: neither deleted nor disabled
            if ($res && !$user->isDeleted() && $user->isActive()) {
                $users[$grpUsr['users_id']] = getUserName($grpUsr['users_id'], 0, true);
            }
        }

        TemplateRenderer::getInstance()->display('@metademands/forms/step_next_user.html.twig', [
            'users' => $users,
        ]);
    }

    /**
     * Groups the "next recipient" modal is allowed to forward a step form to, for a
     * given meta-demand and block. Shared by the list builder (showModalForm()) and by
     * the sink (nextUser()) so a posted destination can be checked against exactly what
     * the interface offered, and never against a looser rule.
     *
     * @param int|string $metademands_id
     * @param int|string $block_id
     *
     * @return array<int, string> groups_id => group name
     */
    /**
     * Whether the "next recipient" modal being shown offers the group: the step it was opened
     * for is the one staged by showStep() in the session
     */
    public static function isOfferedNextGroup(int $groups_id): bool
    {
        $staged = $_SESSION['plugin_metademands_step'][Session::getLoginUserID()] ?? null;
        if ($groups_id <= 0 || !is_array($staged)) {
            return false;
        }

        return array_key_exists(
            $groups_id,
            self::getNextGroupsForBlock((int) ($staged['metademands_id'] ?? 0), (int) ($staged['block_id'] ?? 0)),
        );
    }

    private static function getNextGroupsForBlock($metademands_id, $block_id): array
    {
        $self  = new self();
        $group = new \Group();

        $next_groups = [];

        $steps = $self->find([
            'plugin_metademands_metademands_id' => (int) $metademands_id,
            'block_id'                          => (int) $block_id,
        ]);

        foreach ($steps as $s) {
            if ($s['groups_id'] > 0) {
                // Destination explicitly configured on the step: honoured as-is, the
                // administrator may legitimately have designated a group of another entity.
                if ($group->getFromDBByCrit(['id' => $s['groups_id']])) {
                    $next_groups[$group->fields['id']] = $group->fields['name'];
                }
            } else {
                // "Any group" only ever meant any group the caller can see, so restrict on
                // the active entities: without it the wildcard turns into a cross-entity
                // destination for anyone replaying the request.
                $dbu = new DbUtils();
                foreach ($group->find($dbu->getEntitiesRestrictCriteria(\Group::getTable(), '', '', true)) as $g) {
                    $next_groups[$g['id']] = $g['name'];
                }
            }
        }

        return $next_groups;
    }

    /**
     * Check whether a posted next user is one the modal could actually have offered:
     * either the caller's own supervisor (supervisor validation branch, which posts no
     * group at all), or a member of the retained destination group, which is what
     * ajax/dropdownNextUser.php feeds the dropdown with.
     *
     * @param int        $users_id
     * @param int        $groups_id
     * @param int|string $metademands_id
     *
     * @return bool
     */
    private static function isAllowedNextUser(int $users_id, int $groups_id, $metademands_id): bool
    {
        // The first settings row: getFromDBByCrit() threw on duplicates
        $configstep = Configstep::getRow((int) $metademands_id);
        if ($configstep !== null && $configstep['supervisor_validation']) {
            $user = new User();

            return $user->getFromDB((int) Session::getLoginUserID())
                && (int) $user->fields['users_id_supervisor'] === $users_id;
        }

        if ($groups_id <= 0) {
            return false;
        }

        $group_user = new Group_User();

        return count($group_user->find([
            'users_id'  => $users_id,
            'groups_id' => $groups_id,
        ])) > 0;
    }

    /**
     * Whether the current user takes part in the given step form: its last sender (users_id),
     * its dedicated recipient user, a member of its recipient group (when no dedicated
     * recipient user is set), or any former actor of the form (Stepform_Actor). A
     * client-supplied step form id must never be trusted on its own.
     *
     * This is the broad predicate of reading, deleting and cancelling a step form
     * (Stepform::isOwnStepform(), Stepform::canCancelForm(), the search restriction of
     * hook.php): it stays as it is. It is NOT the current holder: loading, forwarding and
     * completing the request belong to the user expected to fill its next block only, see
     * Stepform::isHeldBy() and Stepform::getHeldStepform().
     *
     * @param int|string $stepforms_id
     * @return bool
     */
    public static function canActOnStepform($stepforms_id)
    {
        $stepforms_id = (int) $stepforms_id;
        if ($stepforms_id <= 0) {
            return false;
        }

        $form = new Stepform();
        if (!$form->getFromDB($stepforms_id)) {
            return false;
        }

        $user_id = (int) Session::getLoginUserID();

        // Author of the step form.
        if ((int) $form->fields['users_id'] === $user_id) {
            return true;
        }

        // Dedicated recipient user.
        if ((int) $form->fields['users_id_dest'] === $user_id) {
            return true;
        }

        // Recipient group member, only when no dedicated recipient user is set.
        if ((int) $form->fields['users_id_dest'] === 0
            && (int) $form->fields['groups_id_dest'] > 0) {
            $group_user = new Group_User();
            if (count($group_user->find([
                'users_id'  => $user_id,
                'groups_id' => (int) $form->fields['groups_id_dest'],
            ])) > 0) {
                return true;
            }
        }

        // Explicit actor of the step form.
        $actor = new Stepform_Actor();
        if (count($actor->find([
            'plugin_metademands_stepforms_id' => $stepforms_id,
            'users_id'                        => $user_id,
        ])) > 0) {
            return true;
        }

        return false;
    }

    /**
     * The request a forwarding is about, as the server judges it, shared by the "next recipient"
     * modal (showStep()) and the forwarding itself (nextUser()).
     *
     * - An existing step form is forwarded by its holder only (Stepform::getHeldStepform()): neither
     *   its last sender nor its former actors, who may still read or cancel it.
     * - The meta-demand, of the caller's entities, is filled step by step
     *   (Configstep::isStepByStepActive(): a request already started stays so on any interface). A
     *   new request starts on an available form (#377), by the groups the form is restricted to and
     *   those of its first block; a request already sent goes on unless its form became a template.
     * - The values are those posted, or else those the modal staged in session, as they are stored:
     *   a signature is filtered (it ends up read from disk by MetademandPdf), the radio buttons, the
     *   checkboxes and the titles posted without any value get their empty value. The category of a
     *   category field travels outside field[].
     * - The route of the request (getRoute()) is computed from what the caller may write only.
     *
     * @param array<string, mixed> $request  the request ($_POST)
     * @param array<string, mixed> $staged   what showStep() staged in session for the modal
     * @param int                  $users_id the caller
     *
     * @return array{metademand: Metademand, stepform: Stepform|null, form: array<int|string, array<string, mixed>>, route: array<string, mixed>}
     *
     * @throws AccessDeniedHttpException
     */
    private static function getForwarding(array $request, array $staged, int $users_id): array
    {
        $metademands_id = Metademand::getPostedId($request['metademands_id'] ?? null);
        $stepform       = null;
        if (!empty($request['plugin_metademands_stepforms_id'])) {
            $stepform = Stepform::getHeldStepform(
                $metademands_id,
                Metademand::getPostedId($request['plugin_metademands_stepforms_id']),
                $users_id,
            );
            if ($stepform === null) {
                throw new AccessDeniedHttpException('You are not allowed to forward this step form.');
            }
        }

        // The meta-demand comes from the request: bound to the caller's entities here, at the sink
        // shared by the entry points, whose page guard gates the profile only
        $metademand = new Metademand();
        if (
            !$metademand->getFromDB($metademands_id)
            || !Session::haveAccessToEntity(
                $metademand->fields['entities_id'],
                $metademand->fields['is_recursive'],
            )
            || (int) $metademand->fields['step_by_step_mode'] !== 1
            || ($stepform === null
                ? (!$metademand->isAvailable()
                    || !Group::isUserHaveRight($metademands_id)
                    || !self::canStart($metademands_id, $users_id))
                : (int) ($metademand->fields['is_template'] ?? 0) !== 0)
            || !Configstep::isStepByStepActive($metademand, false, $stepform)
        ) {
            throw new AccessDeniedHttpException('You are not allowed to access this metademand.');
        }

        $form   = Metademand::constructMetademands($metademands_id)[Metademand::STEP_SHOW][$metademands_id]['form'] ?? [];
        $source = isset($request['field']) ? $request : $staged;
        $posted = is_array($source['field'] ?? null) ? $source['field'] : [];
        foreach ($form as $fields_id => $field) {
            $type = (string) ($field['type'] ?? '');
            if ($type === 'signature' && isset($posted[$fields_id])) {
                $posted[$fields_id] = Signature::sanitizeSubmittedValue($posted[$fields_id]);
            }
            if (($field['item'] ?? '') === 'ITILCategory_Metademands') {
                $posted[$fields_id] = $source['field_plugin_servicecatalog_itilcategories_id'] ?? 0;
            } elseif (!array_key_exists($fields_id, $posted)) {
                if ($type === 'radio') {
                    $posted[$fields_id] = null;
                } elseif (in_array($type, ['checkbox', 'informations', 'forminformation', 'title'], true)) {
                    $posted[$fields_id] = 0;
                }
            }
        }

        // The quantities of a basket field, which show blocks as well (judged in getRoute()), are its value
        // as stored: field[] holds its references only, the quantities would be lost for the next actors
        // and for the creation
        $context = [];
        if (is_array($source['quantity'] ?? null)) {
            $context = ['quantities' => $source['quantity']];
            foreach (array_keys(self::getQuantityBaskets($form)) as $fields_id) {
                $posted[$fields_id] = self::getPositiveQuantities($source['quantity'][$fields_id] ?? []);
            }
        }
        $route = self::getRoute(
            $metademands_id,
            $form,
            $stepform,
            $stepform === null ? [] : Stepform_Value::getStoredValues((int) $stepform->getID()),
            $posted,
            $users_id,
            $context,
        );

        return ['metademand' => $metademand, 'stepform' => $stepform, 'form' => $form, 'route' => $route];
    }

    /**
     * Forward a step by step request to the actor of its next block, from the wizard: directly
     * (ajax/nextUser.php) or through the "next recipient" modal (front/nextGroup.form.php), which
     * staged the values of the wizard in session (showStep()).
     *
     * - The caller holds the step form, or starts a new request (getForwarding()).
     * - Through the modal, the request posted is the one showStep() judged and staged the values of
     *   (isStagedRequest()); another one is refused with a message.
     * - The block posted is one the request may be forwarded at (getRoute()): the next block of
     *   somebody else, or one of his own blocks up to it with the change_step_by_step_option setting.
     *   Another one is refused with a message: the browser and the server may judge a block
     *   differently, this is not an attack.
     * - The recipient is one the modal offers (getNextDestination()), written as such: no user when
     *   none was retained, the supervisor in the supervisor mode.
     * - The values written are those of the blocks the caller filled, filtered for him; the rows of
     *   the blocks the previous actors filled are kept as they were stored
     *   (getSubmittedStepValues()).
     *
     * Once forwarded, the request no longer belongs to the caller: the session of the meta-demand
     * is cleared, and who it was sent to kept for the confirmation of the modal (sent_to).
     *
     * @return bool false once forwarded, true when it was not (a message tells why)
     *
     * @throws AccessDeniedHttpException
     */
    public static function nextUser()
    {
        if (($_POST['action'] ?? '') !== 'nextUser') {
            return true;
        }

        $users_id = (int) Session::getLoginUserID();
        $staged   = $_SESSION['plugin_metademands_step'][$users_id] ?? [];
        $staged   = is_array($staged) ? $staged : [];

        $forwarding = self::getForwarding($_POST, $staged, $users_id);
        // The modal (front/nextGroup.form.php) posts no value: they are those showStep() staged for the
        // request it judged. Another request posted (a step form loaded in another tab since, none once
        // the session of the meta-demand was cleared) would be forwarded with the values of that one.
        if (!isset($_POST['field']) && !self::isStagedRequest($_POST, $staged)) {
            Session::addMessageAfterRedirect(__('Error assigning to next group', 'metademands'), false, ERROR);
            return true;
        }
        $route = $forwarding['route'];
        if (!$route['valid']) {
            Session::addMessageAfterRedirect(__('There is a problem with the setup', 'metademands'), false, ERROR);
            return true;
        }

        $target = (int) ($_POST['block_id'] ?? 0);
        if (!in_array($target, $route['targets'], true)) {
            Session::addMessageAfterRedirect(__('Error assigning to next group', 'metademands'), false, ERROR);
            return true;
        }

        $metademands_id = (int) $forwarding['metademand']->getID();
        $destination    = self::getNextDestination(
            $metademands_id,
            $target,
            (int) ($_POST['next_groups_id'] ?? 0),
            (int) ($staged['users_id_dest'] ?? 0),
        );
        if ($destination === null) {
            return true;
        }

        $stepforms_id = self::saveForwarding(
            $forwarding,
            $target,
            $destination,
            self::getSubmittedStepValues($route, $forwarding['form'], $target),
            $users_id,
        );
        if ($stepforms_id <= 0) {
            Session::addMessageAfterRedirect(__('A problem occurred, the form was not sent', 'metademands'), false, ERROR);
            return true;
        }

        // The request now belongs to its next actor: nothing of it stays in the caller's session
        // (the step form id would let him reload it), but who it was sent to
        unset($_SESSION['plugin_metademands'][$metademands_id], $_SESSION['plugin_metademands_step'][$users_id]);
        $_SESSION['plugin_metademands_step'][$users_id]['sent_to'] = $destination;

        return false;
    }

    /**
     * Whether the modal posts the request showStep() staged: the same meta-demand, step form (none for a
     * new request) and block. The modal renders them from what was staged (showModalForm()), an older
     * modal, or another tab, may not.
     *
     * @param array<string, mixed> $request the request of the modal ($_POST)
     * @param array<string, mixed> $staged  what showStep() staged in session for the modal
     *
     * @return bool
     */
    private static function isStagedRequest(array $request, array $staged): bool
    {
        if ($staged === [] || !isset($staged['metademands_id'])) {
            return false;
        }
        foreach (['metademands_id', 'plugin_metademands_stepforms_id', 'block_id'] as $key) {
            $posted = $request[$key] ?? 0;
            $judged = $staged[$key] ?? 0;
            if (!is_scalar($posted) || !is_scalar($judged) || (int) $posted !== (int) $judged) {
                return false;
            }
        }

        return true;
    }

    /**
     * Write a forwarding at once, or nothing: the step form (added for a new request, updated
     * otherwise), its actors (the caller, and the recipient user if any) and its values
     * (Stepform_Value::replaceFormValues()).
     *
     * @param array<string, mixed>                                                                    $forwarding see getForwarding()
     * @param int                                                                                     $target     the block the request is forwarded at
     * @param array{groups_id_dest: int, users_id_dest: int}                                          $destination
     * @param array{values: array<int|string, mixed>, fields: list<int>, purge: list<int>, locked_fields: list<int>} $submitted see getSubmittedStepValues()
     * @param int                                                                                     $users_id   the caller
     *
     * @return int the step form, 0 when nothing was written
     */
    private static function saveForwarding(
        array $forwarding,
        int $target,
        array $destination,
        array $submitted,
        int $users_id
    ): int {
        global $DB;

        $metademands_id = (int) $forwarding['metademand']->getID();
        $input          = [
            'users_id'       => $users_id,
            'groups_id_dest' => $destination['groups_id_dest'],
            // Written even when none is retained: a request handed to a group goes to its members
            'users_id_dest'  => $destination['users_id_dest'],
            'block_id'       => $target,
            'date'           => date('Y-m-d H:i:s'),
            'reminder_date'  => date('Y-m-d', strtotime('+' . self::STEPFORM_REMINDER_DAYS . ' days')),
        ];

        $DB->beginTransaction();
        try {
            $stepform = $forwarding['stepform'];
            if ($stepform instanceof Stepform) {
                $stepforms_id = (int) $stepform->getID();
                $saved        = $stepform->update(['id' => $stepforms_id] + $input);
            } else {
                $stepform     = new Stepform();
                $stepforms_id = (int) $stepform->add($input + [
                    'name'                              => (string) ($_POST['form_name'] ?? ''),
                    'plugin_metademands_metademands_id' => $metademands_id,
                ]);
                $saved = $stepforms_id > 0;
            }
            if (!$saved) {
                $DB->rollBack();
                return 0;
            }

            $actor = new Stepform_Actor();
            foreach (array_unique([$users_id, $destination['users_id_dest']]) as $actors_id) {
                if ($actors_id > 0) {
                    $actor->add([
                        'plugin_metademands_stepforms_id' => $stepforms_id,
                        'users_id'                        => $actors_id,
                    ]);
                }
            }

            Stepform_Value::replaceFormValues(
                $metademands_id,
                $submitted['purge'],
                array_intersect_key($forwarding['form'], array_flip($submitted['fields'])),
                $submitted['values'],
                $stepforms_id,
            );
            $DB->commit();
        } catch (Throwable $e) {
            $DB->rollBack();
            throw $e;
        }

        return $stepforms_id;
    }

    /**
     * Whether the current user may create the objects of a meta-demand from what its wizard submitted
     * (Wizard::createMetademands(), told beforehand by ajax/createmetademands.php), and the values to
     * create them with.
     *
     * - A step form the values carry must be one the user holds (Stepform::getHeldStepform()): its last
     *   sender, its former actors, a session still carrying a request forwarded since create nothing.
     * - Out of the step by step mode (Configstep::isStepByStepActive(): switched off, no settings, a new
     *   request on the interface the mode is disabled for), the form is a plain one: created as submitted.
     * - Step by step, the request is created by its last actor only: no block of somebody else may be
     *   left on its route (getRoute()), neither surely shown (its frontier) nor one the server cannot
     *   judge (an unknown block, refused here when it is a target of a forwarding). A new request is
     *   created by those its first block admits (canStart()).
     * - The values of the fields are those the previous actors stored for the locked blocks still shown,
     *   and the user's own ones for his blocks, filtered for him (getSubmittedStepValues()): what the
     *   session holds for the others is never used. The other keys of the wizard (requester, ticket,
     *   resources, files...) are kept; a locked category field gives the category it stored, a locked basket
     *   the quantities it stored.
     * - The step form id leaves the values: the step form verified is returned instead, with the
     *   requesters its actors give (add_user_as_requester), read once.
     *
     * @param Metademand           $metademand the meta-demand, loaded
     * @param array<string, mixed> $values     what the wizard submitted ($_SESSION['plugin_metademands'][id])
     *
     * @return array{allowed: bool, message: string, stepform: Stepform|null, values: array<string, mixed>, locked_fields: list<int>, requesters: list<int>, step_by_step: bool}
     *         message: why it is refused; step_by_step: whether the step by step mode applied, the values then rebuilt
     */
    public static function prepareCreation(Metademand $metademand, array $values): array
    {
        $metademands_id = (int) $metademand->getID();
        $users_id       = (int) Session::getLoginUserID();
        $creation       = [
            'allowed'       => false,
            'message'       => __('You do not have access to the form', 'metademands'),
            'stepform'      => null,
            'values'        => $values,
            'locked_fields' => [],
            'requesters'    => [],
            'step_by_step'  => false,
        ];

        $stepform = null;
        if (!empty($values['plugin_metademands_stepforms_id'])) {
            $stepform = Stepform::getHeldStepform(
                $metademands_id,
                Metademand::getPostedId($values['plugin_metademands_stepforms_id']),
                $users_id,
            );
            if ($stepform === null) {
                return $creation;
            }
        }
        $creation['stepform']   = $stepform;
        $creation['requesters'] = self::getStepformRequesters($metademands_id, $stepform);

        if (!Configstep::isStepByStepActive($metademand, false, $stepform)) {
            $creation['allowed'] = true;
            $creation['message'] = '';

            return $creation;
        }
        $creation['step_by_step'] = true;
        if ($stepform === null && !self::canStart($metademands_id, $users_id)) {
            return $creation;
        }

        // The answers by field ("<id>" and "<id>-2" keys) are judged on the route; the other keys of the
        // wizard are kept as they are
        $form   = Metademand::constructMetademands($metademands_id)[Metademand::STEP_SHOW][$metademands_id]['form'] ?? [];
        $fields = is_array($values['fields'] ?? null) ? $values['fields'] : [];
        $posted = [];
        $kept   = [];
        foreach ($fields as $key => $value) {
            if (preg_match('/^\d+(-2)?$/', (string) $key)) {
                $posted[$key] = $value;
            } elseif (!preg_match('/^\d/', (string) $key)) {
                $kept[$key] = $value;
            }
        }
        // The category of a category field travels outside field[]
        $category_fields = [];
        foreach ($form as $fields_id => $field) {
            if (($field['item'] ?? '') === 'ITILCategory_Metademands') {
                $category_fields[]  = (int) $fields_id;
                $posted[$fields_id] = $values['field_plugin_servicecatalog_itilcategories_id'] ?? ($posted[$fields_id] ?? 0);
            }
        }

        $route = self::getRoute(
            $metademands_id,
            $form,
            $stepform,
            $stepform === null ? [] : Stepform_Value::getStoredValues((int) $stepform->getID()),
            $posted,
            $users_id,
            // The quantities of a basket field, which show blocks as well: those posted count for the baskets
            // of the user only
            is_array($values['quantities'] ?? null) ? ['quantities' => $values['quantities']] : [],
        );
        if (!$route['valid']) {
            $creation['message'] = __('There is a problem with the setup', 'metademands');

            return $creation;
        }
        if ($route['frontier'] !== null || $route['unknown'] !== []) {
            $creation['message'] = __('A problem occurred, the form was not sent', 'metademands');

            return $creation;
        }

        $submitted        = self::getSubmittedStepValues($route, $form, null);
        $values['fields'] = $kept + $submitted['values'];
        $locked           = array_flip($submitted['locked_fields']);
        foreach ($category_fields as $fields_id) {
            if (isset($locked[$fields_id])) {
                $values['field_plugin_servicecatalog_itilcategories_id'] = $submitted['values'][$fields_id] ?? 0;
            }
        }
        // The quantities of a locked basket are those stored, its value (the objects created read them in
        // session, Fields\Basket::displayFieldItems()); none when it is not kept
        foreach (array_keys(self::getQuantityBaskets($form)) as $fields_id) {
            if (isset($locked[$fields_id])) {
                $values['quantities'] = is_array($values['quantities'] ?? null) ? $values['quantities'] : [];
                $values['quantities'][$fields_id] = is_array($submitted['values'][$fields_id] ?? null)
                    ? $submitted['values'][$fields_id]
                    : [];
            }
        }
        unset($values['plugin_metademands_stepforms_id']);

        $creation['allowed']       = true;
        $creation['message']       = '';
        $creation['values']        = $values;
        $creation['locked_fields'] = $submitted['locked_fields'];

        return $creation;
    }

    /**
     * The users a step form makes requesters of the objects it creates, with the add_user_as_requester
     * setting: every actor of it (Stepform_Actor), the users it was forwarded to included.
     *
     * @param int           $metademands_id
     * @param Stepform|null $stepform       the step form verified as held, null for a new request
     *
     * @return list<int>
     */
    private static function getStepformRequesters(int $metademands_id, ?Stepform $stepform): array
    {
        if ($stepform === null || (int) (Configstep::getRow($metademands_id)['add_user_as_requester'] ?? 0) !== 1) {
            return [];
        }

        $requesters = [];
        foreach ((new Stepform_Actor())->find(['plugin_metademands_stepforms_id' => (int) $stepform->getID()]) as $actor) {
            if ((int) $actor['users_id'] > 0) {
                $requesters[(int) $actor['users_id']] = (int) $actor['users_id'];
            }
        }

        return array_values($requesters);
    }
}
