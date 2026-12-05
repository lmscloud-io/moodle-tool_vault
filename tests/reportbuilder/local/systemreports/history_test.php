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

namespace tool_vault\reportbuilder\local\systemreports;

use core_reportbuilder\system_report_factory;
use tool_vault\constants;
use tool_vault\local\helpers\ui;
use tool_vault\local\uiactions\backup_details;
use tool_vault\local\uiactions\restore_details;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_vault\reportbuilder\local\systemreports\history::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_vault\reportbuilder\local\entities\operation::class)]
/**
 * Tests for the history of backups, restores and pre-checks
 *
 * @covers      \tool_vault\reportbuilder\local\systemreports\history
 * @covers      \tool_vault\reportbuilder\local\entities\operation
 * @package     tool_vault
 * @category    test
 * @copyright   2026 Marina Glancy
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class history_test extends \advanced_testcase {
    /**
     * Data generator
     *
     * @return \tool_vault_generator
     */
    protected function get_generator(): \tool_vault_generator {
        return $this->getDataGenerator()->get_plugin_generator('tool_vault');
    }

    /**
     * Render the report
     *
     * @return string
     */
    protected function render_report(): string {
        global $PAGE;
        $PAGE->set_url(ui::baseurl(['section' => 'logs']));
        return system_report_factory::create(history::class, \context_system::instance())->output();
    }

    /**
     * Backups, restores and pre-checks are shown with their details, newest first
     */
    public function test_columns(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->get_generator();
        $backup = $generator->create_operation(['type' => 'backup', 'description' => 'Weekly backup', 'backupkey' => 'KEYB1',
            'totalsize' => 1048576, 'timecreated' => time() - 4 * DAYSECS, 'duration' => 125]);
        $dryrun = $generator->create_operation(['type' => 'dryrun', 'description' => 'Imported site', 'backupkey' => 'KEYR1',
            'encrypted' => 1, 'totalsize' => 2048, 'timecreated' => time() - 2 * DAYSECS, 'duration' => 0]);
        $restore = $generator->create_operation(['type' => 'restore', 'description' => 'Imported site', 'backupkey' => 'KEYR1',
            'status' => constants::STATUS_FAILED, 'timecreated' => time() - DAYSECS]);
        $generator->create_operation(['type' => 'backup', 'description' => '', 'backupkey' => 'KEYB2',
            'status' => constants::STATUS_INPROGRESS]);

        $html = $this->render_report();

        $this->assertSame(4, substr_count($html, 'class="tool_vault-backupname"'));
        $this->assertStringContainsString('href="' . backup_details::url(['id' => $backup->id])->out() . '"', $html);
        $this->assertStringContainsString('href="' . restore_details::url(['id' => $dryrun->id])->out() . '"', $html);
        $this->assertStringContainsString('href="' . restore_details::url(['id' => $restore->id])->out() . '"', $html);
        $this->assertStringContainsString('<div class="text-muted small">KEYB1</div>', $html);
        // A backup without description is shown by its key.
        $this->assertMatchesRegularExpression('|class="tool_vault-backupname"[^>]*>KEYB2</a>|', $html);

        $this->assertStringContainsString(get_string('typebackup', 'tool_vault'), $html);
        $this->assertStringContainsString(get_string('typerestore', 'tool_vault'), $html);
        $this->assertStringContainsString(get_string('typedryrun', 'tool_vault'), $html);
        $this->assertStringContainsString(get_string('status_passed', 'tool_vault'), $html);
        $this->assertStringContainsString(get_string('status_failed', 'tool_vault'), $html);
        $this->assertStringContainsString(get_string('status_inprogress', 'tool_vault'), $html);
        $this->assertStringContainsString(get_string('status_finished', 'tool_vault'), $html);
        $this->assertStringContainsString(display_size(1048576), $html);
        $this->assertStringContainsString(display_size(2048), $html);
        $this->assertStringContainsString(format_time(125), $html);
        $this->assertStringContainsString(get_string('numseconds', 'moodle', 0), $html);
        $this->assertSame(1, substr_count($html, ui::format_passphrase(true)));

        // Newest first.
        $this->assertTrue(strpos($html, 'KEYB2') < strpos($html, 'KEYR1'));
        $this->assertTrue(strpos($html, 'KEYR1') < strpos($html, 'KEYB1'));
    }

    /**
     * Other operations, such as the backup pre-checks, the individual checks and the tools, are not shown
     */
    public function test_other_operations_not_shown(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        foreach (['backupdryrun', 'check:diskspace', 'tool:uninstall'] as $type) {
            $DB->insert_record('tool_vault_operation', ['type' => $type, 'status' => constants::STATUS_FINISHED,
                'backupkey' => 'OTHER', 'timecreated' => time(), 'timemodified' => time()]);
        }
        $this->get_generator()->create_operation(['type' => 'backup', 'backupkey' => 'KEYB1']);

        $html = $this->render_report();
        $this->assertSame(1, substr_count($html, 'class="tool_vault-backupname"'));
        $this->assertStringNotContainsString('OTHER', $html);
    }

    /**
     * Paging
     */
    public function test_paging(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        for ($i = 0; $i < history::PERPAGE + 2; $i++) {
            $this->get_generator()->create_operation(['type' => 'backup', 'timecreated' => time() - $i]);
        }
        $html = $this->render_report();
        $this->assertSame(history::PERPAGE, substr_count($html, 'class="tool_vault-backupname"'));
    }

    /**
     * Only site administrators can view the report
     */
    public function test_can_view(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\moodle_exception::class);
        $this->render_report();
    }
}
