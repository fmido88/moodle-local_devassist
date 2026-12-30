<?php
// This file is part of Moodle - http://moodle.org/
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

namespace local_devassist\local\restore;

use core\exception\coding_exception;
use local_devassist\local\archive;
use local_devassist\local\backup_restore_base;
use local_devassist\local\backup_set;
use local_devassist\local\zip_progress;
use zip_packer;

/**
 * Restore abstract class.
 *
 * @package    local_devassist
 * @copyright  2025 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class restore_base extends backup_restore_base {
    /** @var array<string, string> paths of the backup files keyed by their names. */
    protected array $source = [];

    /**
     * Return the location at which the zip file should be extracted.
     * @return void
     */
    abstract public static function get_unzip_location(): string;

    /**
     * Proceed with the restoring process.
     * @return void
     */
    public function process() {
        $this->init();

        try {
            $this->extract();
            $this->restore();
        } catch (\Throwable $e) {
            parent::finished();

            throw $e;
        }

        $this->finished();
    }

    /**
     * This method called after extract() to continue restoration
     * if further steps needed.
     *
     * @return void
     */
    abstract protected function restore();

    /**
     * Set the backup files to restore from, must be called before process().
     *
     * @param array<string, string> $source paths keyed by file name.
     */
    public function set_source(array $source): void {
        $this->source = $source;
    }

    /**
     * Extract the backup to the specific location.
     * @return void
     */
    protected function extract() {
        $work = make_request_directory();
        $archive = $this->join($this->source, $work);

        // A bundle zip holds the parts of the real archive.
        $parts = $this->bundled_parts($archive, $work);
        if ($parts) {
            $archive = $this->join($parts, make_request_directory());
        }

        $format = archive::detect($archive);
        $this->check_contents($format, $archive);
        $destination = static::get_unzip_location();
        $this->trace("Extracting the $format archive...");
        if ($format === 'zip') {
            $progress = $this->printprogress ? new zip_progress(-1, $this->trace, 'extract') : null;
            $zip = new zip_packer();
            if (!$zip->extract_to_pathname($archive, $destination, null, $progress)) {
                throw new \moodle_exception('restore_badzip', 'local_devassist');
            }
        } else if ($format !== null) {
            archive::unpack($format, $archive, $destination);
        } else {
            throw new \moodle_exception('restore_badzip', 'local_devassist');
        }
        @unlink($archive);
    }

    /**
     * Database dumps hold private data, they must never be extracted into the code or the files directory.
     *
     * @param string|null $format
     * @param string $archive
     */
    protected function check_contents(?string $format, string $archive): void {
        if ($this instanceof restore_database_tables || $format === null) {
            return;
        }
        if ($format === 'zip') {
            $zip = new zip_packer();
            $names = array_column((array)$zip->list_files($archive), 'pathname');
        } else {
            $names = archive::unpack($format, $archive, null);
        }
        foreach ($names as $name) {
            if (basename($name) === 'tables.json') {
                throw new \moodle_exception('restore_wrongtype', 'local_devassist');
            }
        }
    }

    /**
     * Join the parts of an archive into one file.
     *
     * @param array $parts paths keyed by file name.
     * @param string $directory where to write the file.
     * @return string
     */
    protected function join(array $parts, string $directory): string {
        $archive = $directory . DIRECTORY_SEPARATOR . 'archive';
        try {
            backup_set::join($parts, $archive);
        } catch (\UnexpectedValueException $e) {
            throw new \moodle_exception('restore_badparts', 'local_devassist', '', $e->getMessage());
        }
        return $archive;
    }

    /**
     * Get the parts inside a bundle zip.
     *
     * @param string $archive
     * @param string $directory where to extract the bundle.
     * @return array paths keyed by file name, empty if the archive is not a bundle.
     */
    protected function bundled_parts(string $archive, string $directory): array {
        if (archive::detect($archive) !== 'zip') {
            return [];
        }
        $zip = new zip_packer();
        $entries = $zip->list_files($archive);
        foreach ($entries ?: [] as $entry) {
            if (!preg_match(backup_set::PATTERN, $entry->pathname)) {
                return [];
            }
        }
        if (!$entries || !$zip->extract_to_pathname($archive, $directory . '/bundle')) {
            return [];
        }
        $parts = [];
        foreach ($entries as $entry) {
            $parts[$entry->pathname] = $directory . '/bundle/' . $entry->pathname;
        }
        return $parts;
    }

    /**
     * Get the options of the restorations.
     * @return array{database_tables: string, files: string, plugins: string}
     */
    public static function get_options(): array {
        return [
            'plugins'           => get_string('restore_plugins', 'local_devassist'),
            'database_tables'   => get_string('restore_database_tables', 'local_devassist'),
            'files'             => get_string('restore_files', 'local_devassist'),
        ];
    }

    /**
     * Get the prober class instance according to the thing you want
     * to restore.
     *
     * @param  string           $thing
     * @throws coding_exception
     * @return restore_files|restore_database_tables|restore_files
     */
    public static function get_instance($thing): self {
        switch ($thing) {
            case 'plugins':
                return new restore_plugins(true, true);

            case 'files':
                return new restore_files(false, true);

            case 'database_tables':
                return new restore_database_tables(true, true);

            default:
                throw new coding_exception("Unexpected thing parameter $thing passed to get_instance.");
        }
    }

    /**
     * Finishing the process and redirect to the admin page for possible upgrades.
     * @return never
     */
    protected function finished() {
        parent::finished();
        purge_caches();

        global $OUTPUT;
        $url = new \moodle_url('/admin/index.php');
        // The page has usually printed the progress already, a redirect is an error after that.
        if (!$OUTPUT->has_started()) {
            redirect($url);
        }
        echo $OUTPUT->continue_button($url);
        echo $OUTPUT->footer();
        die;
    }
}
