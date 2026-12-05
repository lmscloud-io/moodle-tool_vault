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

namespace tool_vault\local\uiactions;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_vault\local\uiactions\base::class)]
/**
 * Tests for the base UI action
 *
 * @covers      \tool_vault\local\uiactions\base
 * @package     tool_vault
 * @category    test
 * @copyright   2026 Marina Glancy
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class base_test extends \advanced_testcase {
    /**
     * Get the page URL of the handler for the given request parameters
     *
     * @param array $get request parameters
     * @return string
     */
    protected function page_url(array $get): string {
        $oldget = $_GET;
        $_GET = $get;
        try {
            return base::get_handler()->page_url()->out(false);
        } finally {
            $_GET = $oldget;
        }
    }

    /**
     * The page URL keeps the parameters that the page needs to display
     */
    public function test_page_url(): void {
        $url = $this->page_url(['section' => 'restore', 'action' => 'details', 'id' => '33']);
        $this->assertStringEndsWith('/admin/tool/vault/index.php?section=restore&action=details&id=33', $url);

        $url = $this->page_url(['section' => 'restore', 'action' => 'remotedetails', 'backupkey' => 'ABC123']);
        $this->assertStringEndsWith('/admin/tool/vault/index.php?section=restore&action=remotedetails&backupkey=ABC123', $url);
    }

    /**
     * Parameters that the page does not declare, including the ones that perform an action, are not kept
     */
    public function test_page_url_other_params(): void {
        $url = $this->page_url(['section' => 'restore', 'id' => '33']);
        $this->assertStringEndsWith('/admin/tool/vault/index.php?section=restore', $url);

        $url = $this->page_url(['section' => 'vaulttools', 'type' => 'uninstall_missing_plugins']);
        $this->assertStringEndsWith('/admin/tool/vault/index.php?section=vaulttools', $url);

        $url = $this->page_url([]);
        $this->assertStringEndsWith('/admin/tool/vault/index.php', $url);
    }
}
