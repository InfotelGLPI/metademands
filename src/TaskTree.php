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

use CommonGLPI;
use Dropdown;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use Group;
use ITILCategory;
use ITILValidationTemplate;
use Supplier;
use User;

/**
 * "Tree" tab of a metademand, read only: what its ticket launches (child tickets, tasks,
 * mails, child metademands with their own children), when it launches them, who they are
 * assigned to and who validates them. Drawn with Cytoscape.js, the library of the impact
 * analysis of GLPI (public/scripts/task_tree.js).
 */
class TaskTree extends CommonGLPI
{
    /** Child metademands drawn under their parent; deeper, their own tree is to be opened */
    public const MAX_DEPTH = 5;

    /** Length of a line drawn on a node (conditions, assignees), the whole of it in its panel */
    private const LINE_LENGTH = 40;

    /** Length of the name drawn on a node, on two lines */
    private const TITLE_LENGTH = 60;

    public static function getTypeName($nb = 0)
    {
        return __('Creation tree', 'metademands');
    }

    public static function getIcon()
    {
        return 'ti ti-sitemap';
    }

    public static function canView(): bool
    {
        return Metademand::canView();
    }

    /**
     * Only for a metademand launching children: without any, there is no tree to draw.
     */
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof Metademand
            && !$item->isNewItem()
            && self::canView()
            && countElementsInTable(Task::getTable(), ['plugin_metademands_metademands_id' => $item->getID()]) > 0) {
            return self::createTabEntry(self::getTypeName(1), 0, null, self::getIcon());
        }

        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if ($item instanceof Metademand) {
            return self::showForMetademand($item);
        }

        return false;
    }

    /**
     * The tree of a metademand the user may read.
     */
    public static function showForMetademand(Metademand $metademand): bool
    {
        if (!$metademand->can($metademand->getID(), READ)) {
            return false;
        }

        $graph = self::getGraph($metademand);
        TemplateRenderer::getInstance()->display('@metademands/task_tree.html.twig', [
            'nodes'    => $graph['nodes'],
            'elements' => [
                'nodes' => array_map(static fn(array $node): array => [
                    'id'         => $node['id'],
                    'kind'       => $node['kind'],
                    'label'      => $node['label'],
                    'validation' => $node['validation'],
                ], $graph['nodes']),
                'edges' => $graph['edges'],
            ],
        ]);

        return true;
    }

    /**
     * Nodes and links of the tree of a metademand. Each node:
     *
     * - id, kind (metademand, child, ticket, task, mail, loop), label (drawn on the node: its
     *   name, its conditions and its assignees, shortened);
     * - title, type_label, icon, url (form of the child, '' when the user may not edit it);
     * - validation: a validation is awaited (before the children are created, or for the
     *   tickets of this child);
     * - details: {label, values} lines of its panel.
     *
     * Each link: id, source, target and kind: always (for any answer), condition (for some
     * answers), after (created after the task it hangs on).
     *
     * @return array{nodes: list<array<string, mixed>>, edges: list<array<string, string>>}
     */
    public static function getGraph(Metademand $metademand): array
    {
        $graph = ['nodes' => [], 'edges' => []];
        self::addMetademand($graph, $metademand, null, null, [], $metademand->can($metademand->getID(), UPDATE));

        return $graph;
    }

    /**
     * Add a metademand and, unless it already is one of its ancestors or too deep, its children.
     *
     * @param array{nodes: list<array<string, mixed>>, edges: list<array<string, string>>} $graph
     * @param string|null               $parent_id node of its parent, null for the root
     * @param array<string, mixed>|null $task      the child metademand task launching it
     * @param int[]                     $path      metademands drawn above it
     */
    private static function addMetademand(
        array &$graph,
        Metademand $metademand,
        ?string $parent_id,
        ?array $task,
        array $path,
        bool $canedit,
    ): void {
        $metademands_id = $metademand->getID();
        $is_root        = $parent_id === null;
        $title          = (string) $metademand->getName();
        $details        = [];

        if (in_array($metademands_id, $path, true)) {
            $id = self::addNode($graph, [
                'kind'       => 'loop',
                'title'      => $title,
                'type_label' => Metademand::getTypeName(1),
                'icon'       => 'ti-refresh',
                'conditions' => $task['_conditions'] ?? [],
                'details'    => [self::detail(__('Loop', 'metademands'), [__('Already drawn above: this metademand launches itself again', 'metademands')])],
            ]);
            self::addEdge($graph, (string) $parent_id, $id, $task);
            return;
        }

        $object = getItemForItemtype((string) ($metademand->fields['object_to_create'] ?? ''));
        if ($object !== false) {
            $details[] = self::detail(__('Object to create', 'metademands'), [$object::getTypeName(1)]);
        }
        $categories = json_decode((string) ($metademand->fields['itilcategories_id'] ?? '[]'), true);
        $details[]  = self::detail(ITILCategory::getTypeName(is_array($categories) ? count($categories) : 1), array_map(
            static fn($category) => Dropdown::getDropdownName(ITILCategory::getTable(), (int) $category),
            is_array($categories) ? array_filter($categories) : [],
        ));
        if ($is_root) {
            $details[] = self::detail(Entity::getTypeName(1), [Dropdown::getDropdownName(Entity::getTable(), (int) $metademand->fields['entities_id'])]);
        } else {
            $destination = $task['destination_entities_id'] ?? null;
            $details[]   = self::detail(__('Destination entity', 'metademands'), [
                $destination !== null
                    ? Dropdown::getDropdownName(Entity::getTable(), (int) $destination)
                    : __('Active entity', 'metademands'),
            ]);
        }
        $assigned  = self::getPredefinedAssignees($metademand);
        $details[] = self::detail(__('Assigned to'), $assigned);

        $validations = self::getValidations($metademands_id);
        $ticket_validations = $validations['ticket'];
        if ((int) ($metademand->fields['validation_subticket'] ?? 0) === 1) {
            array_unshift($ticket_validations, __('Need validation to create subticket', 'metademands'));
        }
        $details[] = self::detail(__('Launch a validation', 'metademands'), $ticket_validations);

        $url = '';
        if (!$is_root && $metademand->can($metademands_id, READ)) {
            $url = Metademand::getFormURLWithID($metademands_id) . '&forcetab=' . urlencode(self::class . '$1');
        }

        $id = self::addNode($graph, [
            'kind'       => $is_root ? 'metademand' : 'child',
            'title'      => $title,
            'type_label' => Metademand::getTypeName(1),
            'icon'       => $is_root ? 'ti-forms' : 'ti-sitemap',
            'url'        => $url,
            'assigned'   => $assigned,
            'conditions' => $task['_conditions'] ?? [],
            'validation' => $ticket_validations !== [],
            'details'    => array_merge($details, $task !== null ? self::getConditionDetails($task) : []),
        ]);
        if (!$is_root) {
            self::addEdge($graph, $parent_id, $id, $task);
        }

        if (count($path) >= self::MAX_DEPTH) {
            $graph['nodes'][count($graph['nodes']) - 1]['details'][] = self::detail(
                __('Children', 'metademands'),
                [__('Not drawn here: open the tree of this metademand', 'metademands')],
            );
            return;
        }

        $tasks    = new Task();
        $rows     = $tasks->sortByParentChild($tasks->getTasks($metademands_id));
        $task_ids = array_flip(array_map(static fn(array $row): int => (int) $row['tasks_id'], $rows));
        $nodes    = [];
        foreach ($rows as $row) {
            $parent = (int) $row['parent_task'];
            $source = $parent > 0 && isset($task_ids[$parent], $nodes[$parent]) ? $nodes[$parent] : $id;
            $row['_validators'] = $validations['held'][(int) $row['tasks_id']] ?? [];
            $row['_conditions'] = self::getConditions((int) $row['tasks_id']);

            if ((int) $row['type'] === Task::METADEMAND_TYPE) {
                $child = new Metademand();
                if ($child->getFromDB((int) $row['link_metademands_id'])) {
                    $count_before = count($graph['nodes']);
                    self::addMetademand($graph, $child, $source, $row, array_merge($path, [$metademands_id]), $canedit);
                    $nodes[(int) $row['tasks_id']] = $graph['nodes'][$count_before]['id'];
                }
                continue;
            }
            $nodes[(int) $row['tasks_id']] = self::addTask($graph, $row, $source, $parent > 0 && $source !== $id, $canedit);
        }
    }

    /**
     * Add a child ticket, a task or a mail of a metademand.
     *
     * @param array{nodes: list<array<string, mixed>>, edges: list<array<string, string>>} $graph
     * @param array<string, mixed> $row   as Task::getTasks() returns it, with _validators and _conditions
     * @param bool                 $after created after the task it hangs on
     */
    private static function addTask(array &$graph, array $row, string $source, bool $after, bool $canedit): string
    {
        $type     = (int) $row['type'];
        $assigned = [];
        $details  = [];
        $kind     = match ($type) {
            Task::TASK_TYPE => 'task',
            Task::MAIL_TYPE => 'mail',
            default         => 'ticket',
        };

        if ($type === Task::MAIL_TYPE) {
            $mail = new MailTask();
            if ($mail->getFromDBByCrit(['plugin_metademands_tasks_id' => (int) $row['tasks_id']])) {
                $details[] = self::detail(ITILCategory::getTypeName(1), self::names(ITILCategory::class, [$mail->fields['itilcategories_id']]));
                $assigned  = array_merge(
                    self::names(User::class, [$mail->fields['users_id_recipient']]),
                    self::names(Group::class, [$mail->fields['groups_id_recipient']]),
                    trim((string) $mail->fields['email']) !== '' ? [trim((string) $mail->fields['email'])] : [],
                );
                $details[] = self::detail(__('Recipients', 'metademands'), $assigned);
            }
        } else {
            if ($type === Task::TICKET_TYPE) {
                $details[] = self::detail(ITILCategory::getTypeName(1), self::names(ITILCategory::class, [$row['itilcategories_id'] ?? 0]));
            }
            $details[] = self::detail(Entity::getTypeName(1), self::names(Entity::class, [$row['entities_id'] ?? 0], true));
            $assigned  = array_merge(
                self::names(Group::class, [$row['groups_id_assign'] ?? 0]),
                self::names(User::class, [$row['users_id_assign'] ?? 0]),
            );
            $details[] = self::detail(__('Assigned to'), $assigned);
            $details[] = self::detail(_n('Requester', 'Requesters', 1), array_merge(
                self::names(Group::class, [$row['groups_id_requester'] ?? 0]),
                self::names(User::class, [$row['users_id_requester'] ?? 0]),
            ));
            $details[] = self::detail(_n('Observer', 'Observers', 1), array_merge(
                self::names(Group::class, [$row['groups_id_observer'] ?? 0]),
                self::names(User::class, [$row['users_id_observer'] ?? 0]),
            ));
        }
        $details[] = self::detail(__('Validation of the child tickets by the user of a field', 'metademands'), $row['_validators']);
        $details   = array_merge($details, self::getConditionDetails($row, $after));

        $id = self::addNode($graph, [
            'kind'       => $kind,
            'title'      => (string) ($row['tickettasks_name'] ?? ''),
            'type_label' => match ($type) {
                Task::TASK_TYPE => __('Task'),
                Task::MAIL_TYPE => __('Mail'),
                default         => __('Ticket'),
            },
            'icon'       => match ($type) {
                Task::TASK_TYPE => 'ti-checkbox',
                Task::MAIL_TYPE => 'ti-mail',
                default         => 'ti-ticket',
            },
            'url'        => $canedit ? Task::getFormURLWithID((int) $row['tasks_id']) : '',
            'assigned'   => $assigned,
            'conditions' => $row['_conditions'],
            'validation' => $row['_validators'] !== [],
            'details'    => $details,
        ]);
        self::addEdge($graph, $source, $id, $row, $after);

        return $id;
    }

    /**
     * @param array{nodes: list<array<string, mixed>>, edges: list<array<string, string>>} $graph
     * @param array<string, mixed> $node see getGraph()
     */
    private static function addNode(array &$graph, array $node): string
    {
        $node += ['url' => '', 'assigned' => [], 'conditions' => [], 'validation' => false, 'details' => []];
        $node['id'] = 'n' . (count($graph['nodes']) + 1);
        if (trim($node['title']) === '') {
            $node['title'] = $node['type_label'];
        }
        // The empty lines are left out of the panel
        $node['details'] = array_values(array_filter($node['details'], static fn(array $detail): bool => $detail['values'] !== []));

        // Drawn on the node: its name without the tags of the answers (#12#, #requester.name#…),
        // when it is launched, who it is assigned to; the whole of them in its panel
        $title = trim((string) preg_replace(['/#[^#\s]+#/u', '/\s+/u'], ['', ' '], $node['title']));
        $label = self::shorten($title !== '' ? $title : $node['title'], self::TITLE_LENGTH);
        if ($node['kind'] === 'loop') {
            $label = '↻ ' . $label;
        }
        if ($node['conditions'] !== []) {
            $label .= "\n" . self::shorten(sprintf(__('if %s', 'metademands'), implode(' | ', $node['conditions'])));
        }
        if ($node['assigned'] !== []) {
            $label .= "\n" . self::shorten('→ ' . implode(', ', $node['assigned']));
        }
        $node['label'] = $label;
        unset($node['assigned'], $node['conditions']);

        $graph['nodes'][] = $node;

        return $node['id'];
    }

    /**
     * A line drawn on a node, the whole of it in the panel.
     */
    private static function shorten(string $line, int $length = self::LINE_LENGTH): string
    {
        return mb_strlen($line) > $length ? mb_substr($line, 0, $length - 1) . '…' : $line;
    }

    /**
     * @param array{nodes: list<array<string, mixed>>, edges: list<array<string, string>>} $graph
     * @param array<string, mixed>|null $row the task launching the child, with _conditions
     */
    private static function addEdge(array &$graph, string $source, string $target, ?array $row, bool $after = false): void
    {
        $graph['edges'][] = [
            'id'     => 'e' . (count($graph['edges']) + 1),
            'source' => $source,
            'target' => $target,
            'kind'   => $after ? 'after' : (($row['_conditions'] ?? []) !== [] ? 'condition' : 'always'),
        ];
    }

    /**
     * When a child is created, for its panel.
     *
     * @param array<string, mixed> $row the task launching it, with _conditions
     *
     * @return list<array{label: string, values: list<string>}>
     */
    private static function getConditionDetails(array $row, bool $after = false): array
    {
        $details = [];
        if ($after) {
            $details[] = self::detail(__('Create after the task', 'metademands'), [__('Once the ticket it hangs on is created', 'metademands')]);
        }
        $details[] = self::detail(
            __('Launched', 'metademands'),
            ($row['_conditions'] ?? []) !== []
                ? $row['_conditions']
                : [__('For any answer', 'metademands')],
        );

        return $details;
    }

    /**
     * Answers launching a child (the options of the fields linked to its task): it is created
     * as soon as one of them is given, for any answer when it has none.
     *
     * @return list<string> "Field = value", "Field ≠ value" or "Field ~ /regex/"
     */
    private static function getConditions(int $tasks_id): array
    {
        $conditions = [];
        foreach ((new FieldOption())->find(['plugin_metademands_tasks_id' => $tasks_id], ['id']) as $option) {
            $condition = self::getConditionLabel($option);
            if ($condition !== null) {
                $conditions[] = $condition;
            }
        }

        return array_values(array_unique($conditions));
    }

    /**
     * "Field = value" for an option, null when its field is gone; an inactive field is never
     * answered, the option never met.
     *
     * @param array<string, mixed> $option row of the option
     */
    private static function getConditionLabel(array $option): ?string
    {
        static $fields = [];

        $fields_id = (int) $option['plugin_metademands_fields_id'];
        if (!array_key_exists($fields_id, $fields)) {
            $field              = new Field();
            $fields[$fields_id] = $field->getFromDB($fields_id)
                ? ['field' => $field->fields, 'params' => FieldOption::getValueToCheckParams($field)]
                : null;
        }
        if ($fields[$fields_id] === null) {
            return null;
        }
        $field = $fields[$fields_id]['field'];

        $is_regex = (int) ($option['check_type_value'] ?? 1) === 2;
        $value    = FieldOption::getValueToCheck($option + $fields[$fields_id]['params']);
        $label    = sprintf(
            '%s %s %s',
            trim((string) $field['name']) !== '' ? $field['name'] : $fields_id,
            $is_regex ? '~' : (!empty($option['is_negated']) ? '≠' : '='),
            $value,
        );
        if ((int) $field['is_active'] !== 1) {
            $label .= ' (' . __('Inactive') . ')';
        }

        return $label;
    }

    /**
     * Validations configured on the options of the active fields of a metademand:
     *
     * - ticket: validations of its ticket launched by an answer ("Approver (Field = value)");
     * - held: the tasks whose child tickets wait for the users of validator fields, by task
     *   ("Validator field, … (Field = value)"), as FieldValidation::getHeldTaskFields() holds them.
     *
     * @return array{ticket: list<string>, held: array<int, list<string>>}
     */
    private static function getValidations(int $metademands_id): array
    {
        $validations = ['ticket' => [], 'held' => []];
        $fields      = (new Field())->find(['plugin_metademands_metademands_id' => $metademands_id, 'is_active' => 1]);
        if ($fields === []) {
            return $validations;
        }
        $options          = (new FieldOption())->find(['plugin_metademands_fields_id' => array_keys($fields)], ['id']);
        $validator_fields = FieldValidation::getValidatorFieldChoices($metademands_id);

        foreach ($options as $option) {
            $condition = self::getConditionLabel($option);
            if ($condition === null) {
                continue;
            }

            $approvers = self::names(User::class, [$option['users_id_validate'] ?? 0]);
            if ((int) ($option['itilvalidationtemplates_id'] ?? 0) > 0) {
                $approvers[] = ITILValidationTemplate::getTypeName(1) . ' '
                    . Dropdown::getDropdownName(ITILValidationTemplate::getTable(), (int) $option['itilvalidationtemplates_id']);
            }
            if ($approvers !== []) {
                $validations['ticket'][] = sprintf('%s (%s)', implode(', ', $approvers), $condition);
            }

            $validator_names = [];
            foreach (FieldOption::getValidationFieldsIds($option) as $validation_fields_id) {
                if (isset($validator_fields[$validation_fields_id], $fields[$validation_fields_id])) {
                    $validator_names[] = (string) $fields[$validation_fields_id]['name'];
                }
            }
            if ($validator_names === []) {
                continue;
            }
            // The tasks of every option of the same answer
            foreach ($options as $same_value) {
                $tasks_id = (int) $same_value['plugin_metademands_tasks_id'];
                if ($tasks_id > 0
                    && (int) $same_value['plugin_metademands_fields_id'] === (int) $option['plugin_metademands_fields_id']
                    && $same_value['check_value'] == $option['check_value']
                    && (int) ($same_value['is_negated'] ?? 0) === (int) ($option['is_negated'] ?? 0)
                    && ($same_value['check_type_value'] ?? 1) == ($option['check_type_value'] ?? 1)
                    && (string) ($same_value['check_value_regex'] ?? '') === (string) ($option['check_value_regex'] ?? '')) {
                    $validations['held'][$tasks_id][] = sprintf('%s (%s)', implode(', ', $validator_names), $condition);
                }
            }
        }
        foreach ($validations['held'] as $tasks_id => $held) {
            $validations['held'][$tasks_id] = array_values(array_unique($held));
        }
        $validations['ticket'] = array_values(array_unique($validations['ticket']));

        return $validations;
    }

    /**
     * Users and groups assigned to the ticket of a metademand by its predefined fields.
     *
     * @return list<string>
     */
    private static function getPredefinedAssignees(Metademand $metademand): array
    {
        $template = TicketField::getMetademandTemplate($metademand);
        if ($template === null) {
            return [];
        }
        $names    = $template->getAllowedFields(true, true);
        $actors   = ['_groups_id_assign' => Group::class, '_users_id_assign' => User::class, '_suppliers_id_assign' => Supplier::class];
        $assigned = [];
        foreach ((new TicketField())->find(['plugin_metademands_metademands_id' => $metademand->getID()], ['id']) as $row) {
            $itemtype = $actors[$names[(int) $row['num']] ?? ''] ?? null;
            if ($itemtype === null) {
                continue;
            }
            $value    = json_decode((string) $row['value'], true);
            $assigned = array_merge($assigned, self::names($itemtype, is_array($value) ? $value : [$row['value']]));
        }

        return array_values(array_unique($assigned));
    }

    /**
     * Names of the items of the given ids, the empty ones left out.
     *
     * @param class-string<\CommonDBTM> $itemtype
     * @param array<mixed>              $ids
     * @param bool                      $with_root the root entity (id 0) is one
     *
     * @return list<string>
     */
    private static function names(string $itemtype, array $ids, bool $with_root = false): array
    {
        $names = [];
        foreach ($ids as $id) {
            if (!is_numeric($id) || (int) $id < 0 || ((int) $id === 0 && !$with_root)) {
                continue;
            }
            $name = $itemtype === User::class
                ? getUserName((int) $id)
                : Dropdown::getDropdownName($itemtype::getTable(), (int) $id);
            if (is_string($name) && trim($name) !== '' && trim($name) !== '&nbsp;') {
                $names[] = $name;
            }
        }

        return $names;
    }

    /**
     * @param list<string> $values
     *
     * @return array{label: string, values: list<string>}
     */
    private static function detail(string $label, array $values): array
    {
        return ['label' => $label, 'values' => array_values($values)];
    }
}
