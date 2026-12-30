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

namespace local_devassist;

use local_devassist\local\line_diff;
use local_devassist\local\plugin_files;

/**
 * Tests of the files which may be edited.
 *
 * @package    local_devassist
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_devassist\local\plugin_files
 * @covers     \local_devassist\local\line_diff
 */
final class plugin_files_test extends \advanced_testcase {
    /**
     * A small plugin in a new directory.
     *
     * @return array [plugin_files, its directory]
     */
    private function plugin(): array {
        $base = make_request_directory();
        $root = "$base/demo";
        $files = [
            'lib.php' => "<?php\r\n\$a = 1;\r\n",
            'db/install.xml' => '<XMLDB></XMLDB>',
            'templates/a.mustache' => '{{a}}',
            'thirdpartylibs.xml' => '<libraries><library><location>extlib</location></library></libraries>',
            'extlib/x.php' => '<?php',
            'amd/build/a.min.js' => 'a',
            '.git/config' => 'x',
            '.hidden.php' => '<?php',
            'node_modules/a/index.js' => 'a',
            'pix/icon.png' => 'png',
        ];
        foreach ($files as $path => $content) {
            @mkdir(dirname("$root/$path"), 0777, true);
            file_put_contents("$root/$path", $content);
        }
        file_put_contents("$base/outside.php", '<?php');
        return [new plugin_files('local_demo', $root, "$base/history"), $root];
    }

    public function test_only_source_files_of_the_plugin_are_listed(): void {
        [$files] = $this->plugin();
        $this->assertSame(['db/install.xml', 'lib.php', 'templates/a.mustache', 'thirdpartylibs.xml'], $files->files());

        foreach (['../outside.php', 'extlib/x.php', '.hidden.php', '/lib.php', 'db/../lib.php', 'none.php'] as $refused) {
            try {
                $files->read($refused);
                $this->fail($refused);
            } catch (\moodle_exception $e) {
                $this->assertSame('filenoteditable', $e->errorcode);
            }
        }
    }

    public function test_saving_keeps_line_ends_and_the_old_content(): void {
        [$files, $root] = $this->plugin();
        $old = $files->read('lib.php');

        $files->save('lib.php', "<?php\n\$a = 2;\n", sha1($old));

        $this->assertSame("<?php\r\n\$a = 2;\r\n", file_get_contents("$root/lib.php"));
        $copies = $files->copies('lib.php');
        $this->assertCount(1, $copies);
        $this->assertSame($old, $files->read_copy('lib.php', (string)array_key_first($copies)));
        $this->assertSame([], glob("$root/*.tmp"));

        $this->expectException(\moodle_exception::class);
        $files->read_copy('lib.php', '../../demo/lib.php');
    }

    public function test_bad_or_stale_content_is_not_saved(): void {
        [$files, $root] = $this->plugin();
        $old = $files->read('lib.php');

        foreach ([["<?php\nif (", sha1($old), 'syntaxerror'], ["<?php\n", sha1('other'), 'filechanged']] as [$new, $hash, $code]) {
            try {
                $files->save('lib.php', $new, $hash);
                $this->fail($code);
            } catch (\moodle_exception $e) {
                $this->assertSame($code, $e->errorcode);
            }
        }
        $this->assertSame($old, file_get_contents("$root/lib.php"));
        $this->assertSame([], $files->copies('lib.php'));

        $this->assertNotNull(plugin_files::syntax_error('a.xml', '<a><b></a>'));
        $this->assertNotNull(plugin_files::syntax_error('a.json', '{a}'));
        $this->assertNull(plugin_files::syntax_error('a.md', '{a}'));
    }

    public function test_standard_plugins_are_refused(): void {
        $this->expectException(\moodle_exception::class);
        new plugin_files('mod_forum');
    }

    public function test_difference_of_two_texts(): void {
        $this->assertSame(
            [[' ', 1, 'a'], ['-', 2, 'b'], ['+', 2, 'c'], [' ', 3, 'd'], ['+', 4, 'e']],
            line_diff::compare("a\nb\nd", "a\r\nc\r\nd\r\ne")
        );
        $this->assertStringContainsString('&lt;script', line_diff::render('', '<script>'));
    }
}
