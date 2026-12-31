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

use csv_import_reader;
use local_devassist\local\backup\backup_database_tables;
use moodle_exception;
use ReflectionMethod;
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
    #[\Override]
    public static function get_unzip_location(): string {
        return backup_database_tables::get_temp_dir();
    }
    #[\Override]
    protected function extract() {
        // Files left from an earlier backup or restore must not be restored.
        remove_dir(static::get_unzip_location(), true);
        parent::extract();
    }

    #[\Override]
    protected function restore() {
        global $DB;
        $path = static::get_unzip_location();
        $this->trace("restore from $path");

        // Reading the list removes tables.json, so only table files are left.
        $oldtables = $this->get_the_old_tables_list();
        $files = $this->get_table_files($path);
        if (!$files) {
            throw new moodle_exception('restore_notables', 'local_devassist');
        }

        // All or nothing: any failed record leaves the database as it was.
        $restored = [];
        $transaction = $DB->start_delegated_transaction();
        try {
            foreach ($files as $tablename => $filename) {
                if ($this->restore_single_table($tablename, $filename)) {
                    $restored[] = $tablename;
                }
            }
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }

        // Table structure changes commit by themselves, so they run after the data is in.
        $dbman = $DB->get_manager();
        foreach ($restored as $tablename) {
            $dbman->reset_sequence($tablename);
        }
        $this->delete_new_tables($oldtables);

        if ($this->deleteoriginal) {
            foreach ($files as $filename) {
                @unlink($filename);
            }
        }

        // Cached configuration and records belong to the replaced data.
        purge_all_caches();
        $this->trace('Restored ' . \count($restored) . ' tables.');
    }

    /**
     * Get the backup files of the tables in a directory and its sub directories.
     *
     * @param string $path
     * @return array<string, string> file path keyed by table name.
     */
    protected function get_table_files(string $path): array {
        $files = [];
        foreach (scandir($path) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $newpath = self::fix_directory_separator("$path/$entry");
            if (is_dir($newpath)) {
                $files += $this->get_table_files($newpath);
                continue;
            }
            $info = pathinfo($newpath);
            if (\in_array($info['extension'] ?? '', ['json', 'csv'], true) && $info['basename'] !== 'tables.json') {
                $files[$info['filename']] = $newpath;
            }
        }
        return $files;
    }

    /**
     * Replace the records of one table with the records in its backup file.
     *
     * @param string $tablename
     * @param string $filename
     * @return bool false if the table is skipped.
     */
    protected function restore_single_table(string $tablename, string $filename): bool {
        global $DB;

        if (!$DB->get_manager()->table_exists($tablename)) {
            $this->trace("The table $tablename not exist on this installation...");
            return false;
        }

        if ($tablename === 'sessions') {
            $this->trace('Skipping the sessions table...');
            return false;
        }

        $content = file_get_contents($filename);
        if ($content === false) {
            throw new moodle_exception('restore_badfile', 'local_devassist', '', $tablename);
        }

        $json = pathinfo($filename, PATHINFO_EXTENSION) === 'json';
        if ($json) {
            $records = json_decode($content);
            if (!\is_array($records) || !$records) {
                throw new moodle_exception('restore_badfile', 'local_devassist', '', $tablename);
            }
            $columns = array_values((array)array_shift($records));
        } else {
            $importid = csv_import_reader::get_new_iid('devassist');
            $cir = new csv_import_reader($importid, 'devassist');
            $cir->load_csv_content($content, 'utf-8', 'comma');
            $cir->init();
            $columns = $cir->get_columns();
            $records = [];
            while ($row = $cir->next()) {
                $records[] = $row;
            }
            $cir->close();
            $cir->cleanup();
        }
        unset($content);

        $tablecolumns = $DB->get_columns($tablename);
        foreach (array_diff($columns, array_keys($tablecolumns)) as $missing) {
            $this->trace("The table $tablename has no column $missing, its values are skipped.", 1);
        }

        $normalise = new ReflectionMethod($DB, 'normalise_value');
        $normalise->setAccessible(true);

        $DB->delete_records($tablename);
        foreach ($records as $row) {
            $record = $this->parse_record((array)$row, $columns, $tablecolumns, $normalise, $json);
            $DB->insert_record_raw($tablename, $record, false, true, true);
        }

        $this->trace("Restored table $tablename: " . \count($records) . ' records.', 1);
        return true;
    }

    /**
     * Build a record from a line of a backup file.
     *
     * @param array $row the values of the record.
     * @param array $columns the column names, the first line of the file.
     * @param \database_column_info[] $tablecolumns the columns of the table.
     * @param ReflectionMethod $normalise the value normaliser of the database driver.
     * @param bool $json false for csv files, which cannot tell null from an empty string.
     * @return array
     */
    protected function parse_record(
        array $row,
        array $columns,
        array $tablecolumns,
        ReflectionMethod $normalise,
        bool $json
    ): array {
        global $DB;
        $record = [];

        foreach ($row as $k => $v) {
            if (!isset($columns[$k]) || !isset($tablecolumns[$columns[$k]])) {
                continue;
            }

            $columninfo = $tablecolumns[$columns[$k]];

            if (!$json && $v === '') {
                if (\in_array($columninfo->meta_type, ['I', 'R', 'N', 'L'])) {
                    $v = $columninfo->not_null ? 0 : null;
                } else if (!$columninfo->not_null && $columninfo->type !== 'longtext') {
                    // Long text fields like course summary cause errors when retrieved as null.
                    $v = null;
                }
            }

            $record[$columns[$k]] = $normalise->invoke($DB, $columninfo, $v);
        }

        return $record;
    }

    /**
     * For upgrading processes, after testing when the database records restored
     * all versions return to its old values again and moodle need upgrading
     * if the new tables existed it cause exception in the upgrade process as some not
     * conditionally added.
     *
     * These tables will be renamed as {$tablename}_del to be deleted or restored later.
     * @param array|null $oldtables the tables which existed when the backup was made.
     * @return void
     */
    protected function delete_new_tables(?array $oldtables) {
        global $DB;
        if (!$oldtables) {
            $this->trace('The tables list was not provided, no table is renamed.');
            return;
        }
        $oldtables = array_values($oldtables);
        $dbman = $DB->get_manager();
        foreach ($DB->get_tables(false) as $table) {
            if (\in_array($table, $oldtables) || str_ends_with($table, '_del')) {
                continue;
            }
            // An earlier restore may have left a table with this name, it is kept as it is.
            $newname = $table . '_del';
            for ($i = 2; $dbman->table_exists($newname); $i++) {
                $newname = "{$table}_{$i}_del";
            }
            try {
                $dbman->rename_table(new xmldb_table($table), $newname);
                $this->trace("The table $table was renamed to {$newname}, delete it manually later...", 1);
            } catch (\moodle_exception $e) {
                $this->trace("The table $table is not in the backup and could not be renamed: " . $e->getMessage(), 1);
            }
        }
    }

    /**
     * Get the old table list from tables.json file.
     * @param ?string $path
     */
    protected function get_the_old_tables_list($path = null) {
        if ($path === null) {
            $path = static::get_unzip_location();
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
}
