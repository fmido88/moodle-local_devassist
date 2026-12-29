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
 * Tests of the multi-site config files, in a temporary directory.
 *
 * @package    local_devassist
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::local_devassist_create_site_config
 */
final class configslib_test extends \basic_testcase {
    /** @var string temporary directory. */
    private string $root;

    /** @var object|null the real configuration. */
    private $realcfg;

    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once(__DIR__ . '/../configslib.php');

        $this->root = sys_get_temp_dir() . '/devassist_' . uniqid();
        mkdir("{$this->root}/public", 0777, true);
        file_put_contents("{$this->root}/public/version.php", "<?php \$branch = '502';");
        file_put_contents("{$this->root}/config.php", "<?php\n\$CFG->wwwroot = 'http://localhost/a';\n"
            . "\$CFG->dbname = 'one';\n\$CFG->dataroot = '/data/one';\nif (false) {\n    \$CFG->dbname = 'keep';\n}\n");

        // Only the copy is replaced, the real object is put back afterwards.
        $this->realcfg = $CFG ?? null;
        $CFG = (object)['dirroot' => "{$this->root}/public", 'wwwroot' => 'http://localhost/a', 'dbname' => 'one',
            'dataroot' => '/data/one'];
    }

    protected function tearDown(): void {
        global $CFG;
        $CFG = $this->realcfg;
        array_map('unlink', glob("{$this->root}/*.php"));
        unlink("{$this->root}/public/version.php");
        rmdir("{$this->root}/public");
        rmdir($this->root);
        parent::tearDown();
    }

    public function test_a_new_site_has_its_own_database_and_data(): void {
        $this->assertFalse(local_devassist_create_site_config('https://two.test', 'one', '/data/two'));
        $this->assertFalse(local_devassist_create_site_config('https://two.test', 'two', '/data/one/'));
        $this->assertTrue(local_devassist_create_site_config('https://two.test', 'two', '/data/two'));

        $content = file_get_contents("{$this->root}/config.two.test.php");
        $this->assertStringContainsString("\$CFG->wwwroot = 'https://two.test';", $content);
        $this->assertStringContainsString("\$CFG->dbname = 'two';", $content);
        $this->assertStringContainsString("    \$CFG->dbname = 'keep';", $content);
    }

    public function test_building_the_loader_keeps_config_and_its_copy(): void {
        $this->assertTrue(local_devassist_put_dynamic_config());
        $this->assertTrue(local_devassist_is_dynamic_config());
        $this->assertFileExists("{$this->root}/config-backup000.php");
        $this->assertFileExists("{$this->root}/config.localhost..a.php");
    }
}
