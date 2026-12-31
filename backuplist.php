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
 * TODO describe file backuplist
 *
 * @package    local_devassist
 * @copyright  2025 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

require_admin();

$download = optional_param('downloadfile', null, PARAM_FILE);
$delete = optional_param('deleteset', '', PARAM_ALPHANUMEXT);

$url = new moodle_url('/local/devassist/backuplist.php', []);
$PAGE->set_url($url);
$PAGE->set_context(context_system::instance());

$title = get_string('backups', 'local_devassist');
$PAGE->set_heading($title);
$PAGE->set_title($title);
$PAGE->set_pagelayout('admin');

if ($download && confirm_sesskey()) {
    local_devassist\local\backup\backup_base::download(false);
}

if ($delete && confirm_sesskey()) {
    $sets = local_devassist\local\backup_set::find(make_temp_directory('local_devassist'));
    array_map('unlink', isset($sets[$delete]) ? $sets[$delete]->files : []);
    redirect($url);
}

$table = new html_table();
$table->head = [
    get_string('backup_type', 'local_devassist'),
    get_string('backuptime', 'local_devassist'),
    get_string('backup_format', 'local_devassist'),
    get_string('filesize', 'local_devassist'),
    get_string('download', 'local_devassist'),
    get_string('actions'),
];

foreach (local_devassist\local\backup_set::find(make_temp_directory('local_devassist')) as $key => $set) {
    $downloads = [];
    foreach (array_keys($set->files) as $i => $name) {
        $link = new moodle_url($url, ['downloadfile' => $name, 'sesskey' => sesskey()]);
        $downloads[] = html_writer::link($link, $i + 1, ['class' => 'btn btn-secondary btn-sm', 'title' => $name]);
    }
    $restore = new moodle_url('/local/devassist/restore.php', ['set' => $key]);
    $delete = new moodle_url($url, ['deleteset' => $key, 'sesskey' => sesskey()]);
    $table->data[] = [
        get_string('backup_' . $set->thing, 'local_devassist'),
        userdate($set->time),
        $set->format,
        display_size($set->size),
        implode(' ', $downloads),
        html_writer::link($restore, get_string('restore', 'local_devassist'), ['class' => 'btn btn-secondary btn-sm'])
        . ' ' . $OUTPUT->action_link(
            $delete,
            get_string('delete'),
            new confirm_action(get_string('areyousure')),
            ['class' => 'btn btn-outline-danger btn-sm']
        ),
    ];
}

echo $OUTPUT->header();

echo $OUTPUT->heading(get_string('backupfileslist', 'local_devassist'));
echo $OUTPUT->notification(get_string('backup_temporary', 'local_devassist'), 'info', false);

if (!empty($table->data)) {
    echo html_writer::table($table);
} else {
    echo $OUTPUT->notification(get_string('nobackupfiles', 'local_devassist'), null, false);
}

echo $OUTPUT->footer();
