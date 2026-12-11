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


use Glpi\Exception\RedirectException;
use Glpi\Tests\DbTestCase;
use GlpiPlugin\Metademands\Config;
use GlpiPlugin\Metademands\Metademand;
use GlpiPlugin\Metademands\Ticket;
use ITILCategory;
use ReflectionProperty;

/**
 * "Transform a ticket into a metademand": choosing a category linked to a metademand on the
 * ticket form redirects to the wizard. The form is reloaded by an XHR when the category
 * changes, and a 302 followed inside that XHR injects the whole wizard page (header and menu
 * included) in the form: an XHR gets a script navigating the page, a normal request a 302.
 */
class TicketRedirectTest extends DbTestCase
{
    private mixed $config_backup = null;
    private int $metademands_id = 0;
    private int $category_id = 0;

    public function setUp(): void
    {
        parent::setUp();
        $this->login();

        $this->category_id = $this->createItem(ITILCategory::class, [
            'name'        => 'Redirect category',
            'entities_id' => 0,
        ])->getID();
        $this->metademands_id = $this->createItem(Metademand::class, [
            'name'              => 'Redirect metademand',
            'entities_id'       => 0,
            'object_to_create'  => 'Ticket',
            'type'              => \Ticket::DEMAND_TYPE,
            'is_order'          => 0,
            'itilcategories_id' => [$this->category_id],
        ], ['itilcategories_id'])->getID(); // stored as a JSON list

        // The configuration is cached in a static: enable the option for this test only
        $property = new ReflectionProperty(Config::class, 'instance');
        $this->config_backup = $property->getValue();
        $config = Config::getInstance();
        $config['simpleticket_to_metademand'] = 1;
        $property->setValue(null, $config);

        $_REQUEST = [
            'id'                => 0,
            'type'              => \Ticket::DEMAND_TYPE,
            'itilcategories_id' => $this->category_id,
        ];
    }

    public function tearDown(): void
    {
        (new ReflectionProperty(Config::class, 'instance'))->setValue(null, $this->config_backup);
        $_REQUEST = [];
        unset($_SERVER['HTTP_X_REQUESTED_WITH']);
        parent::tearDown();
    }

    public function testXhrGetsAScriptNavigatingToTheWizard(): void
    {
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';

        ob_start();
        Ticket::emptyTicket(new \Ticket());
        $output = ob_get_clean();

        $this->assertStringStartsWith('<script', $output);
        $this->assertStringContainsString('window.location = ', $output);
        $this->assertStringContainsString('front/wizard.form.php?itilcategories_id=' . $this->category_id, $output);
        $this->assertStringContainsString('metademands_id=' . $this->metademands_id, $output);
        // Nothing but the script: no wizard page in the response
        $this->assertStringEndsWith('</script>', $output);
    }

    public function testNormalRequestGetsARedirection(): void
    {
        try {
            ob_start();
            Ticket::emptyTicket(new \Ticket());
            ob_end_clean();
            $this->fail('A RedirectException was expected');
        } catch (RedirectException $e) {
            ob_end_clean();
            $this->assertSame(302, $e->getResponse()->getStatusCode());
            $this->assertStringContainsString(
                'front/wizard.form.php?itilcategories_id=' . $this->category_id,
                $e->getResponse()->headers->get('Location'),
            );
        }
    }
}
