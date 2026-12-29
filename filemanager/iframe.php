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
 * File manager iframe entry point.
 *
 * @package    local_devassist
 */

require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../configslib.php');
require_once(__DIR__ . '/../locallib.php');

require_admin();
local_devassist\common::check_developer_tools_enabled();

$root_path = $CFG->dirroot;
$root_url = '';
$http_host = $_SERVER['HTTP_HOST'] ?? '';
$use_auth = false;
$auth_users = [];
$readonly_users = [];
$global_readonly = false;
$directories_users = [];
$use_highlightjs = true;
$highlightjs_style = 'vs';
$edit_files = true;
$default_timezone = 'Etc/UTC';
$iconv_input_encoding = 'UTF-8';
$datetime_format = 'm/d/Y g:i A';

require __DIR__ . '/tinyfilemanager.php';
