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

use tool_vault\api;
use tool_vault\constants;
use tool_vault\local\models\operation_model;
use tool_vault\reportbuilder\local\entities\operation;

/**
 * Data generator for tool_vault
 *
 * @package    tool_vault
 * @category   test
 * @copyright  2026 Marina Glancy
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tool_vault_generator extends component_generator_base {
    /**
     * Create a backup, restore or restore pre-check on this site, without its logs
     *
     * @param array $record type (backup, restore or dryrun), status, description, backupkey, encrypted,
     *     totalsize (in bytes), timecreated, duration (in seconds, the operation started when it was created)
     * @return operation_model
     */
    public function create_operation(array $record): operation_model {
        global $DB;
        $type = $record['type'] ?? 'backup';
        $class = operation::TYPES[$type] ?? null;
        if (!$class) {
            throw new coding_exception('Unknown operation type: ' . $type);
        }
        $backupkey = (string)($record['backupkey'] ?? strtoupper(random_string(32)));
        $info = [
            'description' => (string)($record['description'] ?? ''),
            'encrypted' => !empty($record['encrypted']),
        ];
        if (isset($record['totalsize']) && $record['totalsize'] !== '') {
            $info['totalsize'] = (int)$record['totalsize'];
        }
        $timecreated = (int)($record['timecreated'] ?? time());
        $row = (object)[
            'type' => $type,
            'backupkey' => $backupkey,
            'status' => $record['status'] ?? constants::STATUS_FINISHED,
            'timecreated' => $timecreated,
            'timemodified' => $timecreated,
        ];
        if ($type === 'backup') {
            $row->details = json_encode($info);
        } else {
            $row->details = json_encode([]);
            $row->remotedetails = json_encode([
                'backupkey' => $backupkey,
                'status' => constants::STATUS_FINISHED,
                'info' => $info,
                'timecreated' => $timecreated,
            ]);
        }
        if (isset($record['duration']) && $record['duration'] !== '') {
            $row->timestarted = $timecreated;
            $row->timefinished = $timecreated + (int)$record['duration'];
            $row->timemodified = $row->timefinished;
        }
        $row->id = $DB->insert_record(operation_model::TABLE, $row);
        return new $class($row);
    }

    /**
     * Add a backup to the cached list of the remote backups, so that the list can be displayed without the API
     *
     * Also sets an API key if there is none. Tags are only shown when the API key allows to view them,
     * this is enabled when a backup with tags is added.
     *
     * @param array $record description, backupkey, encrypted, totalsize (in bytes), tags (comma-separated), timecreated
     * @return array the remote backup as it would be returned by the API
     */
    public function create_remote_backup(array $record): array {
        if (!api::is_registered()) {
            api::set_api_key('behat');
        }
        $timecreated = (int)($record['timecreated'] ?? time());
        $tags = array_values(array_filter(array_map('trim', explode(',', (string)($record['tags'] ?? '')))));
        $backup = [
            'backupkey' => (string)($record['backupkey'] ?? strtoupper(random_string(32))),
            'status' => constants::STATUS_FINISHED,
            'info' => [
                'description' => (string)($record['description'] ?? ''),
                'encrypted' => !empty($record['encrypted']),
                'totalsize' => (int)($record['totalsize'] ?? 0),
                'timefinished' => $timecreated,
                'tags' => $tags,
            ],
            'timecreated' => $timecreated,
            'timemodified' => $timecreated,
        ];
        $backups = json_decode(api::get_config('cachedremotebackups') ?? '[]', true) ?: [];
        $backups[] = $backup;
        api::store_config('cachedremotebackups', json_encode($backups));
        api::store_config('cachedremotebackupstime', time());
        if ($tags) {
            api::store_config('canviewtags', '1');
        }
        return $backup;
    }
}
