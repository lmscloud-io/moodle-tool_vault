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
use tool_vault\local\operations\operation_base;

/**
 * Tasks that are running in other processes during a backup or restore
 *
 * While a backup or restore is in progress, new cron processes do not start, but the tasks that were already
 * running continue, and they can change the database and the files.
 *
 * @package    tool_vault
 * @copyright  2026 Marina Glancy
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class running_tasks {
    /**
     * Scheduled and ad hoc tasks that are running in other processes
     *
     * A task that has the start time but whose lock is free is not running: its process was interrupted.
     * Moodle 3.9 does not record which tasks are running, nothing is returned there.
     *
     * @return \stdClass[] records from \core\task\manager::get_running_tasks()
     */
    public static function get_other_running_tasks(): array {
        if (!method_exists(\core\task\manager::class, 'get_running_tasks')) {
            return [];
        }
        $lockfactory = \core\lock\lock_config::get_lock_factory('cron');
        $tasks = [];
        foreach (\core\task\manager::get_running_tasks() as $task) {
            if ((int)$task->pid === getmypid() && $task->hostname === gethostname()) {
                // This process, for example the tool_vault cron task that runs this backup.
                continue;
            }
            $lockname = $task->type === 'adhoc' ? 'adhoc_' . $task->id : $task->classname;
            if ($lock = $lockfactory->get_lock($lockname, 0)) {
                $lock->release();
                continue;
            }
            $tasks[] = $task;
        }
        return $tasks;
    }

    /**
     * Wait until the tasks running in other processes finish
     *
     * @param operation_base $operation backup or restore that is waiting
     * @param bool $failontimeout throw an exception if the tasks are still running after the timeout,
     *     otherwise add a warning to the log
     * @param int $timeout in seconds
     * @param int $interval how often to check, in seconds
     * @throws \moodle_exception
     */
    public static function wait(
        operation_base $operation,
        bool $failontimeout,
        int $timeout = constants::RUNNING_TASKS_TIMEOUT,
        int $interval = 10
    ): void {
        $timestart = time();
        $lastnames = null;
        while ($tasks = self::get_other_running_tasks()) {
            $names = implode(', ', array_unique(array_map(function ($task) {
                return ltrim($task->classname, '\\');
            }, $tasks)));
            if (time() - $timestart >= $timeout) {
                $a = (object)['minutes' => round($timeout / MINSECS), 'tasks' => $names];
                if ($failontimeout) {
                    throw new \moodle_exception('error_taskstillrunning', 'tool_vault', '', $a);
                }
                $operation->add_to_log(get_string('warning_taskstillrunning', 'tool_vault', $a), constants::LOGLEVEL_WARNING);
                return;
            }
            if ($names !== $lastnames) {
                $operation->add_to_log('Waiting for the tasks running in other processes to finish: ' . $names);
                $lastnames = $names;
            }
            sleep($interval);
        }
        if ($lastnames !== null) {
            $operation->add_to_log('The tasks running in other processes have finished');
        }
    }
}
