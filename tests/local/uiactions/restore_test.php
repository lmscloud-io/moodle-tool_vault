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

use tool_vault\api;
use tool_vault\constants;
use tool_vault\local\helpers\ui;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_vault\local\uiactions\restore::class)]
/**
 * Tests for the site restore section
 *
 * @covers      \tool_vault\local\uiactions\restore
 * @package     tool_vault
 * @category    test
 * @copyright   2026 Marina Glancy
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class restore_test extends \advanced_testcase {
    /**
     * Export the restore section with the given cached remote backups
     *
     * @param bool $canviewtags value returned by the last API key validation
     * @param array $tags tags of the remote backups, one array per backup
     * @return array
     */
    protected function export(bool $canviewtags, array $tags): array {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        api::set_api_key('phpunit');
        api::store_config('canviewtags', $canviewtags ? '1' : '0');
        $backups = [];
        foreach ($tags as $i => $backuptags) {
            $backups[] = [
                'backupkey' => 'backup' . $i,
                'status' => constants::STATUS_FINISHED,
                'timecreated' => time() - $i,
                'timemodified' => time() - $i,
                'info' => ['description' => 'Backup ' . $i, 'tags' => $backuptags],
            ];
        }
        api::store_config('cachedremotebackups', json_encode($backups));
        $PAGE->set_url(ui::baseurl());
        return (new restore())->export_for_template($PAGE->get_renderer('tool_vault'));
    }

    /**
     * The table of remote backups shows the Tags column when the API key can view tags and at least one backup has tags
     */
    public function test_tags_column(): void {
        $result = $this->export(true, [['prod', 'weekly'], []]);
        $this->assertStringContainsString('Backup 0', $result['remotebackupstable']);
        $this->assertStringContainsString('>' . get_string('tags', 'tool_vault') . '<', $result['remotebackupstable']);
        $this->assertStringContainsString('<span class="badge tool_vault-tag">weekly</span>', $result['remotebackupstable']);
    }

    /**
     * The Tags column is not shown when the API key does not allow to view tags
     */
    public function test_tags_column_cannot_view(): void {
        $result = $this->export(false, [['prod', 'weekly'], []]);
        $this->assertStringContainsString('Backup 0', $result['remotebackupstable']);
        $this->assertStringNotContainsString('>' . get_string('tags', 'tool_vault') . '<', $result['remotebackupstable']);
    }
}
