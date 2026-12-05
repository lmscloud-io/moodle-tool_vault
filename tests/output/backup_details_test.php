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

namespace tool_vault\output;

use tool_vault\constants;
use tool_vault\local\models\backup_model;

/**
 * Tests for the backup details output
 *
 * @covers      \tool_vault\output\backup_details
 * @package     tool_vault
 * @category    test
 * @copyright   2026 Marina Glancy
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class backup_details_test extends \advanced_testcase {
    /**
     * Export details of a local backup (without the remote backup information)
     *
     * @param array $details details of the backup model
     * @return array
     */
    protected function export_local_backup(array $details): array {
        global $PAGE;
        $backup = new backup_model((object)['status' => constants::STATUS_FINISHED, 'backupkey' => 'abcdef']);
        $backup->set_details($details)->save();
        return (new backup_details($backup, null, false, true))->export_for_template($PAGE->get_renderer('tool_vault'));
    }

    /**
     * The size stored when the backup finished is formatted
     */
    public function test_local_backup_total_size(): void {
        $this->resetAfterTest();
        $this->assertSame(display_size(123456789), $this->export_local_backup(['totalsize' => 123456789])['totalsizestr']);
    }

    /**
     * Backups made before the size was stored show no size
     */
    public function test_local_backup_without_total_size(): void {
        $this->resetAfterTest();
        $this->assertSame('', $this->export_local_backup([])['totalsizestr']);
    }
}
