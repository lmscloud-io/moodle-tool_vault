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

namespace tool_vault\reportbuilder\local\entities;

use core_reportbuilder\local\entities\base;
use core_reportbuilder\local\report\column;
use html_writer;
use lang_string;
use tool_vault\constants;
use tool_vault\local\helpers\ui;
use tool_vault\local\models\backup_model;
use tool_vault\local\models\dryrun_model;
use tool_vault\local\models\operation_model;
use tool_vault\local\models\restore_base_model;
use tool_vault\local\models\restore_model;
use tool_vault\local\uiactions\backup_details;
use tool_vault\local\uiactions\restore_details;

/**
 * Report builder entity for the backups, restores and restore pre-checks on this site
 *
 * @package    tool_vault
 * @copyright  2026 Marina Glancy
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class operation extends base {
    /** @var string[] operation types that the entity can display, with their model classes */
    const TYPES = [
        'backup' => backup_model::class,
        'restore' => restore_model::class,
        'dryrun' => dryrun_model::class,
    ];

    /** @var array[] summaries of the operations in the report rows, indexed by id */
    protected $summaries = [];

    /**
     * Database tables that this entity uses
     *
     * @return string[]
     */
    protected function get_default_tables(): array {
        return ['tool_vault_operation'];
    }

    /**
     * The default title for this entity
     *
     * @return lang_string
     */
    protected function get_default_entity_title(): lang_string {
        return new lang_string('history', 'tool_vault');
    }

    /**
     * Initialise the entity
     *
     * @return base
     */
    public function initialise(): base {
        foreach ($this->get_all_columns() as $column) {
            $this->add_column($column);
        }
        return $this;
    }

    /**
     * Summary of the operation in the report row
     *
     * The details are not selected in the report query because the details of restores and pre-checks
     * contain the whole metadata of the backup. Each operation is loaded and decoded once instead.
     *
     * @param int|null $id
     * @return array|null with keys: url, backupkey, description, totalsize, encrypted
     */
    protected function get_summary(?int $id): ?array {
        global $DB;
        if (!$id) {
            return null;
        }
        if (!array_key_exists($id, $this->summaries)) {
            $record = $DB->get_record(operation_model::TABLE, ['id' => $id]);
            $class = $record ? (self::TYPES[$record->type] ?? null) : null;
            /** @var backup_model|restore_base_model|null $model */
            $model = $class ? new $class($record) : null;
            $this->summaries[$id] = $model ? [
                'url' => self::get_details_url($model),
                'backupkey' => (string)$model->backupkey,
                'description' => $model->get_description(),
                'totalsize' => $model->get_total_size(),
                'encrypted' => $model->get_encrypted(),
            ] : null;
        }
        return $this->summaries[$id];
    }

    /**
     * URL of the details page of the operation
     *
     * @param operation_model $model
     * @return \moodle_url
     */
    public static function get_details_url(operation_model $model): \moodle_url {
        if ($model instanceof backup_model) {
            return backup_details::url(['id' => $model->id]);
        }
        return restore_details::url(['id' => $model->id]);
    }

    /**
     * Badge with the operation type
     *
     * @param string $type
     * @return string
     */
    public static function format_type(string $type): string {
        $types = [
            'backup' => ['typebackup', ui::badge_class('primary', true), 'fa-upload'],
            'restore' => ['typerestore', ui::badge_class('primary'), 'fa-right-left'],
            'dryrun' => ['typedryrun', ui::badge_class('secondary'), 'fa-flask'],
        ];
        if (!isset($types[$type])) {
            return s($type);
        }
        [$stringid, $class, $icon] = $types[$type];
        $icon = html_writer::tag('i', '', ['class' => "fa {$icon} tool_vault-badgeicon", 'aria-hidden' => 'true']);
        return html_writer::span($icon . get_string($stringid, 'tool_vault'), $class . ' tool_vault-optype');
    }

    /**
     * Badge with the operation status
     *
     * @param string $status
     * @param string $type
     * @return string
     */
    public static function format_status(string $status, string $type): string {
        $styles = [
            constants::STATUS_FINISHED => 'success',
            constants::STATUS_FAILED => 'danger',
            constants::STATUS_FAILEDTOSTART => 'danger',
            constants::STATUS_INPROGRESS => 'info',
            constants::STATUS_SCHEDULED => 'secondary',
        ];
        if ($type === 'dryrun' && $status === constants::STATUS_FINISHED) {
            $text = get_string('status_passed', 'tool_vault');
        } else {
            $text = ui::format_status($status);
        }
        return html_writer::span($text, ui::badge_class($styles[$status] ?? 'secondary'));
    }

    /**
     * Duration of the operation
     *
     * @param int|null $timestarted
     * @param int|null $timefinished
     * @return string
     */
    public static function format_duration(?int $timestarted, ?int $timefinished): string {
        if (!$timestarted || !$timefinished) {
            return '';
        }
        $duration = max(0, $timefinished - $timestarted);
        return $duration ? format_time($duration) : get_string('numseconds', 'moodle', 0);
    }

    /**
     * All report columns
     *
     * @return column[]
     */
    protected function get_all_columns(): array {
        $alias = $this->get_table_alias('tool_vault_operation');
        $columns = [];

        $columns[] = (new column('type', new lang_string('type', 'tool_vault'), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_is_sortable(false)
            ->set_type(column::TYPE_TEXT)
            ->add_field("{$alias}.type")
            ->add_callback(static fn(?string $type): string => self::format_type((string)$type));

        $columns[] = (new column('backup', new lang_string('backup', 'tool_vault'), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_is_sortable(false)
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$alias}.id")
            ->add_callback(function (?int $id): string {
                if (!($summary = $this->get_summary($id))) {
                    return '';
                }
                $description = $summary['description'];
                $name = ui::format_description(strlen($description) ? $description : $summary['backupkey']);
                return html_writer::link($summary['url'], $name, ['class' => 'tool_vault-backupname']) .
                    html_writer::div(s($summary['backupkey']), 'text-muted small');
            });

        $columns[] = (new column('totalsize', new lang_string('size'), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_is_sortable(false)
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$alias}.id")
            ->add_callback(function (?int $id): string {
                $size = $this->get_summary($id)['totalsize'] ?? null;
                return $size === null ? '' : display_size($size);
            });

        $columns[] = (new column('encrypted', new lang_string('withpassphrase', 'tool_vault'), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_is_sortable(false)
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$alias}.id")
            ->add_callback(function (?int $id): string {
                $summary = $this->get_summary($id);
                return $summary ? ui::format_passphrase($summary['encrypted']) : '';
            });

        $columns[] = (new column('timecreated', new lang_string('timestarted', 'tool_vault'), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TIMESTAMP)
            ->add_field("{$alias}.timecreated")
            ->set_is_sortable(true)
            ->add_callback(static fn(?int $time): string => ui::format_time((int)$time));

        $columns[] = (new column('duration', new lang_string('duration', 'tool_vault'), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_is_sortable(false)
            ->set_type(column::TYPE_INTEGER)
            ->add_fields("{$alias}.timestarted, {$alias}.timefinished")
            ->add_callback(static fn($value, \stdClass $row): string => self::format_duration(
                $row->timestarted ? (int)$row->timestarted : null,
                $row->timefinished ? (int)$row->timefinished : null
            ));

        $columns[] = (new column('status', new lang_string('status'), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_is_sortable(false)
            ->set_type(column::TYPE_TEXT)
            ->add_fields("{$alias}.status, {$alias}.type")
            ->add_callback(static fn($value, \stdClass $row): string =>
                self::format_status((string)$row->status, (string)$row->type));

        return $columns;
    }
}
