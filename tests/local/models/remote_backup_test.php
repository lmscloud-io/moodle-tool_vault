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

namespace tool_vault\local\models;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_vault\local\models\remote_backup::class)]
/**
 * Tests for the remote backup model
 *
 * @covers      \tool_vault\local\models\remote_backup
 * @package     tool_vault
 * @category    test
 * @copyright   2026 Marina Glancy
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class remote_backup_test extends \advanced_testcase {
    /**
     * Tags are read from the backup info
     */
    public function test_get_tags(): void {
        $backup = new remote_backup(['backupkey' => 'abc', 'info' => ['tags' => ['prod', '', 'Weekly']]]);
        $this->assertSame(['prod', 'Weekly'], $backup->get_tags());

        $backup = new remote_backup(['backupkey' => 'abc', 'info' => []]);
        $this->assertSame([], $backup->get_tags());

        $backup = new remote_backup(['backupkey' => 'abc', 'tags' => ['prod']]);
        $this->assertSame([], $backup->get_tags());
    }

    /**
     * Filtering by tag ignores case
     */
    public function test_has_tag(): void {
        $backup = new remote_backup(['backupkey' => 'abc', 'info' => ['tags' => ['prod', 'Weekly']]]);
        $this->assertTrue($backup->has_tag('prod'));
        $this->assertTrue($backup->has_tag('PROD'));
        $this->assertTrue($backup->has_tag('weekly'));
        $this->assertFalse($backup->has_tag('dev'));
        $this->assertFalse($backup->has_tag('pro'));

        $backup = new remote_backup(['backupkey' => 'abc', 'info' => []]);
        $this->assertFalse($backup->has_tag('prod'));
    }
}
