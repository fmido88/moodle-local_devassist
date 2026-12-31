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
 * The files of one backup, which may be split into parts.
 *
 * @package    local_devassist
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_set {
    /** @var string pattern of the names of backup files. */
    public const PATTERN = '/^(database_tables|files|plugins)_(\d+)_(?:chunk_(\d+)|(bundle))' .
        '\.(zip|tar\.gz|tar\.bz2|tar\.xz|tar\.zst)$/';

    /**
     * Group the backup files of a directory, the newest backup first.
     *
     * @param string $directory
     * @return array<string, \stdClass> with thing, time, format, size and files, keyed by thing and time.
     */
    public static function find(string $directory): array {
        $sets = [];
        foreach (is_dir($directory) ? scandir($directory) : [] as $name) {
            if (!preg_match(self::PATTERN, $name, $match)) {
                continue;
            }
            $key = "{$match[1]}_{$match[2]}";
            $sets[$key] ??= (object)['thing' => $match[1], 'time' => (int)$match[2], 'format' => $match[5],
                'size' => 0, 'files' => []];
            $sets[$key]->files[$name] = "$directory/$name";
            $sets[$key]->size += filesize("$directory/$name");
        }
        uasort($sets, fn($a, $b) => $b->time <=> $a->time);
        return $sets;
    }

    /**
     * Get the kind of backup from the names of its files.
     *
     * @param string[] $names
     * @return string|null null if the names do not tell or disagree.
     */
    public static function thing(array $names): ?string {
        $things = [];
        foreach ($names as $name) {
            if (!preg_match(self::PATTERN, basename($name), $match)) {
                return null;
            }
            $things[$match[1]] = true;
        }
        return count($things) === 1 ? (string)array_key_first($things) : null;
    }

    /**
     * Join the parts of a backup, ordered by their names.
     *
     * @param string[] $parts paths keyed by file name.
     * @param string $destination
     * @throws \UnexpectedValueException if a part is missing or belongs to another backup.
     */
    public static function join(array $parts, string $destination): void {
        ksort($parts, SORT_NATURAL);
        $expected = 0;
        $prefix = null;
        foreach (array_keys($parts) as $name) {
            if (count($parts) === 1) {
                break;
            }
            if (
                !preg_match(self::PATTERN, (string)$name, $match) || $match[3] === ''
                    || (int)$match[3] !== $expected++ || ($prefix ??= "{$match[1]}_{$match[2]}") !== "{$match[1]}_{$match[2]}"
            ) {
                throw new \UnexpectedValueException("A part is missing or does not belong here: $name");
            }
        }

        $out = fopen($destination, 'wb');
        foreach ($parts as $path) {
            $in = fopen($path, 'rb');
            if (!$in || stream_copy_to_stream($in, $out) !== filesize($path)) {
                throw new \UnexpectedValueException('Could not join the parts.');
            }
            fclose($in);
        }
        fclose($out);
    }
}
