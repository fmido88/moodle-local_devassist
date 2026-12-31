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
 * Tests of the database restore. They replace records, so they only run on a throwaway database.
 *
 * @package    local_devassist
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_devassist\local\restore\restore_database_tables
 */
final class restore_database_tables_test extends \advanced_testcase {
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        if (!str_starts_with($CFG->dbname, 'devassist_lab')) {
            $this->markTestSkipped("Restore tests only run on a devassist_lab database, not on {$CFG->dbname}.");
        }
        $this->resetAfterTest();
    }

    /**
     * Write table files to a new directory.
     *
     * @param array $files file contents keyed by table name.
     * @return array{0: local\restore\restore_database_tables, 1: string} the restorer and the directory.
     */
    private function prepare(array $files): array {
        $directory = make_request_directory();
        foreach ($files as $table => $content) {
            file_put_contents("$directory/$table.json", is_string($content) ? $content : json_encode($content));
        }
        return [new local\restore\restore_database_tables(false, false), $directory];
    }

    /**
     * Restore one table.
     *
     * @param string $table
     * @param mixed $content
     * @return bool
     */
    private function restore_table(string $table, $content): bool {
        [$restorer, $directory] = $this->prepare([$table => $content]);
        return (new \ReflectionMethod($restorer, 'restore_single_table'))->invoke($restorer, $table, "$directory/$table.json");
    }

    public function test_records_replace_the_table(): void {
        global $DB;
        $DB->insert_record('user_preferences', ['userid' => 2, 'name' => 'old', 'value' => '1']);

        $this->assertTrue($this->restore_table('user_preferences', [
            ['id', 'userid', 'name', 'value', 'notacolumn'],
            [500, 2, 'kept', 'عربى', 'x'],
        ]));

        $records = $DB->get_records('user_preferences');
        $this->assertSame([500], array_keys($records));
        $this->assertSame('عربى', $records[500]->value);
    }

    public function test_missing_tables_and_sessions_are_skipped(): void {
        $this->assertFalse($this->restore_table('not_a_table', [['id']]));
        $this->assertFalse($this->restore_table('sessions', [['id']]));
    }

    public function test_a_damaged_file_is_refused(): void {
        $this->expectException(\moodle_exception::class);
        $this->restore_table('user_preferences', '[["id","userid"],[1,');
    }

    public function test_a_failed_restore_changes_nothing(): void {
        global $DB;
        // The rollback of the restore must not be nested in the transaction of the test.
        $this->preventResetByRollback();
        $DB->insert_record('user_preferences', ['userid' => 2, 'name' => 'old', 'value' => '1']);
        $before = $DB->get_records('user_preferences');

        // The second record repeats the id of the first.
        [$restorer, $directory] = $this->prepare(['user_preferences' => [
            ['id', 'userid', 'name', 'value'], [7, 2, 'a', '1'], [7, 2, 'b', '1'],
        ]]);
        $restorer = new class ($directory) extends local\restore\restore_database_tables {
            /** @var string */
            public static string $directory;

            /**
             * Use the given folder.
             *
             * @param string $directory folder with the table files.
             */
            public function __construct(string $directory) {
                parent::__construct(false, false);
                self::$directory = $directory;
            }

            /**
             * The folder holding the test data.
             */
            public static function get_unzip_location(): string {
                return self::$directory;
            }

            /**
             * Run the restore.
             */
            public function run(): void {
                $this->restore();
            }
        };

        try {
            $restorer->run();
            $this->fail('The broken backup was accepted.');
        } catch (\dml_exception $e) {
            $this->assertEquals($before, $DB->get_records('user_preferences'));
        }
    }
}
