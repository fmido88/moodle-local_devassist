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
 * Download a clean archive of one additional plugin.
 *
 * @package    local_devassist
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_devassist\common;

require_once('../../config.php');
require_once($CFG->libdir . '/filelib.php');

require_admin();
common::check_developer_tools_enabled();

$component = required_param('component', PARAM_COMPONENT);
require_sesskey();

$info = core_plugin_manager::instance()->get_plugin_info($component);
if (!$info || $info->is_standard()) {
    throw new moodle_exception('unknownplugin', 'local_devassist');
}
$zip = new local_devassist\local\release_zip($component, core_component::get_component_directory($component));
$path = make_request_directory() . '/release.zip';
$zip->write($path);
send_temp_file($path, "{$component}_{$info->versiondisk}.zip");
