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

use local_devassist\local\release_check;

/**
 * Tests of the release check.
 *
 * @package    local_devassist
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_devassist\local\release_check
 */
final class release_check_test extends \basic_testcase {
    public function test_forgotten_things_are_found(): void {
        $root = sys_get_temp_dir() . '/devassist_' . uniqid();
        $files = [
            'version.php' => "<?php\n\$plugin->component = 'local_other';\n\$plugin->version = 1;\n"
                . "\$plugin->requires = 1;\n\$plugin->maturity = 1;\n\$plugin->release = '1';\n// \$plugin->supported = [];\n",
            'index.php' => "<?php\n// var_dump(1);\nvar_dump(2);\n\$x->error_log(3);\n",
            'amd/src/a.js' => "console.log(1);\n",
        ];
        foreach ($files as $path => $content) {
            @mkdir(dirname("$root/$path"), 0777, true);
            file_put_contents("$root/$path", $content);
        }

        $problems = (new release_check('local_demo', $root))->run();
        $this->assertEqualsCanonicalizing([
            ['check_version', 'supported'],
            ['check_component', 'local_other'],
            ['check_privacy', ''],
            ['check_build', 'amd/src/a.js'],
            ['check_debug', 'amd/src/a.js'],
            ['check_debug', 'index.php:3'],
        ], $problems);

        foreach (array_keys($files) as $path) {
            unlink("$root/$path");
        }
    }

    public function test_upgrade_steps_and_old_builds_are_found(): void {
        $root = sys_get_temp_dir() . '/devassist_' . uniqid();
        $files = [
            'version.php' => "<?php\n\$plugin->component = 'local_demo';\n\$plugin->version = 2026010200;\n"
                . "\$plugin->requires = 1;\n\$plugin->supported = [1, 1];\n\$plugin->maturity = 1;\n\$plugin->release = '1';\n",
            'classes/privacy/provider.php' => '<?php',
            'db/upgrade.php' => "<?php\nif (\$oldversion < 2026010100) {\n}\nif (\$oldversion < 2026010300) {\n"
                . "    upgrade_plugin_savepoint(true, 2026010300, 'local', 'demo');\n}\n",
            'amd/src/old.js' => "new\n",
            'amd/build/old.min.js' => 'x',
            'amd/build/old.min.js.map' => json_encode(['sourcesContent' => ["old\n"]]),
            'amd/src/same.js' => "same\r\n",
            'amd/build/same.min.js' => 'x',
            'amd/build/same.min.js.map' => json_encode(['sourcesContent' => ["same\n"]]),
        ];
        foreach ($files as $path => $content) {
            @mkdir(dirname("$root/$path"), 0777, true);
            file_put_contents("$root/$path", $content);
        }

        $this->assertEqualsCanonicalizing([
            ['check_stale', 'amd/src/old.js'],
            ['check_savepoint', '2026010100'],
            ['check_savepointfuture', '2026010300'],
        ], (new release_check('local_demo', $root))->run());

        foreach (array_keys($files) as $path) {
            unlink("$root/$path");
        }
    }
}
