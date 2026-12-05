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

use core_reportbuilder\local\helpers\database;
use core_reportbuilder\system_report;
use tool_vault\reportbuilder\local\entities\operation;

/**
 * History of the backups, restores and restore pre-checks on this site
 *
 * @package    tool_vault
 * @copyright  2026 Marina Glancy
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class history extends system_report {
    /** @var int number of operations on one page */
    const PERPAGE = 10;

    /**
     * Initialise the report
     */
    protected function initialise(): void {
        global $DB;
        $entity = new operation();
        $alias = $entity->get_table_alias('tool_vault_operation');

        $this->set_main_table('tool_vault_operation', $alias);
        $this->add_entity($entity);

        [$sql, $params] = $DB->get_in_or_equal(
            array_keys(operation::TYPES),
            SQL_PARAMS_NAMED,
            database::generate_param_name() . '_'
        );
        $this->add_base_condition_sql("{$alias}.type {$sql}", $params);

        $this->add_columns_from_entities([
            'operation:type',
            'operation:backup',
            'operation:totalsize',
            'operation:encrypted',
            'operation:timecreated',
            'operation:duration',
            'operation:status',
        ]);
        $this->set_initial_sort_column('operation:timecreated', SORT_DESC);
        $this->set_default_per_page(self::PERPAGE);
        $this->set_downloadable(false);
    }

    /**
     * Only site administrators can view the history
     *
     * @return bool
     */
    protected function can_view(): bool {
        return has_capability('moodle/site:config', \context_system::instance());
    }
}
