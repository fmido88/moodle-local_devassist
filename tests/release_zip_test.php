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

use local_devassist\local\release_zip;

/**
 * Tests of the release archive.
 *
 * @package    local_devassist
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_devassist\local\release_zip
 */
final class release_zip_test extends \basic_testcase {
    public function test_the_archive_holds_the_release_files_only(): void {
        $base = make_request_directory();
        $root = "$base/demo";
        $files = [
            '.gitattributes' => "# c export-ignore\n/tests/lab export-ignore\n*.log export-ignore\n",
            '.git/config' => 'x',
            '.env' => 'x',
            'node_modules/a.js' => 'x',
            'tests/lab/x.php' => 'x',
            'tests/a_test.php' => 'x',
            'amd/build/a.min.js' => 'x',
            'sub/debug.log' => 'x',
            'version.php' => 'x',
        ];
        foreach ($files as $path => $content) {
            @mkdir(dirname("$root/$path"), 0777, true);
            file_put_contents("$root/$path", $content);
        }

        $zip = new release_zip('local_demo_plugin', $root);
        $zip->write("$base/a.zip");

        $archive = new \ZipArchive();
        $archive->open("$base/a.zip");
        $names = [];
        for ($i = 0; $i < $archive->numFiles; $i++) {
            $names[] = $archive->getNameIndex($i);
        }
        $archive->close();
        $this->assertEqualsCanonicalizing(
            ['demo_plugin/amd/build/a.min.js', 'demo_plugin/tests/a_test.php', 'demo_plugin/version.php'],
            $names
        );
    }
}
