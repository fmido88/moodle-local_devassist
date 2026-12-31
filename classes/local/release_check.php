<?php
// This file is part of Moodle - https://moodle.org/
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

namespace local_devassist\local;

/**
 * Looks for what is often forgotten before releasing a plugin.
 *
 * @package    local_devassist
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class release_check {
    /** @var array[] problems found, each with the string identifier and its detail. */
    protected array $problems = [];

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
     * Run every check.
     *
     * @return array[] each item is [string identifier, detail].
     */
    public function run(): array {
        $this->problems = [];
        $this->check_version();
        if (!is_file("{$this->root}/classes/privacy/provider.php")) {
            $this->add('check_privacy');
        }
        $thirdparty = $this->thirdparty();
        foreach ($thirdparty as $location) {
            if (!file_exists("{$this->root}/$location")) {
                $this->add('check_thirdparty', $location);
            }
        }
        foreach ($this->files($this->root, $thirdparty) as $file) {
            $this->check_file($file);
        }
        return $this->problems;
    }

    /**
     * Remember a problem.
     *
     * @param string $identifier
     * @param string $detail
     */
    protected function add(string $identifier, string $detail = ''): void {
        $this->problems[] = [$identifier, $detail];
    }

    /**
     * Check version.php without running it.
     */
    protected function check_version(): void {
        $file = "{$this->root}/version.php";
        $code = is_file($file) ? php_strip_whitespace($file) : '';
        foreach (['component', 'version', 'requires', 'supported', 'maturity', 'release'] as $property) {
            if (!preg_match('/\$plugin->' . $property . '\s*=/', $code)) {
                $this->add('check_version', $property);
            }
        }
        if (preg_match('/\$plugin->component\s*=\s*[\'"]([^\'"]+)/', $code, $match) && $match[1] !== $this->component) {
            $this->add('check_component', $match[1]);
        }
    }

    /**
     * Get the third party locations of the plugin.
     *
     * @return string[]
     */
    protected function thirdparty(): array {
        $file = "{$this->root}/thirdpartylibs.xml";
        $xml = is_file($file) ? simplexml_load_file($file) : false;
        $locations = [];
        foreach ($xml ? $xml->xpath('/libraries/library/location') : [] as $location) {
            $locations[] = trim((string)$location, '/ ');
        }
        return $locations;
    }

    /**
     * Get the files of the plugin, without third party, installed and built ones.
     *
     * @param string $directory
     * @param string[] $thirdparty
     * @return string[] paths relative to the plugin.
     */
    protected function files(string $directory, array $thirdparty): array {
        $files = [];
        foreach (scandir($directory) as $entry) {
            $path = "$directory/$entry";
            $relative = substr($path, strlen($this->root) + 1);
            if (
                in_array($entry, ['.', '..', '.git', 'node_modules', 'vendor', 'tests']) || $relative === 'amd/build'
                    || in_array($relative, $thirdparty)
            ) {
                continue;
            }
            if (is_dir($path)) {
                array_push($files, ...$this->files($path, $thirdparty));
            } else {
                $files[] = $relative;
            }
        }
        return $files;
    }

    /**
     * Check one file for leftovers and missing builds.
     *
     * @param string $file path relative to the plugin.
     */
    protected function check_file(string $file): void {
        if (str_starts_with($file, 'amd/src/') && str_ends_with($file, '.js')) {
            $build = 'amd/build/' . substr($file, 8, -3) . '.min.js';
            if (!is_file("{$this->root}/$build")) {
                $this->add('check_build', $file);
            }
            if (preg_match('/\bconsole\.log\(|\bdebugger\b/', file_get_contents("{$this->root}/$file"))) {
                $this->add('check_debug', $file);
            }
            return;
        }
        if (!str_ends_with($file, '.php')) {
            return;
        }
        $tokens = array_values(array_filter(
            token_get_all(file_get_contents("{$this->root}/$file")),
            fn($token) => !is_array($token) || !in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])
        ));
        foreach ($tokens as $i => $token) {
            if (
                is_array($token) && in_array(strtolower(ltrim($token[1], '\\')), ['var_dump', 'print_object', 'error_log'])
                    && ($tokens[$i + 1] ?? '') === '('
                    && !(is_array($tokens[$i - 1] ?? null) && in_array($tokens[$i - 1][0], [T_FUNCTION, T_OBJECT_OPERATOR]))
            ) {
                $this->add('check_debug', "$file:{$token[2]}");
            }
        }
    }
}
