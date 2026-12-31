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
 * Reads and rewrites a language file without changing the text of its strings or losing comments.
 *
 * @package    local_devassist
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lang_file {
    /** @var array the strings the file must have after saving. */
    protected array $expected = [];

    /** @var string everything before the first string. */
    protected string $header = '';

    /** @var array<string, string> source of each string statement with its comments, keyed by identifier. */
    protected array $entries = [];

    /** @var string everything after the last string. */
    protected string $footer = '';

    /**
     * Parse the content of a language file.
     *
     * @param string $content
     * @throws \UnexpectedValueException if there is other code between the strings, which sorting would move.
     */
    public function __construct(string $content) {
        $content = str_replace(["\r\n", "\r"], "\n", $content);
        // Taken from the original, so a parsing mistake is caught when saving.
        $this->expected = self::evaluate($content);
        $tokens = token_get_all($content, TOKEN_PARSE);
        $count = count($tokens);
        $text = fn($token) => is_array($token) ? $token[1] : $token;

        $pending = '';
        for ($i = 0; $i < $count; $i++) {
            if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_VARIABLE || $tokens[$i][1] !== '$string') {
                $pending .= $text($tokens[$i]);
                continue;
            }

            $statement = '';
            $key = null;
            $depth = 0;
            for (; $i < $count; $i++) {
                $token = $tokens[$i];
                $statement .= $text($token);
                if ($key === null && is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING) {
                    $key = substr($token[1], 1, -1);
                }
                if ($token === '(' || $token === '[') {
                    $depth++;
                } else if ($token === ')' || $token === ']') {
                    $depth--;
                } else if ($token === ';' && $depth === 0) {
                    break;
                }
            }

            // A comment on the same line belongs to this string.
            while (
                $i + 1 < $count && is_array($tokens[$i + 1])
                    && in_array($tokens[$i + 1][0], [T_WHITESPACE, T_COMMENT])
            ) {
                $next = $tokens[$i + 1][1];
                if ($tokens[$i + 1][0] === T_WHITESPACE && str_contains($next, "\n")) {
                    break;
                }
                $statement .= rtrim($next, "\n");
                $i++;
            }

            if (!$this->entries) {
                $this->header = rtrim($pending);
                $pending = '';
            } else if (preg_replace('#/\*.*?\*/|(//|\#)[^\n]*|\s+#s', '', $pending) !== '') {
                throw new \UnexpectedValueException('There is code between the strings.');
            }

            // Keep the later of two strings with one identifier, as php does.
            unset($this->entries[$key]);
            $this->entries[$key] = ltrim($pending . $statement);
            $pending = '';
        }

        if ($this->entries) {
            $this->footer = trim($pending);
        } else {
            $this->header = rtrim($pending);
        }
    }

    /**
     * Get the identifiers in the file.
     *
     * @return string[]
     */
    public function keys(): array {
        return array_map('strval', array_keys($this->entries));
    }

    /**
     * Sort the strings by identifier.
     */
    public function sort(): void {
        ksort($this->entries, SORT_STRING);
    }

    /**
     * Add or replace a string.
     *
     * @param string $key
     * @param string $value
     */
    public function set(string $key, string $value): void {
        if (!preg_match('/^[a-zA-Z][a-zA-Z0-9\.:\/_-]*$/', $key)) {
            throw new \UnexpectedValueException("Invalid string identifier $key");
        }
        $this->expected[$key] = $value;
        $this->entries[$key] = '$string[' . var_export($key, true) . '] = ' . var_export($value, true) . ';';
    }

    /**
     * Get the new content of the file.
     *
     * @param bool $spaces add an empty line between identifiers starting with different letters.
     * @return string
     */
    public function content(bool $spaces = false): string {
        $output = $this->header === '' ? "<?php\n\n" : $this->header . "\n\n";
        $previous = null;
        foreach ($this->entries as $key => $statement) {
            $first = strtolower(substr((string)$key, 0, 1));
            if ($spaces && $previous !== null && $first !== $previous) {
                $output .= "\n";
            }
            $previous = $first;
            $output .= $statement . "\n";
        }
        if ($this->footer !== '') {
            $output .= "\n" . $this->footer . "\n";
        }
        return $output;
    }

    /**
     * Save to a file. The strings of the new file are compared with the expected ones first.
     *
     * @param string $path
     * @param bool $spaces
     * @return bool
     */
    public function save(string $path, bool $spaces = false): bool {
        $expected = $this->expected;
        return php_writer::write($path, $this->content($spaces), fn($temp) => self::load($temp) == $expected);
    }

    /**
     * Get the strings of a language file.
     *
     * @param string $path
     * @return array
     */
    public static function load(string $path): array {
        $string = [];
        include($path);
        return $string;
    }

    /**
     * Get the strings defined by the content of a language file.
     *
     * @param string $content
     * @return array
     */
    protected static function evaluate(string $content): array {
        $temp = tempnam(sys_get_temp_dir(), 'lang');
        file_put_contents($temp, $content);
        try {
            return self::load($temp);
        } finally {
            unlink($temp);
        }
    }
}
