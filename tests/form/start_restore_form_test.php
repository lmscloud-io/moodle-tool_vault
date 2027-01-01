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
use tool_vault\local\models\restore_model;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_vault\form\start_restore_form::class)]
/**
 * Tests for the start restore form
 *
 * @covers      \tool_vault\form\start_restore_form
 * @package     tool_vault
 * @category    test
 * @copyright   2026 Marina Glancy
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class start_restore_form_test extends \advanced_testcase {
    /**
     * Submit the restore form and return details of the scheduled restore
     *
     * @param bool $notifyrestores value returned by the last API key validation
     * @param array $data submitted data
     * @return array
     */
    protected function submit_form(bool $notifyrestores, array $data): array {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('allowrestore', 1, 'tool_vault');
        api::store_config('notifyrestores', $notifyrestores ? '1' : '0');
        // Response of the backup validation API call.
        \curl::mock_response(json_encode(['encrypted' => false]));
        $ajaxdata = start_restore_form::mock_ajax_submit($data + ['backupkey' => 'abcdef']);
        $form = new start_restore_form(null, null, 'post', '', null, true, $ajaxdata, true);
        $form->set_data_for_dynamic_submission();
        $this->assertTrue($form->is_validated());
        $form->process_dynamic_submission();
        $restores = restore_model::get_records([constants::STATUS_SCHEDULED]);
        $this->assertCount(1, $restores);
        return reset($restores)->get_details();
    }

    /**
     * Unticking the checkbox sets noemail
     */
    public function test_noemail(): void {
        $this->assertTrue($this->submit_form(true, ['notify' => 0])['noemail']);
    }

    /**
     * The checkbox is ticked by default
     */
    public function test_notify_ticked(): void {
        $this->assertFalse($this->submit_form(true, ['notify' => 1])['noemail']);
    }

    /**
     * When restores are not emailed, the checkbox is not there
     */
    public function test_notify_not_available(): void {
        $this->assertFalse($this->submit_form(false, ['notify' => 0])['noemail']);
    }
}
