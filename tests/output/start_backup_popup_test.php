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

use tool_vault\local\cli_helper;

/**
 * Tests for the start backup popup
 *
 * @covers      \tool_vault\output\start_backup_popup
 * @package     tool_vault
 * @category    test
 * @copyright   2026 Marina Glancy
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class start_backup_popup_test extends \advanced_testcase {
    /**
     * Tags and notification options returned by the backup precheck
     */
    public function test_tags_and_notify(): void {
        $popup = new start_backup_popup([
            'cansettags' => true,
            'existingtags' => ['prod', '', 'weekly', 5],
            'notifybackups' => true,
        ]);
        $this->assertTrue($popup->get_can_set_tags());
        $this->assertSame(['prod', 'weekly'], $popup->get_existing_tags());
        $this->assertTrue($popup->get_notify_backups());
    }

    /**
     * Older API versions do not return tags and notification options
     */
    public function test_tags_and_notify_missing(): void {
        $popup = new start_backup_popup(['expiredays' => 7]);
        $this->assertFalse($popup->get_can_set_tags());
        $this->assertSame([], $popup->get_existing_tags());
        $this->assertFalse($popup->get_notify_backups());

        $popup = new start_backup_popup(['existingtags' => 'prod']);
        $this->assertSame([], $popup->get_existing_tags());
    }

    /**
     * Tags and notification options are exported for the popup template
     */
    public function test_export_for_template(): void {
        global $PAGE;
        $output = $PAGE->get_renderer('tool_vault');

        $popup = new start_backup_popup([
            'cansettags' => true,
            'existingtags' => ['prod', '', 'weekly'],
            'notifybackups' => true,
        ]);
        $data = $popup->export_for_template($output);
        $this->assertTrue($data['cansettags']);
        $this->assertSame(['prod', 'weekly'], $data['existingtags']);
        $this->assertTrue($data['notifybackups']);

        $html = $output->render_from_template('tool_vault/start_backup_popup', $data);
        $this->assertStringContainsString('<option value="weekly">weekly</option>', $html);
        $this->assertStringContainsString('name="notify"', $html);

        // Older API versions do not return these fields, the popup does not have the tags and the checkbox.
        $data = (new start_backup_popup([]))->export_for_template($output);
        $this->assertFalse($data['cansettags']);
        $this->assertFalse($data['notifybackups']);
        $html = $output->render_from_template('tool_vault/start_backup_popup', $data);
        $this->assertStringNotContainsString('name="tags"', $html);
        $this->assertStringNotContainsString('name="notify"', $html);
    }

    /**
     * Check if a storage is available
     */
    public function test_is_bucket_available(): void {
        $popup = new start_backup_popup(['buckets' => [['id' => 'abc123', 'label' => 'Europe']]]);
        $this->assertTrue($popup->is_bucket_available('abc123'));
        $this->assertFalse($popup->is_bucket_available('adfsasdf'));
        $this->assertFalse($popup->is_bucket_available(''));
        $this->assertFalse((new start_backup_popup([]))->is_bucket_available('abc123'));
    }

    /**
     * The reason why a backup can not be started is shown at the end of the CLI pre-check
     */
    public function test_backup_not_allowed(): void {
        $this->assertNull((new start_backup_popup([]))->get_backup_not_allowed());
        $this->assertNull((new start_backup_popup(['backupnotallowed' => null]))->get_backup_not_allowed());

        $popup = new start_backup_popup([
            'limit' => 1024 * 1024 * 1024,
            'backupnotallowed' => 'You have reached the limit of 3 backups per day',
        ]);
        $this->assertSame('You have reached the limit of 3 backups per day', $popup->get_backup_not_allowed());

        $oldargv = $_SERVER['argv'] ?? null;
        $_SERVER['argv'] = [''];
        $clihelper = new cli_helper(cli_helper::SCRIPT_BACKUP, 'site_backup.php');
        $_SERVER['argv'] = $oldargv;
        ob_start();
        $popup->display_in_cli($clihelper);
        $output = ob_get_clean();
        $this->assertStringContainsString('You can upload backups up to ', $output);
        $this->assertStringEndsWith(
            'Warning: backups are not possible at the moment. You have reached the limit of 3 backups per day' . PHP_EOL,
            $output
        );
    }
}
