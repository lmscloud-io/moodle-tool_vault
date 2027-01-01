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
 * Help functions for CLI scripts
 *
 * @package     tool_vault
 * @copyright   2022 Marina Glancy <marina.glancy@gmail.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_vault\local;

use tool_vault\api;
use tool_vault\constants;
use tool_vault\output\start_backup_popup;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/clilib.php');

// phpcs:disable Squiz.PHP.CommentedOutCode.Found

/**
 * Help functions for CLI scripts
 *
 * @package     tool_vault
 * @copyright   2022 Marina Glancy <marina.glancy@gmail.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cli_helper {
    /** @var int */
    const OUTPUTWIDTH = 120;

    /** @var string */
    const SCRIPT_RESTORE = 'restore';
    /** @var string */
    const SCRIPT_BACKUP = 'backup';
    /** @var string */
    const SCRIPT_LIST = 'list';

    /** @var string script name, one of the SCRIPT* constants above */
    protected $script;
    /** @var string Name of php file containing the caller script (for printing help) */
    protected $scriptfilename;
    /** @var array */
    protected $clioptions;

    /**
     * cli_helper constructor.
     *
     * @param string $script script name, one of the SCRIPT* constants above
     * @param string $scriptfilename Name of php file containing the caller script (for printing help)
     */
    public function __construct(string $script, string $scriptfilename) {
        $this->script = $script;
        $this->scriptfilename = $scriptfilename;
        $optionsdefinitions = $this->options_definitions();
        $longoptions = [];
        $shortmapping = [];
        foreach ($optionsdefinitions as $key => $option) {
            $longoptions[$key] = $option['default'] ?? null;
            if (!empty($option['alias'])) {
                $shortmapping[$option['alias']] = $key;
            }
        }

        [$this->clioptions, $unrecognized] = cli_get_params(
            $longoptions,
            $shortmapping
        );
    }

    /**
     * Options used in this CLI script
     *
     * @return array
     */
    public function options_definitions(): array {
        global $CFG;
        $options = [
            'help' => [
                'hasvalue' => false,
                'description' => 'Print out this help',
                'default' => 0,
                'alias' => 'h',
            ],
        ];
        if ($this->script === self::SCRIPT_RESTORE) {
            $options += [
                'resume' => [
                    'hasvalue' => false,
                    'description' => 'Resume the last restore',
                    'validation' => function ($resume) {
                        if ($resume && !empty($this->clioptions['backupkey'])) {
                            $this->cli_error('When --resume is specified, the --backupkey argument is not needed');
                        }
                        if ($resume && !empty($this->clioptions['dryrun'])) {
                            $this->cli_error('You can not use --resume and --dryrun at the same time');
                        }
                    },
                ],
                'backupkey' => [
                    'hasvalue' => 'BACKUPKEY',
                    'description' => 'Backup key',
                    'default' => null,
                    'validation' => function ($backupkey) {
                        if (!$backupkey && empty($this->clioptions['resume'])) {
                            $this->cli_error('One of --resume or --backupkey is required. Run with --help for more details');
                        }
                    },
                ],
            ];
        }
        $options += [
            'apikey' => [
                'hasvalue' => 'APIKEY',
                'description' => 'API key, unless already specified in the Vault settings',
                'validation' => function ($apikey) {
                    $apikey = empty($apikey) ? api::get_api_key() : $apikey;
                    if (empty($apikey)) {
                        $this->cli_error('Argument --apikey is required');
                    } else if (!api::validate_api_key($apikey)) {
                        $this->cli_error('API key not valid');
                    }
                },
            ],
        ];
        if ($this->script === self::SCRIPT_BACKUP) {
            $options += [
                'description' => [
                    'description' => 'Backup description, by default - site URL',
                    'hasvalue' => 'TEXT',
                    'default' => $CFG->wwwroot,
                    'validation' => function ($text) {
                        if ($text !== clean_param($text, PARAM_TEXT)) {
                            $this->cli_error('Backup description can not contain HTML');
                        } else if (strlen($text) > constants::DESCRIPTION_MAX_LENGTH) {
                            $this->cli_error('Description should not be longer than ' .
                                constants::DESCRIPTION_MAX_LENGTH . ' characters');
                        }
                    },
                ],
            ];
        }
        if ($this->script === self::SCRIPT_BACKUP || $this->script === self::SCRIPT_RESTORE) {
            $options += [
                'dryrun' => [
                    'description' => ($this->script === self::SCRIPT_RESTORE) ?
                        'Check only, do not restore' : 'Check only, do not backup',
                    'hasvalue' => false,
                ],
                'passphrase' => [
                    'description' => 'Passphrase to use for encryption',
                    'hasvalue' => 'PHRASE',
                ],
                'noemail' => [
                    'description' => ($this->script === self::SCRIPT_RESTORE) ?
                        'Do not email the account owner when the restore finishes (ignored with --dryrun and --resume)' :
                        'Do not email the account owner when the backup finishes',
                    'hasvalue' => false,
                ],
            ];
        }
        if ($this->script === self::SCRIPT_BACKUP) {
            $options += [
                'tags' => [
                    'description' => 'Comma-separated list of tags for the backup (if supported by your API key)',
                    'hasvalue' => 'TAGS',
                ],
                'storage' => [
                    'description' => 'Storage for the backup (run with --dryrun to see the available storage)',
                    'hasvalue' => 'NAME',
                ],
            ];
            $options += [
                'expiredays' => [
                    'description' => 'Days before backup expires',
                    'hasvalue' => 'NUMBER',
                    'validation' => function ($text) {
                        if ('' . $text !== '' && $text !== '' . clean_param($text, PARAM_INT)) {
                            $this->cli_error('Parameter expiredays must be a number');
                        }
                    },
                ],
            ];
        }
        if ($this->script === self::SCRIPT_LIST) {
            $options += [
                'showtags' => [
                    'description' => 'Show backup tags',
                    'hasvalue' => false,
                ],
                'tag' => [
                    'description' => 'Only list backups with this tag',
                    'hasvalue' => 'TAG',
                ],
            ];
        }
        if ($this->script === self::SCRIPT_RESTORE) {
            $options += [
                'allow-restore' => [
                    'description' =>
                        'Allow restores using CLI script even when they are disabled in the Vault settings or config.php',
                    'hasvalue' => false,
                ],
            ];
        }
        return $options;
    }

    /**
     * Print help for export
     */
    public function print_help(): void {
        $titles = [
            'backup' => 'Command line site backup',
            'list' => 'Command line remote backup list',
            'restore' => 'Command line site restore',
        ];
        $this->cli_writeln($titles[$this->script]);
        $this->cli_writeln('');
        $this->print_help_options($this->options_definitions());
        $this->cli_writeln('');
        $this->cli_writeln('Example:');
        $params = '';
        if (array_key_exists('backupkey', $this->options_definitions())) {
            $params = ' --backupkey=BACKUPKEY';
        }
        $this->cli_writeln('$sudo -u www-data /usr/bin/php admin/tool/vault/cli/' . $this->scriptfilename . $params);
    }

    /**
     * Validates this CLI options and overrides Vault settings
     *
     * @return void
     */
    public function validate_cli_options(): void {
        global $CFG;

        foreach ($this->options_definitions() as $key => $definition) {
            if ($validator = ($definition['validation'] ?? null)) {
                $validator($this->get_cli_option($key));
            }
        }

        // Add config overrides to the $CFG.
        $CFG->forced_plugin_settings = $CFG->forced_plugin_settings ?? [];
        $CFG->forced_plugin_settings += ['tool_vault' => []];
        if ($this->get_cli_option('apikey')) {
            $CFG->forced_plugin_settings['tool_vault']['apikey'] = $this->get_cli_option('apikey');
        }
        if ($this->get_cli_option('allow-restore')) {
            $CFG->forced_plugin_settings['tool_vault']['allowrestore'] = 1;
        }
    }

    /**
     * Display available CLI options as a table
     *
     * @param array $options
     */
    protected function print_help_options(array $options): void {
        $left = [];
        $right = [];
        foreach ($options as $key => $option) {
            if ($option['hasvalue'] !== false) {
                $l = "--$key={$option['hasvalue']}";
            } else if (!empty($option['alias'])) {
                $l = "-{$option['alias']}, --$key";
            } else {
                $l = "--$key";
            }
            $left[] = $l;
            $right[] = $option['description'];
        }
        $this->cli_write('Options:' . PHP_EOL . $this->convert_to_table($left, $right));
    }

    /**
     * Display as CLI table
     *
     * @param array $column1
     * @param array $column2
     * @param int $indent
     * @return string
     */
    protected function convert_to_table(array $column1, array $column2, int $indent = 0): string {
        $maxlengthleft = 0;
        $left = [];
        $column1 = array_values($column1);
        $column2 = array_values($column2);
        foreach ($column1 as $i => $l) {
            $left[$i] = str_repeat(' ', $indent) . $l;
            if (strlen('' . $column2[$i])) {
                $maxlengthleft = max($maxlengthleft, strlen($l) + $indent);
            }
        }
        $maxlengthright = self::OUTPUTWIDTH - $maxlengthleft - 1;
        $output = '';
        foreach ($column2 as $i => $r) {
            if (!strlen('' . $r)) {
                $output .= $left[$i] . "\n";
                continue;
            }
            $right = wordwrap($r, $maxlengthright, "\n");
            $output .= str_pad($left[$i], $maxlengthleft) . ' ' .
                str_replace("\n", PHP_EOL . str_repeat(' ', $maxlengthleft + 1), $right) . PHP_EOL;
        }
        return $output;
    }

    /**
     * Print assoc array (key=>value) as a table
     *
     * @param array $data
     * @return string
     */
    public function print_table(array $data) {
        return $this->convert_to_table(array_keys($data), array_values($data));
    }

    /**
     * Check that the storage in the --storage option is available, exit with the list of the available storage if not
     *
     * Without this check the backup would silently be made in the default storage.
     *
     * @param start_backup_popup $popup results of the backup pre-check call to the API
     * @return void
     */
    public function validate_storage(start_backup_popup $popup): void {
        $storage = (string)$this->get_cli_option('storage');
        if ($storage !== '' && !$popup->is_bucket_available($storage)) {
            $this->cli_error("Storage '{$storage}' is not available." . PHP_EOL . $popup->format_buckets_for_cli($this));
        }
    }

    /**
     * Get CLI option
     *
     * @param string $key
     * @return mixed|null
     */
    public function get_cli_option(string $key) {
        return $this->clioptions[$key] ?? null;
    }

    /**
     * Write a text to the given stream
     *
     * @param string $text text to be written
     */
    protected function cli_write($text): void {
        if (PHPUNIT_TEST) {
            echo $text;
        } else {
            cli_write($text);
        }
    }

    /**
     * Write a text followed by an end of line symbol to the given stream
     *
     * @param string $text text to be written
     */
    public function cli_writeln($text): void {
        $this->cli_write($text . PHP_EOL);
    }

    /**
     * Write to standard error output and exit with the given code
     *
     * @param string $text
     * @param int $errorcode
     * @return void (does not return)
     */
    protected function cli_error($text, $errorcode = 1): void {
        $this->cli_problem($text);
        $this->die($errorcode);
    }

    /**
     * Wrapper for "die()" method so we can unittest it
     *
     * @param mixed $errorcode
     * @throws \moodle_exception
     */
    protected function die($errorcode): void {
        if (!PHPUNIT_TEST) {
            die($errorcode);
        } else {
            throw new \moodle_exception('CLI script finished with error code ' . $errorcode);
        }
    }

    /**
     * Write error notification
     * @param string $text
     * @return void
     */
    protected function cli_problem($text): void {
        if (PHPUNIT_TEST) {
            echo $text;
        } else {
            cli_problem($text);
        }
    }
}
