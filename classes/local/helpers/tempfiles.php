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

/**
 * Helper to work with temporary files
 *
 * @package    tool_vault
 * @copyright  2024 Marina Glancy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tempfiles {
    /** @var array */
    protected static $createddirs = [];

    /**
     * Make an empty temporary directory directly in dataroot
     *
     * Unlike the backup temp dir, dataroot is not cleaned by the temp files cleanup task, and it is usually
     * on the same disk as the files. The directory is removed with the other temporary directories.
     *
     * @param string $name name of the directory, must be skipped in the dataroot backup and restore
     * @return string
     */
    public static function make_dataroot_dir(string $name): string {
        global $CFG;
        $dir = $CFG->dataroot . DIRECTORY_SEPARATOR . $name;
        self::remove_temp_dir($dir);
        make_writable_directory($dir);
        self::$createddirs[$dir] = true;
        return $dir;
    }

    /**
     * Make temporary directory within backup temp dir
     *
     * @param string $prefix
     * @return string
     */
    public static function make_temp_dir(string $prefix = ''): string {
        global $CFG;
        if (defined('PHPUNIT_TEST') && PHPUNIT_TEST && defined('PHPUNIT_BACKUPTEMPDIR')) {
            $oldvalue = $CFG->backuptempdir;
            $CFG->backuptempdir = PHPUNIT_BACKUPTEMPDIR;
        }
        $backupdir = make_backup_temp_directory('tool_vault');
        if (isset($oldvalue)) {
            $CFG->backuptempdir = $oldvalue;
        }
        $dir = self::make_unique_writable_directory($backupdir, $prefix);
        self::$createddirs[$dir] = true;
        return $dir;
    }

    /**
     * Same as core make_unique_writable_directory() but with a prefix
     *
     * @param string $basedir
     * @param string $prefix
     * @return string
     */
    protected static function make_unique_writable_directory(string $basedir, string $prefix = ''): string {
        if (!is_dir($basedir) || !is_writable($basedir)) {
            // The basedir is not writable. We will not be able to create the child directory.
            throw new \invalid_dataroot_permissions($basedir . ' is not writable. Unable to create a unique directory within it.');
        }

        do {
            $uniquedir = $basedir . DIRECTORY_SEPARATOR . uniqid($prefix);
        } while (
            // Ensure that basedir is still writable - if we do not check, we could get stuck in a loop here.
            is_writable($basedir) &&

            // Make the new unique directory. If the directory already exists, it will return false.
            !make_writable_directory($uniquedir, true) &&

            // Ensure that the directory now exists.
            file_exists($uniquedir) && is_dir($uniquedir)
        );

        // Check that the directory was correctly created.
        if (!file_exists($uniquedir) || !is_dir($uniquedir) || !is_writable($uniquedir)) {
            throw new \invalid_dataroot_permissions('Unique directory creation failed.');
        }

        return $uniquedir;
    }

    /**
     * Remove directory recursively
     *
     * Symbolic links are removed but never followed, files and directories that they point to are not affected.
     *
     * @param string $dir
     * @return int count of removed files
     */
    public static function remove_temp_dir(string $dir): int {
        unset(self::$createddirs[$dir]);
        if (!file_exists($dir) && !is_link($dir)) {
            return 0;
        }
        if (is_link($dir) || !is_dir($dir)) {
            return (int)unlink($dir);
        }
        $cnt = 0;
        try {
            $it = new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS);
            $files = new \RecursiveIteratorIterator(
                $it,
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($files as $file) {
                // Do not use getRealPath() here, it resolves symlinks and we would delete their targets.
                if ($file->isDir() && !$file->isLink()) {
                    rmdir($file->getPathname());
                } else {
                    $cnt += (int)unlink($file->getPathname());
                }
            }
            rmdir($dir);
            // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
        } catch (\Exception $e) {
            // Some subpaths were not readable.
        }
        return $cnt;
    }

    /**
     * Get free space in the temp dir
     *
     * @param int $minrequiredspace check that there is at least this amount of space
     * @return bool|float number of bytes available or 'true' if there is enough space but the exact number
     *     could not be evaluated.
     */
    public static function get_free_space(int $minrequiredspace) {
        $dir = make_backup_temp_directory('tool_vault');
        if (function_exists('disk_free_space') && ($freespace = @disk_free_space($dir)) > 0) {
            return $freespace;
        }

        return self::get_free_space_fallback($dir, $minrequiredspace);
    }

    /**
     * When function disk_free_space() is not available, try to place a big file in the temp directory.
     *
     * @param string $dir
     * @param int $minrequiredspace check that there is at least this amount of space
     * @return bool|int number of bytes available or 'true' if there is enough space but the exact number
     *     could not be evaluated.
     */
    public static function get_free_space_fallback(string $dir, int $minrequiredspace) {
        $tempfile = $dir . DIRECTORY_SEPARATOR . 'temp';
        $fh = null;
        $size = 0;
        try {
            $fh = fopen($tempfile, 'w');

            while ($size < $minrequiredspace) {
                $chunk = min($minrequiredspace - $size + 1, 1024 * 100);
                fwrite($fh, str_repeat('a', $chunk));
                $size += $chunk;
            }
            // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
        } catch (\Exception $e) {
            // Exception means that we cold not write more data into the file and we ran out of space.
            // It probably looks like this:
            // fwrite(): Write of 16384 bytes failed with errno=28 No space left on device.
        }

        if ($fh) {
            fclose($fh);
        }
        @unlink($tempfile);
        return $size > $minrequiredspace ? true : $size;
    }

    /**
     * Check if directory is empty
     *
     * @param string $dir
     * @return bool
     */
    public static function dir_is_empty(string $dir): bool {
        $handle = opendir($dir);
        while (false !== ($entry = readdir($handle))) {
            if ($entry != "." && $entry != "..") {
                closedir($handle);
                return false;
            }
        }
        closedir($handle);
        return true;
    }

    /**
     * Remove all temporary directories and files that were not removed earlier
     *
     * @return void
     */
    public static function cleanup(): void {
        foreach (self::$createddirs as $dir => $unused) {
            if (file_exists($dir)) {
                debugging('Removing abandoned temporary directory: ' . $dir, DEBUG_DEVELOPER);
                self::remove_temp_dir($dir);
            } else {
                unset(self::$createddirs[$dir]);
            }
        }
    }
}
