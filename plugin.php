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
 * One page about one plugin, with links to the tools. Reads only.
 *
 * @package    local_devassist
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_devassist\common;

require_once('../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('local_devassist_plugin');
require_admin();
common::check_developer_tools_enabled();

$component = optional_param('component', '', PARAM_COMPONENT);

$selector = new local_devassist\form\plugin_selector();
if ($data = $selector->get_data()) {
    $type = $data->type;
    redirect(new moodle_url('/local/devassist/plugin.php', ['component' => $type . '_' . $data->$type]));
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('plugin_page', 'local_devassist'));

$root = $component === '' ? null : core_component::get_component_directory($component);
if (!$root || !core_plugin_manager::instance()->get_plugin_info($component)) {
    if ($component !== '') {
        echo $OUTPUT->notification(get_string('unknownplugin', 'local_devassist'), 'error');
    }
    $selector->display();
    echo $OUTPUT->footer();
    die;
}

$plugin = new local_devassist\local\plugin_info($component, $root);
$additional = !core_plugin_manager::instance()->get_plugin_info($component)->is_standard();

echo $OUTPUT->heading($component, 3);
echo html_writer::link(new moodle_url('/local/devassist/plugin.php'), get_string('otherplugin', 'local_devassist'));

// The tools, with this plugin already chosen.
$tools = [
    'release_check' => new moodle_url('/local/devassist/release_check.php', ['component' => $component]),
    'missing_lang_strings' => new moodle_url(
        '/local/devassist/missing_strings.php',
        ['fullcomponent' => $component, 'lang' => 'en']
    ),
];
if ($additional && common::code_tools_allowed()) {
    $tools['editpluginserverfiles'] = new moodle_url('/local/devassist/editpluginserverfiles.php', ['component' => $component]);
    $tools['addpart'] = new moodle_url('/local/devassist/addpart.php', ['component' => $component]);
    $tools['dbfiles'] = new moodle_url('/local/devassist/dbfiles.php', ['component' => $component]);
    $tools['cap_edit'] = new moodle_url('/local/devassist/cap_edit.php', ['component' => $component]);
}
$links = [];
foreach ($tools as $identifier => $link) {
    $links[] = html_writer::link(
        $link,
        get_string($identifier, 'local_devassist'),
        ['class' => 'btn btn-secondary me-2 mr-2 mb-2']
    );
}
// The code checkers, when installed, open on the folder of this plugin.
$folder = ltrim(str_replace('\\', '/', substr($root, strlen($CFG->dirroot))), '/');
$others = [
    'local_codechecker' => new moodle_url('/local/codechecker/index.php', ['path' => $folder]),
    'local_moodlecheck' => new moodle_url('/local/moodlecheck/index.php', ['path' => $folder]),
    'tool_xmldb' => new moodle_url('/admin/tool/xmldb/index.php'),
];
foreach ($others as $other => $link) {
    if (core_component::get_component_directory($other)) {
        $links[] = html_writer::link($link, get_string('pluginname', $other), ['class' => 'btn btn-secondary me-2 mr-2 mb-2']);
    }
}
$links[] = html_writer::link(
    new moodle_url('/admin/purgecaches.php'),
    get_string('purgecaches', 'admin'),
    ['class' => 'btn btn-secondary me-2 mr-2 mb-2']
);
echo html_writer::div(implode('', $links), 'my-3');
if ($additional) {
    echo $OUTPUT->single_button(
        new moodle_url('/local/devassist/releasezip.php', ['component' => $component]),
        get_string('release_zip', 'local_devassist'),
        'post'
    );
}

echo $OUTPUT->heading(get_string('testcommands', 'local_devassist'), 4);
$commands = "php vendor/bin/phpunit --testsuite {$component}_testsuite\n"
    . "php vendor/bin/behat --config " . ($CFG->behat_dataroot ?? '<behat_dataroot>')
    . "/behatrun/behat/behat.yml --tags=@{$component}";
echo html_writer::tag('pre', s($commands), ['class' => 'border p-2', 'style' => 'direction: ltr;']);

$table = new html_table();
foreach ($plugin->about() as $identifier => $value) {
    $table->data[] = [get_string($identifier, 'local_devassist'), s($value)];
}
$table->data[] = [get_string('about_strings', 'local_devassist'), $plugin->strings()];
echo html_writer::table($table);

if ($tables = $plugin->tables()) {
    echo $OUTPUT->heading(get_string('about_tables', 'local_devassist'), 4);
    $table = new html_table();
    $table->head = [get_string('name'), get_string('about_fields', 'local_devassist'),
        get_string('about_records', 'local_devassist')];
    foreach ($tables as [$name, $fields, $records]) {
        $table->data[] = [s($name), $fields, $records ?? get_string('about_missingtable', 'local_devassist')];
    }
    echo html_writer::table($table);
}

foreach (['capabilities', 'tasks', 'functions', 'events', 'hooks', 'callbacks'] as $section) {
    if ($items = $plugin->$section()) {
        echo $OUTPUT->heading(get_string("about_$section", 'local_devassist'), 4);
        echo html_writer::alist(array_map('s', $items));
    }
}

// Log lines can hold data of users, so they are shown on development sites only.
if (common::code_tools_allowed()) {
    echo $OUTPUT->heading(get_string('about_errors', 'local_devassist'), 4);
    $errors = $plugin->errors();
    if ($errors === null) {
        echo $OUTPUT->notification(get_string('about_nolog', 'local_devassist'), 'info');
    } else if (!$errors) {
        echo $OUTPUT->notification(get_string('about_noerrors', 'local_devassist'), 'success');
    } else {
        echo html_writer::tag('pre', s(implode("\n", $errors)), ['class' => 'border p-2', 'style' => 'direction: ltr;']);
    }
}

echo $OUTPUT->footer();
