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

namespace tool_vault\output;

use tool_vault\local\cli_helper;

/**
 * Prepare information for the start backup popup or start backup CLI
 *
 * @package    tool_vault
 * @copyright  2024 Marina Glancy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class start_backup_popup {
    /** @var array */
    protected $precheckresults;

    /**
     * Constructor
     *
     * @param array $precheckresults results of the API call to check if backup is allowed. May contain the
     *     following fields:
     *      - expiredays (int) - number of days until backup will expire (preset for free accounts or a user setting)
     *      - canchangeexpiration (bool) - can user change backup expiration or should it be locked
     *      - buckets (array: id,label,isdefault,encryption,type) - available storage options
     *      - limit (int) - maximum size of backup allowed, in bytes, archived
     *      - cansettags (bool) - can user set tags for the backup
     *      - existingtags (array of strings) - tags used in the previous backups, suggestions only
     *      - notifybackups (bool) - account owner will be emailed when backup finishes
     *      - backupnotallowed (string|null) - why a backup can not be started now (only returned when requested)
     */
    public function __construct(array $precheckresults) {
        $this->precheckresults = $precheckresults;
    }

    /**
     * List of available storage buckets for this API key
     *
     * @return array where each element is an array with the following keys:
     *    - id (string) - bucket ID (internal name)
     *    - label (string) - bucket label (display name)
     *    - isdefault (bool) - true if this bucket is default
     *    - encryption (bool) - true if this bucket supports encryption
     */
    protected function get_buckets(): array {
        $result = $this->precheckresults;
        if (!empty($result['buckets']) && is_array($result['buckets'])) {
            return $result['buckets'];
        }
        return [];
    }

    /**
     * Returns the options for the storage select element (default bucket first)
     *
     * @return array name=>label
     */
    public function get_buckets_select(): array {
        $buckets = [];
        $hasext = false;
        foreach ($this->get_buckets() as $bucket) {
            $b = [$bucket['id'] => $bucket['label']];
            if (!empty($bucket['isdefault'])) {
                $buckets = $b + $buckets;
            } else {
                $buckets = $buckets + $b;
            }
            $hasext = $hasext || (($bucket['type'] ?? '') === 'ext');
        }
        $showbucketselect = (count($buckets) > 1) || $hasext;
        return $showbucketselect ? $buckets : [];
    }

    /**
     * Does any bucket support passphrase encryption
     *
     * @return bool
     */
    public function get_with_encryption(): bool {
        $bucketswithenc = array_filter($this->get_buckets(), fn($bucket) => !empty($bucket['encryption']));
        return !empty($bucketswithenc);
    }

    /**
     * Default expiration time in days (0 means never)
     *
     * @return int
     */
    public function get_expiration_days(): int {
        return (int)($this->precheckresults['expiredays'] ?? 0);
    }

    /**
     * Can user change expiration time
     *
     * @return bool
     */
    public function get_can_change_expiration(): bool {
        return !empty($this->precheckresults['canchangeexpiration']);
    }

    /**
     * Maximum size of backup allowed, in bytes, archived
     *
     * @return int
     */
    public function get_limit(): int {
        return (int)($this->precheckresults['limit'] ?? 0);
    }

    /**
     * Can user set tags for the backup
     *
     * @return bool
     */
    public function get_can_set_tags(): bool {
        return !empty($this->precheckresults['cansettags']);
    }

    /**
     * Tags used in the previous backups (suggestions only, user can add new tags)
     *
     * @return string[]
     */
    public function get_existing_tags(): array {
        $tags = $this->precheckresults['existingtags'] ?? [];
        return is_array($tags) ? array_values(array_filter($tags, fn($tag) => is_string($tag) && strlen($tag))) : [];
    }

    /**
     * Will the account owner be emailed when the backup finishes
     *
     * @return bool
     */
    public function get_notify_backups(): bool {
        return !empty($this->precheckresults['notifybackups']);
    }

    /**
     * Why a backup can not be started now, for example, the daily limit is reached
     *
     * @return string|null null if the backup is allowed
     */
    public function get_backup_not_allowed(): ?string {
        $reason = $this->precheckresults['backupnotallowed'] ?? null;
        return (is_string($reason) && strlen($reason)) ? $reason : null;
    }

    /**
     * Is the storage with this id available for this API key
     *
     * @param string $bucketid
     * @return bool
     */
    public function is_bucket_available(string $bucketid): bool {
        foreach ($this->get_buckets() as $bucket) {
            if ((string)($bucket['id'] ?? '') === $bucketid) {
                return true;
            }
        }
        return false;
    }

    /**
     * List of the available storage, as a table for CLI
     *
     * @param cli_helper $clihelper
     * @return string
     */
    public function format_buckets_for_cli(cli_helper $clihelper): string {
        $buckets = $this->get_buckets();
        $cntwithenc = count(array_filter($buckets, fn($bucket) => !empty($bucket['encryption'])));
        $hasdifferentenc = count($buckets) != $cntwithenc && $cntwithenc;
        $tabledata = [];
        foreach ($buckets as $bucket) {
            $tabledata['- ' . $bucket['id'] . (!empty($bucket['isdefault']) ? ' (default)' : '')] =
                $bucket['label'] . ($hasdifferentenc ?
                (!empty($bucket['encryption']) ? "\nPassphrase supported" : "\nPassphrase not supported") : '');
        }
        return 'Available backup storage (--storage option):' . PHP_EOL . $clihelper->print_table($tabledata);
    }

    /**
     * Display all backup precheck results for the CLI
     *
     * @param cli_helper $clihelper
     * @return void
     */
    public function display_in_cli(cli_helper $clihelper) {

        $expiredays = $this->get_expiration_days();
        if (!$this->get_can_change_expiration()) {
            $clihelper->cli_writeln('Default backup expiration time: ' .
                ($expiredays ? "After $expiredays days" : 'Never'));
            $clihelper->cli_writeln('You can not change the expiration time, option --expiredays will be ignored.');
        }
        if ($limit = $this->get_limit()) {
            $clihelper->cli_writeln(get_string('startbackup_limit_desc', 'tool_vault', display_size($limit)));
        }

        $buckets = $this->get_buckets();
        $cntwithenc = 0;
        foreach ($buckets as $bucket) {
            $cntwithenc += empty($bucket['encryption']) ? 0 : 1;
        }
        $hasdifferentenc = count($buckets) != $cntwithenc && $cntwithenc;

        if (count($buckets) > 1 || (count($buckets) == 1 && ($buckets[0]['type'] ?? '') == 'ext')) {
            echo $this->format_buckets_for_cli($clihelper);
        }
        if (!$hasdifferentenc && count($buckets)) {
            if ($cntwithenc) {
                $clihelper->cli_writeln(get_string('startbackup_enc_desc', 'tool_vault'));
            } else {
                $clihelper->cli_writeln(get_string('startbackup_noenc_desc', 'tool_vault'));
            }
        }
        if ($reason = $this->get_backup_not_allowed()) {
            $clihelper->cli_writeln('');
            $clihelper->cli_writeln('Warning: backups are not possible at the moment. ' . $reason);
        }
    }
}
