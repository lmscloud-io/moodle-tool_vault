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

namespace tool_vault\output;

use html_writer;
use tool_vault\api;
use tool_vault\local\helpers\ui;
use tool_vault\local\models\remote_backup;
use tool_vault\local\uiactions\restore;
use tool_vault\local\uiactions\restore_remotedetails;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/tablelib.php');

/**
 * Table of the remote backups available for restore
 *
 * @package    tool_vault
 * @copyright  2026 Marina Glancy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class remote_backups_table extends \flexible_table {
    /** @var int number of backups on one page */
    const PERPAGE = 10;

    /** @var remote_backup[] */
    protected $backups;
    /** @var bool */
    protected $restoreallowed;

    /**
     * Constructor
     *
     * @param remote_backup[] $backups
     */
    public function __construct(array $backups) {
        parent::__construct('tool_vault_remote_backups');
        $this->backups = array_values($backups);
        $this->restoreallowed = api::are_restores_allowed() && !api::is_cli_only();

        $showtags = api::get_can_view_tags() && array_filter($this->backups, fn(remote_backup $b) => $b->get_tags());
        $columns = [
            'backup' => get_string('backup', 'tool_vault'),
            'totalsize' => get_string('size'),
            'encrypted' => get_string('withpassphrase', 'tool_vault'),
            'timecreated' => get_string('timestarted', 'tool_vault'),
        ];
        if ($showtags) {
            $columns['tags'] = get_string('tags', 'tool_vault');
        }
        $columns['actions'] = html_writer::span(get_string('actions'), 'accesshide');
        $this->define_columns(array_keys($columns));
        $this->define_headers(array_values($columns));
        $this->define_baseurl(restore::url());
        $this->sortable(true, 'timecreated', SORT_DESC);
        $this->no_sorting('tags');
        $this->no_sorting('actions');
        $this->collapsible(false);
        $this->pageable(true);
        $this->set_attribute('id', 'tool_vault-remotebackups');
        $this->set_attribute('class', 'generaltable tool_vault-remotebackups');
    }

    /**
     * Render the table
     *
     * @return string
     */
    public function get_html(): string {
        global $PAGE;
        ob_start();
        $this->setup();
        $this->pagesize(self::PERPAGE, count($this->backups));
        $backups = array_slice($this->get_sorted_backups(), $this->get_page_start(), $this->get_page_size());
        foreach ($backups as $backup) {
            $this->add_data_keyed($this->format_row($backup));
        }
        $this->finish_output();
        $PAGE->requires->js_call_amd('tool_vault/vault', 'initRemoteBackupsTable', ['#tool_vault-remotebackups']);
        return ob_get_clean();
    }

    /**
     * Backups sorted by the columns selected by the user
     *
     * @return remote_backup[]
     */
    protected function get_sorted_backups(): array {
        $sortcolumns = $this->get_sort_columns() ?: ['timecreated' => SORT_DESC];
        $values = [
            'backup' => fn(remote_backup $b) => \core_text::strtolower($b->get_description()),
            'totalsize' => fn(remote_backup $b) => $b->get_total_size(),
            'encrypted' => fn(remote_backup $b) => (int)$b->get_encrypted(),
            'timecreated' => fn(remote_backup $b) => (int)$b->timecreated,
        ];
        $backups = $this->backups;
        usort($backups, function (remote_backup $a, remote_backup $b) use ($sortcolumns, $values) {
            foreach ($sortcolumns as $column => $direction) {
                if (!isset($values[$column])) {
                    continue;
                }
                $result = $values[$column]($a) <=> $values[$column]($b);
                if ($result) {
                    return $direction == SORT_DESC ? -$result : $result;
                }
            }
            return strcmp($a->backupkey, $b->backupkey);
        });
        return $backups;
    }

    /**
     * Message when there are no backups
     */
    public function print_nothing_to_display() {
        global $OUTPUT;
        echo $OUTPUT->notification(get_string('nobackupsavailable', 'tool_vault'), 'info', false);
    }

    /**
     * Column backup: description (link to the backup details) and backup key
     *
     * @param remote_backup $backup
     * @return string
     */
    public function col_backup(remote_backup $backup): string {
        $description = $backup->get_description();
        $url = restore_remotedetails::url(['backupkey' => $backup->backupkey]);
        $name = ui::format_description(strlen($description) ? $description : $backup->backupkey);
        return html_writer::link($url, $name, ['class' => 'tool_vault-backupname']) .
            html_writer::div(s($backup->backupkey), 'text-muted small');
    }

    /**
     * Column totalsize
     *
     * @param remote_backup $backup
     * @return string
     */
    public function col_totalsize(remote_backup $backup): string {
        return display_size($backup->get_total_size());
    }

    /**
     * Column encrypted: a lock icon if the backup is protected with a passphrase
     *
     * @param remote_backup $backup
     * @return string
     */
    public function col_encrypted(remote_backup $backup): string {
        global $OUTPUT;
        if ($backup->get_encrypted()) {
            $title = get_string('withpassphrase', 'tool_vault');
            return $OUTPUT->pix_icon('i/lock', $title, 'moodle', ['class' => 'icon text-success']);
        }
        return html_writer::span('&mdash;', 'text-muted');
    }

    /**
     * Column timecreated
     *
     * @param remote_backup $backup
     * @return string
     */
    public function col_timecreated(remote_backup $backup): string {
        return ui::format_time((int)$backup->timecreated);
    }

    /**
     * Column tags
     *
     * @param remote_backup $backup
     * @return string
     */
    public function col_tags(remote_backup $backup): string {
        return implode(' ', array_map(fn($tag) => html_writer::span(s($tag), 'badge tool_vault-tag'), $backup->get_tags()));
    }

    /**
     * Column actions: menu with the backup actions
     *
     * @param remote_backup $backup
     * @return string
     */
    public function col_actions(remote_backup $backup): string {
        global $OUTPUT;
        $menu = new \action_menu();
        $menu->set_kebab_trigger(get_string('actions'));
        $menu->add(new \action_menu_link_secondary(
            restore_remotedetails::url(['backupkey' => $backup->backupkey]),
            null,
            get_string('viewdetails', 'tool_vault')
        ));
        if ($this->restoreallowed) {
            $attributes = ['data-backupkey' => $backup->backupkey, 'data-encrypted' => (int)$backup->get_encrypted()];
            $menu->add(new \action_menu_link_secondary(
                new \moodle_url('#'),
                null,
                get_string('startdryrun', 'tool_vault'),
                ['data-action' => 'startdryrun'] + $attributes
            ));
            $menu->add(new \action_menu_link_secondary(
                new \moodle_url('#'),
                null,
                get_string('startrestore', 'tool_vault'),
                ['data-action' => 'startrestore'] + $attributes
            ));
        }
        return $OUTPUT->render($menu);
    }
}
