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

use local_devassist\local\tool_list;

/**
 * Tests of the tool pages.
 *
 * @package    local_devassist
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_devassist\local\tool_list
 */
final class tool_list_test extends \advanced_testcase {
    public function test_the_menu_has_two_links(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('devtoolsenabled', 1, 'local_devassist');

        $visible = [];
        foreach (admin_get_root(true, false)->locate('local_devassist_pages')->get_children() as $page) {
            if (!$page->is_hidden()) {
                $visible[] = $page->name;
            }
        }
        $this->assertSame(['local_devassist_backuptools', 'local_devassist_developing'], $visible);
    }

    public function test_tools_which_cannot_be_opened_say_why(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->config_php_settings['local_devassist_allowcodetools'] = false;
        set_config('devtoolsenabled', 0, 'local_devassist');

        $tools = tool_list::development();
        foreach ($tools['section_code'] as [, $url, $reason]) {
            $this->assertNull($url);
            $this->assertSame(get_string('enabledevtools_error', 'local_devassist'), $reason);
        }
        // The course reset needs neither of the two.
        $this->assertNotNull($tools['section_site'][0][1]);

        set_config('devtoolsenabled', 1, 'local_devassist');
        $tools = tool_list::development();
        $this->assertNotNull($tools['section_plugin'][0][1]);
        $this->assertSame(get_string('codetoolslocked', 'local_devassist'), $tools['section_code'][0][2]);
    }
}
