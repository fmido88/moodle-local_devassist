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

/**
 * The checks of a plugin which need the installed site.
 *
 * @package    local_devassist
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class site_check {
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
     * Run every check.
     *
     * @return array[] each item is [string identifier, detail].
     */
    public function run(): array {
        return array_merge($this->database(), $this->capability_strings());
    }

    /**
     * Differences between the tables of the database and db/install.xml.
     *
     * @return array[]
     */
    public function database(): array {
        global $DB, $CFG;
        require_once($CFG->libdir . '/ddllib.php');
        $file = new \xmldb_file("{$this->root}/db/install.xml");
        if (!$file->fileExists()) {
            return [];
        }
        if (!$file->loadXMLStructure()) {
            return [['check_database', 'db/install.xml cannot be read']];
        }
        $problems = [];
        $errors = $DB->get_manager()->check_database_schema($file->getStructure(), ['extratables' => false]);
        foreach ($errors as $table => $messages) {
            foreach ($messages as $message) {
                $problems[] = ['check_database', "$table: $message"];
            }
        }
        return $problems;
    }

    /**
     * Installed capabilities without a name string.
     *
     * @return array[]
     */
    public function capability_strings(): array {
        $problems = [];
        $manager = get_string_manager();
        foreach ((new plugin_info($this->component, $this->root))->capabilities() as $capability) {
            $identifier = substr($capability, strpos($capability, '/') + 1);
            if (!$manager->string_exists($identifier, $this->component)) {
                $problems[] = ['check_capstring', $capability];
            }
        }
        return $problems;
    }
}
