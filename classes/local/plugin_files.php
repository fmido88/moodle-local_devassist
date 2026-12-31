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

use core_component;
use core_plugin_manager;
use moodle_exception;

/**
 * The files of one additional plugin which may be edited, with earlier copies of what was saved.
 *
 * @package    local_devassist
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plugin_files {
    /** @var string[] extensions of the text files which may be edited. */
    public const EXTENSIONS = ['php', 'js', 'mustache', 'html', 'xml', 'svg', 'json', 'css', 'scss', 'less',
        'feature', 'md', 'txt', 'yml', 'yaml'];

    /** @var int bigger files are left alone. */
    public const MAX_SIZE = 1048576;

    /** @var string directory of the plugin. */
    protected string $root;

    /** @var string directory of the earlier copies. */
    protected string $history;

    /** @var string[]|null the editable files, once listed. */
    protected ?array $list = null;

    /**
     * Construct.
     *
     * @param string $component an additional plugin.
     * @param string|null $root its directory, found from the component by default.
     * @param string|null $history where the earlier copies are kept.
     */
    public function __construct(string $component, ?string $root = null, ?string $history = null) {
        global $CFG;
        if ($component !== clean_param($component, PARAM_COMPONENT)) {
            throw new moodle_exception('unknownplugin', 'local_devassist');
        }
        if ($root === null) {
            $info = core_plugin_manager::instance()->get_plugin_info($component);
            if (!$info || $info->is_standard()) {
                throw new moodle_exception('unknownplugin', 'local_devassist');
            }
            $root = core_component::get_component_directory($component);
        }
        $real = $root ? realpath($root) : false;
        if ($real === false) {
            throw new moodle_exception('unknownplugin', 'local_devassist');
        }
        $this->root = str_replace('\\', '/', $real);
        $this->history = ($history ?? "{$CFG->dataroot}/local_devassist_history") . "/$component";
    }

    /**
     * The editable files, relative to the plugin with forward slashes.
     *
     * @return string[]
     */
    public function files(): array {
        if ($this->list === null) {
            $xml = is_file("{$this->root}/thirdpartylibs.xml") ? simplexml_load_file("{$this->root}/thirdpartylibs.xml") : false;
            $skip = ['amd/build', 'yui/build'];
            foreach ($xml ? $xml->xpath('/libraries/library/location') : [] as $location) {
                $skip[] = trim((string)$location, '/ ');
            }
            $this->list = $this->scan($this->root, $skip);
            sort($this->list);
        }
        return $this->list;
    }

    /**
     * Scan a directory of the plugin.
     *
     * @param string $directory
     * @param string[] $skip relative paths to leave out.
     * @return string[]
     */
    protected function scan(string $directory, array $skip): array {
        $files = [];
        foreach (scandir($directory) as $entry) {
            $path = "$directory/$entry";
            $relative = substr($path, strlen($this->root) + 1);
            if ($entry[0] === '.' || in_array($entry, ['node_modules', 'vendor']) || in_array($relative, $skip) || is_link($path)) {
                continue;
            }
            if (is_dir($path)) {
                array_push($files, ...$this->scan($path, $skip));
            } else if (
                in_array(strtolower(pathinfo($entry, PATHINFO_EXTENSION)), self::EXTENSIONS)
                    && filesize($path) <= self::MAX_SIZE
            ) {
                $files[] = $relative;
            }
        }
        return $files;
    }

    /**
     * Full path of an editable file.
     *
     * @param string $file relative path, one of files().
     * @return string
     */
    public function path(string $file): string {
        if (!in_array($file, $this->files(), true)) {
            throw new moodle_exception('filenoteditable', 'local_devassist');
        }
        $real = str_replace('\\', '/', (string)realpath("{$this->root}/$file"));
        if (!str_starts_with($real, $this->root . '/')) {
            throw new moodle_exception('filenoteditable', 'local_devassist');
        }
        return $real;
    }

    /**
     * Whether an editable file of this name is in the plugin.
     *
     * @param string $file
     * @return bool
     */
    public function exists(string $file): bool {
        return in_array($file, $this->files(), true);
    }

    /**
     * Write a new php file of the plugin. Only the places where Moodle looks for code are accepted,
     * and a file which is already there is never replaced.
     *
     * @param string $file relative path.
     * @param string $content
     */
    public function create(string $file, string $content): void {
        $allowed = '#^(lib\.php|db/[a-z]+\.php|lang/en/[a-z0-9_]+\.php|classes(/[a-z][a-z0-9_]*)+\.php)$#';
        $path = "{$this->root}/$file";
        if (!preg_match($allowed, $file) || file_exists($path) || is_link($path)) {
            throw new moodle_exception('filenoteditable', 'local_devassist');
        }
        if (($error = self::syntax_error($file, $content)) !== null) {
            throw new moodle_exception('syntaxerror', 'local_devassist', '', $error);
        }

        // The nearest directory which is already there must be inside the plugin.
        $parent = dirname($path);
        while (!file_exists($parent)) {
            $parent = dirname($parent);
        }
        $real = str_replace('\\', '/', (string)realpath($parent));
        if ($real !== $this->root && !str_starts_with($real, $this->root . '/')) {
            throw new moodle_exception('filenoteditable', 'local_devassist');
        }
        check_dir_exists(dirname($path));

        $handle = @fopen($path, 'x');
        if (!$handle || fwrite($handle, $content) !== strlen($content)) {
            throw new moodle_exception('filenotwritten', 'local_devassist');
        }
        fclose($handle);
        $this->list = null;
    }

    /**
     * Content of an editable file.
     *
     * @param string $file
     * @return string
     */
    public function read(string $file): string {
        $content = file_get_contents($this->path($file));
        if ($content === false || !mb_check_encoding($content, 'UTF-8')) {
            throw new moodle_exception('filenoteditable', 'local_devassist');
        }
        return $content;
    }

    /**
     * Give new content the line ends of the file it replaces, as browsers always send CRLF.
     *
     * @param string $file
     * @param string $content
     * @return string
     */
    public function match_line_ends(string $file, string $content): string {
        $content = str_replace(["\r\n", "\r"], "\n", $content);
        return str_contains($this->read($file), "\r\n") ? str_replace("\n", "\r\n", $content) : $content;
    }

    /**
     * Look for a syntax error. This does not find every error php would report when it runs the file.
     *
     * @param string $file
     * @param string $content
     * @return string|null the error, null if none was found.
     */
    public static function syntax_error(string $file, string $content): ?string {
        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if ($extension === 'php') {
            try {
                token_get_all($content, TOKEN_PARSE);
            } catch (\ParseError $e) {
                return $e->getMessage() . ' (' . $e->getLine() . ')';
            }
        } else if ($extension === 'xml' || $extension === 'svg') {
            $before = libxml_use_internal_errors(true);
            libxml_clear_errors();
            $good = simplexml_load_string($content) !== false;
            $error = libxml_get_last_error();
            libxml_clear_errors();
            libxml_use_internal_errors($before);
            if (!$good) {
                return $error ? trim($error->message) . " ({$error->line})" : 'XML';
            }
        } else if ($extension === 'json') {
            json_decode($content);
            if (json_last_error() !== JSON_ERROR_NONE) {
                return json_last_error_msg();
            }
        }
        return null;
    }

    /**
     * Replace a file, keeping a copy of the old content.
     *
     * @param string $file
     * @param string $content
     * @param string $opened sha1 of the content the change was made on.
     */
    public function save(string $file, string $content, string $opened): void {
        $path = $this->path($file);
        $old = $this->read($file);
        if (sha1($old) !== $opened) {
            throw new moodle_exception('filechanged', 'local_devassist');
        }
        $content = $this->match_line_ends($file, $content);
        if (($error = self::syntax_error($file, $content)) !== null) {
            throw new moodle_exception('syntaxerror', 'local_devassist', '', $error);
        }
        if ($content === $old) {
            return;
        }

        $directory = "{$this->history}/$file.d";
        check_dir_exists($directory);
        $copy = $directory . '/' . time() . '-' . bin2hex(random_bytes(3));
        if (file_put_contents($copy, $old) !== strlen($old)) {
            throw new moodle_exception('filenotwritten', 'local_devassist');
        }

        $temp = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
        $mode = fileperms($path) & 0777;
        if (@file_put_contents($temp, $content) !== strlen($content) || !@chmod($temp, $mode) || !@rename($temp, $path)) {
            @unlink($temp);
            throw new moodle_exception('filenotwritten', 'local_devassist');
        }
        clearstatcache(true, $path);
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($path, true);
        }
    }

    /**
     * Earlier copies of a file, newest first.
     *
     * @param string $file
     * @return int[] time of the copy by its id.
     */
    public function copies(string $file): array {
        $this->path($file);
        $copies = [];
        foreach (glob("{$this->history}/$file.d/*") ?: [] as $copy) {
            $copies[basename($copy)] = (int)basename($copy);
        }
        arsort($copies);
        return $copies;
    }

    /**
     * Content of an earlier copy.
     *
     * @param string $file
     * @param string $id one of the keys of copies().
     * @return string
     */
    public function read_copy(string $file, string $id): string {
        if (!array_key_exists($id, $this->copies($file))) {
            throw new moodle_exception('filenoteditable', 'local_devassist');
        }
        return file_get_contents("{$this->history}/$file.d/$id");
    }
}
