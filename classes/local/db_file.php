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

use PhpToken;
use UnexpectedValueException;

/**
 * Changes single entries of the array of a db file, everything else is left as it was written.
 *
 * Works on text with unix line ends.
 *
 * @package    local_devassist
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class db_file {
    /** @var array[] file and variable of every kind of list. */
    public const KINDS = [
        'tasks' => ['db/tasks.php', 'tasks'],
        'observers' => ['db/events.php', 'observers'],
        'hooks' => ['db/hooks.php', 'callbacks'],
        'functions' => ['db/services.php', 'functions'],
        'services' => ['db/services.php', 'services'],
        'messages' => ['db/messages.php', 'messageproviders'],
        'caches' => ['db/caches.php', 'definitions'],
    ];

    /**
     * Construct.
     *
     * @param string $variable name of the array, without the dollar.
     */
    public function __construct(
        /** @var string variable */
        protected string $variable,
    ) {
    }

    /**
     * Where the array and its entries are.
     *
     * @param string $content of the file.
     * @return array|null null unless the file sets the variable once, to an array written out in full.
     */
    protected function parse(string $content): ?array {
        try {
            $tokens = PhpToken::tokenize($content, TOKEN_PARSE);
        } catch (\ParseError $e) {
            return null;
        }
        $code = array_values(array_filter($tokens, fn($token) => !$token->isIgnorable()));
        $uses = array_keys(array_filter($code, fn($token) => $token->is(T_VARIABLE) && $token->text === "\${$this->variable}"));
        if (count($uses) !== 1) {
            return null;
        }
        $i = $uses[0] + 1;
        if (($code[$i]->text ?? '') !== '=') {
            return null;
        }
        $i++;
        if (($code[$i] ?? null)?->is(T_ARRAY)) {
            $i++;
        }
        if (!in_array($code[$i]->text ?? '', ['[', '('], true)) {
            return null;
        }

        $open = $code[$i];
        $position = array_search($open, $tokens, true);
        $depth = 0;
        $entries = [];
        $start = null;
        $end = null;
        $close = null;
        for ($t = $position + 1; $t < count($tokens); $t++) {
            $token = $tokens[$t];
            if ($token->is(T_WHITESPACE)) {
                continue;
            }
            $text = $token->text;
            if ($depth === 0 && ($text === ']' || $text === ')')) {
                $close = $token->pos;
                break;
            }
            if ($depth === 0 && $text === ',') {
                if ($end === null) {
                    return null;
                }
                $after = $token->pos + 1;
                // A comment on the line of the comma belongs to this entry.
                if (preg_match('~\G[ \t]*(//|\#(?!\[))[^\n]*~', $content, $found, 0, $after)) {
                    $after += strlen($found[0]);
                    while (isset($tokens[$t + 1]) && $tokens[$t + 1]->pos < $after) {
                        $t++;
                    }
                }
                $entries[] = ['start' => $start, 'end' => $end, 'after' => $after, 'comma' => true];
                $start = $end = null;
                continue;
            }
            $start ??= $token->pos;
            if (!$token->isIgnorable()) {
                $end = $token->pos + strlen($text);
            }
            if (in_array($text, ['[', '(', '{', '${'], true) || $token->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                $depth++;
            } else if (in_array($text, [']', ')', '}'], true)) {
                $depth--;
            }
        }
        if ($close === null) {
            return null;
        }
        if ($end !== null) {
            $entries[] = ['start' => $start, 'end' => $end, 'after' => $end, 'comma' => false];
        }
        return ['open' => $open->pos + 1, 'close' => $close, 'entries' => $entries];
    }

    /**
     * Whether the entries of this file can be changed one by one.
     *
     * @param string $content
     * @return bool
     */
    public function editable(string $content): bool {
        return $this->parse($content) !== null;
    }

    /**
     * The entries as written.
     *
     * @param string $content
     * @return string[]
     */
    public function entries(string $content): array {
        $parsed = $this->parsed($content);
        return array_map(fn($entry) => substr($content, $entry['start'], $entry['end'] - $entry['start']), $parsed['entries']);
    }

    /**
     * Replace the code of one entry.
     *
     * @param string $content
     * @param int $index
     * @param string $code
     * @return string
     */
    public function replace(string $content, int $index, string $code): string {
        $parsed = $this->parsed($content);
        $entry = $parsed['entries'][$index] ?? throw new UnexpectedValueException('No such entry');
        $new = substr_replace($content, $this->clean($code), $entry['start'], $entry['end'] - $entry['start']);
        return $this->verify($content, $new, count($parsed['entries']));
    }

    /**
     * Remove one entry with the comments which belong to it.
     *
     * @param string $content
     * @param int $index
     * @return string
     */
    public function delete(string $content, int $index): string {
        $parsed = $this->parsed($content);
        $entry = $parsed['entries'][$index] ?? throw new UnexpectedValueException('No such entry');
        $from = $entry['start'];
        $to = $entry['after'];
        $line = strrpos(substr($content, 0, $from), "\n");
        if ($line !== false && trim(substr($content, $line, $from - $line)) === '') {
            $from = $line;
        }
        $new = substr($content, 0, $from) . substr($content, $to);
        return $this->verify($content, $new, count($parsed['entries']) - 1);
    }

    /**
     * Add an entry at the end of the array.
     *
     * @param string $content
     * @param string $code of the entry, with its key if it has one.
     * @return string
     */
    public function append(string $content, string $code): string {
        // A file which lacks the array gets an empty one.
        if (!preg_match('/\$' . $this->variable . '\b/', $content)) {
            $content = rtrim($content) . "\n\n\${$this->variable} = [\n];\n";
        }
        $parsed = $this->parsed($content);
        $count = count($parsed['entries']);
        $original = $content;
        $close = $parsed['close'];

        $last = $count ? $parsed['entries'][$count - 1] : null;
        if ($last && !$last['comma']) {
            $content = substr_replace($content, ',', $last['end'], 0);
            $close++;
        }
        $entry = '    ' . preg_replace('/\n(?=[^\n])/', "\n    ", $this->clean($code)) . ",\n";
        $line = strrpos(substr($content, 0, $close), "\n");
        if ($line !== false && trim(substr($content, $line, $close - $line)) === '') {
            $content = substr_replace($content, $entry, $line + 1, 0);
        } else {
            $content = substr_replace($content, "\n" . $entry, $close, 0);
        }
        return $this->verify($original, $content, $count + 1);
    }

    /**
     * Code of one entry without the comma after it.
     *
     * @param string $code
     * @return string
     */
    protected function clean(string $code): string {
        $code = rtrim(trim(str_replace(["\r\n", "\r"], "\n", $code)), ", \n");
        if ($code === '') {
            throw new UnexpectedValueException('The entry is empty');
        }
        return $code;
    }

    /**
     * The parsed file, or an error.
     *
     * @param string $content
     * @return array
     */
    protected function parsed(string $content): array {
        return $this->parse($content)
            ?? throw new UnexpectedValueException("\${$this->variable} is not an array written out in full");
    }

    /**
     * Refuse a result in which the change reached outside the entry.
     *
     * @param string $old
     * @param string $new
     * @param int $count expected number of entries.
     * @return string the new content.
     */
    protected function verify(string $old, string $new, int $count): string {
        $before = $this->parsed($old);
        $after = $this->parse($new);
        if (
            $after === null || count($after['entries']) !== $count
                || substr($old, 0, $before['open']) !== substr($new, 0, $after['open'])
                || substr($old, $before['close']) !== substr($new, $after['close'])
        ) {
            throw new UnexpectedValueException('This code is not one entry of the array');
        }
        return $new;
    }
}
