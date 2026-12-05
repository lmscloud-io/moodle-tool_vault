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

namespace tool_vault;

use tool_vault\local\models\operation_model;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/admin/tool/vault/db/upgradelib.php');

#[\PHPUnit\Framework\Attributes\CoversFunction('tool_vault_fill_operation_times')]
/**
 * Tests for the upgrade helper functions
 *
 * @covers      ::tool_vault_fill_operation_times
 * @package     tool_vault
 * @category    test
 * @copyright   2026 Marina Glancy
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class upgradelib_test extends \advanced_testcase {
    /**
     * Create an operation with logs at the given times
     *
     * @param string $status
     * @param int[] $logtimes
     * @param array $extra
     * @return int
     */
    protected function create_operation(string $status, array $logtimes, array $extra = []): int {
        global $DB;
        $id = $DB->insert_record(operation_model::TABLE, $extra + [
            'type' => 'backup',
            'status' => $status,
            'timecreated' => 1000,
            'timemodified' => 1000,
        ]);
        foreach ($logtimes as $time) {
            $DB->insert_record(operation_model::LOGTABLE, ['operationid' => $id, 'timecreated' => $time, 'message' => 'x']);
        }
        return $id;
    }

    /**
     * The start and finish time of the finished operations are taken from their first and last log entries
     */
    public function test_fill_operation_times(): void {
        global $DB;
        $this->resetAfterTest();
        $finished = $this->create_operation(constants::STATUS_FINISHED, [1200, 1100, 1500]);
        $nologs = $this->create_operation(constants::STATUS_FINISHED, []);
        $failed = $this->create_operation(constants::STATUS_FAILED, [1100, 99999]);
        $inprogress = $this->create_operation(constants::STATUS_INPROGRESS, [1100]);
        $filled = $this->create_operation(
            constants::STATUS_FINISHED,
            [1100, 1500],
            ['timestarted' => 1300, 'timefinished' => 1400]
        );

        tool_vault_fill_operation_times();

        $times = $DB->get_records(operation_model::TABLE, null, '', 'id, timestarted, timefinished');
        $this->assertEquals([1100, 1500], [$times[$finished]->timestarted, $times[$finished]->timefinished]);
        $this->assertEquals([null, null], [$times[$nologs]->timestarted, $times[$nologs]->timefinished]);
        $this->assertEquals([null, null], [$times[$failed]->timestarted, $times[$failed]->timefinished]);
        $this->assertEquals([null, null], [$times[$inprogress]->timestarted, $times[$inprogress]->timefinished]);
        $this->assertEquals([1300, 1400], [$times[$filled]->timestarted, $times[$filled]->timefinished]);
    }
}
