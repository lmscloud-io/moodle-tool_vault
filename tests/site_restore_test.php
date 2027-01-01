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

/**
 * The site_restore_test test class.
 *
 * @package     tool_vault
 * @category    test
 * @copyright   2022 Marina Glancy <marina.glancy@gmail.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_vault;

use tool_vault\fixtures\site_backup_mock;
use tool_vault\local\helpers\files_restore;
use tool_vault\local\helpers\tempfiles;
use tool_vault\local\models\backup_model;
use tool_vault\local\models\restore_model;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/site_backup_mock.php');

/**
 * The site_restore_test test class.
 *
 * @covers      \tool_vault\site_restore
 * @package     tool_vault
 * @category    test
 * @copyright   2022 Marina Glancy <marina.glancy@gmail.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class site_restore_test extends \advanced_testcase {
    /**
     * Cleanup all temp files
     *
     * @return void
     */
    public function tearDown(): void {
        tempfiles::cleanup();
        parent::tearDown();
    }

    /**
     * Create mock site backup instance
     *
     * @return site_backup_mock
     */
    protected function create_site_backup(): site_backup_mock {
        $backup = new backup_model((object)['status' => constants::STATUS_INPROGRESS]);
        $backup->save();
        return new site_backup_mock($backup);
    }

    /**
     * Create mock site restore instance
     *
     * @return site_restore
     * @throws \coding_exception
     */
    protected function create_site_restore() {
        $restore = new restore_model((object)['status' => constants::STATUS_INPROGRESS, 'backupkey' => 'b']);
        $restore->save();
        return new site_restore($restore);
    }

    /**
     * Set archive to use
     *
     * @param string $filepath
     * @return void
     */
    protected function curl_mock_file_download(string $filepath) {
        \curl::mock_response(file_get_contents($filepath));
        \curl::mock_response(json_encode(['downloadurl' => 'https://test.s3.amazonaws.com/']));
    }

    public function test_restore_db(): void {
        global $DB, $CFG;
        if (!PHPUNIT_LONGTEST) {
            $this->markTestSkipped('PHPUNIT_LONGTEST is not defined');
        }
        $this->resetAfterTest();
        $this->setAdminUser();

        // Disable the recycle bin: deleting a module/course sends it there, which runs a backup. On Moodle 4.2
        // that backup hits a core PHP 8.2 preg_replace() bug in the XML writer (fixed in 4.3 by MDL-84907, not
        // backported). This test does not need the recycle bin.
        set_config('coursebinenable', 0, 'tool_recyclebin');
        set_config('categorybinenable', 0, 'tool_recyclebin');

        // Create a course and an instance of book module.
        $course = $this->getDataGenerator()->create_course();
        $book1 = $this->getDataGenerator()->create_module('book', ['course' => $course->id]);

        // Add and delete a record in table 'book' so that sequence is not the same as max(id).
        $booktemp = $this->getDataGenerator()->create_module('book', ['course' => $course->id]);
        course_delete_module($booktemp->cmid);
        $this->assertCount(1, $DB->get_records('book'));

        // Perform backup.
        $sitebackup = $this->create_site_backup();
        $sitebackup->get_db_structure();
        $sitebackup->prepare();
        $sitebackup->export_db();
        [$filepathstructure] = $sitebackup->get_files_backup(constants::FILENAME_DBSTRUCTURE)->uploadedfiles;
        [$filepath] = $sitebackup->get_files_backup(constants::FILENAME_DBDUMP)->uploadedfiles;

        // Add a second book instance.
        $book2 = $this->getDataGenerator()->create_module('book', ['course' => $course->id]);
        $this->assertCount(2, $DB->get_records('book'));

        // Prepare restore.
        $siterestore = $this->create_site_restore();
        files_restore::populate_backup_files($siterestore->get_model()->id, [
            ['name' => constants::FILENAME_DBSTRUCTURE . '.zip'],
            ['name' => constants::FILENAME_DBDUMP . '.zip'],
        ]);
        $this->curl_mock_file_download($filepathstructure);
        $siterestore->load_db_structure();

        // Set structure to contain only book table.
        $structure = $siterestore->get_db_structure();
        $tables = array_intersect_key($structure->get_tables_definitions(), ['book' => 1]);
        $structure->set_tables_definitions($tables);

        // Run restore, the content of table 'book' should revert to the state when the backup was made.
        $this->curl_mock_file_download($filepath);
        $siterestore->restore_db();
        $this->assertCount(1, $DB->get_records('book'));

        // Assert sequences were restored.
        $book3 = $this->getDataGenerator()->create_module('book', ['course' => $course->id]);
        $this->assertEquals($book2->id, $book3->id);

        // Clean up.
        $siterestore->get_files_restore(constants::FILENAME_DBSTRUCTURE)->finish();
        tempfiles::cleanup();
    }

    public function test_restore_dataroot(): void {
        $this->resetAfterTest();

        // Make a directory under dataroot and store a file there.
        $hellodir = make_upload_directory('helloworld');
        $hellofilepath = $hellodir . DIRECTORY_SEPARATOR . 'hello.txt';
        file_put_contents($hellofilepath, 'Hello world!');
        $this->assertTrue(file_exists($hellofilepath));

        // Call export_dataroot() from site_backup.
        $sitebackup = $this->create_site_backup();
        $sitebackup->export_dataroot();
        [$filepath] = $sitebackup->get_files_backup(constants::FILENAME_DATAROOT)->uploadedfiles;

        // Remove file and folder.
        unlink($hellofilepath);
        rmdir($hellodir);
        $this->assertFalse(file_exists($hellofilepath));

        // Restore.
        $siterestore = $this->create_site_restore();
        files_restore::populate_backup_files($siterestore->get_model()->id, [
            ['name' => constants::FILENAME_DATAROOT . '.zip'],
        ]);
        $this->curl_mock_file_download($filepath);
        $siterestore->restore_dataroot();

        // File is now present.
        $this->assertTrue(file_exists($hellofilepath));
        $this->assertEquals('Hello world!', file_get_contents($hellofilepath));
        tempfiles::cleanup();
    }

    public function test_site_restore_filedir(): void {
        global $CFG;
        $this->resetAfterTest();

        // Create a file in filedir.
        $file = $this->create_file();
        $chash = $file->get_contenthash();
        $filepathondisk = $CFG->dataroot . '/filedir/' . substr($chash, 0, 2) . '/' . substr($chash, 2, 2) . '/' . $chash;
        $this->assertTrue(file_exists($filepathondisk));

        // Perform backup.
        $sitebackup = $this->create_site_backup();
        $sitebackup->export_filedir();
        $filepaths = $sitebackup->get_files_backup(constants::FILENAME_FILEDIR)->uploadedfiles;

        // Remove the file.
        $this->delete_file();
        $this->assertFalse(file_exists($filepathondisk));

        // Run restore, file is now back.
        $siterestore = $this->create_site_restore();
        files_restore::populate_backup_files($siterestore->get_model()->id, [
            ['name' => constants::FILENAME_FILEDIR . '.zip'],
        ]);
        $this->curl_mock_file_download($filepaths[0]);
        $siterestore->restore_filedir();
        $this->assertTrue(file_exists($filepathondisk));
        $this->assertEquals('helloworld', file_get_contents($filepathondisk));
        tempfiles::cleanup();
    }

    /**
     * Create a file in filedir
     *
     * @return \stored_file
     * @throws \file_exception
     * @throws \moodle_exception
     */
    protected function create_file() {
        global $CFG;
        $CFG->numsections = 1;
        course_create_sections_if_missing(SITEID, 1);
        $sectionid = get_fast_modinfo(SITEID)->get_section_info_all()[1]->id;

        return get_file_storage()->create_file_from_string([
            'contextid' => \context_course::instance(SITEID)->id,
            'component' => 'course',
            'filearea' => 'section',
            'itemid' => $sectionid,
            'filepath' => '/',
            'filename' => 'hello.txt',
        ], 'helloworld');
    }

    /**
     * Delete testing stored file from db and filedir
     *
     * @return void
     */
    protected function delete_file() {
        $sectionid = get_fast_modinfo(SITEID)->get_section_info_all()[1]->id;
        get_file_storage()->delete_area_files(
            \context_course::instance(SITEID)->id,
            'course',
            'section',
            $sectionid
        );
    }

    /**
     * The noemail flag is sent to the API for a new restore only
     */
    public function test_restore_key_params_noemail(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('allowrestore', 1, 'tool_vault');

        $restore = site_restore::schedule(['backupkey' => 'abcdef', 'noemail' => true]);
        $this->assertSame(['backupkey' => 'abcdef', 'noemail' => true], $restore->get_restore_key_params());
        $restore->get_model()->set_status(constants::STATUS_FAILED)->save();

        $restore = site_restore::schedule(['backupkey' => 'abcdef']);
        $this->assertSame(['backupkey' => 'abcdef'], $restore->get_restore_key_params());

        // When the restore is resumed the API already knows the flag.
        $model = new restore_model((object)['backupkey' => 'abcdef']);
        $model->set_details(['noemail' => true, 'timeresumed' => time()])->save();
        $this->assertSame(['backupkey' => 'abcdef'], (new site_restore($model))->get_restore_key_params());
    }
}
