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

use CommonITILObject;
use DBConnection;
use Document;
use Document_Item;
use Glpi\Application\View\TemplateRenderer;
use Glpi\ContentTemplates\Parameters\CommonITILObjectParameters;
use Glpi\DBAL\QuerySubQuery;
use ITILFollowup;
use Log;
use Migration;
use Notification;
use Notification_NotificationTemplate;
use NotificationEvent;
/**
 * Class Interticketfollowup
 */
use NotificationTemplate;
use NotificationTemplateTranslation;
use Session;

class Interticketfollowup extends CommonITILObject
{
    public static string $rightname = 'plugin_metademands_followup';


    /**
     * functions mandatory
     * getTypeName(), canCreate(), canView()
     *
     * @param int $nb
     *
     * @return string
     */
    public static function getTypeName($nb = 0)
    {
        return _n('Inter ticket followup', 'Inter ticket followups', $nb, 'metademands');
    }

    public static function addNotifications()
    {
        global $DB;

        // Notification
        $options_notif        = ['itemtype' => self::class,
            'name' => 'New inter ticket Followup'];

        if (!countElementsInTable(
            "glpi_notificationtemplates",
            $options_notif,
        )) {
            $DB->insert(
                "glpi_notificationtemplates",
                $options_notif,
            );

            foreach (
                $DB->request([
                    'FROM' => 'glpi_notificationtemplates',
                    'WHERE' => $options_notif,
                ]) as $data
            ) {
                $templates_id = $data['id'];

                if ($templates_id) {
                    $DB->insert(
                        "glpi_notificationtemplatetranslations",
                        [
                            'notificationtemplates_id' => $templates_id,
                            'subject' => '##ticket.action##Ticket : ##ticket.title##',
                            'content_text' => '##ticket.action##Ticket : ##ticket.title## (##ticket.id##)
    ##IFticket.storestatus=6## ##lang.ticket.closedate## ##ticket.closedate##
    ##ENDIFticket.storestatus## ##lang.ticket.creationdate## : ##ticket.creationdate####IFticket.authors##
    ##lang.ticket.authors## : ##ticket.authors## ##ENDIFticket.authors##
    ##IFticket.assigntogroups####lang.ticket.assigntogroups## : ##ticket.assigntogroups## ##ENDIFticket.assigntogroups##
    ##IFticket.assigntousers####lang.ticket.assigntousers## : ##ticket.assigntousers## ##ENDIFticket.assigntousers##
    <!-- Suivis
    ##ticket.action## -->
    ##FOREACH LAST 1 followups_intern##
    ##lang.followup_intern.author## : ##followup_intern.author## - ##followup_intern.date####followup_intern.description##
    ##ENDFOREACHfollowups_intern##
    ##lang.ticket.numberoffollowups## : ##ticket.numberoffollowups##
    ##lang.ticket.description##
    ##ticket.description##
    ##lang.ticket.category## :
    ##ticket.category##
    ##lang.ticket.urgency## :
    ##ticket.urgency##
    ##lang.ticket.location## :
    ##ticket.location####FOREACHitems##
    ##lang.ticket.item.name## :##ENDFOREACHitems####FOREACHitems##
    ##ticket.item.name####ENDFOREACHitems####FOREACHdocuments##
    Documents :##ENDFOREACHdocuments####FOREACHdocuments##
    ##document.filename####ENDFOREACHdocuments##
    Ticket ###ticket.id##',
                            'content_html' => '',
                        ],
                    );

                    $DB->insert(
                        "glpi_notifications",
                        [
                            'name' => 'New inter ticket Followup',
                            'entities_id' => 0,
                            'itemtype' => self::class,
                            'event' => 'add_interticketfollowup',
                            'is_recursive' => 1,
                        ],
                    );

                    $options_notif = [
                        'itemtype' => self::class,
                        'name' => 'New inter ticket Followup',
                        'event' => 'add_interticketfollowup',
                    ];

                    foreach (
                        $DB->request([
                            'FROM' => 'glpi_notifications',
                            'WHERE' => $options_notif,
                        ]) as $data_notif
                    ) {
                        $notification = $data_notif['id'];
                        if ($notification) {
                            $DB->insert(
                                "glpi_notifications_notificationtemplates",
                                [
                                    'notifications_id' => $notification,
                                    'mode' => 'mailing',
                                    'notificationtemplates_id' => $templates_id,
                                ],
                            );
                        }
                    }
                }
            }
        }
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
                        `tickets_id`        int {$default_key_sign} NOT NULL DEFAULT '0',
                        `targets_id`        int {$default_key_sign} NOT NULL DEFAULT '0',
                        `date`              timestamp    NULL     DEFAULT NULL,
                        `users_id`          int {$default_key_sign} NOT NULL DEFAULT '0',
                        `users_id_editor`   int {$default_key_sign} NOT NULL DEFAULT '0',
                        `content`           longtext COLLATE utf8mb4_unicode_ci,
                        `is_private`        tinyint      NOT NULL DEFAULT '0',
                        `requesttypes_id`   int {$default_key_sign} NOT NULL DEFAULT '0',
                        `date_mod`          timestamp    NULL     DEFAULT NULL,
                        `date_creation`     timestamp    NULL     DEFAULT NULL,
                        `timeline_position` tinyint      NOT NULL DEFAULT '0',
                        PRIMARY KEY (`id`)
               ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC;";

            $DB->doQuery($query);
        }

        self::addNotifications();

        $query = $DB->buildUpdate(
            'glpi_notifications',
            [
                'itemtype' => self::class,
            ],
            [
                'itemtype' => 'PluginMetademandsInterticketfollowup',
            ],
        );
        $DB->doQuery($query);

        $query = $DB->buildUpdate(
            'glpi_notificationtemplates',
            [
                'itemtype' => self::class,
            ],
            [
                'itemtype' => 'PluginMetademandsInterticketfollowup',
            ],
        );
        $DB->doQuery($query);

        $query = $DB->buildUpdate(
            'glpi_displaypreferences',
            [
                'itemtype' => self::class,
            ],
            [
                'itemtype' => 'PluginMetademandsInterticketfollowup',
            ],
        );
        $DB->doQuery($query);

        $query = $DB->buildUpdate(
            'glpi_savedsearches',
            [
                'itemtype' => self::class,
            ],
            [
                'itemtype' => 'PluginMetademandsMetademand',
            ],
        );
        $DB->doQuery($query);

        $query = $DB->buildUpdate(
            'glpi_savedsearches_users',
            [
                'itemtype' => self::class,
            ],
            [
                'itemtype' => 'PluginMetademandsMetademand',
            ],
        );
        $DB->doQuery($query);
    }

    public static function uninstall()
    {
        global $DB;

        $DB->dropTable(self::getTable(), true);

        $itemtypes = ['Alert',
            'DisplayPreference',
            'Document_Item',
            'ImpactItem',
            'Item_Ticket',
            'Link_Itemtype',
            'Notepad',
            'SavedSearch',
            'DropdownTranslation',
            'NotificationTemplate',
            'Notification'];
        foreach ($itemtypes as $itemtype) {
            $item = new $itemtype();
            $item->deleteByCriteria(['itemtype' => self::class]);
        }

        $options = ['itemtype' => Interticketfollowup::class,
            'event'    => 'add_interticketfollowup'];

        $notif = new Notification();
        foreach ($DB->request([
            'FROM' => 'glpi_notifications',
            'WHERE' => $options]) as $data) {
            $notif->delete($data);
        }

        //templates
        $template       = new NotificationTemplate();
        $translation    = new NotificationTemplateTranslation();
        $notif_template = new Notification_NotificationTemplate();

        $options        = ['itemtype' => Interticketfollowup::class];

        foreach ($DB->request([
            'FROM' => 'glpi_notificationtemplates',
            'WHERE' => $options]) as $data) {
            $options_template = [
                'notificationtemplates_id' => $data['id'],
            ];

            foreach ($DB->request([
                'FROM' => 'glpi_notificationtemplatetranslations',
                'WHERE' => $options_template]) as $data_template) {
                $translation->delete($data_template);
            }
            $template->delete($data);

            foreach ($DB->request([
                'FROM' => 'glpi_notifications_notificationtemplates',
                'WHERE' => $options_template]) as $data_template) {
                $notif_template->delete($data_template);
            }
        }
    }

    /**
     * @param $options
     *
     * @return array
     */
    public static function addToTimeline($options)
    {
        $item      = $options['item'];
        $itemtypes = [];

        // The followups link the tickets of a meta-demand: the hook also runs for the changes
        // and the problems, whose ids are not ticket ids
        if (!$item instanceof \Ticket) {
            return $itemtypes;
        }

        $metaValidation = new MetademandValidation();
        $ticket_task    = new Ticket_Task();
        // A ticket of a meta-demand having other tickets: sons of tasks, or of tasks of type meta-demand (no
        // Ticket_Task row, see getFirstTicket())
        if ($item->fields['id'] > 0 && (($metaValidation->getFromDBByCrit(['tickets_id' => $item->fields['id']])
              && $metaValidation->fields['validate'] == MetademandValidation::TICKET_CREATION)
             || $ticket_task->find(['tickets_id' => $item->fields['id']])
             || $ticket_task->find(['parent_tickets_id' => $item->fields['id']])
             || self::getRelatedTickets($item->fields['id']) !== [])
            && $_SESSION['glpiactiveprofile']['interface'] == 'central'
            && ($item->fields['status'] != \Ticket::SOLVED
                && $item->fields['status'] != \Ticket::CLOSED)
            // The answer action writes a followup: the right showForm() and its submission require (the
            // followups already written are listed by getlistItems() with the read right)
            && self::canCreate()) {
            $itemtypes['interticketfollowup'] = [
                'type'  => Interticketfollowup::class,
                'class' => Interticketfollowup::class,
                'icon'  => 'ti ti-message',
                'label' => _n('Inter ticket followup', 'Inter ticket followups', 1, 'metademands'),
                'item'  => new Interticketfollowup(),
            ];
        }

        return $itemtypes;
    }

    /**
     * @return string
     */
    public static function getIcon()
    {
        return 'ti ti-message';
    }


    /**
     * First ticket of the meta-demand a ticket belongs to: the family of its inter ticket followups.
     *
     * The family is the one Ticket::getSonTickets() builds from that first ticket. Going up from a ticket:
     * - a son ticket of a task (Ticket_Task) leads to its parent ticket;
     * - a ticket of a meta-demand is the first ticket, unless it was created by a task of type meta-demand of
     *   another ticket (the parent of its meta-demand row) or launched from another meta-demand (self-parented row,
     *   son of that ticket in the core links): it leads to that ticket.
     *
     * @param int $tickets_id
     *
     * @return int|false False when the ticket belongs to no meta-demand
     */
    public static function getFirstTicket($tickets_id)
    {
        $tickets_id = (int) $tickets_id;
        $first_tickets_id = false;
        $seen = [];
        while ($tickets_id > 0 && !isset($seen[$tickets_id])) {
            $seen[$tickets_id] = true;

            $ticket_metademand = new Ticket_Metademand();
            if ($ticket_metademand->getFromDBByCrit(['tickets_id' => $tickets_id])) {
                $first_tickets_id = $tickets_id;
                $parent_tickets_id = (int) $ticket_metademand->fields['parent_tickets_id'];
                if ($parent_tickets_id <= 0 || $parent_tickets_id === $tickets_id) {
                    $parent_tickets_id = self::getLaunchingTicket($tickets_id);
                }
                $tickets_id = $parent_tickets_id;
                continue;
            }

            $ticket_task = new Ticket_Task();
            if (
                $ticket_task->getFromDBByCrit(['tickets_id' => $tickets_id])
                && (int) $ticket_task->fields['parent_tickets_id'] > 0
            ) {
                $tickets_id = (int) $ticket_task->fields['parent_tickets_id'];
                continue;
            }
            break;
        }

        return $first_tickets_id;
    }

    /**
     * Ticket of a meta-demand that launched the meta-demand of a ticket: its mother in the core links (SON_OF),
     * when that mother belongs to a meta-demand (see Ticket::getSonTickets())
     *
     * @param int $tickets_id
     *
     * @return int 0 when there is none
     */
    public static function getLaunchingTicket(int $tickets_id): int
    {
        $ticket_ticket = new \Ticket_Ticket();
        foreach ($ticket_ticket->find(['tickets_id_1' => $tickets_id, 'link' => \Ticket_Ticket::SON_OF]) as $link) {
            $mother_id = (int) $link['tickets_id_2'];
            if (
                countElementsInTable(Ticket_Metademand::getTable(), ['tickets_id' => $mother_id]) > 0
                || countElementsInTable(Ticket_Task::getTable(), ['tickets_id' => $mother_id]) > 0
            ) {
                return $mother_id;
            }
        }

        return 0;
    }


    /**
     * Other tickets of the meta-demand a ticket belongs to.
     *
     * The family is the first ticket and all its son tickets, whatever their depth or status: a
     * followup sent to "all tickets" (targets_id = 0) is stored once and reaches every one of them,
     * in the timelines (getlistItems()) as in the notifications.
     *
     * @param int $tickets_id ticket the family is seen from, left out of the result
     *
     * @return int[]
     */
    public static function getRelatedTickets($tickets_id): array
    {
        $tickets_id       = (int) $tickets_id;
        $first_tickets_id = self::getFirstTicket($tickets_id);
        if (!$first_tickets_id) {
            return [];
        }

        $ticket_metademand = new Ticket_Metademand();
        if (!$ticket_metademand->getFromDBByCrit(['tickets_id' => $first_tickets_id])) {
            return [];
        }

        $related = [(int) $first_tickets_id];
        foreach (
            Ticket::getSonTickets(
                $first_tickets_id,
                $ticket_metademand->fields['plugin_metademands_metademands_id'],
                [],
                true,
                true,
            ) as $son
        ) {
            $related[] = (int) $son['tickets_id'];
        }

        return array_values(array_diff(array_unique($related), [$tickets_id]));
    }

    /**
     * @param $items_id
     *
     * @return array
     */
    public static function getTargets($items_id)
    {
        $targets                = [];
        $first_tickets_id = self::getFirstTicket($items_id);

        if ($first_tickets_id) {
            $ticket_metademand      = new Ticket_Metademand();
            $ticket_metademand_data = $ticket_metademand->find(['tickets_id' => $first_tickets_id]);
            $tickets_found          = [];
            // If ticket is Parent : Check if all sons ticket are closed
            if (count($ticket_metademand_data)) {
                $ticket_metademand_data = reset($ticket_metademand_data);
                $tickets_found          = Ticket::getSonTickets(
                    $first_tickets_id,
                    $ticket_metademand_data['plugin_metademands_metademands_id'],
                    [],
                    true,
                );

                $ticket                 = new \Ticket();
                $targets[0]             = __('All tickets', 'metademands');
                if ($first_tickets_id != $items_id) {
                    $ticket->getFromDB($first_tickets_id);
                    $targets[$first_tickets_id] = $ticket->getFriendlyName();
                }
                foreach ($tickets_found as $ticket_found) {
                    if ($ticket_found['tickets_id'] != $items_id) {
                        if ($ticket->getFromDB($ticket_found['tickets_id'])) {
                            if ($ticket->fields['status'] != \Ticket::SOLVED
                                && $ticket->fields['status'] != \Ticket::CLOSED) {
                                $targets[$ticket_found['tickets_id']] = $ticket->getFriendlyName();
                            }
                        }


                    }
                }
            }
        }
        return $targets;
    }


    /**
     * @param $item
     *
     * @return array
     */
    public static function getlistItems($item)
    {
        $self   = new self();
        $ticket = $item['item'];

        // The timeline of a ticket only: the hook also runs for the changes and the problems,
        // whose ids are not ticket ids
        if (!$ticket instanceof \Ticket) {
            return $item;
        }

        $items_id         = $item['item']->fields['id'];
        $origin_time_line = $item['timeline'];
        $first_tickets_id = self::getFirstTicket($items_id);
        if ($first_tickets_id) {
            // A followup sent to "all tickets" is stored once, on the ticket it was written from,
            // with targets_id = 0: it belongs to every ticket of the meta-demand, this one
            // included, just like a followup whose targets_id is this ticket. Both are therefore
            // shown here without asking whether the ticket they were written from is readable --
            // what matters is that they are addressed to this one, which the core already let
            // the user read. The plugin followup READ right still gates the family-wide ones.
            $list_tickets = (Session::isCron() || self::canView())
                ? self::getRelatedTickets($items_id)
                : [];
            if (empty($list_tickets)) {
                $list_tickets = 0;
            }

            $follow  = new self();
            $follows = $follow->find([
                'OR' => [
                    [
                        'tickets_id' => $list_tickets,
                        'targets_id' => 0,
                    ],
                    ['targets_id' => $items_id],
                    ['tickets_id' => $items_id],
                ],
            ]);

            foreach ($follows as $follow) {
                $follow['can_edit']                                      = ($follow['tickets_id'] == $items_id && $follow['users_id'] == Session::getLoginUserID()) ? true : false;
                // Content written by a user: sanitized by the timeline (safe_html), never output raw
                $follow['is_content_safe']                               = false;
                $item['timeline'][self::getType() . "_" . $follow['id']] = [
                    'type'     => self::getType(),
                    'item'     => $follow,
                    'itiltype' => 'Interticketfollowup',
                ];
            }
            $document_item_obj = new Document_Item();
            //add documents to timeline
            $document_obj   = new Document();
            $doc_crit = $self->getInterAssociatedDocumentsCriteria($ticket, $list_tickets, Session::isCron());
            if ($doc_crit) {
                $document_items = $document_item_obj->find([
                    $doc_crit,
                    'timeline_position' => ['>', CommonITILObject::NO_TIMELINE],
                ]);
                foreach ($document_items as $document_item) {
                    $document_obj->getFromDB($document_item['documents_id']);

                    $date = $document_item['date'] ?? $document_item['date_creation'];

                    $item_doc = $document_obj->fields;
                    $item_doc['date'] = $date;
                    // #1476 - set date_mod and owner to attachment ones
                    $item_doc['date_mod'] = $document_item['date_mod'];
                    $item_doc['users_id'] = $document_item['users_id'];
                    $item_doc['documents_item_id'] = $document_item['id'];

                    $item_doc['timeline_position'] = $document_item['timeline_position'];
                    $docpath = GLPI_DOC_DIR . "/" . $document_obj->fields['filepath'];
                    $is_image = Document::isImage($docpath);
                    $sub_document = ['type' => 'Document_Item', 'item' => $item_doc];
                    if ($is_image) {
                        $sub_document['_is_image'] = true;
                        $sub_document['_size'] = getimagesize($docpath);
                    }
                    $item['timeline'][$document_item['itemtype'] . "_" . $document_item['items_id']]['documents'][]
                        = $sub_document;
                }
            }
        }
        return $item;
    }


    /**
     * @param $ID
     * @param $options   array
     **/
    public function showForm($ID, $options = [])
    {
        // Reached through the generic ajax/viewsubitem.php, which loads the posted parent without
        // any check, whereas the list of the targets names the tickets of its meta-demand: only for
        // a ticket the session may read, to who may write a followup (the checks replayed by
        // front/interticketfollowup.form.php on submission)
        $item = $options['parent'] ?? null;
        if (!$item instanceof \Ticket
            || !self::canCreate()
            || !$item->can($item->getID(), READ)) {
            return false;
        }

        if ($this->isNewItem()) {
            $this->getEmpty();
        }

        TemplateRenderer::getInstance()->display('@metademands/interticketfollowup_form.html.twig', [
            'item'               => $options['parent'],
            'subitem'            => $this,
            'targets_list'    => self::getTargets($item->getField('id')),
            'targets_name'    => __('Target followup', 'metademands'),
            'action'          => PLUGIN_METADEMANDS_WEBDIR . '/front/interticketfollowup.form.php',
        ]);
    }


    /**
     * Prepare input datas for adding the item
     *
     * @param array $input datas used to add the item
     *
     * @return array the modified $input array
     **/
    public function prepareInputForAdd($input)
    {
        if (empty($input['content'])
        ) {
            Session::addMessageAfterRedirect(
                __("You can't add a followup without description"),
                false,
                ERROR,
            );
            return false;
        }


        $input['_close'] = 0;

        if (!isset($input["users_id"])) {
            $input["users_id"] = 0;
            if ($uid = Session::getLoginUserID()) {
                $input["users_id"] = $uid;
            }
        }

        $itemtype                   = $input['itemtype'];
        $input['timeline_position'] = $itemtype::getTimelinePosition($input["tickets_id"], ITILFollowup::getType(), $input["users_id"]);

        if (!isset($input['date'])) {
            $input["date"] = $_SESSION["glpi_currenttime"];
        }
        return $input;
    }


    public function post_addItem()
    {
        global $CFG_GLPI;

        // Add screenshots if needed, without notification
        $this->input = $this->addFiles($this->input, [
            'force_update'  => true,
            'name'          => 'content',
            'content_field' => 'content',
            'date'          => $this->fields['date'],
        ]);

        // Add documents if needed, without notification
        $this->input = $this->addFiles($this->input, [
            'force_update' => true,
            'date'         => $this->fields['date'],
        ]);

        $donotif = !isset($this->input['_disablenotif']) && $CFG_GLPI["use_notifications"];

        //      // Check if stats should be computed after this change
        //      $no_stat = isset($this->input['_do_not_compute_takeintoaccount']);
        $no_stat = true;

        $parentitem = new \Ticket();
        $parentitem->updateDateMod(
            $this->input["tickets_id"],
            $no_stat,
            $this->input["users_id"],
        );


        //manage reopening of ITILObject
        $reopened = false;
        if (!isset($this->input['_status'])) {
            $this->input['_status'] = $parentitem->fields["status"];
        }

        if ($donotif) {
            $options = ['interticketfollowup_id' => $this->fields["id"],
                'ticket'                 => $parentitem,
                'entities_id'            => $parentitem->getEntityID(),
            ];
            NotificationEvent::raiseEvent("add_interticketfollowup", $this, $options);
        }

        // Add log entry in the ITILObject
        $changes = [
            0,
            '',
            $this->fields['id'],
        ];

        Log::history(
            $this->getField('tickets_id'),
            get_class($parentitem),
            $changes,
            $this->getType(),
            Log::HISTORY_ADD_SUBITEM,
        );
    }

    /**
     * Returns criteria that can be used to get documents related to current instance.
     *
     * @return array
     */
    public function getInterAssociatedDocumentsCriteria($item, $list_tickets, $bypass_rights = false): array
    {
        $items_id = $item->getID();
        $or_crits = [];
        // documents associated to followups
        if ($bypass_rights || self::canView()) {
            //         $fup_crits = [
            //            self::getTableField('tickets_id') => $item->getID(),
            //         ];

            $fup_crits[] = [
                'OR' => [

                    'AND' => [
                        self::getTableField('tickets_id') => $list_tickets,
                        self::getTableField('targets_id') => 0,
                    ],
                    [self::getTableField('targets_id') => $items_id],
                    [self::getTableField('tickets_id') => $items_id],

                ],
            ];


            $or_crits[] = [
                Document_Item::getTableField('itemtype') => self::getType(),
                Document_Item::getTableField('items_id') => new QuerySubQuery(
                    [
                        'SELECT' => 'id',
                        'FROM'   => self::getTable(),
                        'WHERE'  => $fup_crits,
                    ],
                ),
            ];
        }
        if (empty($or_crits)) {
            return [];
        }
        return ['OR' => $or_crits];
    }

    public static function getDefaultValues($entity = 0)
    {
        // TODO: Implement getDefaultValues() method.
    }

    public static function getItemLinkClass(): string
    {
        // Minimal implementation: default to the core Item_Ticket link class.
        return \Item_Ticket::class;
    }

    public static function getContentTemplatesParametersClassInstance(): CommonITILObjectParameters
    {
        // Minimal implementation: default to the core Ticket content-template parameters.
        return new \Glpi\ContentTemplates\Parameters\TicketParameters();
    }
}
