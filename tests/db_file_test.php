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

use local_devassist\local\change_set;
use local_devassist\local\db_file;
use local_devassist\local\plugin_files;

/**
 * Tests of the db file entries and of writing several files.
 *
 * @package    local_devassist
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_devassist\local\db_file
 * @covers     \local_devassist\local\change_set
 */
final class db_file_test extends \advanced_testcase {
    /** @var string a file with the things which must survive. */
    private const FILE = "<?php\n// Head.\n\$tasks = [\n    // First.\n    [\n        'classname' => 'a',\n"
        . "        'minute' => MINSECS,\n    ], // Kept with the first.\n    ['classname' => 'b,]'] // Second.\n];\n// Tail.\n";

    public function test_entries_change_alone(): void {
        $file = new db_file('tasks');
        $entries = $file->entries(self::FILE);
        $this->assertCount(2, $entries);
        $this->assertStringStartsWith('// First.', $entries[0]);
        $this->assertStringContainsString('MINSECS', $entries[0]);
        $this->assertSame("['classname' => 'b,]']", $entries[1]);

        $added = $file->append(self::FILE, "[\n    'classname' => 'c',\n],");
        $expected = "['classname' => 'b,]'], // Second.\n    [\n        'classname' => 'c',\n    ],\n];\n";
        $this->assertStringContainsString($expected, $added);
        $this->assertCount(3, $file->entries($added));

        $deleted = $file->delete(self::FILE, 0);
        $this->assertStringNotContainsString('First', $deleted);
        $this->assertStringContainsString("\$tasks = [\n    ['classname' => 'b,]'] // Second.\n];", $deleted);

        $replaced = $file->replace(self::FILE, 1, "['classname' => 'd']");
        $this->assertStringContainsString("['classname' => 'd'] // Second.\n", $replaced);
    }

    public function test_other_forms_of_arrays(): void {
        $file = new db_file('tasks');
        $this->assertSame([], $file->entries("<?php\n\$tasks = [];\n"));
        $this->assertSame("<?php\n\$tasks = [\n    'x' => 1,\n];\n", $file->append("<?php\n\$tasks = [];\n", "'x' => 1"));
        $this->assertSame(["'a'", "'b'"], $file->entries("<?php\n\$tasks = array('a', 'b');\n"));
        $this->assertSame("<?php\n\n\$tasks = [\n    'x',\n];\n", $file->append("<?php\n", "'x'"));
        $this->assertFalse($file->editable("<?php\n\$tasks = get_tasks();\n"));
        $this->assertFalse($file->editable("<?php\n\$tasks = [];\n\$tasks[] = 1;\n"));
    }

    public function test_code_which_leaves_the_entry_is_refused(): void {
        $file = new db_file('tasks');
        $this->expectException(\UnexpectedValueException::class);
        $file->replace(self::FILE, 1, "1]; die(); \$x = [2");
    }

    public function test_several_files_are_written_together(): void {
        $this->resetAfterTest();
        $root = make_request_directory() . '/demo';
        mkdir("$root/db", 0777, true);
        file_put_contents("$root/db/tasks.php", "<?php\r\n\$tasks = [];\r\n");

        $changes = new change_set(new plugin_files('local_demo', $root, make_request_directory()));
        $changes->put('classes/task/a.php', "<?php\n");
        $changes->put('db/tasks.php', "<?php\n\$tasks = ['a'];\n");
        $this->assertFileDoesNotExist("$root/classes/task/a.php");
        $fingerprint = $changes->fingerprint();

        // Someone else edits the file in between.
        file_put_contents("$root/db/tasks.php", "<?php\r\n\$tasks = ['b'];\r\n");
        try {
            $changes->apply($fingerprint);
            $this->fail('A changed file was overwritten');
        } catch (\moodle_exception $e) {
            $this->assertSame('filechanged', $e->errorcode);
        }
        $this->assertFileDoesNotExist("$root/classes/task/a.php");

        $changes->apply($changes->fingerprint());
        $this->assertSame("<?php\n", file_get_contents("$root/classes/task/a.php"));
        $this->assertSame("<?php\r\n\$tasks = ['a'];\r\n", file_get_contents("$root/db/tasks.php"));
    }

    public function test_new_files_stay_inside_the_places_of_code(): void {
        $root = make_request_directory() . '/demo';
        mkdir($root);
        $files = new plugin_files('local_demo', $root, make_request_directory());
        foreach (['../x.php', 'classes/../../x.php', 'evil.php', 'db/x.txt'] as $file) {
            try {
                $files->create($file, '<?php');
                $this->fail("$file was written");
            } catch (\moodle_exception $e) {
                $this->assertSame('filenoteditable', $e->errorcode);
            }
        }
    }
}
