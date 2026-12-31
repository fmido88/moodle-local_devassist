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
 * Multi-site configuration manager.
 *
 * @package    local_devassist
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once(__DIR__ . '/locallib.php');
require_once(__DIR__ . '/configslib.php');

require_admin();
local_devassist\common::check_developer_tools_enabled();
local_devassist\common::check_developer_tools_enabled();

$url = new moodle_url('/local/devassist/multisite.php');
$PAGE->set_url($url);
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('admin');
$title = get_string('multisite_manager', 'local_devassist');
$PAGE->set_heading($title);
$PAGE->set_title($title);

$action = optional_param('action', '', PARAM_ALPHA);
$site = optional_param('site', '', PARAM_TEXT);
$domain = optional_param('domain', '', PARAM_TEXT);
$dbname = optional_param('dbname', '', PARAM_TEXT);
$dataroot = optional_param('dataroot', '', PARAM_RAW_TRIMMED);
$content = optional_param('content', '', PARAM_RAW_TRIMMED);
$confirm = optional_param('confirm', false, PARAM_BOOL);
$message = '';
$messagetype = 'info';

$site = local_devassist_normalize_site_name($site);
if ($action === 'create') {
    local_devassist\common::require_post_action();
    if (empty($domain)) {
        $message = get_string('multisite_missing_domain', 'local_devassist');
        $messagetype = 'error';
    } else {
        if (local_devassist_create_site_config($domain, $dbname, $dataroot)) {
            if (!local_devassist_is_dynamic_config()) {
                if (!local_devassist_put_dynamic_config()) {
                    $message = get_string('multisite_build_dynamic_error', 'local_devassist');
                    $messagetype = 'error';
                }
            }
            if ($message === '') {
                $message = get_string('multisite_created', 'local_devassist', $domain);
                $messagetype = 'success';
            }
        } else {
            $message = get_string('multisite_create_exists', 'local_devassist', $domain);
            $messagetype = 'error';
        }
    }
}

if ($action === 'delete' && $site) {
    if ($confirm) {
        local_devassist\common::require_post_action();
        if (local_devassist_delete_site_config($site)) {
            $message = get_string('multisite_deleted', 'local_devassist', local_devassist_denormalize_site_name($site));
            $messagetype = 'success';
            $site = '';
        } else {
            $message = get_string('multisite_not_found', 'local_devassist', local_devassist_denormalize_site_name($site));
            $messagetype = 'error';
        }
        redirect($url, $message, null, $messagetype);
    } else {
        echo $OUTPUT->header();
        echo $OUTPUT->heading($title);
        $yesurl = new moodle_url($url, ['action' => 'delete', 'site' => $site, 'confirm' => 1, 'sesskey' => sesskey()]);
        $no = new single_button($url, get_string('cancel'), 'get');
        echo $OUTPUT->confirm(
            get_string('multisite_delete_confirm', 'local_devassist', local_devassist_denormalize_site_name($site)),
            new single_button($yesurl, get_string('delete'), 'post'),
            $no
        );
        echo $OUTPUT->footer();
        exit;
    }
}

if ($action === 'save' && $site) {
    local_devassist\common::require_post_action();
    if (local_devassist_save_site_config($site, $content)) {
        redirect(
            $url,
            get_string('multisite_saved', 'local_devassist', local_devassist_denormalize_site_name($site)),
            null,
            'success'
        );
    }
    redirect(
        $url,
        get_string('multisite_save_error', 'local_devassist', local_devassist_denormalize_site_name($site)),
        null,
        'error'
    );
}

$siteconfigs = local_devassist_list_configs();
$isdynamic = local_devassist_is_dynamic_config();
$currentconfigpath = local_devassist_get_current_config_file_path();
$activesite = local_devassist_get_active_site_name();
if ($activesite !== '') {
    $activesite = local_devassist_denormalize_site_name($activesite);
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);

if ($message !== '') {
    echo $OUTPUT->notification($message, $messagetype);
}

$infoitems = [
    get_string('multisite_current_config', 'local_devassist') => $currentconfigpath ?:
        get_string('multisite_no_config', 'local_devassist'),
    get_string('multisite_configuration_mode', 'local_devassist') => $isdynamic ?
        get_string('multisite_status_dynamic', 'local_devassist') :
        get_string('multisite_status_installation', 'local_devassist'),
];
if (!empty($activesite)) {
    $infoitems[get_string('multisite_current_site', 'local_devassist')] = $activesite;
}

$html = html_writer::start_tag('div', ['class' => 'card mb-3']);
$html .= html_writer::start_tag('div', ['class' => 'card-body']);
$html .= html_writer::tag('h3', get_string('multisite_state_title', 'local_devassist'));
$html .= html_writer::start_tag('ul');
foreach ($infoitems as $label => $value) {
    $html .= html_writer::tag('li', "<strong>" . s($label) . ":</strong> " . s($value));
}
$html .= html_writer::end_tag('ul');
$html .= html_writer::end_tag('div');
$html .= html_writer::end_tag('div');
echo $html;

// Create new site form.
$form = html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => 'form-inline mb-4']);
$form .= html_writer::tag('h3', get_string('multisite_create_title', 'local_devassist'));
$form .= html_writer::tag('p', get_string('multisite_create_description', 'local_devassist'));
$form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
$form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'create']);
$form .= html_writer::tag('label', get_string('multisite_domain', 'local_devassist') . ':', ['for' => 'domain']);
$form .= html_writer::empty_tag(
    'input',
    ['type' => 'text', 'name' => 'domain', 'id' => 'domain', 'class' => 'form-control mx-2',
    'style' => 'width:100%; max-width:420px;',
    'placeholder' => 'https://example.local/moodle']
);
foreach (['dbname', 'dataroot'] as $field) {
    $form .= html_writer::tag('label', get_string('multisite_' . $field, 'local_devassist') . ':', ['for' => $field]);
    $form .= html_writer::empty_tag('input', [
        'type' => 'text', 'name' => $field, 'id' => $field, 'class' => 'form-control mx-2', 'required' => 'required',
    ]);
}
$form .= html_writer::empty_tag(
    'input',
    ['type' => 'submit', 'value' => get_string('multisite_create', 'local_devassist'), 'class' => 'btn btn-primary']
);
$form .= html_writer::end_tag('form');
echo $form;

if ($action === 'edit' && $site) {
    $sitecontent = local_devassist_get_site_config_content($site);
    if ($sitecontent === null) {
        echo $OUTPUT->notification(
            get_string('multisite_not_found', 'local_devassist', local_devassist_denormalize_site_name($site)),
            'error'
        );
    } else {
        echo html_writer::start_tag('div', ['class' => 'card mb-4']);
        echo html_writer::start_tag('div', ['class' => 'card-body']);
        echo html_writer::tag(
            'h3',
            get_string('multisite_edit_site', 'local_devassist', local_devassist_denormalize_site_name($site))
        );
        echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false)]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'save']);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'site', 'value' => $site]);
        echo html_writer::tag('label', get_string('multisite_file_contents', 'local_devassist'), ['for' => 'content']);
        echo html_writer::tag(
            'textarea',
            s($sitecontent),
            ['name' => 'content', 'id' => 'content', 'rows' => 24, 'class' => 'form-control',
            'style' => 'font-family: monospace;']
        );
        echo html_writer::tag(
            'div',
            html_writer::empty_tag('input', ['type' => 'submit', 'value' => get_string('savechanges'),
                'class' => 'btn btn-primary mt-3']),
            ['class' => 'mt-3']
        );
        echo html_writer::end_tag('form');
        echo html_writer::end_tag('div');
        echo html_writer::end_tag('div');
    }
}

$rows = [];
if (empty($siteconfigs)) {
    $rows[] = html_writer::tag('tr', html_writer::tag('td', get_string('multisite_no_sites', 'local_devassist'), ['colspan' => 3]));
} else {
    foreach ($siteconfigs as $sitekey => $path) {
        $display = local_devassist_denormalize_site_name($sitekey);
        $editurl = new moodle_url($url, ['action' => 'edit', 'site' => $sitekey]);
        $deleteurl = new moodle_url($url, ['action' => 'delete', 'site' => $sitekey]);
        $actionbuttons = html_writer::tag(
            'a',
            get_string('edit'),
            ['href' => $editurl->out(false), 'class' => 'btn btn-secondary btn-sm me-2']
        ) .
            html_writer::tag('a', get_string('delete'), ['href' => $deleteurl->out(false), 'class' => 'btn btn-danger btn-sm']);
        $rows[] = html_writer::tag(
            'tr',
            html_writer::tag('td', s($display)) .
            html_writer::tag('td', s($path)) .
            html_writer::tag('td', $actionbuttons)
        );
    }
}

echo html_writer::tag('h3', get_string('multisite_site_configs_title', 'local_devassist'));
echo html_writer::start_tag('table', ['class' => 'generaltable table table-striped']);
echo html_writer::tag(
    'thead',
    html_writer::tag(
        'tr',
        html_writer::tag('th', get_string('multisite_site', 'local_devassist')) .
        html_writer::tag('th', get_string('multisite_file_path', 'local_devassist')) .
        html_writer::tag('th', get_string('multisite_action', 'local_devassist'))
    )
);
echo html_writer::tag('tbody', implode("\n", $rows));
echo html_writer::end_tag('table');

echo $OUTPUT->footer();
