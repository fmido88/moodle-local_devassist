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

use core_component;
use local_devassist\common;
use moodle_url;

/**
 * The tools shown on the two pages of this plugin.
 *
 * Every tool is [name, url, reason]. The url is null when the reason says why the tool cannot be opened now.
 *
 * @package    local_devassist
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tool_list {
    /**
     * Backup and restore.
     *
     * @return array[]
     */
    public static function backup(): array {
        return [
            self::own('backups', 'backup.php'),
            self::own('backupfileslist', 'backuplist.php'),
            self::own('restore', 'restore.php'),
        ];
    }

    /**
     * The developer tools of this plugin, by section.
     *
     * @return array[][] tools by identifier of the section.
     */
    public static function development(): array {
        $enabled = common::check_developer_tools_enabled(false);
        $off = $enabled ? null : get_string('enabledevtools_error', 'local_devassist');
        $locked = $off ?? (common::code_tools_allowed() ? null : get_string('codetoolslocked', 'local_devassist'));

        return [
            'section_plugin' => [
                self::own('plugin_page', 'plugin.php', $off),
                self::own('release_check', 'release_check.php', $off),
                self::own('missing_lang_strings', 'missing_strings.php', $off),
            ],
            'section_code' => [
                self::own('editpluginserverfiles', 'editpluginserverfiles.php', $locked),
                self::own('addpart', 'addpart.php', $locked),
                self::own('dbfiles', 'dbfiles.php', $locked),
                self::own('cap_edit_page', 'cap_edit.php', $locked),
                self::own('lang_sorter', 'lang_sorter.php', $locked),
                self::own('evaluatephpcode', 'testcode.php', $locked),
            ],
            'section_site' => [
                self::own('bulkresetcourses', 'resetcourses.php'),
                self::own('multisite_manager', 'multisite.php', $locked),
            ],
            'section_connected' => self::connected(),
        ];
    }

    /**
     * Developer tools of Moodle and of other plugins which are installed on this site.
     *
     * @return array[]
     */
    public static function connected(): array {
        $known = [
            'local_codechecker' => '/local/codechecker/index.php',
            'local_moodlecheck' => '/local/moodlecheck/index.php',
            'tool_xmldb' => '/admin/tool/xmldb/index.php',
            'tool_pluginskel' => '/admin/tool/pluginskel/index.php',
            'tool_templatelibrary' => '/admin/tool/templatelibrary/index.php',
            'tool_generator' => '/admin/tool/generator/maketestcourse.php',
        ];
        $tools = [];
        foreach ($known as $component => $page) {
            if (core_component::get_component_directory($component)) {
                $tools[] = [get_string('pluginname', $component), new moodle_url($page), null];
            }
        }
        $core = [
            get_string('scheduledtasks', 'tool_task') => '/admin/tool/task/scheduledtasks.php',
            get_string('debugging', 'admin') => '/admin/settings.php?section=debugging',
            get_string('purgecaches', 'admin') => '/admin/purgecaches.php',
            get_string('upgradepage', 'local_devassist') => '/admin/index.php',
        ];
        foreach ($core as $name => $page) {
            $tools[] = [$name, new moodle_url($page), null];
        }
        return $tools;
    }

    /**
     * A page of this plugin.
     *
     * @param string $identifier string of its name.
     * @param string $page file name.
     * @param string|null $reason why it cannot be opened now.
     * @return array
     */
    protected static function own(string $identifier, string $page, ?string $reason = null): array {
        $url = $reason === null ? new moodle_url("/local/devassist/$page") : null;
        return [get_string($identifier, 'local_devassist'), $url, $reason];
    }

    /**
     * Show tools as a list of cards.
     *
     * @param array[] $tools
     * @return string html
     */
    public static function render(array $tools): string {
        $output = '';
        foreach ($tools as [$name, $url, $reason]) {
            if ($url) {
                $output .= \html_writer::link($url, s($name), ['class' => 'btn btn-secondary me-2 mr-2 mb-2']);
            } else {
                $output .= \html_writer::div(\html_writer::tag('strong', s($name)) . ': ' . s($reason), 'text-muted mb-2');
            }
        }
        return \html_writer::div($output, 'mb-3', ['data-region' => 'devassist-tools']);
    }
}
