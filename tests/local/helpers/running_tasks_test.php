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

namespace tool_vault\local\helpers;

use tool_vault\constants;
use tool_vault\local\models\backup_model;
use tool_vault\local\models\operation_model;
use tool_vault\site_backup;

/**
 * Tests for the tasks running in other processes
 *
 * @covers      \tool_vault\local\helpers\running_tasks
 * @package     tool_vault
 * @category    test
 * @copyright   2026 Marina Glancy
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class running_tasks_test extends \advanced_testcase {
    /** @var \core\lock\lock[] */
    protected $locks = [];

    /**
     * Use the lock factory where a lock held in this process can not be taken again, as if by another process
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        $CFG->lock_factory = '\core\lock\db_record_lock_factory';
    }

    /**
     * Release the locks
     */
    protected function tearDown(): void {
        foreach ($this->locks as $lock) {
            $lock->release();
        }
        $this->locks = [];
        parent::tearDown();
    }

    /**
     * Mark a scheduled task as running
     *
     * @param string $classname
     * @param bool $holdlock the process that runs the task holds its lock
     * @param string $hostname
     * @param int $pid
     */
    protected function start_scheduled_task(
        string $classname,
        bool $holdlock = true,
        string $hostname = 'otherhost',
        int $pid = 12345
    ): void {
        global $DB;
        if (!method_exists(\core\task\manager::class, 'get_running_tasks')) {
            $this->markTestSkipped('Moodle 3.9 does not record which tasks are running');
        }
        $DB->execute(
            'UPDATE {task_scheduled} SET timestarted = ?, hostname = ?, pid = ? WHERE classname = ?',
            [time() - 60, $hostname, $pid, $classname]
        );
        if ($holdlock) {
            $this->locks[] = \core\lock\lock_config::get_lock_factory('cron')->get_lock($classname, 0);
        }
    }

    /**
     * Running tasks are reported, the interrupted ones and the ones in this process are not
     */
    public function test_get_other_running_tasks(): void {
        global $DB;
        $this->assertSame([], running_tasks::get_other_running_tasks());

        $this->start_scheduled_task('\core\task\session_cleanup_task');
        $this->start_scheduled_task('\core\task\file_temp_cleanup_task', false);
        $this->start_scheduled_task('\core\task\cache_cron_task', true, gethostname(), getmypid());
        $adhocid = $DB->insert_record('task_adhoc', [
            'component' => 'core',
            'classname' => '\core\task\asynchronous_backup_task',
            'nextruntime' => time(),
            'timestarted' => time() - 60,
            'hostname' => 'otherhost',
            'pid' => 12346,
        ]);
        $this->locks[] = \core\lock\lock_config::get_lock_factory('cron')->get_lock('adhoc_' . $adhocid, 0);

        $tasks = running_tasks::get_other_running_tasks();
        $this->assertEqualsCanonicalizing(
            ['\core\task\session_cleanup_task', '\core\task\asynchronous_backup_task'],
            array_column($tasks, 'classname')
        );
    }

    /**
     * A restore fails when the tasks are still running after the timeout
     */
    public function test_wait_fails_on_timeout(): void {
        $this->start_scheduled_task('\core\task\session_cleanup_task');
        $operation = $this->create_site_backup();
        try {
            running_tasks::wait($operation, true, 0);
            $this->fail('Exception expected');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_taskstillrunning', $e->errorcode);
            $this->assertStringContainsString('core\task\session_cleanup_task', $e->getMessage());
        }
    }

    /**
     * A backup continues with a warning when the tasks are still running after the timeout
     */
    public function test_wait_warns_on_timeout(): void {
        $this->start_scheduled_task('\core\task\session_cleanup_task');
        $operation = $this->create_site_backup();
        running_tasks::wait($operation, false, 0);
        $logs = $this->get_logs($operation);
        $this->assertCount(1, $logs);
        $this->assertSame(constants::LOGLEVEL_WARNING, $logs[0]->loglevel);
        $this->assertStringContainsString('core\task\session_cleanup_task', $logs[0]->message);
    }

    /**
     * Nothing is logged when no other tasks are running
     */
    public function test_wait_without_running_tasks(): void {
        $operation = $this->create_site_backup();
        running_tasks::wait($operation, true, 0);
        $this->assertSame([], $this->get_logs($operation));
    }

    /**
     * Create a backup to log to
     *
     * @return site_backup
     */
    protected function create_site_backup(): site_backup {
        $backup = new backup_model((object)['status' => constants::STATUS_INPROGRESS]);
        $backup->save();
        return new site_backup($backup);
    }

    /**
     * Log entries of the operation
     *
     * @param site_backup $operation
     * @return \stdClass[]
     */
    protected function get_logs(site_backup $operation): array {
        global $DB;
        return array_values($DB->get_records(operation_model::LOGTABLE, ['operationid' => $operation->get_model()->id], 'id'));
    }
}
