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

/**
 * Tests of the lock on the tools which run or write code.
 *
 * @package    local_devassist
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_devassist\common
 */
final class code_tools_test extends \advanced_testcase {
    public function test_only_config_php_allows_the_code_tools(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->config_php_settings['local_devassist_allowcodetools'] = false;
        $this->assertFalse(common::code_tools_allowed());

        // A value saved in the database is not enough.
        set_config('local_devassist_allowcodetools', 1);
        $this->assertFalse(common::code_tools_allowed());

        $CFG->config_php_settings['local_devassist_allowcodetools'] = true;
        $this->assertTrue(common::code_tools_allowed());
    }

    public function test_locked_tools_stop_the_request(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('devtoolsenabled', 1, 'local_devassist');
        $CFG->config_php_settings['local_devassist_allowcodetools'] = false;

        $this->expectException(\moodle_exception::class);
        common::require_code_tools();
    }
}
