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
 * Change the entries of the db files of an additional plugin, one at a time.
 *
 * @package    local_devassist
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_devassist\common;
use local_devassist\local\change_page;
use local_devassist\local\change_set;
use local_devassist\local\db_file;
use local_devassist\local\plugin_files;
use local_devassist\local\version_file;

require_once('../../config.php');
require_once(__DIR__ . '/locallib.php');

require_admin();
common::require_code_tools();

$component = optional_param('component', '', PARAM_COMPONENT);
$kind = optional_param('kind', 'tasks', PARAM_ALPHA);
$action = optional_param('action', '', PARAM_ALPHA);
$op = optional_param('op', '', PARAM_ALPHA);
$index = optional_param('index', 0, PARAM_INT);
$code = optional_param('code', '', PARAM_RAW);
$bump = optional_param('bump', 0, PARAM_BOOL);
$fingerprint = optional_param('fingerprint', '', PARAM_ALPHANUM);

if (!isset(db_file::KINDS[$kind])) {
    throw new moodle_exception('invalidparameter', 'debug');
}
$base = new moodle_url('/local/devassist/dbfiles.php');
$url = new moodle_url($base, $component === '' ? [] : ['component' => $component, 'kind' => $kind]);
change_page::setup($url, get_string('dbfiles', 'local_devassist'));

$selector = new local_devassist\form\plugin_selector($base);
if ($data = $selector->get_data()) {
    $type = $data->type;
    redirect(new moodle_url($base, ['component' => $type . '_' . $data->$type]));
}

$changes = null;
$error = '';
if ($component !== '') {
    $files = new plugin_files($component);
    [$file, $variable] = db_file::KINDS[$kind];
    $editor = new db_file($variable);
    $content = (new change_set($files))->get($file);

    if ($action === 'preview' || $action === 'save') {
        require_sesskey();
        if ($action === 'save') {
            common::require_post_action();
        }
        $changes = new change_set($files);
        try {
            $from = $content ?? change_page::new_db_file($component);
            $changes->put($file, match ($op) {
                'replace' => $editor->replace($from, $index, $code),
                'delete' => $editor->delete($from, $index),
                'append' => $editor->append($from, $code),
            });
            if ($bump && !$changes->is_empty()) {
                version_file::bump($changes, $component);
            }
        } catch (\UnexpectedValueException | \UnhandledMatchError $e) {
            $error = $e->getMessage();
            $changes = null;
        }
        if ($changes && $action === 'save') {
            $changes->apply($fingerprint);
            change_page::saved($url, $bump);
        }
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('dbfiles', 'local_devassist'));
local_devassist_add_warning_message(true);

echo html_writer::div(get_string('dbfiles_hint', 'local_devassist'), 'form-text mb-2');

if ($component === '') {
    $selector->display();
    echo $OUTPUT->footer();
    die;
}

echo $OUTPUT->heading($component, 3);
echo html_writer::link($base, get_string('otherplugin', 'local_devassist'), ['class' => 'd-block mb-2']);
$links = [];
foreach (db_file::KINDS as $name => [$path]) {
    $links[] = html_writer::link(
        new moodle_url($base, ['component' => $component, 'kind' => $name]),
        "$path: " . get_string("kind_$name", 'local_devassist'),
        ['class' => 'btn me-2 mr-2 mb-2 ' . ($name === $kind ? 'btn-primary' : 'btn-secondary')]
    );
}
foreach (['cap_edit.php' => 'db/access.php', 'editpluginserverfiles.php' => 'db/install.xml'] as $page => $path) {
    $params = ['component' => $component] + ($page === 'cap_edit.php' ? [] : ['file' => $path]);
    if ($page === 'cap_edit.php' || $files->exists($path)) {
        $links[] = html_writer::link(
            new moodle_url("/local/devassist/$page", $params),
            $path,
            ['class' => 'btn btn-secondary me-2 mr-2 mb-2']
        );
    }
}
echo html_writer::div(implode('', $links));

if ($error !== '') {
    echo $OUTPUT->notification(s($error), 'error');
}
if ($changes) {
    $hidden = ['component' => $component, 'kind' => $kind, 'op' => $op, 'index' => $index, 'bump' => (int)$bump];
    echo change_page::preview($changes, $url, $hidden, ['code' => $code]);
}

if ($content !== null && !$editor->editable($content)) {
    echo $OUTPUT->notification(get_string('notplainarray', 'local_devassist', '$' . $variable), 'warning');
    echo html_writer::link(new moodle_url(
        '/local/devassist/editpluginserverfiles.php',
        ['component' => $component, 'file' => $file]
    ), get_string('editpluginserverfiles', 'local_devassist'));
    echo $OUTPUT->footer();
    die;
}

$entries = $content === null || !preg_match('/\$' . $variable . '\b/', $content) ? [] : $editor->entries($content);
foreach ($entries as $i => $entry) {
    $form = change_page::code_field($entry)
        . change_page::bump_field()
        . html_writer::tag(
            'button',
            get_string('showchanges', 'local_devassist'),
            ['type' => 'submit', 'name' => 'op', 'value' => 'replace', 'class' => 'btn btn-primary me-2 mr-2']
        )
        . html_writer::tag(
            'button',
            get_string('delete'),
            ['type' => 'submit', 'name' => 'op', 'value' => 'delete', 'class' => 'btn btn-outline-danger']
        );
    echo change_page::form($url, ['action' => 'preview', 'component' => $component, 'kind' => $kind, 'index' => $i], $form);
}
if (!$entries) {
    echo $OUTPUT->notification(get_string('noentries', 'local_devassist'), 'info');
}

echo $OUTPUT->heading(get_string('addentry', 'local_devassist'), 4);
$form = change_page::code_field(change_page::example($kind, $component))
    . change_page::bump_field()
    . html_writer::tag(
        'button',
        get_string('showchanges', 'local_devassist'),
        ['type' => 'submit', 'name' => 'op', 'value' => 'append', 'class' => 'btn btn-primary']
    );
echo change_page::form($url, ['action' => 'preview', 'component' => $component, 'kind' => $kind], $form);

echo $OUTPUT->footer();
