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

use Config as CoreConfig;

/**
 * Values stored escaped by the former versions of GLPI and of the plugin
 * (« Numéro d\'inventaire », « <p class=\"x\">L:\\Commun</p> », « ligne 1\r\nligne 2 »).
 *
 * Run once at upgrade: every text column of the tables of the plugin is checked, and only the
 * values that are recognizably escaped are restored. The other backslashes (Windows paths such
 * as « L:\Commun », JSON) are kept.
 */
class LegacyEscaping
{
    /** Configuration key (context plugin:metademands) set once the values have been restored */
    private const DONE_KEY = 'legacy_escaping_restored';

    private const CONTEXT = 'plugin:metademands';

    /**
     * Restore the escaped values of the tables of the plugin, once
     *
     * @return int number of restored values
     */
    public static function restoreValues(): int
    {
        global $DB;

        if (CoreConfig::getConfigurationValue(self::CONTEXT, self::DONE_KEY)) {
            return 0;
        }

        $columns = $DB->request([
            'SELECT' => ['TABLE_NAME', 'COLUMN_NAME'],
            'FROM'   => 'information_schema.columns',
            'WHERE'  => [
                'TABLE_SCHEMA' => $DB->dbdefault,
                'TABLE_NAME'   => ['LIKE', 'glpi\\_plugin\\_metademands\\_%'],
                'DATA_TYPE'    => ['char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext'],
            ],
        ]);

        $restored = 0;
        foreach ($columns as $column) {
            $table = $column['TABLE_NAME'];
            $field = $column['COLUMN_NAME'];
            if (!$DB->fieldExists($table, 'id', false)) {
                continue;
            }

            $rows = $DB->request([
                'SELECT' => ['id', $field],
                'FROM'   => $table,
                'WHERE'  => [$field => ['LIKE', '%\\\\%']],
            ]);
            foreach ($rows as $row) {
                $value = (string) $row[$field];
                $new   = self::restore($value);
                if ($new !== $value) {
                    $DB->update($table, [$field => $new], ['id' => $row['id']]);
                    $restored++;
                }
            }
        }

        CoreConfig::setConfigurationValues(self::CONTEXT, [self::DONE_KEY => 1]);

        return $restored;
    }

    /**
     * Forget that the values have been restored (the tables are dropped)
     */
    public static function uninstall(): void
    {
        CoreConfig::deleteConfigurationValues(self::CONTEXT, [self::DONE_KEY]);
    }

    /**
     * Value without its escaping, or the value itself when it is not recognizably escaped
     */
    public static function restore(string $value): string
    {
        if (!str_contains($value, '\\') || self::isJson($value)) {
            return $value;
        }

        // Backslashes that do not start an escape sequence: the value was not escaped as a whole
        // (Windows path...), only its escaped quotes are restored
        $without_pairs = str_replace('\\\\', '', $value);
        if (preg_match('/\\\\(?![\'"nr])/', $without_pairs) === 1) {
            return preg_replace('/\\\\([\'"])/', '$1', $value) ?? $value;
        }

        // Every backslash starts an escape sequence: restored when it is clearly an escaped value
        // (escaped quote, doubled backslash or escaped line break), never for a lone « \n »
        if (
            preg_match('/\\\\[\'"]/', $without_pairs) !== 1
            && !str_contains($value, '\\\\')
            && !str_contains($value, '\\r\\n')
        ) {
            return $value;
        }

        return preg_replace_callback(
            '/\\\\([\\\\\'"nr])/',
            static fn(array $m): string => match ($m[1]) {
                'n'     => "\n",
                'r'     => "\r",
                default => $m[1],
            },
            $value,
        ) ?? $value;
    }

    private static function isJson(string $value): bool
    {
        $first = ltrim($value)[0] ?? '';

        return in_array($first, ['[', '{'], true) && json_validate($value);
    }
}
