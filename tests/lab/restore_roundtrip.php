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

/**
 * Full backup, damage and restore of the database of a throwaway site.
 *
 * Run: php restore_roundtrip.php /path/to/throwaway/moodle/config.php
 * It replaces the data, so it refuses any database not named devassist_lab.
 *
 * @package    local_devassist
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:ignore moodle.Files.MoodleInternal.MoodleInternalGlobalState
if (PHP_SAPI !== 'cli' || empty($argv[1]) || !is_file($argv[1])) {
    exit("Usage: php restore_roundtrip.php /path/to/throwaway/moodle/config.php\n");
}
define('CLI_SCRIPT', true);
require($argv[1]);

if (!str_starts_with($CFG->dbname, 'devassist_lab')) {
    exit("Refusing to run on database {$CFG->dbname}\n");
}

use local_devassist\local\backup\backup_database_tables;
use local_devassist\local\restore\restore_database_tables;

$work = make_temp_directory('devassist_roundtrip');

\core\session\manager::set_user(get_admin());

/**
 * Print the result of one check.
 *
 * @param string $what what was checked.
 * @param bool $ok whether it passed.
 */
function check(string $what, bool $ok): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $what . PHP_EOL;
}

/**
 * Row counts of the tables a restore must bring back.
 */
function counts(): array {
    global $DB;
    $counts = [];
    foreach ($DB->get_tables(false) as $table) {
        if (
            !in_array(
                $table,
                ['log', 'logstore_standard_log', 'config_log', 'sessions', 'config', 'config_plugins',
                'files',
                'task_adhoc',
                'task_log']
            )
                && !str_ends_with($table, '_del')
        ) {
            $counts[$table] = $DB->count_records($table);
        }
    }
    ksort($counts);
    return $counts;
}

/**
 * Back up the database and return the chunk files.
 *
 * @param int $chunksize size of one chunk.
 * @param string $format archive format.
 * @return array paths of the backup files.
 */
function backup(int $chunksize, string $format = 'zip'): array {
    global $work;
    // Backups kept on the server by earlier runs would be taken as parts of this one.
    array_map('unlink', glob(make_temp_directory('local_devassist') . '/database_tables_*'));
    $backup = new backup_database_tables(true, false);
    $backup->set_format($format);
    if ($chunksize) {
        $backup->set_chunk_size($chunksize);
    }
    $backup->process(false);
    $files = glob(make_temp_directory('local_devassist') . "/database_tables_*chunk*.$format");
    sort($files);
    $kept = [];
    foreach ($files as $i => $file) {
        $kept[$i] = $work . '/' . basename($file);
        rename($file, $kept[$i]);
    }
    return $kept;
}

/**
 * Restore from backup files as the restore page does.
 *
 * @param array $files paths of the backup files.
 */
function restore(array $files): void {
    $source = [];
    foreach ($files as $file) {
        $source[basename($file)] = $file;
    }
    $restorer = new restore_database_tables(true, false);
    $restorer->set_source($source);
    ob_start();
    try {
        (new ReflectionMethod($restorer, 'extract'))->invoke($restorer);
        (new ReflectionMethod($restorer, 'restore'))->invoke($restorer);
    } finally {
        ob_end_clean();
    }
}

// Leftovers of an earlier run would get in the way of this one.
foreach (['lab_extra', 'lab_extra_del', 'lab_extra_2_del'] as $name) {
    if ($DB->get_manager()->table_exists($name)) {
        $DB->get_manager()->drop_table(new xmldb_table($name));
    }
}
$DB->delete_records_select('user_preferences', $DB->sql_like('name', ':name'), ['name' => 'lab%']);

// Data to find again.
set_config('labmarker', 'before', 'local_devassist');
$category = \core_course_category::create(['name' => 'Lab category', 'description' => "Text with 'quotes', عربى and\nnew lines"]);
$DB->delete_records('user_preferences', ['userid' => 0]);
$DB->delete_records('badge');
$before = counts();

$chunks = backup(70000);
check('backup made several chunks (' . count($chunks) . ')', count($chunks) > 1);

// Damage the data.
set_config('labmarker', 'after', 'local_devassist');
$DB->delete_records('course_categories', ['id' => $category->id]);
$DB->insert_record('user_preferences', ['userid' => 2, 'name' => 'labextra', 'value' => '1']);
$table = new xmldb_table('lab_extra');
$table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
$table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
if (!$DB->get_manager()->table_exists($table)) {
    $DB->get_manager()->create_table($table);
}

restore($chunks);

check(
    'config value restored',
    $DB->get_field('config_plugins', 'value', ['plugin' => 'local_devassist', 'name' => 'labmarker']) === 'before'
);
$restored = $DB->get_record('course_categories', ['id' => $category->id]);
check('record restored with its id and text', $restored && str_contains($restored->description, 'عربى'));
check('extra record removed', !$DB->record_exists('user_preferences', ['name' => 'labextra']));
check('new table renamed', $DB->get_manager()->table_exists('lab_extra_del') && !$DB->get_manager()->table_exists('lab_extra'));
$diff = array_diff_assoc(counts(), $before);
check('record counts match ' . json_encode($diff), !$diff);
$id = $DB->insert_record('user_preferences', ['userid' => 2, 'name' => 'labseq', 'value' => '1']);
check('new records can be added', $id > 0);

// A second restore keeps the table renamed by the first one.
$DB->get_manager()->create_table($table);
restore($chunks);
$dbman = $DB->get_manager();
check('a second restore renames the new table again', !$dbman->table_exists('lab_extra')
    && $dbman->table_exists('lab_extra_del') && $dbman->table_exists('lab_extra_2_del'));

// The same round trip with a tar archive.
set_config('labmarker', 'tar', 'local_devassist');
$tar = backup(70000, 'tar.gz');
set_config('labmarker', 'changed', 'local_devassist');
restore($tar);
check(
    'tar.gz round trip',
    $DB->get_field('config_plugins', 'value', ['plugin' => 'local_devassist', 'name' => 'labmarker']) === 'tar'
);

// A broken table file must change nothing.
$bad = $work . '/bad.zip';
$zip = new ZipArchive();
$zip->open($bad, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$zip->addFromString('badge.json', json_encode([['id']]));
$zip->addFromString('course_categories.json', json_encode([['id', 'name'], [1, 'a'], [1, 'b']]));
$zip->close();
$before = counts();
try {
    restore([$bad]);
    check('broken backup is refused', false);
} catch (\Throwable $e) {
    check('broken backup is refused', true);
}
check('nothing changed after the failure', counts() === $before);
