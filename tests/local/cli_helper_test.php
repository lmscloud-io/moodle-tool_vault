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

namespace tool_vault\local;

use tool_vault\constants;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_vault\local\cli_helper::class)]
/**
 * Tests for \tool_vault\local\cli_helper
 *
 * @covers      \tool_vault\local\cli_helper
 * @package     tool_vault
 * @category    test
 * @copyright   2022 Marina Glancy <marina.glancy@gmail.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class cli_helper_test extends \advanced_testcase {
    /**
     * Generate cli_helper and mock $_SERVER['argv']
     *
     * @param string $script
     * @param array $mockargv
     * @return cli_helper
     */
    protected function construct_helper(string $script, array $mockargv = []) {
        if (array_key_exists('argv', $_SERVER)) {
            $oldservervars = $_SERVER['argv'];
        }
        $_SERVER['argv'] = array_merge([''], $mockargv);
        $clihelper = new cli_helper($script, basename(__FILE__));
        if (isset($oldservervars)) {
            $_SERVER['argv'] = $oldservervars;
        } else {
            unset($_SERVER['argv']);
        }
        return $clihelper;
    }

    /**
     * Test cli_helper for backup
     */
    public function test_cli_helper_for_backup(): void {
        $this->resetAfterTest();
        $clihelper = $this->construct_helper(cli_helper::SCRIPT_BACKUP, ['--apikey=phpunit']);
        ob_start();
        $clihelper->print_help();
        $contents = ob_get_contents();
        $this->assertNotEmpty($contents);
        ob_end_clean();

        $clihelper->validate_cli_options();
    }

    /**
     * Test cli_helper for restore
     */
    public function test_cli_helper_for_restore(): void {
        $this->resetAfterTest();
        $clihelper = $this->construct_helper(cli_helper::SCRIPT_RESTORE, ['--apikey=phpunit', '--backupkey=abcdef']);
        ob_start();
        $clihelper->print_help();
        $contents = ob_get_contents();
        $this->assertNotEmpty($contents);
        ob_end_clean();

        $clihelper->validate_cli_options();
    }

    /**
     * Options for tags and email notifications
     */
    public function test_tags_and_noemail_options(): void {
        $this->resetAfterTest();
        $clihelper = $this->construct_helper(cli_helper::SCRIPT_BACKUP, ['--tags=prod, weekly', '--noemail']);
        $this->assertSame('prod, weekly', $clihelper->get_cli_option('tags'));
        $this->assertTrue((bool)$clihelper->get_cli_option('noemail'));

        $clihelper = $this->construct_helper(cli_helper::SCRIPT_BACKUP, []);
        $this->assertEmpty($clihelper->get_cli_option('tags'));
        $this->assertEmpty($clihelper->get_cli_option('noemail'));

        $clihelper = $this->construct_helper(cli_helper::SCRIPT_RESTORE, ['--backupkey=abcdef', '--noemail']);
        $this->assertTrue((bool)$clihelper->get_cli_option('noemail'));
        $this->assertArrayNotHasKey('tags', $clihelper->options_definitions());

        $clihelper = $this->construct_helper(cli_helper::SCRIPT_LIST, ['--showtags', '--tag=prod']);
        $this->assertTrue((bool)$clihelper->get_cli_option('showtags'));
        $this->assertSame('prod', $clihelper->get_cli_option('tag'));
        $this->assertArrayNotHasKey('noemail', $clihelper->options_definitions());
    }

    /**
     * The storage in the --storage option must be one of the storage available for this API key
     */
    public function test_validate_storage(): void {
        $this->resetAfterTest();
        $popup = new \tool_vault\output\start_backup_popup(['buckets' => [
            ['id' => 'abc123', 'label' => 'Europe', 'isdefault' => true],
            ['id' => 'def456', 'label' => 'America'],
        ]]);

        // An available storage and no storage at all are accepted.
        $this->construct_helper(cli_helper::SCRIPT_BACKUP, ['--storage=def456'])->validate_storage($popup);
        $this->construct_helper(cli_helper::SCRIPT_BACKUP, [])->validate_storage($popup);

        $clihelper = $this->construct_helper(cli_helper::SCRIPT_BACKUP, ['--storage=adfsasdf']);
        ob_start();
        try {
            $clihelper->validate_storage($popup);
            $this->fail('Exception expected');
        } catch (\moodle_exception $e) {
            $this->assertStringContainsString('CLI script finished with error code 1', $e->getMessage());
        } finally {
            $output = ob_get_clean();
        }
        $this->assertStringContainsString("Storage 'adfsasdf' is not available.", $output);
        $this->assertStringContainsString('Available backup storage (--storage option):', $output);
        $this->assertStringContainsString('- abc123 (default)', $output);
        $this->assertStringContainsString('- def456', $output);
        $this->assertStringContainsString('America', $output);
    }

    /**
     * Test cli_helper for list
     */
    public function test_cli_helper_for_list(): void {
        $this->resetAfterTest();
        $clihelper = $this->construct_helper(cli_helper::SCRIPT_LIST, ['--apikey=phpunit']);
        ob_start();
        $clihelper->print_help();
        $contents = ob_get_contents();
        $this->assertNotEmpty($contents);
        ob_end_clean();

        $clihelper->validate_cli_options();
    }

    /**
     * Testing print_table() function
     *
     * @return void
     */
    public function test_print_table(): void {
        $result = (new cli_helper(cli_helper::SCRIPT_LIST, ''))->print_table(['a' => 'bb', 'cc' => 'd']);
        $this->assertEquals("a  bb\ncc d\n", $result);
    }
}
