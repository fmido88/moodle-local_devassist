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
 * Report of what a plugin misses before a release.
 *
 * @package    local_devassist
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('local_devassist_release_check');
require_admin();
local_devassist\common::check_developer_tools_enabled();

$form = new local_devassist\form\plugin_selector();
$component = optional_param('component', '', PARAM_COMPONENT);
if ($data = $form->get_data()) {
    $type = $data->type;
    $component = $type . '_' . $data->$type;
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('release_check', 'local_devassist'));
$form->display();

if ($component !== '' && ($root = core_component::get_component_directory($component))) {
    $problems = (new local_devassist\local\release_check($component, $root))->run();

    $problems = array_merge($problems, (new local_devassist\local\site_check($component, $root))->run());

    $finder = new local_devassist\missing_strings($component, 'en');
    foreach ($finder->get_missing_strings() as $missing) {
        [$identifier, $of] = explode('///', $missing, 2);
        // A name ending in an underscore is the fixed start of a name which the code completes.
        if (!str_ends_with($identifier, '_')) {
            $problems[] = ['check_string', "$identifier ($of)"];
        }
    }

    echo $OUTPUT->heading($component, 3);
    if (!$problems) {
        echo $OUTPUT->notification(get_string('check_passed', 'local_devassist'), 'success');
    } else {
        $table = new html_table();
        foreach ($problems as [$identifier, $detail]) {
            $table->data[] = [get_string($identifier, 'local_devassist'), s($detail)];
        }
        echo html_writer::table($table);
    }

    if (!core_plugin_manager::instance()->get_plugin_info($component)->is_standard()) {
        echo $OUTPUT->single_button(
            new moodle_url('/local/devassist/releasezip.php', ['component' => $component]),
            get_string('release_zip', 'local_devassist'),
            'post'
        );
    }

    // The code checkers have their own pages, when they are installed.
    $path = ltrim(str_replace('\\', '/', substr($root, strlen($CFG->dirroot))), '/');
    $checkers = ['local_codechecker' => '/local/codechecker/index.php', 'local_moodlecheck' => '/local/moodlecheck/index.php'];
    foreach ($checkers as $checker => $page) {
        if (core_component::get_component_directory($checker)) {
            $link = new moodle_url($page, ['path' => $path]);
            echo html_writer::link($link, get_string('pluginname', $checker), ['class' => 'btn btn-secondary me-2 mr-2 mb-2']);
        }
    }
}

echo $OUTPUT->footer();
