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

use core_plugin_manager;
use moodle_exception;

/**
 * Raises the version number in version.php, which Moodle needs to read a changed db file.
 *
 * @package    local_devassist
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class version_file {
    /** @var string where the number is written. */
    private const PATTERN = '/^(\h*\$plugin->version\h*=\h*)(\d{10}(?:\.\d+)?)/m';

    /**
     * Plan the next version of the plugin.
     *
     * @param change_set $changes
     * @param string $component
     * @return string the new version.
     */
    public static function bump(change_set $changes, string $component): string {
        $content = $changes->get('version.php');
        if ($content === null || !preg_match(self::PATTERN, $content, $found)) {
            throw new moodle_exception('noversion', 'local_devassist');
        }
        $info = core_plugin_manager::instance()->get_plugin_info($component);
        $next = self::next((float)$found[2], (float)($info->versiondb ?? 0), (int)date('Ymd'));
        $changes->put('version.php', preg_replace(self::PATTERN, '${1}' . $next, $content, 1));
        return $next;
    }

    /**
     * A number higher than the version of the code and the installed one.
     *
     * @param float $disk
     * @param float $installed
     * @param int $today as Ymd.
     * @return string
     */
    public static function next(float $disk, float $installed, int $today): string {
        return sprintf('%.0f', max($today * 100, floor(max($disk, $installed)) + 1));
    }
}
