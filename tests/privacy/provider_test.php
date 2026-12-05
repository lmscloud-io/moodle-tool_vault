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
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use tool_vault\constants;
use tool_vault\local\models\operation_model;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_vault\privacy\provider::class)]
/**
 * Tests for the privacy provider
 *
 * @covers      \tool_vault\privacy\provider
 * @package     tool_vault
 * @category    test
 * @copyright   2026 Marina Glancy
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    /** @var \stdClass */
    protected $user1;
    /** @var \stdClass */
    protected $user2;
    /** @var int[] operation ids by name */
    protected $ops = [];

    /**
     * Create operations started by two administrators
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->user1 = $this->getDataGenerator()->create_user(['email' => 'admin1@example.com']);
        $this->user2 = $this->getDataGenerator()->create_user(['email' => 'admin2@example.com']);
        $u1 = ['fullname' => fullname($this->user1), 'email' => $this->user1->email];

        $this->ops['backup1'] = $this->create_operation('backup', ['usercreated' => $this->user1->id, 'description' => 'B1'] + $u1);
        $this->ops['precheck1'] = $this->create_operation('backupdryrun', ['usercreated' => $this->user1->id] + $u1);
        $this->ops['restore1'] = $this->create_operation('restore', ['id' => $this->user1->id, 'username' => 'u1'] + $u1);
        // Restore by somebody else whose user id now belongs to user2 (the users table was replaced by the restore).
        $this->ops['restoreother'] = $this->create_operation('restore', [
            'id' => $this->user2->id, 'username' => 'other', 'fullname' => 'Other Admin', 'email' => 'other@example.com',
        ]);
        $this->ops['backup2'] = $this->create_operation('backup', [
            'usercreated' => $this->user2->id, 'fullname' => fullname($this->user2), 'email' => $this->user2->email,
        ]);
        $this->ops['dryrun'] = $this->create_operation('dryrun', [], [
            'metadata' => ['userid' => 5, 'name' => 'Source Admin', 'email' => 'source@example.com', 'wwwroot' => 'x'],
        ]);
    }

    /**
     * Insert an operation
     *
     * @param string $type
     * @param array $details
     * @param array $remotedetails
     * @return int
     */
    protected function create_operation(string $type, array $details, array $remotedetails = []): int {
        global $DB;
        return $DB->insert_record(operation_model::TABLE, [
            'type' => $type,
            'backupkey' => strtoupper(random_string(10)),
            'status' => constants::STATUS_FINISHED,
            'timecreated' => time(),
            'timemodified' => time(),
            'details' => json_encode($details),
            'remotedetails' => $remotedetails ? json_encode($remotedetails) : null,
        ]);
    }

    /**
     * Details of an operation
     *
     * @param string $name
     * @param string $field
     * @return array
     */
    protected function get_details(string $name, string $field = 'details'): array {
        global $DB;
        return json_decode($DB->get_field(operation_model::TABLE, $field, ['id' => $this->ops[$name]]), true);
    }

    /**
     * The plugin is compliant with the privacy API
     */
    public function test_all_providers_compliant(): void {
        $this->assertTrue((new \core_privacy\manager())->component_is_compliant('tool_vault'));
    }

    /**
     * The metadata describes the operations table and the external location, all strings exist
     */
    public function test_get_metadata(): void {
        $items = provider::get_metadata(new collection('tool_vault'))->get_collection();
        $names = array_map(fn($item) => $item->get_name(), $items);
        $this->assertEqualsCanonicalizing([operation_model::TABLE, 'lmsvault.io'], $names);
        foreach ($items as $item) {
            $strings = array_merge([$item->get_summary()], array_values($item->get_privacy_fields()));
            foreach ($strings as $string) {
                $this->assertTrue(get_string_manager()->string_exists($string, 'tool_vault'), $string);
            }
        }
    }

    /**
     * Contexts and users that have data
     */
    public function test_get_contexts_and_users(): void {
        $systemcontext = \context_system::instance();
        $this->assertEquals([$systemcontext->id], provider::get_contexts_for_userid($this->user1->id)->get_contextids());
        $this->assertEquals([$systemcontext->id], provider::get_contexts_for_userid($this->user2->id)->get_contextids());
        $user3 = $this->getDataGenerator()->create_user();
        $this->assertEmpty(provider::get_contexts_for_userid($user3->id)->get_contextids());

        $userlist = new userlist($systemcontext, 'tool_vault');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$this->user1->id, $this->user2->id], $userlist->get_userids());

        $userlist = new userlist(\context_user::instance($this->user1->id), 'tool_vault');
        provider::get_users_in_context($userlist);
        $this->assertEmpty($userlist->get_userids());
    }

    /**
     * Export the operations of a user, a restore by another person with the same user id is not exported
     */
    public function test_export_user_data(): void {
        $systemcontext = \context_system::instance();
        $this->export_context_data_for_user($this->user1->id, $systemcontext, 'tool_vault');
        $data = writer::with_context($systemcontext)->get_data([get_string('privacy:operations', 'tool_vault')]);
        $this->assertEquals(['backup', 'backupdryrun', 'restore'], array_column($data->operations, 'type'));
        $this->assertEquals('B1', $data->operations[0]->description);
        $this->assertEquals('admin1@example.com', $data->operations[2]->email);

        writer::reset();
        $this->export_context_data_for_user($this->user2->id, $systemcontext, 'tool_vault');
        $data = writer::with_context($systemcontext)->get_data([get_string('privacy:operations', 'tool_vault')]);
        $this->assertEquals(['backup'], array_column($data->operations, 'type'));
    }

    /**
     * Delete the data of one user
     */
    public function test_delete_data_for_user(): void {
        $contextlist = new approved_contextlist($this->user1, 'tool_vault', [\context_system::instance()->id]);
        provider::delete_data_for_user($contextlist);

        $this->assertSame(['description' => 'B1'], $this->get_details('backup1'));
        $this->assertSame([], $this->get_details('precheck1'));
        $this->assertSame([], $this->get_details('restore1'));
        $this->assertSame('other@example.com', $this->get_details('restoreother')['email']);
        $this->assertSame('admin2@example.com', $this->get_details('backup2')['email']);
    }

    /**
     * Delete the data of a list of users
     */
    public function test_delete_data_for_users(): void {
        $userlist = new approved_userlist(\context_system::instance(), 'tool_vault', [$this->user2->id]);
        provider::delete_data_for_users($userlist);

        $this->assertSame([], $this->get_details('backup2'));
        $this->assertSame('other@example.com', $this->get_details('restoreother')['email']);
        $this->assertSame('admin1@example.com', $this->get_details('backup1')['email']);
    }

    /**
     * Delete the data of all users, including the administrator who made the restored backup
     */
    public function test_delete_data_for_all_users_in_context(): void {
        provider::delete_data_for_all_users_in_context(\context_user::instance($this->user1->id));
        $this->assertSame('admin1@example.com', $this->get_details('backup1')['email']);

        provider::delete_data_for_all_users_in_context(\context_system::instance());
        foreach (['backup1', 'precheck1', 'restore1', 'restoreother', 'backup2'] as $name) {
            $this->assertEmpty(array_intersect_key($this->get_details($name), array_flip(provider::USER_KEYS)), $name);
        }
        $this->assertSame(['userid' => 5, 'wwwroot' => 'x'], $this->get_details('dryrun', 'remotedetails')['metadata']);
    }
}
