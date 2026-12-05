<?php
// This file is part of plugin tool_vault - https://lmsvault.io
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Helper functions for the upgrade steps
 *
 * @package     tool_vault
 * @category    upgrade
 * @copyright   2026 Marina Glancy
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Fill the start and finish time of the finished operations from their first and last log entries
 *
 * Operations without logs are left unchanged.
 *
 * @return void
 */
function tool_vault_fill_operation_times(): void {
    global $DB;
    $sql = "UPDATE {tool_vault_operation}
               SET timestarted = (SELECT MIN(l.timecreated) FROM {tool_vault_log} l
                                   WHERE l.operationid = {tool_vault_operation}.id),
                   timefinished = (SELECT MAX(l.timecreated) FROM {tool_vault_log} l
                                    WHERE l.operationid = {tool_vault_operation}.id)
             WHERE status = :status AND timestarted IS NULL AND timefinished IS NULL";
    $DB->execute($sql, ['status' => 'finished']);
}
