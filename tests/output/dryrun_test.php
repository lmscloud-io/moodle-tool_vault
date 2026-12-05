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
use tool_vault\local\helpers\ui;
use tool_vault\local\models\dryrun_model;
use tool_vault\site_restore_dryrun;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_vault\output\dryrun::class)]
/**
 * Tests for the restore pre-check output
 *
 * @covers      \tool_vault\output\dryrun
 * @package     tool_vault
 * @category    test
 * @copyright   2026 Marina Glancy
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class dryrun_test extends \advanced_testcase {
    /**
     * Render the pre-check page for a pre-check with the given remote details
     *
     * @param array|null $remotedetails
     * @return array [exported data, rendered html]
     */
    protected function render_dryrun(?array $remotedetails): array {
        global $PAGE;
        $this->resetAfterTest();
        $model = new dryrun_model((object)['status' => constants::STATUS_FINISHED, 'backupkey' => 'testbackupkey']);
        $model->save();
        if ($remotedetails !== null) {
            $model->set_remote_details($remotedetails)->save();
        }
        $PAGE->set_url(ui::baseurl());
        $output = $PAGE->get_renderer('tool_vault');
        $data = (new dryrun(new site_restore_dryrun($model)))->export_for_template($output);
        return [$data, $output->render_from_template('tool_vault/dryrun', $data)];
    }

    /**
     * The URL of the site where the backup was made is shown once the pre-check has read the backup metadata
     */
    public function test_backup_wwwroot(): void {
        [$data, $html] = $this->render_dryrun(['metadata' => ['wwwroot' => 'https://old.example.com/<b>x</b>']]);
        $this->assertSame('https://old.example.com/<b>x</b>', $data['backupwwwroot']);
        $this->assertStringContainsString(get_string('backupwwwroot', 'tool_vault'), $html);
        $this->assertStringContainsString(
            '<a href="https://old.example.com/&lt;b&gt;x&lt;/b&gt;" target="_blank" rel="noopener noreferrer">',
            $html
        );
        $this->assertStringNotContainsString('<b>x</b>', $html);
    }

    /**
     * A value that is not an http(s) URL is shown as text, not as a link
     */
    public function test_backup_wwwroot_not_a_link(): void {
        [$data, $html] = $this->render_dryrun(['metadata' => ['wwwroot' => 'javascript:alert(1)']]);
        $this->assertStringContainsString('javascript:alert(1)', $html);
        $this->assertStringNotContainsString('href="javascript:', $html);
    }

    /**
     * Before the pre-check has read the backup metadata, the line is not shown
     */
    public function test_backup_wwwroot_not_known(): void {
        [$data, $html] = $this->render_dryrun(null);
        $this->assertSame('', $data['backupwwwroot']);
        $this->assertStringNotContainsString(get_string('backupwwwroot', 'tool_vault'), $html);
    }
}
