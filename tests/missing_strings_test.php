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

/**
 * Tests of the language string finder.
 *
 * @package    local_devassist
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_devassist\missing_strings
 */
final class missing_strings_test extends \basic_testcase {
    public function test_missing_unused_and_untranslated(): void {
        $root = sys_get_temp_dir() . '/devassist_' . uniqid();
        $files = [
            'lang/en/local_demo.php' => "<?php\n\$string['pluginname'] = 'Demo';\n\$string['old'] = 'Old';\n"
                . "\$string['js'] = 'Js';\n",
            'lang/ar/local_demo.php' => "<?php\n\$string['pluginname'] = 'Demo';\n",
            'index.php' => "<?php\nget_string('new', 'local_demo');\n"
                . "\$PAGE->requires->strings_for_js(['js'], 'local_demo');\nnew \\lang_string('later', 'local_demo');\n",
            'amd/build/x.js' => "getString('built', 'local_demo');",
        ];
        foreach ($files as $path => $content) {
            @mkdir(dirname("$root/$path"), 0777, true);
            file_put_contents("$root/$path", $content);
        }

        $finder = new missing_strings('local_demo', 'ar', $root);
        $missing = $finder->get_missing_strings();
        sort($missing);
        $this->assertSame(['js///local_demo', 'later///local_demo', 'new///local_demo'], $missing);
        $this->assertSame(['old'], $finder->get_unused_strings());
        $this->assertSame(['old', 'js'], $finder->get_untranslated_strings());

        foreach (array_keys($files) as $path) {
            unlink("$root/$path");
        }
    }
}
