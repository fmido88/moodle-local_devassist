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
    $content = file_get_contents($filepath);
    if ($content === false) {
        cli_error('Failed to read file: ' . $filepath);
    }

    $position = strpos($content, '$string');
    if ($position === false) {
        cli_error('No $string array found in: ' . $filepath);
    }

    $header = substr($content, 0, $position);
    $header = str_replace(["\r\n", "\r"], "\n", $header);
    $string = [];
    include($filepath);

    if (!is_array($string)) {
        cli_error('Invalid language file content: ' . $filepath);
    }

    ksort($string, SORT_STRING);
    $result = '';
    $previous = '';
    foreach ($string as $key => $value) {
        if ($spaces) {
            $first = strtolower($key[0] ?? '');
            if ($previous !== '' && $first !== $previous) {
                $result .= "\n";
            }
            $previous = $first;
        }
        $escaped = str_replace("'", "\\'", $value);
        $result .= "\$string['{$key}'] = '{$escaped}';\n";
    }

    $result = $header . "\n" . $result;
    if (file_put_contents($filepath, $result) === false) {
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

function cli_writeln(string $text): void {
    fwrite(STDOUT, $text . "\n");
}
