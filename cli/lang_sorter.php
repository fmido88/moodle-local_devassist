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

/**
 * CLI script for sorting language strings files for a plugin component.
 *
 * @package    local_devassist
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(dirname(__FILE__) . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unrecognized] = cli_get_params(
    [
        'help'      => false,
        'type'      => false,
        'plugin'    => false,
        'lang'      => false,
        'spaces'    => false,
        'no-spaces' => false,
    ],
    [
        'h' => 'help',
        't' => 'type',
        'p' => 'plugin',
        'l' => 'lang',
        's' => 'spaces',
        'S' => 'no-spaces',
    ]
);

if ($unrecognized) {
    cli_error('Unrecognized options: ' . implode(', ', $unrecognized));
}

$help = "Usage: php local/devassist/cli/lang_sorter.php --type=<type> --plugin=<name> [options]\n\n"
      . "Sort language files for a specific plugin component.\n\n"
      . "Options:\n"
      . "  --type=<type>            Plugin type such as mod, block, local, auth.\n"
      . "  --plugin=<name>          Plugin short name.\n"
      . "  --lang=<language>        Optional language code to sort only one language directory.\n"
      . "  --spaces                 Add blank line between groups of different first letters.\n"
      . "  --no-spaces              Do not add blank lines between groups.\n"
      . "  --help, -h               Show this help.\n\n"
      . "Examples:\n"
      . "  php local/devassist/cli/lang_sorter.php --type=local --plugin=devassist\n"
      . "  php local/devassist/cli/lang_sorter.php --type=mod --plugin=quiz --lang=en\n";

if ($options['help'] || empty($options['type']) || empty($options['plugin'])) {
    cli_writeln($help);
    exit(0);
}

$component = $options['type'] . '_' . $options['plugin'];
$spaces = $options['spaces'] || !$options['no-spaces'];

$pluginman = core_plugin_manager::instance();
$info = $pluginman->get_plugin_info($component);
if ($info === null) {
    cli_error('Plugin component not found: ' . $component);
}

$dirpath = $info->rootdir . DIRECTORY_SEPARATOR . 'lang';
if (!is_dir($dirpath)) {
    cli_error('Language directory not found: ' . $dirpath);
}

if (!empty($options['lang'])) {
    $languages = [$options['lang']];
} else {
    $languages = array_filter(array_map(function ($entry) use ($dirpath) {
        if ($entry[0] === '.') {
            return null;
        }
        $path = $dirpath . DIRECTORY_SEPARATOR . $entry;
        return is_dir($path) ? $entry : null;
    }, scandir($dirpath)));
}

$sorted = [];
foreach ($languages as $lang) {
    $filepath = $dirpath . DIRECTORY_SEPARATOR . $lang . DIRECTORY_SEPARATOR . $component . '.php';
    if (!is_file($filepath)) {
        continue;
    }
    try {
        $langfile = new local_devassist\local\lang_file(file_get_contents($filepath));
    } catch (\UnexpectedValueException | \ParseError $e) {
        cli_writeln('Skipped, it cannot be sorted safely: ' . $filepath . ' (' . $e->getMessage() . ')');
        continue;
    }
    $langfile->sort();
    if (!$langfile->save($filepath, $spaces)) {
        cli_error('Failed to write sorted language file: ' . $filepath);
    }
    $sorted[] = $filepath;
}

if (empty($sorted)) {
    cli_writeln('No language files were found for ' . $component . '.');
    exit(0);
}

cli_writeln('Sorted language files:');
foreach ($sorted as $file) {
    cli_writeln('  - ' . $file);
}

exit(0);
