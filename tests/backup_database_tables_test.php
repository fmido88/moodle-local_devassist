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
 * Tests of the database backup, it only reads the database.
 *
 * @package    local_devassist
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_devassist\local\backup\backup_database_tables
 */
final class backup_database_tables_test extends \advanced_testcase {
    /**
     * Run a backup and extract it again, without restoring anything.
     *
     * @param string $format
     * @return string directory of the extracted files.
     */
    private function backup_and_extract(string $format): string {
        $backup = new local\backup\backup_database_tables(true, false);
        $backup->set_format($format);
        $backup->set_chunk_size(local\backup\backup_base::MIN_CHUNK_SIZE);
        $backup->add_to_ignore('badge');
        $backup->process(false);

        $sets = local\backup_set::find(make_temp_directory('local_devassist'));
        $set = reset($sets);
        $this->assertSame('database_tables', $set->thing);
        $this->assertSame($format, $set->format);
        $this->assertGreaterThan(1, count($set->files));

        $restorer = new local\restore\restore_database_tables(true, false);
        $restorer->set_source($set->files);
        (new \ReflectionMethod($restorer, 'extract'))->invoke($restorer);
        array_map('unlink', $set->files);
        return local\restore\restore_database_tables::get_unzip_location();
    }

    /**
     * The formats to check.
     *
     * @return array
     */
    public static function format_provider(): array {
        return ['zip' => ['zip'], 'tar.gz' => ['tar.gz']];
    }

    /**
     * Every table except the ignored ones is written, empty tables included.
     *
     * @param string $format
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('format_provider')]
    public function test_backup(string $format): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $user = $this->getDataGenerator()->create_user(['firstname' => 'عربى', 'description' => "a 'quote'\nline"]);
        $DB->delete_records('user_preferences');

        $directory = $this->backup_and_extract($format);

        $tables = json_decode(file_get_contents("$directory/tables.json"), true);
        $this->assertContains('badge', $tables);
        $this->assertFileDoesNotExist("$directory/badge.json");
        $this->assertFileDoesNotExist("$directory/sessions.json");

        // Only the column names for an empty table.
        $this->assertCount(1, json_decode(file_get_contents("$directory/user_preferences.json")));

        $rows = json_decode(file_get_contents("$directory/user.json"), true);
        $columns = array_shift($rows);
        $rows = array_map(fn($row) => array_combine($columns, $row), $rows);
        $saved = array_column($rows, null, 'id')[$user->id];
        $this->assertSame('عربى', $saved['firstname']);
        $this->assertSame("a 'quote'\nline", $saved['description']);
    }
}
