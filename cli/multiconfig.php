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
 * CLI helper to manage multi-site Moodle config files.
 *
 * @package    local_devassist
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

// The domain has to be read before config.php picks the site.
// phpcs:ignore moodle.Files.MoodleInternal.MoodleInternalGlobalState
foreach ($_SERVER['argv'] ?? [] as $arg) {
    if (strpos($arg, '--domain=') === 0) {
        putenv('MOODLE_DOMAIN=' . substr($arg, 9));
        break;
    }
}

require(dirname(__FILE__) . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once(__DIR__ . '/../configslib.php');

[$options, $unrecognized] = cli_get_params(
    [
        'help'    => false,
        'list'    => false,
        'new'     => false,
        'delete'  => false,
        'backup'  => false,
        'build'   => false,
        'domain'  => false,
        'dbname'  => false,
        'dataroot' => false,
    ],
    [
        'h' => 'help',
        'l' => 'list',
        'n' => 'new',
        'd' => 'delete',
        'b' => 'backup',
        'B' => 'build',
        'D' => 'domain',
    ]
);

if ($unrecognized) {
    cli_error('Unrecognized options: ' . implode(', ', $unrecognized));
}

$help = "Usage: php local/devassist/cli/multiconfig.php [options]\n\n"
    . "Available actions:\n"
    . "  --list               List managed site config files and the active configuration mode.\n"
    . "  --new=<site>         Create a new site config from the current one. Needs --dbname and --dataroot.\n"
    . "  --dbname=<name>      Database of the new site, create it yourself.\n"
    . "  --dataroot=<path>    Data folder of the new site, create it yourself.\n"
    . "  --delete=<site>      Delete a managed site-specific config file.\n"
    . "  --backup             Backup the current config.php to the next config-backupNNN.php.\n"
    . "  --build              Rewrite config.php as the multi-site loader.\n\n"
    . "Optional settings:\n"
    . "  --domain=<site>      Use this site name for CLI environment when the current config is multi-site.\n"
    . "  --help, -h           Show this help message.\n\n"
    . "Examples:\n"
    . "  php local/devassist/cli/multiconfig.php --list\n"
    . "  php local/devassist/cli/multiconfig.php --new=https://example.local/moodle --dbname=moodle_b"
        . " --dataroot=/var/moodledata_b\n"
    . "  php local/devassist/cli/multiconfig.php --delete=example.local/moodle\n"
    . "  php local/devassist/cli/multiconfig.php --build\n"
    . "  php local/devassist/cli/multiconfig.php --backup\n";

$actions = array_filter([
    'list' => $options['list'],
    'new' => $options['new'],
    'delete' => $options['delete'],
    'backup' => $options['backup'],
    'build' => $options['build'],
]);

if ($options['help'] || empty($actions)) {
    cli_writeln($help);
    exit(0);
}

if (count($actions) > 1) {
    cli_error('Please specify only one action at a time.');
}

$cfgdir = local_devassist_get_config_dirroot();
$currentconfig = local_devassist_get_current_config_file_path();
$currentstatus = local_devassist_is_dynamic_config() ? 'dynamic' : 'single';

if ($options['list']) {
    cli_writeln('Moodle config root: ' . $cfgdir);
    cli_writeln('Current config mode: ' . ($currentstatus === 'dynamic' ?
        'dynamic multi-site loader' :
        'single installation config'));
    cli_writeln('Active config source: ' . ($currentconfig ?: 'none'));
    cli_writeln('Managed sites:');
    $configs = local_devassist_list_configs();
    if (empty($configs)) {
        cli_writeln('  - no site-specific config files found');
        exit(0);
    }
    foreach ($configs as $site => $path) {
        cli_writeln('  - ' . local_devassist_denormalize_site_name($site) . ' -> ' . $path);
    }
    exit(0);
}

if ($options['backup']) {
    if (!local_devassist_config_exists()) {
        cli_error('Cannot backup because config.php does not exist.');
    }
    $backup = local_devassist_backup_current_config();
    if ($backup) {
        cli_writeln('Backed up config.php to ' . $backup);
        exit(0);
    }
    cli_error('Failed to backup config.php');
}

if ($options['build']) {
    if (!local_devassist_config_exists()) {
        cli_error('Cannot build multi-site loader because config.php does not exist.');
    }
    if (local_devassist_put_dynamic_config()) {
        cli_writeln('config.php has been rewritten as the dynamic multi-site loader.');
        exit(0);
    }
    cli_error('Failed to build dynamic config.php.');
}

if ($options['new']) {
    $site = $options['new'];
    if (local_devassist_create_site_config($site, (string)$options['dbname'], (string)$options['dataroot'])) {
        if (!local_devassist_is_dynamic_config()) {
            if (!local_devassist_put_dynamic_config()) {
                cli_error('Failed to convert config.php into the dynamic multi-site loader.');
            }
        }
        cli_writeln('Created new site config for ' . $site . '.');
        exit(0);
    }
    cli_error('Unable to create site config for ' . $site . '. It may already exist or the current config cannot be read.');
}

if ($options['delete']) {
    $site = $options['delete'];
    if (local_devassist_delete_site_config($site)) {
        cli_writeln('Deleted site config for ' . $site . '.');
        exit(0);
    }
    cli_error('Unable to delete site config for ' . $site . '. It may not exist.');
}

cli_error('Unsupported action. Use --help for details.');
