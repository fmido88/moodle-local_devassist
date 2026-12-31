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
 * Editor of the capabilities of a plugin.
 *
 * @package    local_devassist
 * @copyright  2024 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once('locallib.php');

use local_devassist\local\change_page;
use local_devassist\local\change_set;
use local_devassist\local\plugin_files;
use local_devassist\local\version_file;

require_admin();
local_devassist\common::require_code_tools();

$component = optional_param('component', '', PARAM_COMPONENT);
$action = optional_param('action', '', PARAM_ALPHA);
$json = optional_param('data', '', PARAM_RAW);
$bump = optional_param('bump', 0, PARAM_BOOL);
$fingerprint = optional_param('fingerprint', '', PARAM_ALPHANUM);

$url = new moodle_url('/local/devassist/cap_edit.php');
$pageurl = new moodle_url($url, $component ? ['component' => $component] : []);
change_page::setup($pageurl, get_string('cap_edit', 'local_devassist'));

if (!$component) {
    $form = new local_devassist\form\capabilities();
    if ($data = $form->get_data()) {
        $type = $data->type;
        redirect(new moodle_url($url, ['component' => $type . '_' . $data->$type]));
    }
    echo $OUTPUT->header();
    $form->display();
    echo $OUTPUT->footer();
    exit;
}

// Only additional plugins: the files of Moodle itself are not edited.
$files = new plugin_files($component);
$editor = local_devassist\capabilities_edit::for_component($component);
$error = '';
$changes = null;
try {
    if ($action !== '') {
        local_devassist\common::require_post_action();
        $rows = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        if ($action === 'preview' || $action === 'save') {
            $changes = new change_set($files);
            $editor->plan($rows, $changes);
            if ($bump && !$changes->is_empty()) {
                version_file::bump($changes, $component);
            }
            if ($action === 'save') {
                $changes->apply($fingerprint);
                change_page::saved($pageurl, $bump);
            }
        }
    } else {
        $rows = $editor->rows();
    }
} catch (\UnexpectedValueException | \JsonException $e) {
    $error = $e->getMessage();
    $changes = null;
    $rows = json_decode($json, true) ?: [];
}

$risks = [];
foreach (get_all_risks() as $name => $risk) {
    $risks[(int)$risk] = get_string($name . 'short', 'admin');
}
$levels = [];
foreach (context_helper::get_all_levels() as $level => $classname) {
    $levels[$level] = context_helper::get_level_name($level);
}
$permissions = [
    CAP_INHERIT  => get_string('notset', 'core_role'),
    CAP_ALLOW    => get_string('allow', 'core_role'),
    CAP_PREVENT  => get_string('prevent', 'core_role'),
    CAP_PROHIBIT => get_string('prohibit', 'core_role'),
];

$options = function (array $values): string {
    $html = '';
    foreach ($values as $value => $label) {
        $html .= html_writer::tag('option', s($label), ['value' => $value]);
    }
    return $html;
};
$field = function (string $label, string $control): string {
    return html_writer::tag('label', s($label) . ' ' . $control, ['class' => 'd-block mb-2']);
};

// One row, copied by the script for every capability.
$row = html_writer::start_div('card card-body mb-3', ['data-region' => 'capability']);
$row .= $field(get_string('capname', 'local_devassist'), s($editor->prefix()) . ' ' . html_writer::empty_tag(
    'input',
    ['type' => 'text', 'data-field' => 'name', 'class' => 'form-control d-inline-block w-auto', 'pattern' => '[a-z0-9_]*']
));
$row .= $field(get_string('captype', 'local_devassist'), html_writer::tag('select', $options([
    'read' => get_string('read', 'local_devassist'),
    'write' => get_string('write', 'local_devassist'),
]), ['data-field' => 'captype', 'class' => 'custom-select form-select w-auto']));
$row .= $field(get_string('contextlevel', 'local_devassist'), html_writer::tag(
    'select',
    $options($levels),
    ['data-field' => 'contextlevel', 'class' => 'custom-select form-select w-auto']
));
$checks = '';
foreach ($risks as $value => $label) {
    $checks .= html_writer::tag('label', html_writer::empty_tag(
        'input',
        ['type' => 'checkbox', 'data-risk' => $value]
    ) . ' ' . s($label), ['class' => 'mr-3 me-3']);
}
$row .= html_writer::div(s(get_string('riskbitunmask', 'local_devassist')) . '<br>' . $checks, 'mb-2');
foreach (array_keys(get_role_archetypes()) as $archetype) {
    $row .= $field($archetype, html_writer::tag(
        'select',
        $options($permissions),
        ['data-archetype' => $archetype, 'class' => 'custom-select form-select custom-select-sm form-select-sm w-auto']
    ));
}
$row .= $field(get_string('clonepermissionsfrom', 'local_devassist'), html_writer::empty_tag(
    'input',
    ['type' => 'text', 'data-field' => 'clonefrom', 'list' => 'devassist-caps', 'class' => 'form-control w-50']
));
$row .= html_writer::tag(
    'button',
    get_string('delete'),
    ['type' => 'button', 'class' => 'btn btn-outline-danger align-self-start', 'data-action' => 'delete']
);
$row .= html_writer::end_div();

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('cap_edit_component', 'local_devassist', $component), 3);
echo html_writer::div(get_string('cap_edit_hint', 'local_devassist'), 'form-text mb-2');
if ($error !== '') {
    echo $OUTPUT->notification(s($error), 'error');
}

if ($changes) {
    echo change_page::preview($changes, $url, ['component' => $component, 'bump' => (int)$bump], ['data' => $json]);
}

$datalist = '';
foreach (get_all_capabilities() as $capability) {
    $datalist .= html_writer::empty_tag('option', ['value' => $capability['name']]);
}
echo html_writer::tag('datalist', $datalist, ['id' => 'devassist-caps']);
echo html_writer::tag('template', $row, ['id' => 'devassist-caprow']);

$form = '';
$posted = ['sesskey' => sesskey(), 'component' => $component, 'action' => 'preview', 'data' => json_encode($rows)];
foreach ($posted as $name => $value) {
    $form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
}
$form .= html_writer::div('', '', ['data-region' => 'rows']);
$form .= html_writer::tag(
    'button',
    get_string('addmore', 'local_devassist'),
    ['type' => 'button', 'class' => 'btn btn-secondary', 'data-action' => 'add']
);
$form .= ' ' . html_writer::tag(
    'button',
    get_string('undodelete', 'local_devassist'),
    ['type' => 'button', 'class' => 'btn btn-link', 'data-action' => 'undo', 'hidden' => 'hidden']
);
$form .= change_page::bump_field();
$form .= ' ' . html_writer::empty_tag(
    'input',
    ['type' => 'submit', 'class' => 'btn btn-primary', 'value' => get_string('showchanges', 'local_devassist')]
);
$form .= ' ' . html_writer::link($url, get_string('cancel'), ['class' => 'btn btn-link']);
echo html_writer::tag('form', $form, ['method' => 'post', 'action' => $url->out(false), 'id' => 'devassist-caps-form']);

$PAGE->requires->js(new moodle_url('/local/devassist/js/cap_edit.js'));
echo $OUTPUT->footer();
