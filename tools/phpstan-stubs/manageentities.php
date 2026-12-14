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

/**
 * PHPStan-only stub for the optional `manageentities` plugin dependency.
 *
 * The contract information field (Fields\Contractinformation) shows the contract badges
 * of the customer the Manageentities plugin draws, when that plugin is active. This
 * stub lets static analysis resolve its classes without relying on the manageentities
 * plugin being present on disk, as the datainjection stub does. It is never loaded at
 * runtime and is stripped from the release archive (tools/).
 */

namespace GlpiPlugin\Manageentities;

class Entity extends \CommonDBTM
{
    public static string $rightname = 'plugin_manageentities';

    /**
     * @return array<int, string> {entities_id: name}
     */
    public static function getSelectableClients(): array
    {
        return [];
    }
}

class CustomerSummary
{
    /**
     * @param array<int|string> $entities
     */
    public static function countOngoingContracts(array $entities): int
    {
        return 0;
    }

    public static function showContractBadges(int $entities_id): void {}
}
