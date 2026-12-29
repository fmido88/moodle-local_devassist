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
use local_devassist\form\restore as upload_form;
use local_devassist\local\backup_restore_base;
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
    /**
     * The restore form.
     * @var upload_form
     */
    protected upload_form $zipform;

    /**
     * The path of the zip file in the temp directory.
     * @var string[]
     */
    protected array $zipfiles = [];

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

        if ($this->deleteoriginal) {
            foreach ($this->zipfiles as $file) {
                @unlink($file);
            }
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
     * Wrapper around moodleform::filegetcontent to avoid thrown errors.
     * @param  int              $i
     * @return bool|string|null
     */
    private function get_file_content($i) {
        $content = null;

        try {
            $content = @$this->zipform->get_file_content('zipfile' . $i);
        } catch (\Throwable $e) {
            return null;
        }

        return $content;
    }

    /**
     * Extract the zip file content to the specific location.
     * @return void
     */
    protected function extract() {
        global $USER;
        $i             = 0;
        $submitteddata = $this->zipform->get_data();

        $fs      = get_file_storage();
        $context = \context_user::instance($USER->id);

        $tempdir = static::get_temp_dir(true);
        $thingname = $this->get_supdir_name();
        $fullzipfilename = $tempdir . DIRECTORY_SEPARATOR . $thingname . '_full_restored.zip';
        $fullzipfilename = self::fix_directory_separator($fullzipfilename);

        $zfile = fopen($fullzipfilename, 'w');
        $tobecleaned = [];

        while (($content = $this->get_file_content($i)) !== null) {
            fwrite($zfile, $content);
            $this->trace("Merging zipfile $i chunk into full archive...");
            $draftid = @$submitteddata->{"zipfile$i"};
            if ($draftid) {
                $tobecleaned[] = $draftid;
            }
            $i++;
        }
        fclose($zfile);

        $zip = new zip_packer();
        $progress = $this->printprogress ? new zip_progress(-1, $this->trace, 'extract') : null;
        if (!$zip->extract_to_pathname($fullzipfilename, static::get_unzip_location(), null, $progress)) {
            throw new \moodle_exception('restore_badzip', 'local_devassist');
        }

        $this->zipfiles[] = $fullzipfilename;

        if ($this->deleteoriginal) {
            @unlink($fullzipfilename);
        }

        // Check if the extracted zip file contains another zip files.
        // This could happen if the user uploaded the bundle zip.
        $this->extract_bundle(static::get_unzip_location());

        foreach ($tobecleaned as $draftid) {
            $fs->delete_area_files($context->id, 'user', 'draft', $draftid);
        }
    }

    /**
     * Extract the archives inside a bundle zip. Chunks are pieces of one archive,
     * so they are joined again before extracting.
     *
     * @param string $path the directory the bundle was extracted to.
     * @return void
     */
    protected function extract_bundle(string $path) {
        $archives = [];
        foreach (glob($path . DIRECTORY_SEPARATOR . '*.zip') as $filename) {
            $name = preg_replace('/_chunk_\d+\.zip$/', '', $filename);
            $archives[$name][] = $filename;
        }

        foreach ($archives as $name => $chunks) {
            sort($chunks);
            $archive = $chunks[0];
            if (\count($chunks) > 1) {
                $archive = $name . '_joined.zip';
                $joined = fopen($archive, 'w');
                foreach ($chunks as $chunk) {
                    $handle = fopen($chunk, 'r');
                    stream_copy_to_stream($handle, $joined);
                    fclose($handle);
                    unlink($chunk);
                }
                fclose($joined);
            }

            $progress = $this->printprogress ? new zip_progress(-1, $this->trace, 'extract') : null;
            $zip = new zip_packer();
            if (!$zip->extract_to_pathname($archive, $path, null, $progress)) {
                throw new \moodle_exception('restore_badzip', 'local_devassist');
            }
            @unlink($archive);
        }
    }

    /**
     * Set the restore form.
     * must be called before process.
     * @param  upload_form $zipform
     * @return void
     */
    public function set_upload_form(upload_form $zipform) {
        $this->zipform = $zipform;
    }

    /**
     * Get the restore form.
     * @return upload_form
     */
    public function get_uploading_zip_form() {
        if (isset($this->zipform)) {
            return $this->zipform;
        }
        $this->zipform = new upload_form();

        return $this->zipform;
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

        // This probably not work automatically but will display a redirection notice.
        redirect(new \moodle_url('/admin/index.php'));
    }
}
