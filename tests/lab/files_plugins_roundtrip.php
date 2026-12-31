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
 * Backup, damage and restore of the files and plugins of a throwaway site, in every archive format.
 *
 * Run: php files_plugins_roundtrip.php /path/to/throwaway/moodle/config.php
 * It writes into the file pool and the code folder, so it refuses any database not named devassist_lab.
 *
 * @package    local_devassist
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:ignore moodle.Files.MoodleInternal.MoodleInternalGlobalState
if (PHP_SAPI !== 'cli' || empty($argv[1]) || !is_file($argv[1])) {
    exit("Usage: php files_plugins_roundtrip.php /path/to/throwaway/moodle/config.php\n");
}
define('CLI_SCRIPT', true);
// The plugin to lose and get back has to exist before Moodle lists the components.
define('IGNORE_COMPONENT_CACHE', true);
$plugin = dirname($argv[1]) . (is_dir(dirname($argv[1]) . '/public') ? '/public' : '') . '/local/labdummy';
$version = "<?php\n\$plugin->component = 'local_labdummy';\n\$plugin->version = 2026010100;\n";
$deep = "<?php\n// " . str_repeat('x', 5000) . "\n";
$makeplugin = function () use ($plugin, $version, $deep) {
    is_dir($plugin . '/classes/deep') || mkdir($plugin . '/classes/deep', 0777, true);
    file_put_contents($plugin . '/version.php', $version);
    file_put_contents($plugin . '/classes/deep/thing.php', $deep);
};
$makeplugin();
require($argv[1]);

if (!str_starts_with($CFG->dbname, 'devassist_lab')) {
    exit("Refusing to run on database {$CFG->dbname}\n");
}

use local_devassist\local\archive;
use local_devassist\local\backup\backup_base;
use local_devassist\local\backup\backup_files;
use local_devassist\local\backup\backup_plugins;
use local_devassist\local\restore\restore_base;
use local_devassist\local\restore\restore_files;
use local_devassist\local\restore\restore_plugins;

$work = make_temp_directory('devassist_roundtrip_fp');
remove_dir($work, true);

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
 * Run a backup and move its files away.
 *
 * @param backup_base $backup the backup to run.
 * @param string $thing what is backed up.
 * @param string $format archive format.
 * @return array paths of the backup files.
 */
function run_backup(backup_base $backup, string $thing, string $format): array {
    global $work;
    array_map('unlink', array_filter(glob(make_temp_directory('local_devassist') . "/{$thing}_*"), 'is_file'));
    $backup->set_format($format);
    $backup->set_chunk_size(70000);
    $backup->process(false);
    $files = glob(make_temp_directory('local_devassist') . "/{$thing}_*");
    $kept = [];
    foreach (array_filter($files, 'is_file') as $file) {
        $kept[basename($file)] = $work . '/' . basename($file);
        rename($file, $kept[basename($file)]);
    }
    ksort($kept);
    return $kept;
}

/**
 * Extract backup files as the restore page does.
 *
 * @param restore_base $restorer the restore to run.
 * @param array $files paths of the backup files.
 */
function run_restore(restore_base $restorer, array $files): void {
    $restorer->set_source($files);
    ob_start();
    try {
        (new ReflectionMethod($restorer, 'extract'))->invoke($restorer);
    } finally {
        ob_end_clean();
    }
}

// Files in the pool: a large one to force several chunks, a text one and an excluded draft.
$fs = get_file_storage();
$context = \context_system::instance();
$fs->delete_area_files($context->id, 'local_devassist', 'lab');
$fs->delete_area_files($context->id, 'user', 'draft');
$record = ['contextid' => $context->id, 'component' => 'local_devassist', 'filearea' => 'lab', 'itemid' => 0, 'filepath' => '/'];
$big = random_bytes(250000);
$text = "Lab text عربى\n";
$fs->create_file_from_string($record + ['filename' => 'big.bin'], $big);
$fs->create_file_from_string($record + ['filename' => 'text.txt'], $text);
$draft = random_bytes(1000);
$fs->create_file_from_string(['component' => 'user', 'filearea' => 'draft'] + $record + ['filename' => 'draft.bin'], $draft);

$filedir = restore_files::get_unzip_location();
$path = fn(string $content): string => $filedir . '/' . substr(sha1($content), 0, 2) . '/' . substr(sha1($content), 2, 2)
    . '/' . sha1($content);

$plugin = $CFG->dirroot . '/local/labdummy';
check('the test plugin is known', \core_component::get_component_directory('local_labdummy') !== null);

echo 'Formats: ' . implode(', ', archive::formats()) . PHP_EOL;

foreach ([0, 1] as $bundle) {
    set_config('bundle_archive', $bundle, 'local_devassist');
    foreach ($bundle ? ['tar.gz'] : archive::formats() as $format) {
        $label = $format . ($bundle ? ' bundled' : '');

        try {
            $chunks = run_backup(new backup_files(false), 'files', $format);
            check(
                "files $label backup made " . count($chunks) . ' file(s): ' . implode(' ', array_keys($chunks)),
                $bundle ? count($chunks) === 1 : count($chunks) > 1
            );
            check("files $label pool untouched by the backup", file_get_contents($path($big)) === $big);
            unlink($path($big));
            unlink($path($text));
            unlink($path($draft));
            run_restore(new restore_files(false, false), $chunks);
            check("files $label restored", @file_get_contents($path($big)) === $big && @file_get_contents($path($text)) === $text);
            check("files $label leaves drafts out", !file_exists($path($draft)));
            file_put_contents($path($draft), $draft);
            array_map('unlink', $chunks);
        } catch (\Throwable $e) {
            check("files $label: " . get_class($e) . ' ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine(), false);
            foreach ([$big, $text, $draft] as $content) {
                check_dir_exists(dirname($path($content)));
                file_put_contents($path($content), $content);
            }
        }

        try {
            $backup = new backup_plugins(false, false);
            $chunks = run_backup($backup, 'plugins', $format);
            check("plugins $label backup made " . count($chunks) . ' file(s)', count($chunks) >= 1);
            remove_dir($plugin);
            run_restore(new restore_plugins(true, false), $chunks);
            check("plugins $label restored", @file_get_contents($plugin . '/version.php') === $version
                && @file_get_contents($plugin . '/classes/deep/thing.php') === $deep);
            check("plugins $label wrote nothing outside the plugin folders", !file_exists($CFG->dirroot . '/version.php.orig')
                && !is_dir($CFG->dirroot . '/plugins'));
            // A plugins backup must not be accepted as anything else, and cut off parts must be refused.
            if (count($chunks) > 1) {
                remove_dir($plugin);
                $cut = array_slice($chunks, 0, -1, true);
                try {
                    run_restore(new restore_plugins(true, false), $cut);
                    check("plugins $label with a missing last part is refused", false);
                } catch (\Throwable $e) {
                    check("plugins $label with a missing last part is refused", true);
                }
            }
            array_map('unlink', $chunks);
        } catch (\Throwable $e) {
            check("plugins $label: " . get_class($e) . ' ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine(), false);
        }
        $makeplugin();
    }
}

unset_config('bundle_archive', 'local_devassist');
$fs->delete_area_files($context->id, 'local_devassist', 'lab');
$fs->delete_area_files($context->id, 'user', 'draft');
remove_dir($plugin);
remove_dir($work);
echo 'maintenance: ' . (int)get_config('core', 'maintenance_enabled') . PHP_EOL;
