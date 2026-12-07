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

use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Exception\Http\NotFoundHttpException;
use GlpiPlugin\Metademands\Metademand;
use GlpiPlugin\Metademands\Task;
use GlpiPlugin\Metademands\TicketTask;
use GlpiPlugin\Metademands\MetademandTask;
use GlpiPlugin\Metademands\MailTask;

if (empty($_GET["id"])) {
    $_GET["id"] = "";
}

$task           = new Task();
$tickettask     = new TicketTask();
$metademandtask = new MetademandTask();
$mailtask = new MailTask();

if (isset($_POST["add"])) {

    if (isset($_POST['taskType'])) {
        // Creation right: since Task no longer overrides canCreateItem(), this resolves the parent
        // metademand carried by the input and applies its entity boundary.
        $task->check(-1, CREATE, $_POST);
        // A parent task of the same metademand only
        $parent_task = (int) ($_POST['parent_tasks_id'] ?? 0);
        $_POST['plugin_metademands_tasks_id'] = $parent_task > 0
            && Task::isTaskOfMetademand($parent_task, (int) ($_POST['plugin_metademands_metademands_id'] ?? 0))
            ? $parent_task
            : 0;

        if (!isset($_POST['block_use']) || $_POST['block_use'] == '') {
            $_POST['block_use'] = json_encode([]);
        } else {
            $_POST['block_use'] = json_encode($_POST['block_use']);
        }
        $_POST['type']  = $_POST['taskType'];
        $_POST['level'] = 1;

        if (isset($_POST['plugin_metademands_tasks_id']) && $_POST['plugin_metademands_tasks_id'] > 0) {
            $parenttask = new Task();
            $parenttask->getFromDB($_POST['plugin_metademands_tasks_id']);
            $_POST['level'] = $parenttask->fields['level'] + 1;
        }

        if ($tickettask->isMandatoryField($_POST) && $tasks_id = $task->add($_POST)) {
            if ($_POST['taskType'] == Task::TICKET_TYPE
                || $_POST['taskType'] == Task::TASK_TYPE) {
                $_POST['plugin_metademands_tasks_id'] = $tasks_id;
                $_POST['type']                        = \Ticket::DEMAND_TYPE;
                $tickettask->add($_POST);
            } elseif ($_POST['taskType'] == Task::METADEMAND_TYPE) {
                if ($_POST['link_metademands_id']) {
                    // Replay at the sink the criteria of the dropdown built by
                    // MetademandTask::showMetademandTaskForm(): its option list is restricted
                    // client side only, and the linked metademand drives the ticket created
                    // for the requester. can(READ) adds the global right and the entity
                    // perimeter, which the criteria alone do not cover.
                    $linked         = new Metademand();
                    $criteria       = MetademandTask::getLinkableMetademandCriteria(
                        (int) ($_POST['plugin_metademands_metademands_id'] ?? 0),
                    );
                    $criteria['id'] = (int) $_POST['link_metademands_id'];
                    if (!$linked->getFromDBByCrit($criteria)
                        || !$linked->can($linked->getID(), READ)) {
                        throw new AccessDeniedHttpException();
                    }

                    $metademandtask->add(['plugin_metademands_tasks_id'       => $tasks_id,
                        'plugin_metademands_metademands_id' => $linked->getID(),
                        // Normalized and revalidated by MetademandTask::prepareInputForAdd().
                        'destination_entities_id'           => $_POST['destination_entities_id'] ?? null]);
                }
            } elseif ($_POST['taskType'] == Task::MAIL_TYPE) {
                $_POST['plugin_metademands_tasks_id'] = $tasks_id;
                $_POST['type']                        = \Ticket::DEMAND_TYPE;
                $mailtask->add($_POST);
            }
        }
    }

    Html::back();

} elseif (isset($_POST["update"])) {
    // Bind the control to the row actually written: with -1 the requested right was never
    // evaluated and the parent metademand was never confronted with the session. One id, a
    // plain positive integer, for the control and for the writes (check() reads "5x12" as 512,
    // (int) as 5).
    $tasks_id = Metademand::getPostedId($_POST['id'] ?? null);
    $task->check($tasks_id, UPDATE);

    // The form of an existing child offers no type choice: its stored type
    $type = (int) $task->fields['type'];

    if ($type === Task::METADEMAND_TYPE) {
        // The link of the child metademand, found from the task rather than from a posted id.
        // The task keeps its id, so the field options that launch it are kept.
        if (!$metademandtask->getFromDBByCrit(['plugin_metademands_tasks_id' => $tasks_id])) {
            throw new NotFoundHttpException();
        }
        $linked_id = (int) ($_POST['link_metademands_id'] ?? 0);
        if ($linked_id <= 0) {
            Session::addMessageAfterRedirect(
                htmlescape(sprintf(__('Mandatory fields are not filled. Please correct: %s'), Metademand::getTypeName(1))),
                false,
                ERROR,
            );
            Html::back();
        }

        $input = [
            'id'                      => $metademandtask->getID(),
            // Normalized and revalidated by MetademandTask::prepareInputForUpdate().
            'destination_entities_id' => $_POST['destination_entities_id'] ?? null,
        ];
        if ($linked_id !== (int) $metademandtask->fields['plugin_metademands_metademands_id']) {
            // Same control as on creation; the current link stays valid even if it no longer
            // matches the criteria (inactive metademand)
            $linked         = new Metademand();
            $criteria       = MetademandTask::getLinkableMetademandCriteria(
                (int) $task->fields['plugin_metademands_metademands_id'],
            );
            $criteria['id'] = $linked_id;
            if (!$linked->getFromDBByCrit($criteria)
                || !$linked->can($linked->getID(), READ)) {
                throw new AccessDeniedHttpException();
            }
            $input['plugin_metademands_metademands_id'] = $linked->getID();
        }
        $metademandtask->update($input);

        Html::back();
    }

    $input = $_POST;
    $input['type'] = $type;
    $input['content'] = $_POST['content'];
    // The task stays in its metademand
    $input['plugin_metademands_metademands_id'] = $task->fields['plugin_metademands_metademands_id'];
    if ($input['type'] == Task::MAIL_TYPE) {
        $input['id'] = Metademand::getPostedId($_POST['mailtask_id'] ?? null);
        // The control above is on the Task, the write below on another class whose identifier is
        // client supplied: authorise the MailTask on its own id, then replay the parent/child
        // relation at the sink so that a notification task of another metademand cannot be
        // hijacked through this form.
        $mailtask->check($input['id'], UPDATE);
        if ((int) $mailtask->fields['plugin_metademands_tasks_id'] !== (int) $task->getID()) {
            throw new AccessDeniedHttpException();
        }
        // The mail task stays attached to this task
        $input['plugin_metademands_tasks_id'] = $tasks_id;
        if ($mailtask->update($input)) {
            if (!isset($_POST['block_use']) || $_POST['block_use'] == '') {
                $input['block_use'] = json_encode([]);
            } else {
                $input['block_use'] = json_encode($_POST['block_use']);
            }
            $input['id'] = $tasks_id;
            $input['_no_message_link'] = 0;
            // No parent task on this form: the task keeps its own
            $input['plugin_metademands_tasks_id'] = $task->fields['plugin_metademands_tasks_id'];
            // The content belongs to the mail task, as in the ticket branch below
            unset($input['content']);
            $task->update($input);
        }
    } else {
        $input['id'] = Metademand::getPostedId($_POST['tickettask_id'] ?? null);
        // Same reasoning as the MailTask branch above.
        $tickettask->check($input['id'], UPDATE);
        if ((int) $tickettask->fields['plugin_metademands_tasks_id'] !== (int) $task->getID()) {
            throw new AccessDeniedHttpException();
        }
        // The ticket task stays attached to this task: the posted value would re-attach it to
        // the task of another metademand, whose child tickets it would then define
        $input['plugin_metademands_tasks_id'] = $tasks_id;
        if ($tickettask->isMandatoryField($input) && $tickettask->update($input)) {

            $parent_task = (int) ($_POST['parent_tasks_id'] ?? 0);
            // A parent task of the same metademand only
            if ($parent_task > 0 && !Task::isTaskOfMetademand($parent_task, (int) $task->fields['plugin_metademands_metademands_id'])) {
                $parent_task = (int) $task->fields['plugin_metademands_tasks_id'];
            }
            unset($input['content']);
            if (!isset($_POST['block_use']) || $_POST['block_use'] == '') {
                $input['block_use'] = json_encode([]);
            } else {
                $input['block_use'] = json_encode($_POST['block_use']);
            }

            if ($parent_task > 0) {
                $parenttask = new Task();
                $parenttask->getFromDB($parent_task);
                $input['level'] = $parenttask->fields['level'] + 1;
            } else {
                $input['plugin_metademands_tasks_id'] = 0;
                $input['level'] = 1;
            }

            $input['name'] = $_POST['name'];
            $input['formatastable'] = $_POST['formatastable'];
            $input['useBlock'] = $_POST['useBlock'];
            $input['block_parent_ticket_resolution'] = $_POST['block_parent_ticket_resolution'];
            $input['id'] = $tasks_id;
            $input['plugin_metademands_tasks_id'] = $parent_task;
            if (!empty($input)) {
                $task->update($input);
            }
        }
    }

    Html::back();
} elseif (isset($_POST["purge"])) {
    // Deletion right, bound to the posted row rather than to a new id; the same id deleted
    $_POST['id'] = Metademand::getPostedId($_POST['id'] ?? null);
    $task->check($_POST['id'], DELETE);
    $task->delete($_POST);
    Html::back();
}
