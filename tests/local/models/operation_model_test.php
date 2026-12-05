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
 * The files_restore_test test class.
 *
 * @package     tool_vault
 * @category    test
 * @copyright   2022 Marina Glancy <marina.glancy@gmail.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_vault\local\models;

use tool_vault\constants;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_vault\local\models\operation_model::class)]
/**
 * The files_restore_test test class.
 *
 * @covers      \tool_vault\local\models\operation_model
 * @package     tool_vault
 * @category    test
 * @copyright   2022 Marina Glancy <marina.glancy@gmail.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class operation_model_test extends \advanced_testcase {
    public function test_get_active_processes(): void {
        $this->resetAfterTest();
        $backup1 = operation_model::instance((object)['type' => 'backup', 'status' => constants::STATUS_SCHEDULED])->save();
        $all = operation_model::get_active_processes();
        $backups = backup_model::get_active_processes();
        $restores = restore_model::get_active_processes();
        $this->assertEquals(1, count($all));
        $this->assertEquals(1, count($backups));
        $this->assertEquals(0, count($restores));
    }

    /**
     * The start time is stored when the operation first goes into progress, the finish time when it finishes or fails
     */
    public function test_set_status_stores_start_and_finish_time(): void {
        $this->resetAfterTest();
        $model = operation_model::instance((object)['type' => 'restore', 'status' => constants::STATUS_SCHEDULED])->save();
        $this->assertNull($model->timestarted);
        $this->assertNull($model->get_duration());

        $model->set_status(constants::STATUS_INPROGRESS)->save();
        $this->assertGreaterThan(0, $model->timestarted);
        $this->assertNull($model->timefinished);
        $this->assertNull($model->get_duration());

        $model->set_status(constants::STATUS_FAILED)->save();
        $this->assertGreaterThan(0, $model->timefinished);
        $this->assertSame($model->timefinished - $model->timestarted, $model->get_duration());

        // A resumed restore keeps the first start time and has no finish time until it finishes again.
        $model = restore_model::get_by_id($model->id);
        $timestarted = (int)$model->timestarted;
        $model->set_status(constants::STATUS_INPROGRESS)->save();
        $model = restore_model::get_by_id($model->id);
        $this->assertSame($timestarted, (int)$model->timestarted);
        $this->assertNull($model->timefinished);

        $model->set_status(constants::STATUS_FINISHED)->save();
        $model = restore_model::get_by_id($model->id);
        $this->assertGreaterThan(0, $model->timefinished);
        $this->assertNotNull($model->get_duration());
        $this->assertSame((int)$model->timefinished, $model->get_finished_time());
    }

    /**
     * Setting the same status again does not change the finish time
     */
    public function test_set_same_status_keeps_finish_time(): void {
        $this->resetAfterTest();
        /** @var \tool_vault_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_vault');
        $model = $generator->create_operation(['type' => 'backup', 'timecreated' => time() - 1000, 'duration' => 125]);
        $model->set_status(constants::STATUS_FINISHED)->save();
        $this->assertSame(125, $model->get_duration());
    }

    /**
     * An operation that got stuck finished at its last activity, not when it was noticed
     */
    public function test_fail_if_stuck_stores_last_activity_as_finish_time(): void {
        global $DB;
        $this->resetAfterTest();
        $lastactivity = time() - constants::LOCK_TIMEOUT - 1000;
        $id = $DB->insert_record(operation_model::TABLE, [
            'type' => 'backup',
            'status' => constants::STATUS_INPROGRESS,
            'timecreated' => $lastactivity - 100,
            'timemodified' => $lastactivity,
            'timestarted' => $lastactivity - 100,
        ]);
        $model = backup_model::get_by_id($id);
        $this->assertTrue($model->fail_if_stuck());

        $model = backup_model::get_by_id($id);
        $this->assertSame(constants::STATUS_FAILED, $model->status);
        $this->assertEquals($lastactivity, $model->timefinished);
        $this->assertSame(100, $model->get_duration());
    }

    /**
     * Total size of the backups and of the backups that are restored
     */
    public function test_get_total_size(): void {
        $this->resetAfterTest();
        /** @var \tool_vault_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_vault');
        $this->assertSame(1000, $generator->create_operation(['type' => 'backup', 'totalsize' => 1000])->get_total_size());
        $this->assertNull($generator->create_operation(['type' => 'backup'])->get_total_size());
        $this->assertSame(2000, $generator->create_operation(['type' => 'restore', 'totalsize' => 2000])->get_total_size());
        $this->assertSame(3000, $generator->create_operation(['type' => 'dryrun', 'totalsize' => 3000])->get_total_size());
        $this->assertNull($generator->create_operation(['type' => 'dryrun'])->get_total_size());
    }
}
