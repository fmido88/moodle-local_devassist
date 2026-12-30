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
 * Tests of the check of requests which change something.
 *
 * @package    local_devassist
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_devassist\common::require_post_action
 */
final class common_request_test extends \advanced_testcase {
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST['sesskey'] = sesskey();
        global $CFG;
        $CFG->config_php_settings['local_devassist_allowcodetools'] = true;
    }

    protected function tearDown(): void {
        unset($_SERVER['REQUEST_METHOD'], $_POST['sesskey']);
        parent::tearDown();
    }

    public function test_a_form_of_a_manager_is_accepted(): void {
        common::require_post_action();
        $this->expectNotToPerformAssertions();
    }

    public function test_a_link_is_refused(): void {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $this->expectException(\moodle_exception::class);
        common::require_post_action();
    }

    public function test_a_wrong_session_key_is_refused(): void {
        $_POST['sesskey'] = 'wrong';
        $this->expectException(\moodle_exception::class);
        common::require_post_action();
    }

    public function test_a_normal_user_is_refused(): void {
        $this->setUser($this->getDataGenerator()->create_user());
        $_POST['sesskey'] = sesskey();
        global $CFG;
        $CFG->config_php_settings['local_devassist_allowcodetools'] = true;
        $this->expectException(\required_capability_exception::class);
        common::require_post_action();
    }
}
