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

use local_devassist\local\php_writer;

/**
 * Tests of the safe php file writer.
 *
 * @package    local_devassist
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_devassist\local\php_writer
 */
final class php_writer_test extends \basic_testcase {
    public function test_broken_or_refused_content_keeps_the_old_file(): void {
        $path = tempnam(sys_get_temp_dir(), 'test');
        file_put_contents($path, "<?php\n// Old.\n");

        $this->assertFalse(php_writer::write($path, "<?php\n\$a = 'broken;\n"));
        $this->assertFalse(php_writer::write($path, "<?php\n", fn() => false));
        $this->assertSame("<?php\n// Old.\n", file_get_contents($path));

        $this->assertTrue(php_writer::write($path, "<?php\n// New.\n", fn() => true));
        $this->assertSame("<?php\n// New.\n", file_get_contents($path));
        $this->assertSame([], glob($path . '.*'));
        unlink($path);
    }
}
