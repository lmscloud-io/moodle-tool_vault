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

use tool_vault\local\helpers\ui;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_vault\output\backup_details::class)]
/**
 * Tests for the backup details
 *
 * @covers      \tool_vault\output\backup_details
 * @package     tool_vault
 * @category    test
 * @copyright   2026 Marina Glancy
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class backup_details_test extends \advanced_testcase {
    /**
     * The size and the finish time of a local backup are shown when they are stored
     */
    public function test_local_backup_size_and_finish_time(): void {
        global $PAGE;
        $this->resetAfterTest();
        /** @var \tool_vault_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_vault');
        $output = $PAGE->get_renderer('tool_vault');

        $backup = $generator->create_operation(['type' => 'backup', 'totalsize' => 1048576,
            'timecreated' => 1700000000, 'duration' => 600]);
        $data = (new backup_details($backup))->export_for_template($output);
        $this->assertSame(1048576, $data['totalsize']);
        $this->assertSame(display_size(1048576), $data['totalsizestr']);
        $this->assertSame(ui::format_time(1700000600), $data['timefinished']);

        $backup = $generator->create_operation(['type' => 'backup']);
        $data = (new backup_details($backup))->export_for_template($output);
        $this->assertNull($data['totalsize']);
        $this->assertSame('', $data['totalsizestr']);
    }
}
