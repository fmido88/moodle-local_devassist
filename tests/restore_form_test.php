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
 * Tests of the restore form, nothing is restored.
 *
 * @package    local_devassist
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_devassist\form\restore
 */
final class restore_form_test extends \advanced_testcase {
    /**
     * Put files in a draft area of the current user.
     *
     * @param string[] $names
     * @return int the draft item id.
     */
    private function draft(array $names): int {
        global $USER;
        $itemid = file_get_unused_draft_itemid();
        foreach ($names as $name) {
            get_file_storage()->create_file_from_string([
                'contextid' => \context_user::instance($USER->id)->id, 'component' => 'user', 'filearea' => 'draft',
                'itemid' => $itemid, 'filepath' => '/', 'filename' => $name,
            ], 'content');
        }
        return $itemid;
    }

    /**
     * Validate submitted values.
     *
     * @param int $draft
     * @param string $type
     * @return array errors.
     */
    private function validate(int $draft, string $type = ''): array {
        return (new form\restore())->validation(['set' => '', 'archives' => $draft, 'type' => $type], []);
    }

    public function test_uploaded_files_tell_their_type(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $draft = $this->draft(['files_1700000000_chunk_0000.zip']);

        [$type, $source] = form\restore::get_source((object)['set' => '', 'archives' => $draft, 'type' => '']);

        $this->assertSame('files', $type);
        $this->assertSame(['files_1700000000_chunk_0000.zip'], array_keys($source));
        $this->assertSame([], $this->validate($draft));
    }

    public function test_wrong_input_is_refused(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $this->assertArrayHasKey('archives', $this->validate($this->draft([])));
        $this->assertArrayHasKey('type', $this->validate($this->draft(['database_tables_1700000000_chunk_0000.zip']), 'plugins'));
        $this->assertArrayHasKey('type', $this->validate($this->draft(['renamed.zip'])));
        $this->assertSame([], $this->validate($this->draft(['renamed.zip']), 'files'));
    }
}
