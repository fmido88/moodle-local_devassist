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

namespace local_devassist\task;

use core\output\progress_trace;
use core\output\progress_trace\text_progress_trace;
use core\task\adhoc_task;
use csv_import_reader;
use local_devassist\local\restore\restore_database_tables;
use ReflectionMethod;

/**
 * Class restore_db
 *
 * @package    local_devassist
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_db extends adhoc_task {
    public function execute() {
        $data = $this->get_custom_data();
        $this->restore_from_path($data->path);
    }
    /**
     * Restore tables by specifying the path of the csv files
     * or the directory contains it, this method recursively restore
     * all files in the directory.
     * @param mixed $path
     */
    protected function restore_from_path($path) {
        if (is_file($path)) {
            return $this->restore_single_table($path);
        }

        $dir = dir($path);
        while (false !== ($entry = $dir->read())) {
            if ($entry == '.' || $entry == '..') {
                continue;
            }
            $newpath = restore_database_tables::fix_directory_separator("$path/$entry");
            $this->restore_from_path($newpath);
        }
        $dir->close();
    }

    /**
     * Restore single table records by passing the path of
     * the csv file.
     *
     * @param string $filename
     * @return void
     */
    protected function restore_single_table($filename) {
        global $DB;
        $trace = new text_progress_trace();
        $filename = restore_database_tables::fix_directory_separator($filename);
        $content = @file_get_contents($filename);

        $pathinfo = pathinfo($filename);
        $tablename = $pathinfo['filename'];
        $json = $pathinfo['extension'] === 'json';

        $dbman = $DB->get_manager();
        if (!$dbman->table_exists($tablename)) {
            $trace->output("The table $tablename not exist on this installation...");
            return;
        }

        if ($tablename == 'sessions') {
            $trace->output("Skipping the sessions table...");
            return;
        }

        $trace->output("Restoring table $tablename ...");

        if ($json) {
            $newrecords = json_decode($content);
            $columns = array_values((array)array_shift($newrecords));
            $readcount = \count($newrecords);
        } else {
            // Process the CSV file.
            $importid = csv_import_reader::get_new_iid('devassist');
            $cir = new csv_import_reader($importid, 'devassist');

            $readcount = $cir->load_csv_content($content, 'utf-8', 'comma');
            $cir->init();
            $columns = $cir->get_columns();
        }

        $tablecolumns = $DB->get_columns($tablename);

        $trace->output("Found $readcount records in $filename", 1);

        if ($readcount === 0) {
            if ($this->get_custom_data()->deleteoriginal) {
                @unlink($filename);
            }
            return;
        }

        $inserted = 0;
        // Dropping the table records.
        $oldrecords = $DB->get_records($tablename);
        $deleted = \count($oldrecords);
        $DB->delete_records($tablename);
        $errors = [];
        if ($json) {
            foreach ($newrecords as $row) {
                $inserted += $this->insert_record($tablename, $row, $columns, $tablecolumns, $trace, $errors, true);
            }
        } else {
            while ($row = $cir->next()) {
                $inserted += $this->insert_record($tablename, $row, $columns, $tablecolumns, $trace, $errors, false);
            }
        }

        $msg = '';
        if (!empty($errors)) {
            $msg .= implode('<br>', $errors) . '<br>';
            if (!$inserted && $deleted) {
                foreach ($oldrecords as $row) {
                    $DB->insert_record_raw($tablename, (object)$row, false, true, true);
                }
            }
        } else {
            $msg .= "The table $tablename has been restored, ";
            $msg .= "The already existed records $deleted record has been deleted and $inserted records restored.";
        }

        $trace->output($msg, 2);

        $json || $cir->close();
        $json || $cir->cleanup();
        if (empty($errors) && $this->get_custom_data()->deleteoriginal) {
            @unlink($filename);
        }
    }

    protected function insert_record($tablename, $row, $columns, $tablecolumns, $trace, &$errors = [], bool $json = true) {
        global $DB;
        static $i = 0;
        $this->parse_records($row, $columns, $tablecolumns, $trace, $json);

        try {
            $i++;
            $DB->insert_record_raw($tablename, (object)$row, false, true, true);
            if ($i >= 30) {
                print "\n";
                $i = 0;
            }
            print '.';
            return 1;
        } catch (\dml_write_exception $e) {
            $errors[] = $e->getMessage() . '  ' . ob_get_clean();
            return 0;
        }
    }
    /**
     * Parse a record for the form of associative array and fix
     * some values.
     * @param array $row the record as a line from the csv file.
     * @param array $columns the columns (first line in the csv file)
     * @param \database_column_info[] $tablecolumns The columns info
     * @return void
     */
    protected function parse_records(&$row, $columns, $tablecolumns, progress_trace $trace, bool $json = true) {
        global $DB;
        $newrow = [];

        foreach ($row as $k => $v) {
            if (!isset($columns[$k])) {
                $trace->output("The data with order {$k} not have corresponding column in csv file.");
                continue;
            }

            $columnname = $columns[$k];
            // Skip unknown table columns.
            if (!isset($tablecolumns[$columnname])) {
                $trace->output("The table columns not contain the column $columnname");
                continue;
            }

            $columninfo = $tablecolumns[$columnname];


            // Convert empty strings to null if column is not text-based.
            if (!$json) {
                if ($v === '') {
                    if (\in_array($columninfo->meta_type, ['I', 'R', 'N', 'L'])) {
                        $v = $columninfo->not_null ? 0 : null;
                    } else if (!$columninfo->not_null && $columninfo->type !== 'longtext') {
                        // Excluding longtext fields is because some text fields like
                        // course summary and category description and causing errors
                        // when these records get retrieve these fields only from
                        // core_renderer or course_list_element.
                        $v = null;
                    }
                } else if ($v !== null && \in_array($columninfo->meta_type, ['I', 'N'])) {
                    $v = trim($v, " \n\r\t\v\x00'");
                    $v = (int)$v;
                }
            }

            $normalise = new ReflectionMethod($DB, 'normalise_value');
            $normalise->setAccessible(true);

            $v = $normalise->invoke($DB, $columninfo, $v);
            $newrow[$columnname] = $v;
        }

        $row = $newrow;
    }
}
