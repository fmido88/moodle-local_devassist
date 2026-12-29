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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * File manager page wrapper that embeds the tiny file manager.
 *
 * @package    local_devassist
 */

require_once('../../config.php');
require_once(__DIR__ . '/locallib.php');
require_once(__DIR__ . '/configslib.php');

require_admin();
local_devassist\common::check_developer_tools_enabled();

$url = new moodle_url('/local/devassist/filemanager.php');
$PAGE->set_url($url);
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('admin');
$title = get_string('filemanager', 'local_devassist');
$PAGE->set_heading($title);
$PAGE->set_title($title);

$iframeurl = new moodle_url('/local/devassist/filemanager/iframe.php');

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
echo html_writer::tag('div', html_writer::tag('iframe', '', [
    'src' => $iframeurl->out(false),
    'style' => 'width:100%; min-height: 80vh; border:1px solid #ccc;',
    'sandbox' => 'allow-scripts allow-same-origin allow-forms',
    'title' => get_string('filemanager', 'local_devassist'),
]));
echo $OUTPUT->footer();
