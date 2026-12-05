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
     * A newer release of the plugin is recommended on Moodle 4.5 and above only
     */
    public function test_newer_release_recommended(): void {
        global $CFG;
        $this->resetAfterTest();

        $CFG->version = 2024042200.00;
        $this->assertNull(ui::newer_release_recommended());

        $CFG->version = 2024100700.00;
        $warning = ui::newer_release_recommended();
        $this->assertStringContainsString('Moodle ' . moodle_major_version(), $warning);
        $this->assertStringContainsString('href="https://marketplace.moodle.com/plugins/tool_vault"', $warning);
    }
}
