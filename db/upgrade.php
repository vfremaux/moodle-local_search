<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

// Abusive PSR12 rule : adds useless spaces in string concatenation.
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceBefore
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceAfter

/**
 * Xmldb local search upgrade.
 * @param mixed $oldversion
 * @return mixed
 * @copyright 2026 Valery Fremaux
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @package local_search
 */
function xmldb_local_search_upgrade($oldversion = 0) {

    $result = true;

    if ($oldversion < 2016021300) {
        // Transfer all block settings to local scope.
        $blockconfig = get_config('block_search');
        if (!empty($blockconfig)) {
            foreach ($blockconfig as $key => $value) {
                if (!in_array($key, ['text', 'button'])) {
                    set_config($key, $value, 'local_search');
                    unset_config($key, 'block_search');
                }
            }
        }
        upgrade_plugin_savepoint(true, 2016021300, 'local', 'search');
    }

    return $result;
}
