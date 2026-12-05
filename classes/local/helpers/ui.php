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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace tool_vault\local\helpers;

use tool_vault\constants;

/**
 * Helper class for UI elements
 *
 * @package     tool_vault
 * @copyright   2022 Marina Glancy <marina.glancy@gmail.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ui {
    /**
     * Base URL
     *
     * @param array $params
     * @return \moodle_url
     */
    public static function baseurl(array $params = []): \moodle_url {
        if (!empty($params['section']) && $params['section'] === 'main') {
            unset($params['section']);
        }
        return new \moodle_url('/admin/tool/vault/index.php', $params);
    }

    /**
     * Link to progress page of backup/restore
     *
     * @param array $params
     * @return \moodle_url
     */
    public static function progressurl(array $params = []): \moodle_url {
        return new \moodle_url('/admin/tool/vault/progress.php', ['accesskey' => $params['accesskey']]);
    }

    /**
     * CSS classes of a badge, valid in both Bootstrap 4 (Moodle 4.5) and Bootstrap 5 (Moodle 5.0 and later)
     *
     * Bootstrap 5 replaced the badge-{style} and badge-pill classes with text-bg-{style} and rounded-pill,
     * the old classes are deprecated in Moodle 5.0 and later.
     *
     * @param string $style one of: primary, secondary, success, danger, warning, info
     * @param bool $outline only the border and the text are coloured
     * @return string
     */
    public static function badge_class(string $style, bool $outline = false): string {
        global $CFG;
        if (!in_array($style, ['primary', 'secondary', 'success', 'danger', 'warning', 'info'])) {
            throw new \coding_exception('Unrecognised badge style: ' . s($style));
        }
        $isbs5 = $CFG->branch >= 500;
        $classes = $isbs5 ? 'badge rounded-pill' : 'badge badge-pill';
        if ($outline) {
            return $classes . ' border border-' . $style . ' text-' . $style;
        }
        return $classes . ($isbs5 ? ' text-bg-' : ' badge-') . $style;
    }

    /**
     * Passphrase cell in the lists of backups: a green lock and "Yes" if the backup is protected with a passphrase
     *
     * @param bool $encrypted
     * @return string
     */
    public static function format_passphrase(bool $encrypted): string {
        global $OUTPUT;
        if ($encrypted) {
            return \html_writer::span($OUTPUT->pix_icon('i/lock', '') . get_string('yes'), 'text-success text-nowrap');
        }
        return \html_writer::span('&mdash;', 'text-muted');
    }

    /**
     * Format time
     *
     * @param int $time
     * @return string
     */
    public static function format_time(int $time): string {
        return $time ? userdate($time, get_string('strftimedatetimeshort', 'langconfig')) : '';
    }

    /**
     * Format time for CLI
     *
     * @param int $time
     * @return string
     */
    public static function format_time_cli(int $time): string {
        return $time ? userdate($time, '%Y-%m-%d %H:%M', 99, false, false) : '';
    }

    /**
     * Duration (used for max_execution_time)
     *
     * @param int $value
     * @return string
     */
    public static function format_duration(int $value): string {
        if ($value <= MINSECS) {
            return get_string('numseconds', 'moodle', $value);
        }
        $parts = [];
        $hrs = floor($value / HOURSECS);
        $mins = floor(($value % HOURSECS) / MINSECS);
        $secs = $value % MINSECS;
        if ($hrs) {
            $parts[] = get_string('numhours', 'moodle', $hrs);
        }
        if ($mins) {
            $parts[] = get_string('numminutes', 'moodle', $mins);
        }
        if ($secs) {
            $parts[] = get_string('numseconds', 'moodle', $secs);
        }
        return
            get_string('numseconds', 'moodle', $value) . ' (' .
            implode(' ', $parts) . ')';
    }

    /**
     * Format status
     *
     * @param string $status
     * @return string
     */
    public static function format_status(string $status): string {
        if ($status === constants::STATUS_FAILED) {
            return get_string('status_failed', 'tool_vault');
        } else if ($status === constants::STATUS_FAILEDTOSTART) {
            return get_string('status_failedtostart', 'tool_vault');
        } else if ($status === constants::STATUS_INPROGRESS) {
            return get_string('status_inprogress', 'tool_vault');
        } else if ($status === constants::STATUS_FINISHED) {
            return get_string('status_finished', 'tool_vault');
        } else if ($status === constants::STATUS_SCHEDULED) {
            return get_string('status_scheduled', 'tool_vault');
        } else {
            // There should not be any other statuses but just in case.
            return ucfirst($status);
        }
    }

    /**
     * Format is encrypted info
     *
     * @param int $value
     * @return string
     */
    public static function format_encrypted(int $value): string {
        return $value ? get_string('yes') : get_string('no');
    }

    /**
     * Format description
     *
     * @param string|null $value
     * @return string
     */
    public static function format_description(?string $value): string {
        return s($value ?? '');
    }
}
