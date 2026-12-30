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
 * Every page which changes something must check the request first, runs without a site.
 *
 * @package    local_devassist
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class page_requests_test extends \basic_testcase {
    /**
     * The pages and the first change each of them can make.
     *
     * @return array
     */
    public static function page_provider(): array {
        return [
            ['testcode.php', 'eval($code)'],
            ['editpluginserverfiles.php', '->save('],
            ['multisite.php', 'local_devassist_create_site_config('],
            ['multisite.php', 'local_devassist_delete_site_config('],
            ['multisite.php', 'local_devassist_save_site_config('],
            ['cap_edit.php', '$changes->apply('],
            ['dbfiles.php', '$changes->apply('],
            ['addpart.php', '$changes->apply('],
        ];
    }

    /**
     * The check comes before the change.
     *
     * @dataProvider page_provider
     * @param string $page
     * @param string $change
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('page_provider')]
    public function test_request_is_checked(string $page, string $change): void {
        $source = file_get_contents(__DIR__ . '/../' . $page);
        $position = strpos($source, $change);
        $this->assertNotFalse($position);
        $this->assertStringContainsString('common::require_post_action();', substr($source, 0, $position));
        $this->assertStringContainsString('common::require_code_tools();', substr($source, 0, $position));
    }
}
