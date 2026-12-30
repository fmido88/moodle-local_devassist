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

/**
 * The changed lines between two texts.
 *
 * @package    local_devassist
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class line_diff {
    /** @var int above this many line pairs the middle part is shown as replaced. */
    protected const LIMIT = 4000000;

    /**
     * Compare two texts line by line.
     *
     * @param string $old
     * @param string $new
     * @return array[] each item is [' ', '-' or '+', line number, line], the number is of the old text for '-'.
     */
    public static function compare(string $old, string $new): array {
        $a = preg_split('/\r\n|\r|\n/', $old);
        $b = preg_split('/\r\n|\r|\n/', $new);

        $start = 0;
        while ($start < count($a) && $start < count($b) && $a[$start] === $b[$start]) {
            $start++;
        }
        $end = 0;
        while ($end < count($a) - $start && $end < count($b) - $start && $a[count($a) - 1 - $end] === $b[count($b) - 1 - $end]) {
            $end++;
        }

        $result = [];
        for ($i = 0; $i < $start; $i++) {
            $result[] = [' ', $i + 1, $a[$i]];
        }
        $n = count($a) - $start - $end;
        $m = count($b) - $start - $end;
        $i = 0;
        $j = 0;
        if ($n && $m && $n * $m <= self::LIMIT) {
            // Length of the longest common lines from each pair of positions to the end.
            $length = [$n => new \SplFixedArray($m + 1)];
            for ($x = $n - 1; $x >= 0; $x--) {
                $length[$x] = new \SplFixedArray($m + 1);
                for ($y = $m - 1; $y >= 0; $y--) {
                    $length[$x][$y] = $a[$start + $x] === $b[$start + $y]
                        ? (int)$length[$x + 1][$y + 1] + 1
                        : max((int)$length[$x + 1][$y], (int)$length[$x][$y + 1]);
                }
            }
            while ($i < $n && $j < $m) {
                if ($a[$start + $i] === $b[$start + $j]) {
                    $result[] = [' ', $start + $j + 1, $b[$start + $j]];
                    $i++;
                    $j++;
                } else if ((int)$length[$i + 1][$j] >= (int)$length[$i][$j + 1]) {
                    $result[] = ['-', $start + $i + 1, $a[$start + $i]];
                    $i++;
                } else {
                    $result[] = ['+', $start + $j + 1, $b[$start + $j]];
                    $j++;
                }
            }
        }
        for (; $i < $n; $i++) {
            $result[] = ['-', $start + $i + 1, $a[$start + $i]];
        }
        for (; $j < $m; $j++) {
            $result[] = ['+', $start + $j + 1, $b[$start + $j]];
        }
        for ($k = count($b) - $end; $k < count($b); $k++) {
            $result[] = [' ', $k + 1, $b[$k]];
        }
        return $result;
    }

    /**
     * Html of the changed lines with a few lines around them.
     *
     * @param string $old
     * @param string $new
     * @param int $context
     * @return string
     */
    public static function render(string $old, string $new, int $context = 3): string {
        $lines = self::compare($old, $new);
        $show = [];
        foreach ($lines as $index => $line) {
            if ($line[0] !== ' ') {
                for ($i = max(0, $index - $context); $i <= min(count($lines) - 1, $index + $context); $i++) {
                    $show[$i] = true;
                }
            }
        }
        $classes = [' ' => '', '-' => 'alert-danger', '+' => 'alert-success'];
        $html = '';
        $last = -1;
        ksort($show);
        foreach (array_keys($show) as $index) {
            if ($last >= 0 && $index > $last + 1) {
                $html .= \html_writer::div('...', 'text-muted');
            }
            [$mark, $number, $text] = $lines[$index];
            $html .= \html_writer::div(s(sprintf('%5d %s ', $number, $mark) . $text), $classes[$mark]);
            $last = $index;
        }
        return \html_writer::div($html, 'border p-2 mb-3 overflow-auto', [
            'data-region' => 'difference',
            'style' => 'font-family: monospace; white-space: pre; direction: ltr; text-align: left;',
        ]);
    }
}
