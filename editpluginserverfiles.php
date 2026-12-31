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
 * A page for editing the files of an additional plugin.
 *
 * @package    local_devassist
 * @copyright  2025 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_devassist\common;
use local_devassist\local\line_diff;
use local_devassist\local\plugin_files;

require_once('../../config.php');
require_once('locallib.php');

require_admin();
common::require_code_tools();

$component = optional_param('component', '', PARAM_COMPONENT);
$file = optional_param('file', '', PARAM_PATH);
$action = optional_param('action', '', PARAM_ALPHA);
$copy = optional_param('copy', '', PARAM_ALPHANUMEXT);
// The hidden form which saves has its own field, the editor takes over the field named code.
$code = optional_param($action === 'save' ? 'confirmed' : 'code', null, PARAM_RAW);
$opened = optional_param('opened', '', PARAM_ALPHANUM);

$url = new moodle_url('/local/devassist/editpluginserverfiles.php');
if ($component !== '') {
    $url->param('component', $component);
    if ($file !== '') {
        $url->param('file', $file);
    }
}
$PAGE->set_url($url);
$PAGE->set_context(context_system::instance());
$title = get_string('editpluginserverfiles', 'local_devassist');
$PAGE->set_heading($title);
$PAGE->set_title($title);
$PAGE->set_pagelayout('admin');

local_devassist_display_developer_confirmation();

$files = $component === '' ? null : new plugin_files($component);
$content = $files && $file !== '' ? $files->read($file) : null;

if ($content !== null && $action === 'save' && $code !== null) {
    common::require_post_action();
    $files->save($file, $code, $opened);
    redirect($url, get_string('filesaved', 'local_devassist', s($file)), null, \core\notification::SUCCESS);
}

$selector = new local_devassist\form\plugin_selector(new moodle_url('/local/devassist/editpluginserverfiles.php'));
if ($data = $selector->get_data()) {
    $type = $data->type;
    redirect(new moodle_url('/local/devassist/editpluginserverfiles.php', ['component' => $type . '_' . $data->$type]));
}

// The form which sends the content of the editor, to be compared or saved.
$form = function (string $action, string $code, string $hash, string $button, string $class) use ($url): string {
    $html = html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => $action]);
    $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'opened', 'value' => $hash]);
    // The first line break after the opening tag is dropped by browsers, so give them one to drop.
    $html .= html_writer::tag('textarea', "\n" . s($code), [
        'name' => $action === 'save' ? 'confirmed' : 'code',
        'rows' => 25,
        'class' => 'form-control mb-2 ' . ($action === 'save' ? 'd-none' : ''),
        'style' => 'font-family: monospace; direction: ltr;',
    ]);
    $html .= html_writer::empty_tag('input', ['type' => 'submit', 'value' => $button, 'class' => "btn $class"]);
    return html_writer::tag('form', $html, ['method' => 'post', 'action' => $url->out(false), 'class' => 'mb-3']);
};

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
local_devassist_add_warning_message(true);

if (!$files) {
    $selector->display();
    echo $OUTPUT->footer();
    die;
}

echo $OUTPUT->heading($component, 3);
echo html_writer::link(
    new moodle_url('/local/devassist/editpluginserverfiles.php'),
    get_string('otherplugin', 'local_devassist'),
    ['class' => 'd-block mb-2']
);
$options = array_combine($files->files(), $files->files());
$select = new single_select(
    new moodle_url('/local/devassist/editpluginserverfiles.php', ['component' => $component]),
    'file',
    $options,
    $file
);
$select->set_label(get_string('file'));
echo $OUTPUT->render($select);

if ($content === null) {
    echo $OUTPUT->footer();
    die;
}

$hash = sha1($content);
if ($action === 'restore') {
    require_sesskey();
    $code = $files->read_copy($file, $copy);
}

if (($action === 'preview' || $action === 'restore') && $code !== null) {
    require_sesskey();
    $new = $files->match_line_ends($file, $code);
    $error = plugin_files::syntax_error($file, $new);
    echo $OUTPUT->heading(get_string('changes', 'local_devassist'), 4);
    if ($new === $content) {
        echo $OUTPUT->notification(get_string('nochanges', 'local_devassist'), 'info');
    } else {
        echo line_diff::render($content, $new);
        if ($error !== null) {
            echo $OUTPUT->notification(get_string('syntaxerror', 'local_devassist', s($error)), 'error');
        } else {
            if (str_starts_with($file, 'amd/src/')) {
                echo $OUTPUT->notification(get_string('buildnotupdated', 'local_devassist'), 'warning');
            }
            echo $form('save', $new, $hash, get_string('savechanges'), 'btn-danger');
        }
    }
    echo $OUTPUT->heading(get_string('keepediting', 'local_devassist'), 4);
    $content = $new;
}

echo $form('preview', $content, $hash, get_string('showchanges', 'local_devassist'), 'btn-primary');

$modes = ['php' => 'filephp', 'js' => 'js', 'mustache' => 'mustache', 'html' => 'html', 'xml' => 'xml', 'svg' => 'xml',
    'css' => 'css', 'scss' => 'scss'];
$extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
if (isset($modes[$extension])) {
    $PAGE->requires->js_call_amd('local_devassist/editor', 'init', [$modes[$extension]]);
}

if ($copies = $files->copies($file)) {
    echo $OUTPUT->heading(get_string('earliercopies', 'local_devassist'), 4);
    $items = [];
    foreach ($copies as $id => $time) {
        $link = new moodle_url($url, ['action' => 'restore', 'copy' => $id, 'sesskey' => sesskey()]);
        $items[] = userdate($time) . ' ' . html_writer::link($link, get_string('comparerestore', 'local_devassist'));
    }
    echo html_writer::alist($items);
}

echo $OUTPUT->footer();
