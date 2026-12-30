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

/**
 * Plugin administration pages are defined here.
 *
 * @package     local_devassist
 * @category    admin
 * @copyright   2024 MohammadFarouk <phun.for.physics@gmail.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    // Adding new admin category.
    $ADMIN->add('development', new admin_category(
        'local_devassist_pages',
        get_string('devtools', 'local_devassist'),
        false
    ));

    // Two links only, each opens a page with all its tools.
    $hubs = ['backuptools' => 'backuptools.php', 'developing' => 'developing.php'];
    foreach ($hubs as $name => $page) {
        $ADMIN->add('local_devassist_pages', new admin_externalpage(
            "local_devassist_$name",
            get_string($name, 'local_devassist'),
            new moodle_url("/local/devassist/$page")
        ));
    }

    // Pages which are reached from the two above, they stay out of the menu.
    $pages = [
        'backups' => ['backups', 'backup.php'],
        'restore' => ['restore', 'restore.php'],
        'plugin' => ['plugin_page', 'plugin.php'],
        'release_check' => ['release_check', 'release_check.php'],
    ];
    foreach ($pages as $name => [$identifier, $page]) {
        $ADMIN->add('local_devassist_pages', new admin_externalpage(
            "local_devassist_$name",
            get_string($identifier, 'local_devassist'),
            new moodle_url("/local/devassist/$page"),
            'moodle/site:config',
            true
        ));
    }

    // Adding general settings.
    $pluginname = get_string('pluginname', 'local_devassist');
    $settings   = new admin_settingpage('local_devassist_settings', $pluginname);

    $settings->add(new admin_setting_configtext(
        'local_devassist/def_copyright',
        get_string('def_copyright', 'local_devassist'),
        get_string('def_copyright_desc', 'local_devassist'),
        '',
        PARAM_RAW_TRIMMED
    ));

    $settings->add(new admin_setting_configtext(
        'local_devassist/def_license',
        get_string('def_license', 'local_devassist'),
        get_string('def_license_desc', 'local_devassist'),
        '',
        PARAM_TEXT
    ));

    $settings->add(new admin_setting_configcheckbox(
        'local_devassist/devtoolsenabled',
        get_string('enabledevtools', 'local_devassist'),
        get_string('enabledevtools_desc', 'local_devassist'),
        0
    ));

    $ADMIN->add('localplugins', $settings);
}
