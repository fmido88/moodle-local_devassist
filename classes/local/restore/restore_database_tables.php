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

namespace local_devassist\local\restore;

use core\output\html_writer;
use local_devassist\local\backup\backup_database_tables;
use local_devassist\task\restore_db;
use xmldb_table;

defined('MOODLE_INTERNAL') || die();
require_once($CFG->libdir . '/csvlib.class.php');
/**
 * Class restore_database_tables
 *
 * @package    local_devassist
 * @copyright  2025 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_database_tables extends restore_base {
    public const FORMAT = 'json';
    #[\Override]
    public static function get_unzip_location(): string {
        return backup_database_tables::get_temp_dir();
    }
    #[\Override]
    protected function restore() {
        global $DB, $OUTPUT;
        $path = self::get_unzip_location();
        $this->trace("restore from $path");
        $tr = $DB->start_delegated_transaction();
        try {
            // Delete newly installed tables that wasn't existed in the old
            // installation, this should not show any effect if the same version of
            // moodle or its component existed, if there is a difference the upgrade process
            // will run after restore process and these table will be installed again.
            $this->delete_new_tables();
            $task = new restore_db();
            $task->set_custom_data(['path' => $path, 'deleteoriginal' => $this->deleteoriginal]);
            $task->set_component('local_devassist');

            $existed = \core\task\manager::get_queued_adhoc_task_record($task);
            $taskid = $existed ? $existed->id : \core\task\manager::queue_adhoc_task($task, true);

            \core\session\manager::write_close();
            echo $OUTPUT->footer();
            echo $OUTPUT->select_element_for_append();

            echo html_writer::start_tag('pre', ['class' => 'task-output']);
            if (\core\task\manager::is_runnable()) {
                \core\task\manager::run_adhoc_from_cli($taskid);
            } else {
                $task->execute();
            }
            echo html_writer::end_tag('pre');

        } catch (\Throwable $e) {
            $tr->rollback($e);
        }

        $tr->allow_commit();
        $this->trace("Completed.");
        $this->trace->finished();
    }

    /**
     * For upgrading processes, after testing when the database records restored
     * all versions return to its old values again and moodle need upgrading
     * if the new tables existed it cause exception in the upgrade process as some not
     * conditionally added.
     *
     * These tables will be renamed as {$tablename}_del to be deleted or restored later.
     * @return void
     */
    protected function delete_new_tables() {
        global $DB;
        $oldtables = $this->get_the_old_tables_list();
        if (!$oldtables) {
            debugging("The file tables.json was not provided in the tables list...", DEBUG_DEVELOPER);
            return;
        }
        $oldtables = array_values((array)$oldtables);
        $newtables = $DB->get_tables(false);
        foreach ($newtables as $table) {
            if (!in_array($table, $oldtables)) {
                $this->trace("The table $table should be deleted as it should be installed again in upgrade process...", 1);
                $this->trace("The table $table will be renamed to {$table}_del and you should delete it manually later...", 1);
                if (!isset($dbman)) {
                    $dbman = $DB->get_manager();
                }
                $xmldbtable = new xmldb_table($table);
                $dbman->rename_table($xmldbtable, $table . '_del');
            }
        }
    }

    /**
     * Get the old table list from tables.json file.
     * @param ?string $path
     */
    protected function get_the_old_tables_list($path = null) {
        if ($path === null) {
            $path = self::get_unzip_location();
        }

        if (is_file($path)) {
            $pathinfo = pathinfo($path);
            if ($pathinfo['basename'] === 'tables.json') {
                $tables = json_decode(file_get_contents($path), true);
                unlink($path);
                return $tables;
            } else {
                return null;
            }
        }

        $dir = dir($path);
        while (false !== ($entry = $dir->read())) {
            if ($entry == '.' || $entry == '..') {
                continue;
            }

            $newpath = self::fix_directory_separator("$path/$entry");
            if (is_dir($newpath)) {
                if ($tables = $this->get_the_old_tables_list($newpath)) {
                    $dir->close();
                    return $tables;
                }
            } else if ($entry === 'tables.json') {
                $dir->close();
                return $this->get_the_old_tables_list($newpath);
            }
        }
        $dir->close();
        return null;
    }

    /**
     * Check if a record already existed with the same unique values.
     * @param string[][] $uniquecolumns The columns with unique keys or indices.
     * @param array $row the new record data.
     * @param string $tablename the table name.
     */
    protected function check_for_existed_record($uniquecolumns, $row, $tablename) {
        global $DB;
        // Try match by unique indexes first.
        $existingrecord = null;
        foreach ($uniquecolumns as $indexcols) {
            $conditions = [];
            $cancheck = true;
            foreach ($indexcols as $col) {
                if (!isset($row[$col])) {
                    $cancheck = false;
                    break;
                }
                $conditions[$col] = $row[$col];
            }

            if ($cancheck) {
                $existingrecord = $DB->get_record($tablename, $conditions, 'id');
                if ($existingrecord) {
                    break;
                }
            }
        }
        return $existingrecord;
    }

    /**
     * Get the unique columns for a table.
     * @param string $tablename
     * @param \database_column_info[] $columns
     * @return array
     */
    protected function get_unique_columns($tablename, $columns) {
        global $DB;
        $indexes = $DB->get_indexes($tablename);
        $uniques = [];

        foreach ($columns as $info) {
            if ($info->primary_key || $info->unique) {
                $uniques[] = [$info->name];
            }
        }

        foreach ($indexes as $index) {
            if (!empty($index['unique'])) {
                $uniques[] = $index['columns'];
            }
        }

        return $uniques;
    }
}
