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

/**
 * Behat step definitions for tool_vault
 *
 * @package   tool_vault
 * @copyright 2022 Marina Glancy
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../../lib/behat/behat_base.php');

/**
 * Behat step definitions for scheduled vault administration.
 *
 * @package   tool_vault
 * @copyright 2022 Marina Glancy
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_tool_vault extends behat_base {
    /**
     * Skip tests if the test API url is not set
     *
     * @Given test API key for :type account is specified for tool_vault
     * @param string $type
     */
    public function test_api_key_is_specified_for_tool_vault($type) {
        $key = '';
        if (
            ($type === 'pro' || $type === 'any')
                && (defined('TOOL_VAULT_TEST_API_KEY') && !empty(TOOL_VAULT_TEST_API_KEY))
        ) {
            $key = TOOL_VAULT_TEST_API_KEY;
        } else if (
            ($type === 'light' || $type === 'any')
                && (defined('TOOL_VAULT_TEST_API_KEY_LIGHT') && !empty(TOOL_VAULT_TEST_API_KEY_LIGHT))
        ) {
            $key = TOOL_VAULT_TEST_API_KEY_LIGHT;
        } else if (
            ($type === 'free' || $type === 'any')
                && (defined('TOOL_VAULT_TEST_API_KEY_FREE') && !empty(TOOL_VAULT_TEST_API_KEY_FREE))
        ) {
            $key = TOOL_VAULT_TEST_API_KEY_FREE;
        }
        if ($key) {
            \tool_vault\api::set_api_key($key);
            // Validation stores the account settings that the restore form depends on.
            \tool_vault\api::validate_api_key($key);
        } else {
            throw new \Moodle\BehatExtension\Exception\SkippedException();
        }
    }

    /**
     * Skip tests if the storage is not in whitelisted
     *
     * @Given storage :storage should be tested in tool_vault
     * @param string $storage
     */
    public function storage_should_be_tested_in_tool_vault($storage) {
        $definedstorage = defined('TOOL_VAULT_TEST_STORAGE') && !empty(TOOL_VAULT_TEST_STORAGE) ?
            TOOL_VAULT_TEST_STORAGE : '';
        if ($storage === $definedstorage || $definedstorage === '*') {
            return;
        }
        if ($definedstorage === '' && preg_match('/^eu/i', $storage)) {
            return;
        }
        throw new \Moodle\BehatExtension\Exception\SkippedException();
    }

    /**
     * Skip tests if the storage is not in whitelisted
     *
     * @Given I can restore backup :backup made in version :version using :env key
     * @param string $backup
     * @param string $version
     * @param string $env
     */
    public function i_can_restore_backup_made_in_version_using_env($backup, $version, $env) {
        global $CFG;
        $isstaging = defined('TOOL_VAULT_TEST_API_URL') && !empty(TOOL_VAULT_TEST_API_URL);
        if (($env !== 'staging' && $isstaging) || ($env !== 'prod' && !$isstaging)) {
            throw new \Moodle\BehatExtension\Exception\SkippedException('Environment ' . $env . 'does not match');
        }
        if (version_compare($version, normalize_version($CFG->release), '>')) {
            throw new \Moodle\BehatExtension\Exception\SkippedException(
                'Moodle version ' . $CFG->release . ' is too old to restore backup made in version ' . $version
            );
        }
        set_config('behat_backup_name', $backup, 'tool_vault');
    }

    /**
     * Generate a random backup name and set it in the form
     *
     * @Given /^I set vault backup description field$/
     */
    public function set_vault_backup_description_field() {
        global $CFG;
        $backupname = random_string(15) . ' (' . $CFG->branch . ')';
        set_config('behat_backup_name', $backupname, 'tool_vault');
        $this->execute('behat_forms::i_set_the_field_in_container_to', [
            get_string('backupdescription', 'tool_vault'),
            get_string('startbackup', 'tool_vault'),
            "dialogue",
            $backupname,
        ]);
    }

    /**
     * Generate a random backup name and set it in the form
     *
     * @Given I set vault backup storage field to :storage
     * @param string $storage
     */
    public function set_vault_backup_storage_field($storage) {
        global $CFG;
        if (!strlen((string)$storage)) {
            // Do not set anything, leave default.
            // This will also pass if the storage selector is not displayed at all.
            return;
        }
        $this->execute('behat_forms::i_set_the_field_in_container_to', [
            get_string('startbackup_bucket', 'tool_vault'),
            get_string('startbackup', 'tool_vault'),
            "dialogue",
            $storage,
        ]);
    }

    /**
     * Untick the checkbox "Email the account owner" in the dialogue if it is displayed
     *
     * The checkbox is only displayed when the notifications are enabled for the account that owns the API key.
     *
     * @When I opt out of the vault notification email in the :dialogue dialogue
     * @param string $dialogue title of the dialogue
     */
    public function i_opt_out_of_the_vault_notification_email_in_the_dialogue($dialogue) {
        $this->wait_for_pending_js();
        $container = $this->get_node_in_container('css_element', '.modal-body', 'dialogue', $dialogue);
        $checkbox = $container->find('css', 'input[type="checkbox"][name="notify"]');
        if ($checkbox && $checkbox->isChecked()) {
            $checkbox->uncheck();
        }
    }

    /**
     * Choose an item in the actions menu of the last backup we made, in the list of remote backups
     *
     * @When /^I choose "(?P<item_string>(?:[^"]|\\")*)" in the actions menu of my vault backup$/
     * @param string $item
     */
    public function i_choose_in_the_actions_menu_of_my_vault_backup($item) {
        $backupname = get_config('tool_vault', 'behat_backup_name');
        $this->execute('behat_action_menu::i_open_the_action_menu_in', [$backupname, 'table_row']);
        $this->execute('behat_action_menu::i_choose_in_the_open_action_menu', [$item]);
    }

    /**
     * Open the details of an operation with the last backup we made, from the history page
     *
     * @When /^I open the "(?P<type_string>(?:[^"]|\\")*)" of my vault backup in the vault history$/
     * @param string $type type of the operation as displayed in the history: Backup, Restore or Pre-check
     */
    public function i_open_the_operation_of_my_vault_backup_in_the_vault_history($type) {
        $backupname = get_config('tool_vault', 'behat_backup_name');
        $xpath = "//table[contains(concat(' ', normalize-space(@class), ' '), ' reportbuilder-table ')]/tbody/tr" .
            "[.//span[contains(concat(' ', normalize-space(@class), ' '), ' tool_vault-optype ')]" .
            "[normalize-space(.) = " . behat_context_helper::escape($type) . "]]" .
            "//a[normalize-space(.) = " . behat_context_helper::escape($backupname) . "]";
        $this->execute('behat_general::i_click_on', [$xpath, 'xpath_element']);
    }
}
