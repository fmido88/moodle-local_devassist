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

namespace local_devassist\local;

use moodle_exception;
use ZipArchive;

/**
 * A clean archive of one plugin, ready to be installed or published.
 *
 * Hidden files, node_modules, links and files marked export-ignore in .gitattributes are left out.
 *
 * @package    local_devassist
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class release_zip {
    /**
     * Construct.
     *
     * @param string $component
     * @param string $root directory of the plugin.
     */
    public function __construct(
        /** @var string component */
        protected string $component,
        /** @var string directory of the plugin */
        protected string $root,
    ) {
    }

    /**
     * Name of the folder inside the archive.
     *
     * @return string
     */
    public function folder(): string {
        return substr($this->component, strpos($this->component, '_') + 1);
    }

    /**
     * The files of the archive, relative to the plugin.
     *
     * @return string[]
     */
    public function files(): array {
        $patterns = [];
        $attributes = "{$this->root}/.gitattributes";
        foreach (is_file($attributes) ? file($attributes, FILE_IGNORE_NEW_LINES) : [] as $line) {
            $parts = preg_split('/\s+/', trim($line));
            if (count($parts) > 1 && in_array('export-ignore', $parts) && $parts[0][0] !== '#') {
                $patterns[] = rtrim($parts[0], '/');
            }
        }
        $files = $this->scan($this->root, $patterns);
        sort($files);
        return $files;
    }

    /**
     * Scan a directory of the plugin.
     *
     * @param string $directory
     * @param string[] $patterns of the files to leave out.
     * @return string[]
     */
    protected function scan(string $directory, array $patterns): array {
        $files = [];
        foreach (scandir($directory) as $entry) {
            $path = "$directory/$entry";
            $relative = substr($path, strlen($this->root) + 1);
            if ($entry[0] === '.' || $entry === 'node_modules' || is_link($path) || $this->ignored($relative, $patterns)) {
                continue;
            }
            if (is_dir($path)) {
                array_push($files, ...$this->scan($path, $patterns));
            } else {
                $files[] = $relative;
            }
        }
        return $files;
    }

    /**
     * Whether one of the patterns names the path. A pattern without a slash names it in any folder.
     *
     * @param string $relative
     * @param string[] $patterns
     * @return bool
     */
    protected function ignored(string $relative, array $patterns): bool {
        foreach ($patterns as $pattern) {
            $subject = str_contains($pattern, '/') ? $relative : basename($relative);
            if (fnmatch(ltrim($pattern, '/'), $subject, FNM_PATHNAME)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Write the archive.
     *
     * @param string $path of the new archive.
     */
    public function write(string $path): void {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new moodle_exception('filenotwritten', 'local_devassist');
        }
        foreach ($this->files() as $file) {
            $zip->addFile("{$this->root}/$file", $this->folder() . "/$file");
        }
        if (!$zip->close()) {
            throw new moodle_exception('filenotwritten', 'local_devassist');
        }
    }
}
