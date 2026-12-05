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

use tool_vault\constants;
use tool_vault\local\models\backup_model;
use tool_vault\site_backup;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_vault\local\helpers\files_backup::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_vault\local\helpers\curl::class)]
/**
 * Tests for the files backup helper
 *
 * @covers      \tool_vault\local\helpers\files_backup
 * @covers      \tool_vault\local\helpers\curl
 * @package     tool_vault
 * @category    test
 * @copyright   2026 Marina Glancy
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class files_backup_test extends \advanced_testcase {
    /**
     * Cleanup all temp files
     */
    public function tearDown(): void {
        tempfiles::cleanup();
        parent::tearDown();
    }

    /**
     * The backup stops with the reason when the archive can not be written
     */
    public function test_finish_when_archive_can_not_be_written(): void {
        $this->resetAfterTest();
        $backup = new backup_model((object)['status' => constants::STATUS_INPROGRESS]);
        $backup->save();
        $filesbackup = new files_backup(new site_backup($backup), constants::FILENAME_DATAROOT);

        // The file is only read when the archive is closed, at that moment it is not there any more.
        $file = tempfiles::make_temp_dir('test-') . DIRECTORY_SEPARATOR . 'hello.txt';
        file_put_contents($file, 'Hello world!');
        $filesbackup->add_file($file, null, false, false);
        unlink($file);

        try {
            $filesbackup->finish();
            $this->fail('Exception expected');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_cannotwritezip', $e->errorcode);
            $this->assertStringContainsString('dataroot.zip', $e->getMessage());
            $this->assertStringContainsString('ZipArchive::close()', $e->debuginfo);
        }
        tempfiles::remove_temp_dir(dirname($filesbackup->get_archive_file_path()));
        tempfiles::remove_temp_dir(dirname($file));
    }

    /**
     * Uploading a file that can not be read stops with the reason
     */
    public function test_put_file_part_when_file_can_not_be_read(): void {
        $file = tempfiles::make_temp_dir('test-') . DIRECTORY_SEPARATOR . 'missing.zip';
        try {
            (new curl())->put_file_part('https://example.com/', $file, 0, 10);
            $this->fail('Exception expected');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_cannotreadfile', $e->errorcode);
            $this->assertStringContainsString('missing.zip', $e->getMessage());
            $this->assertStringContainsString('fopen(', $e->debuginfo);
        }
        tempfiles::remove_temp_dir(dirname($file));
    }
}
