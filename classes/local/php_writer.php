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

namespace local_devassist\local;

/**
 * Replaces a php file only after the new content is known to be good.
 *
 * @package    local_devassist
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class php_writer {
    /**
     * Write a php file.
     *
     * @param string $path the file to create or replace.
     * @param string $content the new content.
     * @param callable|null $verify gets the path of the new file and returns false to refuse it.
     * @return bool false if the content is not valid php, is refused, or cannot be written.
     *              The old file is left as it was.
     */
    public static function write(string $path, string $content, ?callable $verify = null): bool {
        try {
            token_get_all($content, TOKEN_PARSE);
        } catch (\ParseError $e) {
            return false;
        }

        $temp = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
        if (@file_put_contents($temp, $content) !== strlen($content)) {
            @unlink($temp);
            return false;
        }

        try {
            $good = $verify === null || $verify($temp);
        } catch (\Throwable $e) {
            $good = false;
        }

        if (!$good || !@rename($temp, $path)) {
            @unlink($temp);
            return false;
        }

        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($path, true);
        }
        return true;
    }
}
