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

use local_devassist\local\plugin_info;

/**
 * Tests of the page about one plugin.
 *
 * @package    local_devassist
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_devassist\local\plugin_info
 */
final class plugin_info_test extends \advanced_testcase {
    public function test_what_the_plugin_adds_is_listed(): void {
        $root = \core_component::get_component_directory('local_devassist');
        $plugin = new plugin_info('local_devassist', $root);

        $this->assertSame($root, $plugin->about()['about_path']);
        $this->assertSame([], $plugin->tables());
        $this->assertGreaterThan(50, $plugin->strings());

        $forum = new plugin_info('mod_forum', \core_component::get_component_directory('mod_forum'));
        $this->assertContains('mod/forum:viewdiscussion', $forum->capabilities());
        $this->assertContains('forum', array_column($forum->tables(), 0));
        $this->assertNotEmpty($forum->events());
        $this->assertNotEmpty($forum->tasks());
        $this->assertNotEmpty($forum->functions());
    }

    public function test_installed_core_plugin_matches_its_tables_and_strings(): void {
        $root = \core_component::get_component_directory('mod_forum');
        $this->assertSame([], (new local\site_check('mod_forum', $root))->run());
    }

    public function test_only_log_lines_about_the_plugin_are_shown(): void {
        $log = make_request_directory() . '/php.log';
        file_put_contents($log, "a local_demo problem\nlocal_demo2 problem\nError in C:\\site\\local\\demo\\lib.php\nother\n");

        $plugin = new plugin_info('local_demo', 'C:\\site\\local\\demo');
        $this->assertSame(['a local_demo problem', 'Error in C:\\site\\local\\demo\\lib.php'], $plugin->errors($log));
        $this->assertNull($plugin->errors("$log.none"));
    }
}
