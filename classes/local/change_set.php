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

/**
 * Changes to several files of one plugin: shown first, then written only if the files are still the same.
 *
 * @package    local_devassist
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class change_set {
    /** @var string[] new content by file, in the order of writing. */
    protected array $new = [];

    /**
     * Construct.
     *
     * @param plugin_files $files of the plugin.
     */
    public function __construct(
        /** @var plugin_files files */
        protected plugin_files $files,
    ) {
    }

    /**
     * The files of the plugin.
     *
     * @return plugin_files
     */
    public function files(): plugin_files {
        return $this->files;
    }

    /**
     * Content of a file as it would be after the changes so far, with unix line ends.
     *
     * @param string $file
     * @return string|null null if the file does not exist.
     */
    public function get(string $file): ?string {
        $content = $this->new[$file] ?? ($this->files->exists($file) ? $this->files->read($file) : null);
        return $content === null ? null : str_replace("\r\n", "\n", $content);
    }

    /**
     * Plan the new content of a file.
     *
     * @param string $file
     * @param string $content
     */
    public function put(string $file, string $content): void {
        $content = str_replace(["\r\n", "\r"], "\n", $content);
        if ($this->files->exists($file)) {
            $content = $this->files->match_line_ends($file, $content);
            if ($content === $this->files->read($file)) {
                unset($this->new[$file]);
                return;
            }
        }
        $this->new[$file] = $content;
    }

    /**
     * Whether nothing would be written.
     *
     * @return bool
     */
    public function is_empty(): bool {
        return !$this->new;
    }

    /**
     * The files which would be written.
     *
     * @return string[]
     */
    public function changed(): array {
        return array_keys($this->new);
    }

    /**
     * Identifies the content the changes were made on.
     *
     * @return string
     */
    public function fingerprint(): string {
        $old = [];
        foreach ($this->changed() as $file) {
            $old[$file] = $this->files->exists($file) ? sha1($this->files->read($file)) : '';
        }
        return sha1(json_encode($old));
    }

    /**
     * The first syntax error of the new contents.
     *
     * @return string|null
     */
    public function syntax_error(): ?string {
        foreach ($this->new as $file => $content) {
            if (($error = plugin_files::syntax_error($file, $content)) !== null) {
                return "$file: $error";
            }
        }
        return null;
    }

    /**
     * Show the differences.
     *
     * @return string html
     */
    public function render(): string {
        $output = '';
        foreach ($this->new as $file => $content) {
            $old = $this->files->exists($file) ? $this->files->read($file) : '';
            $output .= \html_writer::tag('h5', s($file)) . line_diff::render($old, $content);
        }
        return $output;
    }

    /**
     * Write the files. Nothing is written if one of them changed since the fingerprint was taken or has a syntax error.
     *
     * @param string $fingerprint
     */
    public function apply(string $fingerprint): void {
        if (!hash_equals($this->fingerprint(), $fingerprint)) {
            throw new moodle_exception('filechanged', 'local_devassist');
        }
        if (($error = $this->syntax_error()) !== null) {
            throw new moodle_exception('syntaxerror', 'local_devassist', '', $error);
        }
        foreach ($this->new as $file => $content) {
            if ($this->files->exists($file)) {
                $this->files->save($file, $content, sha1($this->files->read($file)));
            } else {
                $this->files->create($file, $content);
            }
        }
        $this->new = [];
    }
}
