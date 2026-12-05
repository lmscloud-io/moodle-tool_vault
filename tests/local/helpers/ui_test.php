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

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_vault\local\helpers\ui::class)]
/**
 * Tests for the UI helper
 *
 * @covers      \tool_vault\local\helpers\ui
 * @package     tool_vault
 * @category    test
 * @copyright   2026 Marina Glancy
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class ui_test extends \advanced_testcase {
    /**
     * Badge classes match the Bootstrap version of this Moodle
     */
    public function test_badge_class(): void {
        global $CFG;
        if ($CFG->branch >= 500) {
            $this->assertSame('badge rounded-pill text-bg-success', ui::badge_class('success'));
            $this->assertSame('badge rounded-pill border border-primary text-primary', ui::badge_class('primary', true));
        } else {
            $this->assertSame('badge badge-pill badge-success', ui::badge_class('success'));
            $this->assertSame('badge badge-pill border border-primary text-primary', ui::badge_class('primary', true));
        }
        $this->expectException(\coding_exception::class);
        ui::badge_class('light');
    }
}
