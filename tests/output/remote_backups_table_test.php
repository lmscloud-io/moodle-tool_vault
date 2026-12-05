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

use tool_vault\api;
use tool_vault\constants;
use tool_vault\local\helpers\ui;
use tool_vault\local\models\remote_backup;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_vault\output\remote_backups_table::class)]
/**
 * Tests for the table of remote backups
 *
 * @covers      \tool_vault\output\remote_backups_table
 * @package     tool_vault
 * @category    test
 * @copyright   2026 Marina Glancy
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class remote_backups_table_test extends \advanced_testcase {
    /**
     * Create a remote backup
     *
     * @param int $i
     * @param array $info
     * @return remote_backup
     */
    protected function create_backup(int $i, array $info = []): remote_backup {
        return new remote_backup([
            'backupkey' => sprintf('KEY%03d', $i),
            'status' => constants::STATUS_FINISHED,
            'timecreated' => 1700000000 + $i * 1000,
            'timemodified' => 1700000000 + $i * 1000,
            'info' => $info + ['description' => sprintf('Backup %03d', $i), 'totalsize' => 1000 * (100 - $i), 'tags' => []],
        ]);
    }

    /**
     * Render the table
     *
     * @param remote_backup[] $backups
     * @param array $get request parameters
     * @return string
     */
    protected function render_table(array $backups, array $get = []): string {
        global $PAGE;
        $PAGE->set_url(ui::baseurl(['section' => 'restore']));
        $oldget = $_GET;
        $_GET = $get;
        try {
            return (new remote_backups_table($backups))->get_html();
        } finally {
            $_GET = $oldget;
        }
    }

    /**
     * Description is a link to the backup details, the backup key is shown below it, newest backups first
     */
    public function test_backup_column(): void {
        $this->resetAfterTest();
        $html = $this->render_table([$this->create_backup(1), $this->create_backup(3), $this->create_backup(2)]);
        $this->assertMatchesRegularExpression('|<a [^>]*class="tool_vault-backupname"[^>]*>Backup 003</a>|', $html);
        $this->assertStringContainsString('<div class="text-muted small">KEY003</div>', $html);
        $this->assertStringContainsString('backupkey=KEY003', $html);
        $this->assertStringNotContainsString(get_string('backupkey', 'tool_vault'), $html);
        $this->assertTrue(strpos($html, 'Backup 003') < strpos($html, 'Backup 002'));
        $this->assertTrue(strpos($html, 'Backup 002') < strpos($html, 'Backup 001'));
    }

    /**
     * Sorting by the backup description and by size (the default order is the newest first)
     */
    public function test_sorting(): void {
        $this->resetAfterTest();
        $backups = [$this->create_backup(1), $this->create_backup(3), $this->create_backup(2)];

        $html = $this->render_table($backups, ['tsort' => 'backup', 'tdir' => SORT_ASC]);
        $this->assertTrue(strpos($html, 'Backup 001') < strpos($html, 'Backup 002'));
        $this->assertTrue(strpos($html, 'Backup 002') < strpos($html, 'Backup 003'));

        // Backup 1 is the largest.
        $html = $this->render_table($backups, ['tsort' => 'totalsize', 'tdir' => SORT_DESC]);
        $this->assertTrue(strpos($html, 'Backup 001') < strpos($html, 'Backup 002'));
        $this->assertTrue(strpos($html, 'Backup 002') < strpos($html, 'Backup 003'));
    }

    /**
     * Paging
     */
    public function test_paging(): void {
        $this->resetAfterTest();
        $backups = array_map(fn($i) => $this->create_backup($i), range(1, remote_backups_table::PERPAGE + 5));
        $html = $this->render_table($backups);
        $this->assertSame(remote_backups_table::PERPAGE, substr_count($html, 'class="tool_vault-backupname"'));
        $html = $this->render_table($backups, ['page' => 1]);
        $this->assertSame(5, substr_count($html, 'class="tool_vault-backupname"'));
    }

    /**
     * Tags column is shown only when the API key can view tags and at least one backup has tags
     */
    public function test_tags_column(): void {
        $this->resetAfterTest();
        $tagheader = '>' . get_string('tags', 'tool_vault') . '<';
        $backups = [$this->create_backup(1, ['tags' => ['prod', '<b>x</b>']]), $this->create_backup(2)];

        api::store_config('canviewtags', '1');
        $html = $this->render_table($backups);
        $this->assertStringContainsString($tagheader, $html);
        $this->assertStringContainsString('<span class="badge tool_vault-tag">prod</span>', $html);
        $this->assertStringContainsString('<span class="badge tool_vault-tag">&lt;b&gt;x&lt;/b&gt;</span>', $html);

        api::store_config('canviewtags', '0');
        $this->assertStringNotContainsString($tagheader, $this->render_table($backups));

        api::store_config('canviewtags', '1');
        $this->assertStringNotContainsString($tagheader, $this->render_table([$this->create_backup(2)]));
    }

    /**
     * Pre-check and restore actions are only in the menu when restores are allowed
     */
    public function test_actions(): void {
        $this->resetAfterTest();
        $backups = [$this->create_backup(1, ['encrypted' => true])];

        set_config('allowrestore', 1, 'tool_vault');
        $html = $this->render_table($backups);
        $this->assertStringContainsString(ui::format_passphrase(true), $html);
        $this->assertStringContainsString(get_string('viewdetails', 'tool_vault'), $html);
        $this->assertMatchesRegularExpression('|data-action="startdryrun"[^>]*data-backupkey="KEY001"|', $html);
        $this->assertMatchesRegularExpression('|data-action="startrestore"[^>]*data-encrypted="1"|', $html);

        set_config('allowrestore', 0, 'tool_vault');
        $html = $this->render_table($backups);
        $this->assertStringContainsString(get_string('viewdetails', 'tool_vault'), $html);
        $this->assertStringNotContainsString('data-action="startdryrun"', $html);
        $this->assertStringNotContainsString('data-action="startrestore"', $html);
    }

    /**
     * Message when there are no backups
     */
    public function test_no_backups(): void {
        $this->resetAfterTest();
        $this->assertStringContainsString(get_string('nobackupsavailable', 'tool_vault'), $this->render_table([]));
    }
}
