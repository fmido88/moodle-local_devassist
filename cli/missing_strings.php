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
 * CLI script to find and interactively add missing language strings.
 *
 * @package    local_devassist
 */

define('CLI_SCRIPT', true);

require(dirname(__FILE__) . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once(__DIR__ . '/../classes/missing_strings.php');
require_once(__DIR__ . '/../classes/common.php');

[$options, $unrecognized] = cli_get_params(
    [
        'help'      => false,
        'type'      => false,
        'plugin'    => false,
        'lang'      => 'en',
        'yes'       => false,
    ],
    [
        'h' => 'help',
        't' => 'type',
        'p' => 'plugin',
        'l' => 'lang',
        'y' => 'yes',
    ]
);

if ($unrecognized) {
    cli_error('Unrecognized options: ' . implode(', ', $unrecognized));
}

$help = "Usage: php local/devassist/cli/missing_strings.php --type=<type> --plugin=<name> [options]\n\n"
      . "Search for missing language strings in a plugin and offer interactive entry for translations.\n\n"
      . "Options:\n"
      . "  --type=<type>        Plugin type such as mod, block, local, auth.\n"
      . "  --plugin=<name>      Plugin short name.\n"
      . "  --lang=<language>    Language code to add missing strings into (default en).\n"
      . "  --yes                Skip prompts and add empty placeholders automatically.\n"
      . "  --help, -h           Show this help.\n\n"
      . "Examples:\n"
      . "  php local/devassist/cli/missing_strings.php --type=local --plugin=devassist --lang=en\n"
      . "  php local/devassist/cli/missing_strings.php --type=mod --plugin=quiz --lang=de\n";

if ($options['help'] || empty($options['type']) || empty($options['plugin'])) {
    cli_writeln($help);
    exit(0);
}

$component = $options['type'] . '_' . $options['plugin'];

$pluginman = core_plugin_manager::instance();
$info = $pluginman->get_plugin_info($component);
if ($info === null) {
    cli_error('Plugin component not found: ' . $component);
}

$language = $options['lang'];
$searcher = new local_devassist\missing_strings($component, $language);
$strings = $searcher->get_missing_strings();

if (empty($strings)) {
    cli_writeln('No missing strings found for ' . $component . ' in ' . $language . '.');
    exit(0);
}

$targetfile = $info->rootdir . DIRECTORY_SEPARATOR . 'lang' . DIRECTORY_SEPARATOR . $language . DIRECTORY_SEPARATOR . $component . '.php';
$existing = '';
if (file_exists($targetfile)) {
    $existing = file_get_contents($targetfile);
}

$content = $existing ?: "<?php\n" . "\n" . local_devassist\common::get_standard_moodle_boilerplate() . local_devassist\common::get_default_file_doc_block($component) . local_devassist\common::get_moodle_internal_check();
$content = str_replace(["\r\n", "\r"], "\n", $content);
$content = rtrim($content, "\n") . "\n\n";

$added = 0;
foreach ($strings as $string) {
    list($identifier, $componentname) = explode('///', $string, 2);
    if ($componentname !== $component) {
        cli_writeln("Skipping entry from component {$componentname}: {$identifier}");
        continue;
    }

    $prompt = "Enter translation for '{$identifier}' ({$language}) [press Enter to skip]: ";
    if ($options['yes']) {
        $value = '[TODO] ' . $identifier;
    } else {
        cli_writeln('Missing string: ' . $identifier);
        if ($language !== 'en') {
            $english = get_string_manager(true)->get_string($identifier, $component);
            cli_writeln('English source: ' . ($english ?: '[missing]'));
        }
        $value = cli_input($prompt);
    }

    if ($value === null) {
        $value = '';
    }
    if (trim($value) === '') {
        cli_writeln('Skipped ' . $identifier);
        continue;
    }

    $value = str_replace("'", "\\'", $value);
    $content .= "\$string['{$identifier}'] = '{$value}';\n";
    $added++;
}

if ($added === 0) {
    cli_writeln('No strings were added.');
    exit(0);
}

if (!is_dir(dirname($targetfile)) && !mkdir(dirname($targetfile), 0755, true)) {
    cli_error('Unable to create language directory: ' . dirname($targetfile));
}

if (file_put_contents($targetfile, $content) === false) {
    cli_error('Failed to write language file: ' . $targetfile);
}

cli_writeln('Added ' . $added . ' missing string(s) to ' . $targetfile);
exit(0);

function cli_writeln(string $text): void {
    fwrite(STDOUT, $text . "\n");
}

function cli_input(string $prompt): ?string {
    fwrite(STDOUT, $prompt);
    return fgets(STDIN);
}
