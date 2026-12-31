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

namespace local_devassist\local;

use html_writer;
use moodle_url;

/**
 * Parts shared by the pages which show changes of files before they write them.
 *
 * @package    local_devassist
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class change_page {
    /**
     * Set up the page.
     *
     * @param moodle_url $url
     * @param string $title
     */
    public static function setup(moodle_url $url, string $title): void {
        global $PAGE;
        $PAGE->set_url($url);
        $PAGE->set_context(\context_system::instance());
        $PAGE->set_heading($title);
        $PAGE->set_title($title);
        $PAGE->set_pagelayout('admin');
        local_devassist_display_developer_confirmation();
    }

    /**
     * A form which posts to this site.
     *
     * @param moodle_url $url
     * @param array $hidden values by name.
     * @param string $inner html
     * @return string
     */
    public static function form(moodle_url $url, array $hidden, string $inner): string {
        $html = '';
        foreach ($hidden + ['sesskey' => sesskey()] as $name => $value) {
            $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
        }
        return html_writer::tag(
            'form',
            $html . $inner,
            ['method' => 'post', 'action' => $url->out(false), 'class' => 'card card-body mb-3']
        );
    }

    /**
     * A box of code named "code".
     *
     * @param string $code
     * @return string
     */
    public static function code_field(string $code): string {
        // Browsers drop the first line break after the opening tag, so give them one to drop.
        return html_writer::tag('textarea', "\n" . s($code), [
            'name' => 'code',
            'rows' => min(20, substr_count($code, "\n") + 2),
            'class' => 'form-control mb-2',
            'style' => 'font-family: monospace; direction: ltr;',
        ]);
    }

    /**
     * The choice to raise the version number.
     *
     * @return string
     */
    public static function bump_field(): string {
        return html_writer::tag('label', html_writer::empty_tag('input', ['type' => 'checkbox', 'name' => 'bump', 'value' => 1])
            . ' ' . get_string('bumpversion', 'local_devassist'), ['class' => 'd-block mb-2']);
    }

    /**
     * The differences and, unless there is a syntax error, the button which saves them.
     *
     * @param change_set $changes
     * @param moodle_url $url
     * @param array $hidden what makes the same changes again.
     * @param array $texts longer values by name.
     * @return string html
     */
    public static function preview(change_set $changes, moodle_url $url, array $hidden, array $texts = []): string {
        global $OUTPUT;
        $output = $OUTPUT->heading(get_string('changes', 'local_devassist'), 4);
        if ($changes->is_empty()) {
            return $output . $OUTPUT->notification(get_string('nochanges', 'local_devassist'), 'info');
        }
        $output .= $changes->render();
        if (($error = $changes->syntax_error()) !== null) {
            return $output . $OUTPUT->notification(get_string('syntaxerror', 'local_devassist', s($error)), 'error');
        }
        $inner = '';
        foreach ($texts as $name => $value) {
            $inner .= html_writer::tag('textarea', "\n" . s($value), ['name' => $name, 'class' => 'd-none']);
        }
        $inner .= html_writer::empty_tag(
            'input',
            ['type' => 'submit', 'value' => get_string('savechanges'), 'class' => 'btn btn-danger']
        );
        $hidden += ['action' => 'save', 'fingerprint' => $changes->fingerprint()];
        return $output . self::form($url, $hidden, $inner);
    }

    /**
     * Back to the page after saving.
     *
     * @param moodle_url $url
     * @param bool $upgrade whether the version was raised.
     */
    public static function saved(moodle_url $url, bool $upgrade): void {
        $message = get_string($upgrade ? 'savedupgrade' : 'changessaved', 'local_devassist');
        redirect($url, $message, null, \core\notification::SUCCESS);
    }

    /**
     * Start of a db file which is not there yet.
     *
     * @param string $component
     * @return string
     */
    public static function new_db_file(string $component): string {
        return "<?php\n" . \local_devassist\common::get_standard_moodle_boilerplate()
            . \local_devassist\common::get_default_file_doc_block($component)
            . \local_devassist\common::get_moodle_internal_check();
    }

    /**
     * An entry to start from.
     *
     * @param string $kind one of db_file::KINDS.
     * @param string $component
     * @return string
     */
    public static function example(string $kind, string $component): string {
        $examples = [
            'tasks' => "[\n    'classname' => '$component\\task\\my_task',\n    'blocking' => 0,\n    'minute' => 'R',\n"
                . "    'hour' => '2',\n    'day' => '*',\n    'month' => '*',\n    'dayofweek' => '*',\n]",
            'observers' => "[\n    'eventname' => '\\core\\event\\course_viewed',\n"
                . "    'callback' => '$component\\observer::course_viewed',\n]",
            'hooks' => "[\n    'hook' => \\core\\hook\\output\\before_footer_html_generation::class,\n"
                . "    'callback' => [\\$component\\hook_callbacks::class, 'before_footer'],\n]",
            'functions' => "'{$component}_get_items' => [\n    'classname' => '$component\\external\\get_items',\n"
                . "    'description' => 'Get the items.',\n    'type' => 'read',\n    'ajax' => true,\n]",
            'services' => "'My service' => [\n    'functions' => ['{$component}_get_items'],\n    'enabled' => 0,\n]",
            'messages' => "'notification' => [\n    'defaults' => [\n"
                . "        'popup' => MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED,\n"
                . "        'email' => MESSAGE_PERMITTED,\n    ],\n]",
            'caches' => "'items' => [\n    'mode' => \\cache_store::MODE_APPLICATION,\n]",
        ];
        return $examples[$kind];
    }
}
