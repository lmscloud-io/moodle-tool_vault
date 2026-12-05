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

namespace tool_vault\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use tool_vault\local\models\operation_model;

/**
 * Privacy Subsystem for tool_vault
 *
 * Backups, restores and backup pre-checks store the name and email address of the administrator who started them.
 * Restores and restore pre-checks store the metadata of the backup, which has the name and email address of the
 * administrator who made the backup on the original site.
 *
 * @package    tool_vault
 * @copyright  2024 Marina Glancy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** @var string[] types of the operations that store the administrator who started them */
    const TYPES_WITH_USER = ['backup', 'backupdryrun', 'restore'];

    /** @var string[] types of the operations that store the metadata of the backup */
    const TYPES_WITH_METADATA = ['restore', 'dryrun'];

    /** @var string[] keys in the details of an operation that identify the administrator who started it */
    const USER_KEYS = ['usercreated', 'id', 'username', 'fullname', 'email'];

    /**
     * Returns meta data about this system.
     *
     * @param collection $collection The initialised collection to add items to.
     * @return collection A listing of user data stored through this system.
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(
            operation_model::TABLE,
            [
                'details' => 'privacy:metadata:operation:details',
                'remotedetails' => 'privacy:metadata:operation:remotedetails',
                'timecreated' => 'privacy:metadata:operation:timecreated',
            ],
            'privacy:metadata:operation'
        );

        $collection->add_external_location_link(
            'lmsvault.io',
            [
                '*' => 'privacy:metadata:alldata',
            ],
            'privacy:metadata:lmsvault'
        );

        return $collection;
    }

    /**
     * Get the list of contexts that contain user information for the specified user.
     *
     * @param int $userid The user to search.
     * @return contextlist The contextlist containing the list of contexts used in this plugin.
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        if (self::get_user_operations($userid)) {
            $contextlist->add_system_context();
        }
        return $contextlist;
    }

    /**
     * Get the list of users who have data within a context.
     *
     * @param userlist $userlist The userlist containing the list of users who have data in this context/plugin combination.
     */
    public static function get_users_in_context(userlist $userlist) {
        if (!$userlist->get_context() instanceof \context_system) {
            return;
        }
        $userids = [];
        foreach (self::get_operations_with_user() as $record) {
            if ($userid = self::get_operation_user($record)) {
                $userids[$userid] = $userid;
            }
        }
        $userlist->add_users(array_values($userids));
    }

    /**
     * Export all user data for the specified user, in the specified contexts.
     *
     * @param approved_contextlist $contextlist The approved contexts to export information for.
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        if (!self::has_system_context($contextlist->get_contexts())) {
            return;
        }
        $operations = [];
        foreach (self::get_user_operations($contextlist->get_user()->id) as $record) {
            $details = self::decode($record->details);
            $operations[] = (object)[
                'type' => $record->type,
                'status' => $record->status,
                'backupkey' => $record->backupkey,
                'description' => $details['description'] ?? '',
                'timecreated' => transform::datetime($record->timecreated),
                'fullname' => $details['fullname'] ?? '',
                'email' => $details['email'] ?? '',
            ];
        }
        if ($operations) {
            writer::with_context(\context_system::instance())->export_data(
                [get_string('privacy:operations', 'tool_vault')],
                (object)['operations' => $operations]
            );
        }
    }

    /**
     * Delete all data for all users in the specified context.
     *
     * Operations are kept as the history of the site, only the information about the administrators is removed.
     *
     * @param \context $context The specific context to delete data for.
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        if (!$context instanceof \context_system) {
            return;
        }
        foreach (self::get_operations_with_user() as $record) {
            self::anonymise_operation($record);
        }

        [$sql, $params] = $DB->get_in_or_equal(self::TYPES_WITH_METADATA);
        $records = $DB->get_recordset_select(operation_model::TABLE, "type {$sql}", $params, 'id', 'id, remotedetails');
        foreach ($records as $record) {
            $remotedetails = self::decode($record->remotedetails);
            if (isset($remotedetails['metadata']['email']) || isset($remotedetails['metadata']['name'])) {
                // The user id is kept, the restore uses it to preserve the data of the excluded plugins.
                unset($remotedetails['metadata']['email'], $remotedetails['metadata']['name']);
                $DB->update_record(operation_model::TABLE, ['id' => $record->id, 'remotedetails' => json_encode($remotedetails)]);
            }
        }
        $records->close();
    }

    /**
     * Delete all user data for the specified user, in the specified contexts.
     *
     * @param approved_contextlist $contextlist The approved contexts and user information to delete information for.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        if (!self::has_system_context($contextlist->get_contexts())) {
            return;
        }
        foreach (self::get_user_operations($contextlist->get_user()->id) as $record) {
            self::anonymise_operation($record);
        }
    }

    /**
     * Delete multiple users within a single context.
     *
     * @param approved_userlist $userlist The approved context and user information to delete information for.
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        if (!$userlist->get_context() instanceof \context_system) {
            return;
        }
        $userids = $userlist->get_userids();
        foreach (self::get_operations_with_user() as $record) {
            if (in_array(self::get_operation_user($record), $userids)) {
                self::anonymise_operation($record);
            }
        }
    }

    /**
     * Is the system context in the list
     *
     * @param \context[] $contexts
     * @return bool
     */
    protected static function has_system_context(array $contexts): bool {
        foreach ($contexts as $context) {
            if ($context instanceof \context_system) {
                return true;
            }
        }
        return false;
    }

    /**
     * Decode JSON from the database
     *
     * @param string|null $json
     * @return array
     */
    protected static function decode(?string $json): array {
        $data = json_decode((string)$json, true);
        return is_array($data) ? $data : [];
    }

    /**
     * All operations that store the administrator who started them
     *
     * @return \stdClass[]
     */
    protected static function get_operations_with_user(): array {
        global $DB;
        [$sql, $params] = $DB->get_in_or_equal(self::TYPES_WITH_USER);
        return $DB->get_records_select(
            operation_model::TABLE,
            "type {$sql}",
            $params,
            'timecreated, id',
            'id, type, status, backupkey, timecreated, details'
        );
    }

    /**
     * Operations started by the given user
     *
     * @param int $userid
     * @return \stdClass[]
     */
    protected static function get_user_operations(int $userid): array {
        return array_filter(self::get_operations_with_user(), function ($record) use ($userid) {
            return self::get_operation_user($record) === $userid;
        });
    }

    /**
     * The user on this site who started the operation
     *
     * A restore replaces the users table, so after it the stored id may belong to another person. A restore
     * only belongs to the user with this id if their email address is the same as the stored one.
     *
     * @param \stdClass $record
     * @return int|null
     */
    protected static function get_operation_user(\stdClass $record): ?int {
        global $DB;
        $details = self::decode($record->details);
        $userid = (int)($details['usercreated'] ?? $details['id'] ?? 0);
        if (!$userid) {
            return null;
        }
        if ($record->type === 'restore') {
            $email = $DB->get_field('user', 'email', ['id' => $userid]);
            if ($email === false || \core_text::strtolower($email) !== \core_text::strtolower($details['email'] ?? '')) {
                return null;
            }
        }
        return $userid;
    }

    /**
     * Remove the information about the administrator who started the operation
     *
     * @param \stdClass $record
     */
    protected static function anonymise_operation(\stdClass $record) {
        global $DB;
        $details = self::decode($record->details);
        $anonymised = array_diff_key($details, array_fill_keys(self::USER_KEYS, true));
        if ($anonymised !== $details) {
            $DB->update_record(operation_model::TABLE, ['id' => $record->id, 'details' => json_encode($anonymised)]);
        }
    }
}
