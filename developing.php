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
 * Every developer tool in one page.
 *
 * @package    local_devassist
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_devassist\common;
use local_devassist\local\tool_list;

require_once('../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('local_devassist_developing');
require_admin();

$selector = new local_devassist\form\plugin_selector(new moodle_url('/local/devassist/plugin.php'));

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('developing', 'local_devassist'));

if (common::check_developer_tools_enabled(false)) {
    echo $OUTPUT->heading(get_string('plugin_page', 'local_devassist'), 3);
    $selector->display();
}

foreach (tool_list::development() as $section => $tools) {
    echo $OUTPUT->heading(get_string($section, 'local_devassist'), 3);
    echo tool_list::render($tools);
}

echo html_writer::link(
    new moodle_url('/admin/settings.php', ['section' => 'local_devassist_settings']),
    get_string('devassist_settings', 'local_devassist')
);
echo $OUTPUT->footer();
