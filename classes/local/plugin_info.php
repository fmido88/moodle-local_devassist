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

/**
 * What one plugin adds to the site, read from the installed site. Nothing is changed.
 *
 * @package    local_devassist
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plugin_info {
    /** @var int how much of the end of the error log is read. */
    protected const LOG_BYTES = 524288;

    /**
     * Construct.
     *
     * @param string $component an installed plugin.
     * @param string $root its directory.
     */
    public function __construct(
        /** @var string component */
        protected string $component,
        /** @var string directory of the plugin */
        protected string $root,
    ) {
    }

    /**
     * Version and dependencies.
     *
     * @return array value by string identifier.
     */
    public function about(): array {
        $info = core_plugin_manager::instance()->get_plugin_info($this->component);
        if (!$info) {
            return [];
        }
        $dependencies = [];
        foreach ($info->dependencies ?? [] as $component => $version) {
            $dependencies[] = "$component ($version)";
        }
        return [
            'about_path' => $this->root,
            'about_release' => (string)($info->release ?? ''),
            'about_versiondisk' => (string)$info->versiondisk,
            'about_versiondb' => (string)$info->versiondb,
            'about_dependencies' => implode(', ', $dependencies),
        ];
    }

    /**
     * Tables of install.xml.
     *
     * @return array[] name, number of fields and number of records, the last is null for a table not in the database.
     */
    public function tables(): array {
        global $DB, $CFG;
        require_once($CFG->libdir . '/ddllib.php');
        $file = new \xmldb_file("{$this->root}/db/install.xml");
        if (!$file->fileExists() || !$file->loadXMLStructure()) {
            return [];
        }
        $rows = [];
        foreach ($file->getStructure()->getTables() as $table) {
            $name = $table->getName();
            $records = $DB->get_manager()->table_exists($name) ? $DB->count_records($name) : null;
            $rows[] = [$name, count($table->getFields()), $records];
        }
        return $rows;
    }

    /**
     * Installed capabilities.
     *
     * @return string[]
     */
    public function capabilities(): array {
        global $DB;
        $records = $DB->get_records('capabilities', ['component' => $this->component], 'name', 'id, name');
        return array_values(array_column($records, 'name'));
    }

    /**
     * Installed scheduled tasks.
     *
     * @return string[]
     */
    public function tasks(): array {
        global $DB;
        $records = $DB->get_records('task_scheduled', ['component' => $this->component], 'classname', 'id, classname');
        return array_values(array_column($records, 'classname'));
    }

    /**
     * Installed web service functions.
     *
     * @return string[]
     */
    public function functions(): array {
        global $DB;
        $records = $DB->get_records('external_functions', ['component' => $this->component], 'name', 'id, name');
        return array_values(array_column($records, 'name'));
    }

    /**
     * Events the plugin defines.
     *
     * @return string[]
     */
    public function events(): array {
        return array_values(array_filter(
            scaffold::class_names($this->component, 'event'),
            fn($class) => str_starts_with($class, "{$this->component}\\")
        ));
    }

    /**
     * Hooks the plugin defines.
     *
     * @return string[]
     */
    public function hooks(): array {
        return array_values(array_filter(
            scaffold::class_names($this->component, 'hook'),
            fn($class) => str_starts_with($class, "{$this->component}\\")
        ));
    }

    /**
     * Callbacks the plugin registers for hooks.
     *
     * @return string[]
     */
    public function callbacks(): array {
        $found = [];
        foreach (\core\di::get(\core\hook\manager::class)->get_all_callbacks() as $hook => $callbacks) {
            foreach ($callbacks as $callback) {
                if (($callback['component'] ?? '') === $this->component) {
                    $name = is_string($callback['callback']) ? $callback['callback'] : implode('::', $callback['callback']);
                    $found[] = "$hook => $name";
                }
            }
        }
        sort($found);
        return $found;
    }

    /**
     * Number of English strings.
     *
     * @return int
     */
    public function strings(): int {
        return count(get_string_manager()->load_component_strings($this->component, 'en'));
    }

    /**
     * The latest lines of the php error log which name the plugin.
     *
     * @param string|null $log the log file, the one of php by default.
     * @param int $limit
     * @return string[]|null null if there is no log file which can be read.
     */
    public function errors(?string $log = null, int $limit = 30): ?array {
        $log = $log ?? (string)ini_get('error_log');
        if ($log === '' || !is_file($log) || !is_readable($log)) {
            return null;
        }
        $handle = fopen($log, 'rb');
        fseek($handle, -min(filesize($log), self::LOG_BYTES), SEEK_END);
        $tail = (string)stream_get_contents($handle);
        fclose($handle);

        $root = str_replace('\\', '/', $this->root);
        $names = [$root . '/', $this->component];
        $lines = array_filter(preg_split('/\r?\n/', $tail), function ($line) use ($names) {
            $line = str_replace('\\', '/', $line);
            return str_contains($line, $names[0]) || preg_match('/\b' . preg_quote($names[1], '/') . '(?![a-z0-9])/', $line);
        });
        return array_slice(array_values($lines), -$limit);
    }
}
