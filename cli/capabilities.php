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
 * CLI script to add or list capability definitions for a plugin component.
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
        'help'       => false,
        'type'       => false,
        'plugin'     => false,
        'list'       => false,
        'interactive' => false,
    ],
    [
        'h' => 'help',
        't' => 'type',
        'p' => 'plugin',
        'l' => 'list',
        'i' => 'interactive',
    ]
);

if ($unrecognized) {
    cli_error('Unrecognized options: ' . implode(', ', $unrecognized));
}

$help = "Usage: php local/devassist/cli/capabilities.php --type=<type> --plugin=<name> [options]\n\n"
      . "List or interactively create capability definitions for a plugin.\n\n"
      . "Options:\n"
      . "  --type=<type>         Plugin type such as mod, block, local.\n"
      . "  --plugin=<name>       Plugin short name.\n"
      . "  --list                Show existing db/access.php capabilities.\n"
      . "  --interactive         Interactively build and write a new access.php file.\n"
      . "  --help, -h            Show this help.\n\n"
      . "Examples:\n"
      . "  php local/devassist/cli/capabilities.php --type=local --plugin=devassist --list\n"
      . "  php local/devassist/cli/capabilities.php --type=local --plugin=devassist --interactive\n";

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

$filepath = $info->rootdir . DIRECTORY_SEPARATOR . 'db' . DIRECTORY_SEPARATOR . 'access.php';
if ($options['list']) {
    if (!file_exists($filepath)) {
        cli_writeln('No access.php file exists for ' . $component . '.');
        exit(0);
    }
    $capabilities = [];
    include($filepath);
    if (empty($capabilities) || !is_array($capabilities)) {
        cli_writeln('No capabilities found in ' . $filepath . '.');
        exit(0);
    }
    cli_writeln('Capabilities in ' . $filepath . ':');
    foreach ($capabilities as $name => $cap) {
        cli_writeln('  - ' . $name);
        foreach ($cap as $key => $value) {
            if (is_array($value)) {
                cli_writeln('      ' . $key . ':');
                foreach ($value as $role => $permission) {
                    cli_writeln('          ' . $role . ' => ' . $permission);
                }
            } else {
                cli_writeln('      ' . $key . ' => ' . $value);
            }
        }
    }
    exit(0);
}

if (!$options['interactive']) {
    cli_writeln($help);
    exit(0);
}

cli_writeln('This tool adds capabilities to ' . $filepath . '.');
$editor = local_devassist\capabilities_edit::for_component($component);
$rows = $editor->rows();
$archetypes = array_keys(get_role_archetypes());
$permissions = ['allow' => CAP_ALLOW, 'prevent' => CAP_PREVENT, 'prohibit' => CAP_PROHIBIT];
$levels = [
    'system' => CONTEXT_SYSTEM, 'coursecat' => CONTEXT_COURSECAT, 'course' => CONTEXT_COURSE,
    'module' => CONTEXT_MODULE, 'block' => CONTEXT_BLOCK, 'user' => CONTEXT_USER,
];

$added = 0;
while (strtolower(substr(trim(cli_input('Add a capability? (yes/no): ')), 0, 1)) === 'y') {
    $row = ['name' => trim(cli_input('Capability short name (e.g. manage): '))];
    $row['captype'] = trim(cli_input('Capability type [read/write] (read): ')) ?: 'read';
    $context = trim(cli_input('Context level [' . implode('/', array_keys($levels)) . '] (system): ')) ?: 'system';
    $row['contextlevel'] = $levels[strtolower($context)] ?? CONTEXT_SYSTEM;
    cli_writeln('Archetypes: ' . implode(', ', $archetypes));
    $pairs = cli_input('Permissions as archetype=permission separated by commas (e.g. manager=allow): ');
    foreach (array_filter(array_map('trim', explode(',', $pairs))) as $pair) {
        [$archetype, $permission] = array_map('trim', explode('=', $pair) + ['', '']);
        if (in_array($archetype, $archetypes, true) && isset($permissions[strtolower($permission)])) {
            $row['archetypes'][$archetype] = $permissions[strtolower($permission)];
        } else {
            cli_writeln('Ignored: ' . $pair);
        }
    }
    $row['clonefrom'] = trim(cli_input('Clone permissions from another capability (optional): '));

    try {
        $editor->capabilities(array_merge($rows, [$row]));
    } catch (UnexpectedValueException $e) {
        cli_writeln($e->getMessage());
        continue;
    }
    $rows[] = $row;
    $added++;
}

if (!$added) {
    cli_writeln('No capabilities were added.');
    exit(0);
}

if (!$editor->save($rows)) {
    cli_error('Failed to write ' . $filepath);
}
cli_writeln('Saved ' . $added . ' capability(ies) to ' . $filepath);
exit(0);
