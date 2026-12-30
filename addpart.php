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
 * Add an observer, hook callback, task, web service, lib.php callback or another part to an additional plugin.
 *
 * @package    local_devassist
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_devassist\common;
use local_devassist\local\change_page;
use local_devassist\local\change_set;
use local_devassist\local\lib_callbacks;
use local_devassist\local\plugin_files;
use local_devassist\local\scaffold;
use local_devassist\local\version_file;

require_once('../../config.php');
require_once(__DIR__ . '/locallib.php');

require_admin();
common::require_code_tools();

$component = optional_param('component', '', PARAM_COMPONENT);
$kind = optional_param('kind', 'observer', PARAM_ALPHA);
$action = optional_param('action', '', PARAM_ALPHA);
$name = trim(optional_param('name', '', PARAM_RAW));
$target = trim(optional_param('target', '', PARAM_RAW));
$callback = optional_param('callback', '', PARAM_ALPHAEXT);
$bump = optional_param('bump', 0, PARAM_BOOL);
$fingerprint = optional_param('fingerprint', '', PARAM_ALPHANUM);

if (!isset(scaffold::KINDS[$kind])) {
    throw new moodle_exception('invalidparameter', 'debug');
}
$base = new moodle_url('/local/devassist/addpart.php');
$url = new moodle_url($base, $component === '' ? [] : ['component' => $component, 'kind' => $kind]);
change_page::setup($url, get_string('addpart', 'local_devassist'));

$selector = new local_devassist\form\plugin_selector($base);
if ($data = $selector->get_data()) {
    $type = $data->type;
    redirect(new moodle_url($base, ['component' => $type . '_' . $data->$type]));
}

$changes = null;
$error = '';
if ($component !== '') {
    $changes = new change_set(new plugin_files($component));
    if ($action === 'preview' || $action === 'save') {
        require_sesskey();
        if ($action === 'save') {
            common::require_post_action();
        }
        try {
            (new scaffold($component, $changes))->add($kind, $name, $target, $callback);
            // An upgrade step raises the version itself.
            if ($bump && $kind !== 'upgradestep' && !$changes->is_empty()) {
                version_file::bump($changes, $component);
            }
        } catch (moodle_exception $e) {
            $error = $e->getMessage();
            $changes = null;
        }
        if ($changes && $action === 'save') {
            $changes->apply($fingerprint);
            change_page::saved($url, $bump || $kind === 'upgradestep');
        }
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('addpart', 'local_devassist'));
local_devassist_add_warning_message(true);

if ($component === '') {
    $selector->display();
    echo $OUTPUT->footer();
    die;
}

echo $OUTPUT->heading($component, 3);
echo html_writer::link($base, get_string('otherplugin', 'local_devassist'), ['class' => 'd-block mb-2']);
$links = [];
foreach (array_keys(scaffold::KINDS) as $other) {
    $links[] = html_writer::link(new moodle_url($base, ['component' => $component, 'kind' => $other]),
        get_string("add_$other", 'local_devassist'),
        ['class' => 'btn me-2 mr-2 mb-2 ' . ($other === $kind ? 'btn-primary' : 'btn-secondary')]);
}
echo html_writer::div(implode('', $links));

if ($error !== '') {
    echo $OUTPUT->notification(s($error), 'error');
}
if ($changes && !$changes->is_empty()) {
    $hidden = ['component' => $component, 'kind' => $kind, 'name' => $name, 'target' => $target,
        'callback' => $callback, 'bump' => (int)$bump];
    echo change_page::preview($changes, $url, $hidden);
}

echo $OUTPUT->heading(get_string("add_$kind", 'local_devassist'), 4);
$fields = scaffold::KINDS[$kind];
$inner = '';
$input = function (string $field, string $label, string $value, array $choices = []) use (&$inner) {
    $attributes = ['type' => 'text', 'name' => $field, 'value' => $value, 'class' => 'form-control', 'dir' => 'ltr'];
    $list = '';
    if ($choices) {
        $attributes['list'] = "devassist-$field";
        foreach ($choices as $choice) {
            $list .= html_writer::tag('option', '', ['value' => $choice]);
        }
        $list = html_writer::tag('datalist', $list, ['id' => "devassist-$field"]);
    }
    $inner .= html_writer::tag('label', s($label) . html_writer::empty_tag('input', $attributes) . $list,
        ['class' => 'd-block mb-2']);
};
if (in_array('callback', $fields)) {
    [$type] = core_component::normalize_component($component);
    $options = array_keys(lib_callbacks::for_type($type));
    $inner .= html_writer::tag('label', get_string('field_callback', 'local_devassist')
        . html_writer::select(array_combine($options, $options), 'callback', $callback, false,
            ['class' => 'custom-select form-select']), ['class' => 'd-block mb-2']);
}
if (in_array('name', $fields)) {
    $input('name', get_string("field_name_$kind", 'local_devassist'), $name);
}
if (in_array('target', $fields)) {
    // Offer the classes of this site.
    $namespace = $kind === 'observer' ? 'event' : 'hook';
    $choices = [];
    $components = array_merge(['core'], array_keys(core_component::get_subsystems()));
    $components = array_map(fn($item) => $item === 'core' ? $item : "core_$item", $components);
    $components = array_unique(array_merge(['core', $component], $components));
    foreach ($components as $item) {
        $choices += core_component::get_component_classes_in_namespace($item, $namespace);
    }
    ksort($choices);
    $input('target', get_string("field_target_$kind", 'local_devassist'), $target, array_keys($choices));
}
if ($kind !== 'upgradestep') {
    $inner .= change_page::bump_field();
}
$inner .= html_writer::tag('button', get_string('showchanges', 'local_devassist'),
    ['type' => 'submit', 'class' => 'btn btn-primary']);
echo change_page::form($url, ['action' => 'preview', 'component' => $component, 'kind' => $kind], $inner);
echo $OUTPUT->footer();
