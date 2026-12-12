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

use CommonDBTM;
use Session;

/**
 * Class Menu
 */
class Menu extends CommonDBTM
{
    public static string $rightname = 'plugin_metademands';

    /**
     * @return string
     */
    public static function getMenuName()
    {
        return _n('Meta-Demand', 'Meta-Demands', 2, 'metademands');
    }

    /**
     * @return array
     */
    public static function getMenuContent()
    {
        $menu                    = [];
        $menu['title']           = self::getMenuName();
        //        $menu['links']['lists']  = "";
        if (Metademand::canCreate()) {
            $menu['page']            = Metademand::getSearchURL(false);
            $menu['links']['search'] = Metademand::getSearchURL(false);
            $image                 = "<i class='ti ti-share' title='" . __s('Create a metademand', 'metademands') . "'></i>&nbsp;" . __s('Create a metademand', 'metademands');
            $menu['links'][$image] = Wizard::getFormURL(false);

        } elseif (Session::haveRight(Profile::RIGHT_CREATEMETA, READ)) {
            $menu['page']            = Wizard::getFormURL(false);
            $image                 = "<i class='ti ti-share' title='" . __s('Create a metademand', 'metademands') . "'></i>&nbsp;" . __s('Create a metademand', 'metademands');
            $menu['links'][$image] = Wizard::getFormURL(false);
        }

        if (Metademand::canCreate()) {
            $menu['links']['add'] = '/plugins/metademands/front/setup.templates.php?add=1';
        }
        if (Session::haveRight(\Config::$rightname, UPDATE)) {
            //Entry icon in breadcrumb
            $menu['links']['config'] = Config::getFormURL(false);
        }

        if (Metademand::canCreate()) {
            $menu['links']['template'] = '/plugins/metademands/front/setup.templates.php?add=0';
            $image                 = "<i class='ti ti-upload' title='" . __s('Import metademands', 'metademands') . "'></i>&nbsp;" . __s('Import metademands', 'metademands');
            $menu['links'][$image] = Export::getFormURL(false) . "?import_form=1";

            $image                 = "<i class='" . TextAssistant::getIcon() . "' title='" . __s('Text assistant', 'metademands') . "'></i>&nbsp;" . __s('Text assistant', 'metademands');
            $menu['links'][$image] = TextAssistant::getFormURL(false);
        }

        if ((Session::haveRight(Metademand::$rightname, READ)
            || Session::haveRight(Profile::RIGHT_FILLFORM, READ))) {
            $image                 = "<i class='ti ti-edit' title='" . __s('My metademands', 'metademands') . "'></i>&nbsp;" . __s('My metademands', 'metademands');
            $menu['links'][$image] = Stepform::getSearchURL(false);
        }

        $menu['icon'] = self::getIcon();

        return $menu;
    }

    public static function getIcon()
    {
        return "ti ti-share";
    }

    public static function removeRightsFromSession()
    {
        if (isset($_SESSION['glpimenu']['helpdesk']['types'][Menu::class])) {
            unset($_SESSION['glpimenu']['helpdesk']['types'][Menu::class]);
        }
        if (isset($_SESSION['glpimenu']['helpdesk']['content'][Menu::class])) {
            unset($_SESSION['glpimenu']['helpdesk']['content'][Menu::class]);
        }
    }
}
