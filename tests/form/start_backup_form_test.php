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

namespace tool_vault\form;

use tool_vault\api;
use tool_vault\constants;
use tool_vault\local\models\backup_model;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_vault\form\start_backup_form::class)]
/**
 * Tests for the start backup form
 *
 * @covers      \tool_vault\form\start_backup_form
 * @package     tool_vault
 * @category    test
 * @copyright   2026 Marina Glancy
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class start_backup_form_test extends \advanced_testcase {
    /**
     * Submit the form with the given backup precheck results and return details of the scheduled backup
     *
     * @param array $precheck response of the backup precheck API call
     * @param array $data submitted data
     * @return array
     */
    protected function submit_form(array $precheck, array $data): array {
        $this->resetAfterTest();
        $this->setAdminUser();
        api::set_api_key('phpunit');
        \curl::mock_response(json_encode($precheck));
        $form = new start_backup_form(null, null, 'post', '', null, true, start_backup_form::mock_ajax_submit($data), true);
        $form->set_data_for_dynamic_submission();
        $this->assertTrue($form->is_validated());
        $form->process_dynamic_submission();
        $backups = backup_model::get_records([constants::STATUS_SCHEDULED]);
        $this->assertCount(1, $backups);
        return reset($backups)->get_details();
    }

    /**
     * Existing tags are suggestions, new tags can be added; unticking the checkbox sets noemail
     */
    public function test_tags_and_noemail(): void {
        $details = $this->submit_form(
            ['cansettags' => true, 'existingtags' => ['prod', 'weekly'], 'notifybackups' => true],
            ['description' => 'Test', 'tags' => ['prod', 'newtag'], 'notify' => 0]
        );
        $this->assertSame(['prod', 'newtag'], $details['tags']);
        $this->assertTrue($details['noemail']);
    }

    /**
     * The checkbox is ticked by default
     */
    public function test_notify_ticked(): void {
        $details = $this->submit_form(
            ['cansettags' => true, 'existingtags' => [], 'notifybackups' => true],
            ['description' => 'Test', 'notify' => 1]
        );
        $this->assertSame([], $details['tags']);
        $this->assertFalse($details['noemail']);
    }

    /**
     * When the API key does not allow tags and does not send emails, the fields are not there
     */
    public function test_tags_and_notify_not_available(): void {
        $details = $this->submit_form(
            ['cansettags' => false, 'notifybackups' => false],
            ['description' => 'Test', 'tags' => ['prod'], 'notify' => 0]
        );
        $this->assertSame([], $details['tags']);
        $this->assertFalse($details['noemail']);
    }
}
