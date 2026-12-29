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
 */

define('CLI_SCRIPT', true);

require(dirname(__FILE__) . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once(__DIR__ . '/../classes/capabilities_edit.php');

[$options, $unrecognized] = cli_get_params(
    [
        'help'       => false,
        'type'       => false,
        'plugin'     => false,
        'list'       => false,
        'interactive'=> false,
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

cli_writeln('This tool will interactively build an access.php file for ' . $component . '.');
$existing = file_exists($filepath) ? file_get_contents($filepath) : '';
$roles = get_all_roles();
$roleoptions = array_map(fn($role) => $role->shortname, $roles);
$validpermissions = [
    'allow' => 'CAP_ALLOW',
    'prevent' => 'CAP_PREVENT',
    'prohibit' => 'CAP_PROHIBIT',
    'inherit' => 'CAP_INHERIT',
];
$validcontexts = [
    'system' => 'CONTEXT_SYSTEM',
    'coursecat' => 'CONTEXT_COURSECAT',
    'course' => 'CONTEXT_COURSE',
    'module' => 'CONTEXT_MODULE',
    'block' => 'CONTEXT_BLOCK',
    'user' => 'CONTEXT_USER',
];

$capabilities = [];
$i = 0;
while (true) {
    $wish = cli_input('Add a capability? (yes/no): ');
    if (!$wish || strtolower(trim($wish))[0] !== 'y') {
        break;
    }

    $i++;
    $capname = cli_input('Capability short name suffix (e.g. manage): ');
    if (!trim($capname)) {
        cli_writeln('Capability name cannot be empty.');
        $i--;
        continue;
    }
    $fullcap = $options['type'] . '/' . $options['plugin'] . ':' . trim($capname);

    $captype = cli_input('Capability type [allow/prevent/prohibit/inherit] (allow): ');
    $captype = trim($captype) ?: 'allow';
    if (!isset($validpermissions[strtolower($captype)])) {
        cli_writeln('Invalid capability type. Using allow.');
        $captype = 'allow';
    }
    $context = cli_input('Context level [system/coursecat/course/module/block/user] (system): ');
    $context = trim($context) ?: 'system';
    if (!isset($validcontexts[strtolower($context)])) {
        cli_writeln('Invalid context level. Using system.');
        $context = 'system';
    }

    $rolemap = [];
    cli_writeln('Available roles: ' . implode(', ', $roleoptions));
    $rawroles = cli_input('Enter archetypes as role=permission pairs separated by comma (e.g. manager=allow,teacher=inherit): ');
    foreach (array_filter(array_map('trim', explode(',', $rawroles))) as $pair) {
        [$role, $permission] = array_map('trim', explode('=', $pair) + ['', '']);
        if (!$role || !isset($validpermissions[strtolower($permission)])) {
            continue;
        }
        if (!in_array($role, $roleoptions, true)) {
            continue;
        }
        $rolemap[$role] = $validpermissions[strtolower($permission)];
    }

    $clone = cli_input('Clone permissions from another capability (optional): ');
    $capabilities[$fullcap] = array_filter([
        'captype' => $validpermissions[strtolower($captype)],
        'contextlevel' => $validcontexts[strtolower($context)],
        'archetypes' => $rolemap,
        'clonepermissionsfrom' => trim($clone) ?: null,
    ], fn($value) => $value !== null && $value !== []);
}

if (empty($capabilities)) {
    cli_writeln('No capabilities were added.');
    exit(0);
}

$data = new stdClass();
$data->type = $options['type'];
$data->{$options['type']} = $options['plugin'];
$data->i = count($capabilities);
$index = 1;
foreach ($capabilities as $name => $cap) {
    $shortname = substr($name, strrpos($name, ':') + 1);
    $data->{'capname' . $index} = $shortname;
    $data->{'captype' . $index} = $cap['captype'];
    $data->{'contextlevel' . $index} = str_replace('CONTEXT_', '', $cap['contextlevel']);
    foreach ($cap['archetypes'] ?? [] as $role => $permission) {
        $data->{'role' . $index . '_' . $role} = $permission;
    }
    if (!empty($cap['clonepermissionsfrom'])) {
        $data->{'clonepermissionsfrom' . $index} = $cap['clonepermissionsfrom'];
    }
    if (!empty($cap['riskbitmask'])) {
        $data->{'riskbitunmask' . $index} = $cap['riskbitmask'];
    }
    $index++;
}

$editor = new local_devassist\capabilities_edit($data);
$content = $editor->get_new_file_content();
if (file_put_contents($filepath, $content) === false) {
    cli_error('Failed to write access.php file: ' . $filepath);
}
cli_writeln('Written access.php to ' . $filepath);

function cli_writeln(string $text): void {
    fwrite(STDOUT, $text . "\n");
}

function cli_input(string $prompt): string {
    fwrite(STDOUT, $prompt);
    $input = fgets(STDIN);
    return $input === false ? '' : trim($input);
}
