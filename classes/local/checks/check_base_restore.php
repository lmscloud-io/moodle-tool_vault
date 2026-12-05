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

namespace tool_vault\local\checks;

use tool_vault\local\helpers\ui;
use tool_vault\local\uiactions\restore_checkreport;

/**
 * Class check_base_restore
 *
 * @package    tool_vault
 * @copyright  2024 Marina Glancy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class check_base_restore extends check_base {
    /**
     * Link to this check full review (if applicable)
     *
     * @return \moodle_url|null
     */
    public function get_fullreport_url(): ?\moodle_url {
        return restore_checkreport::url(['id' => $this->get_model()->id]);
    }

    /**
     * Displays a badge with text
     *
     * @param string $style one of: 'info', 'warning', 'danger'
     * @param string $text text inside the badge
     * @return string
     */
    protected function badge(string $style, string $text): string {
        if (!in_array($style, ['info', 'warning', 'danger'])) {
            throw new \coding_exception('Unrecognised badge style: ' . s($style));
        }
        $class = ui::badge_class($style);
        return "<span class=\"{$class} mx-1\">{$text}</span><span class=\"accesshide\">. </span>";
    }

    /**
     * Displays an "Error" badge
     *
     * @param string|null $text
     * @return string
     */
    protected function badge_error(?string $text = null): string {
        return $this->badge('danger', $text ?? get_string('error', 'moodle'));
    }

    /**
     * Displays a "Warning" badge
     *
     * @param string|null $text
     * @return string
     */
    protected function badge_warning(?string $text = null): string {
        return $this->badge('warning', $text ?? get_string('warning', 'moodle'));
    }

    /**
     * Displays an "Info" badge
     *
     * @param string|null $text
     * @return string
     */
    protected function badge_info(?string $text = null): string {
        return $this->badge('info', $text ?? get_string('statusinfo', 'moodle'));
    }
}
