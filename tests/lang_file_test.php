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

namespace local_devassist;

use local_devassist\local\lang_file;

/**
 * Tests of the language file reader and writer.
 *
 * @package    local_devassist
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_devassist\local\lang_file
 */
final class lang_file_test extends \basic_testcase {
    /** @var string a file with comments, spaces and special characters. */
    private const SOURCE = <<<'PHP'
<?php
// Header.

defined('MOODLE_INTERNAL') || die();

$string['zeta'] = 'Ends with a backslash \\';
// About alpha.
$string['alpha'] = 'First line
    indented line ; with a semicolon';
$string['beta'] = "double " . 'joined'; // Trailing note.
$string['alpha:view'] = 'It\'s here';
PHP;

    public function test_sorting_keeps_values_and_comments(): void {
        $file = new lang_file(self::SOURCE);
        $file->sort();
        $content = $file->content(true);

        $this->assertSame(['alpha', 'alpha:view', 'beta', 'zeta'], $file->keys());
        $this->assertStringContainsString("// Header.", $content);
        $this->assertStringContainsString("// About alpha.\n\$string['alpha']", $content);
        $this->assertStringContainsString("// Trailing note.\n", $content);
        $this->assertStringContainsString("\n    indented line ; with a semicolon", $content);

        $path = tempnam(sys_get_temp_dir(), 'test');
        // A Windows checkout gives this file CRLF line ends, saving always writes LF.
        file_put_contents($path, str_replace("\r\n", "\n", self::SOURCE));
        $before = lang_file::load($path);
        $this->assertTrue($file->save($path, true));
        $this->assertEquals($before, lang_file::load($path));
        unlink($path);
    }

    public function test_new_values_are_escaped(): void {
        $file = new lang_file("<?php\n");
        $value = 'Quote \' and backslash \\';
        $file->set('tricky', $value);
        $path = tempnam(sys_get_temp_dir(), 'test');
        $this->assertTrue($file->save($path));
        $this->assertSame(['tricky' => $value], lang_file::load($path));
        unlink($path);
    }

    public function test_a_changed_value_is_not_saved(): void {
        $file = new class (self::SOURCE) extends lang_file {
            /**
             * Break the content as a faulty edit would.
             */
            public function damage(): void {
                unset($this->entries['beta']);
            }
        };
        $file->damage();
        $path = tempnam(sys_get_temp_dir(), 'test');
        $this->assertFalse($file->save($path));
        unlink($path);
    }

    public function test_code_between_strings_is_refused(): void {
        $this->expectException(\UnexpectedValueException::class);
        new lang_file("<?php\n\$string['a'] = 'a';\nif (true) {\n}\n\$string['b'] = 'b';\n");
    }
}
