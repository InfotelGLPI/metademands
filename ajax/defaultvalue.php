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

use GlpiPlugin\Metademands\Field;
use GlpiPlugin\Metademands\FieldOption;
use GlpiPlugin\Metademands\Metademand;

header("Content-Type: text/html; charset=UTF-8");

Html::header_nocache();

// Widget of the value an option gives by default to the field chosen in the option form
// (FieldOption::showLinkHtml()). Field is a CommonDBChild: check() resolves the metademand
// and its entity boundary.
Session::checkRight(Metademand::$rightname, UPDATE);

$fields_id = (int) ($_POST['default_field_id'] ?? 0);
if ($fields_id > 0) {
    $field = new Field();
    $field->check($fields_id, READ);
    FieldOption::showDefaultValueWidget($fields_id, '');
}
