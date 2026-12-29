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

/**
 * A library of functions that is used to manage and build multi-site Moodle config files.
 *
 * @package    local_devassist
 * @copyright  2025 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Get the configuration file directory root.
 * @return string
 */
function local_devassist_get_config_dirroot(): string {
    global $CFG;
    include ("$CFG->dirroot/version.php");

    if ((int)$branch < 501) {
        return $CFG->dirroot;
    }
    return dirname($CFG->dirroot);
}

/**
 * Normalize the site identifier into a filesystem-safe string.
 * @param string $site
 * @return string
 */
function local_devassist_normalize_site_name(string $site): string {
    $site = trim($site);
    $site = preg_replace('#^https?://#i', '', $site);
    $site = trim($site, '/\\ ');
    $site = str_replace(['/', '\\'], '..', $site);
    $site = str_replace(':', '__', $site);
    return trim($site);
}

/**
 * Convert a normalized site name back to a display-friendly URL.
 * @param string $site
 * @return string
 */
function local_devassist_denormalize_site_name(string $site): string {
    return str_replace(['__', '..'], [':', '/'], $site);
}

/**
 * Get the list of multi-site config files keyed by normalized site name.
 * @return array<string, string>
 */
function local_devassist_list_configs(): array {
    $cfgdir = local_devassist_get_config_dirroot();
    $files = glob($cfgdir . DIRECTORY_SEPARATOR . 'config.*.php');
    $configs = [];

    foreach ($files as $file) {
        $filename = basename($file);
        if ($filename === 'config.php') {
            continue;
        }
        $name = substr($filename, strlen('config.'), -4);
        if ($name === '') {
            continue;
        }
        $name = local_devassist_denormalize_site_name($name);
        $configs[$name] = $file;
    }

    ksort($configs);
    return $configs;
}

/**
 * Get the path to a site-specific config file.
 * @param string $site
 * @param bool $checkexists Check if the config file exists for this domain.
 * @return string
 */
function local_devassist_get_site_config_path(string $site, bool $checkexists = false): string {
    $cfgdir = local_devassist_get_config_dirroot();
    $site = local_devassist_normalize_site_name($site);
    if ($site === '') {
        return '';
    }
    $filename = $cfgdir . DIRECTORY_SEPARATOR . 'config.' . $site . '.php';
    if (!$checkexists || (file_exists($filename) && is_file($filename))) {
        return $filename;
    }
    return '';
}

/**
 * Detect if config.php is a dynamic multi-site wrapper.
 * @return bool
 */
function local_devassist_is_dynamic_config(): bool {
    if (!local_devassist_config_exists()) {
        return false;
    }

    $cfgdir = local_devassist_get_config_dirroot();
    $configfile = $cfgdir . DIRECTORY_SEPARATOR . 'config.php';
    $content = file_get_contents($configfile);
    if ($content === false) {
        return false;
    }

    return strpos($content, 'glob(__DIR__ . DIRECTORY_SEPARATOR . "config.*.php")') !== false
        || strpos($content, 'config.*.php') !== false;
}

/**
 * Check if the config.php file contains a standard Moodle installation config.
 * @return bool
 */
function local_devassist_is_installation_config(): bool {
    if (!local_devassist_config_exists()) {
        return false;
    }

    $cfgdir = local_devassist_get_config_dirroot();
    $configfile = $cfgdir . DIRECTORY_SEPARATOR . 'config.php';
    $content = file_get_contents($configfile);
    if ($content === false) {
        return false;
    }

    return substr_count($content, '$CFG') > 2 && !local_devassist_is_dynamic_config();
}

/**
 * Check if the config file exists.
 * @return bool
 */
function local_devassist_config_exists(): bool {
    $cfgdir = local_devassist_get_config_dirroot();
    $configfile = $cfgdir . DIRECTORY_SEPARATOR . 'config.php';
    clearstatcache(true, $configfile);
    return is_file($configfile) && filesize($configfile) > 5;
}

/**
 * Get the active site identifier from the current request or CLI environment.
 * @return string
 */
function local_devassist_get_active_site_name(): string {
    global $CFG;

    if (php_sapi_name() === 'cli') {
        $target = getenv('MOODLE_DOMAIN') ?: '';
        foreach ($_SERVER['argv'] ?? [] as $arg) {
            if (strpos($arg, '--domain=') === 0) {
                $target = substr($arg, 9);
                break;
            }
        }
        return $target ? local_devassist_normalize_site_name($target) : '';
    }

    if (!empty($CFG->wwwroot)) {
        return local_devassist_normalize_site_name($CFG->wwwroot);
    }

    return '';
}

/**
 * Get the actual source configuration file for the current site or installation.
 * @return string|null
 */
function local_devassist_get_current_config_file_path(): ?string {
    $cfgdir = local_devassist_get_config_dirroot();
    $configfile = $cfgdir . DIRECTORY_SEPARATOR . 'config.php';
    if (!file_exists($configfile)) {
        return null;
    }

    if (!local_devassist_is_dynamic_config()) {
        return $configfile;
    }

    $active = local_devassist_get_active_site_name();
    if ($active) {
        $sitepath = local_devassist_get_site_config_path($active);
        if (file_exists($sitepath)) {
            return $sitepath;
        }
    }

    $backup = $cfgdir . DIRECTORY_SEPARATOR . 'config-backup000.php';
    if (file_exists($backup)) {
        return $backup;
    }

    $configs = local_devassist_list_configs();
    return reset($configs) ?: $configfile;
}

/**
 * Create a site config file from the current config, with its own address, database and data folder.
 * The database and the data folder are not created here.
 *
 * @param string $site domain or wwwroot of the new site.
 * @param string $dbname database name of the new site.
 * @param string $dataroot data folder of the new site.
 * @param string|null $sourcefile config file to copy, the current one by default.
 * @return bool false if the site exists, a value is shared with the current site,
 *              or the source file does not set all three values.
 */
function local_devassist_create_site_config(string $site, string $dbname, string $dataroot, ?string $sourcefile = null): bool {
    global $CFG;
    $destination = local_devassist_get_site_config_path($site);
    $dbname = trim($dbname);
    $dataroot = rtrim(trim($dataroot), '/\\');
    if ($destination === '' || file_exists($destination)) {
        return false;
    }
    if (!preg_match('/^[A-Za-z0-9_\-]+$/', $dbname) || strcasecmp($dbname, $CFG->dbname) === 0) {
        return false;
    }
    $samepath = fn($path) => strtolower(rtrim(str_replace('\\', '/', $path), '/'));
    if ($dataroot === '' || $samepath($dataroot) === $samepath($CFG->dataroot)) {
        return false;
    }

    $sourcefile ??= local_devassist_get_current_config_file_path();
    if (!$sourcefile || !is_readable($sourcefile)) {
        return false;
    }

    $wwwroot = preg_match('#^https?://#i', trim($site)) ? trim($site) : 'https://' . trim($site);
    $values = ['wwwroot' => rtrim($wwwroot, '/'), 'dbname' => $dbname, 'dataroot' => $dataroot];
    $content = file_get_contents($sourcefile);
    foreach ($values as $name => $value) {
        // Only assignments at the start of a line, indented ones are conditional overrides.
        $line = '$CFG->' . $name . ' = ' . var_export($value, true) . ';';
        $content = preg_replace_callback('/^\$CFG->' . $name . '\s*=[^;]*;/m', fn() => $line, $content, -1, $count);
        if (!$count) {
            return false;
        }
    }

    return file_put_contents($destination, $content) !== false;
}

/**
 * Delete a site-specific config file.
 * @param string $site
 * @return bool
 */
function local_devassist_delete_site_config(string $site): bool {
    $path = local_devassist_get_site_config_path($site);
    if (!is_file($path)) {
        return false;
    }

    return unlink($path);
}

/**
 * Get the content of a site-specific config file.
 * @param string $site
 * @return string|null
 */
function local_devassist_get_site_config_content(string $site): ?string {
    $path = local_devassist_get_site_config_path($site);
    if (!is_file($path)) {
        return null;
    }

    return file_get_contents($path);
}

/**
 * Save or replace the content of a site-specific config file.
 * @param string $site
 * @param string $content
 * @return bool
 */
function local_devassist_save_site_config(string $site, string $content): bool {
    $path = local_devassist_get_site_config_path($site);
    if ($path === '') {
        return false;
    }
    if (trim($content) === '') {
        return false;
    }
    if (strpos(trim($content), '<?php') !== 0) {
        $content = "<?php\n" . $content;
    }
    return file_put_contents($path, $content) !== false;
}

/**
 * Backup the current config.php file to the next available config-backupNNN.php.
 * @return string|false
 */
function local_devassist_backup_current_config(): string|false {
    $cfgdir = local_devassist_get_config_dirroot();
    $i = 0;
    $backup = $cfgdir . DIRECTORY_SEPARATOR . 'config-backup000.php';
    while (file_exists($backup)) {
        $i++;
        $backup = $cfgdir . DIRECTORY_SEPARATOR . 'config-backup' . str_pad($i, 3, '0', STR_PAD_LEFT) . '.php';
    }

    return copy($cfgdir . DIRECTORY_SEPARATOR . 'config.php', $backup) ? $backup : false;
}

/**
 * Remove the current config.php by renaming it to config-deletedNNN.php.
 * @return bool
 */
function local_devassist_remove_config(): bool {
    $cfgdir = local_devassist_get_config_dirroot();
    $i = 0;
    $deleted = $cfgdir . DIRECTORY_SEPARATOR . 'config-deleted000.php';
    while (file_exists($deleted)) {
        $i++;
        $deleted = $cfgdir . DIRECTORY_SEPARATOR . 'config-deleted' . str_pad($i, 3, '0', STR_PAD_LEFT) . '.php';
    }

    return rename($cfgdir . DIRECTORY_SEPARATOR . 'config.php', $deleted);
}

/**
 * Build or refresh the dynamic config.php wrapper.
 * @param string $defaultsite
 * @return bool
 */
function local_devassist_put_dynamic_config(string $defaultsite = ''): bool {
    global $CFG;
    if ($defaultsite === '') {
        $defaultsite = $CFG->wwwroot;
    }

    $cfgdir = local_devassist_get_config_dirroot();
    $content = local_devassist_get_multidomain_configfile($defaultsite);
    $backed = true;
    if (local_devassist_is_installation_config()) {
        $oldfile = $cfgdir . DIRECTORY_SEPARATOR . 'config.php';
        $backed = local_devassist_save_site_config($CFG->wwwroot, file_get_contents($oldfile));
    }
    $backed = $backed && (local_devassist_backup_current_config() !== false);
    return $backed ? file_put_contents($cfgdir . DIRECTORY_SEPARATOR . 'config.php', $content) !== false : false;
}

/**
 * Get the content of the dynamic multi-site config wrapper.
 * @param string $defaultsite
 * @return string
 */
function local_devassist_get_multidomain_configfile(string $defaultsite = '') {
    // Same form as the keys built by the loader below.
    $defaultsite = addslashes(local_devassist_denormalize_site_name(local_devassist_normalize_site_name($defaultsite)));
    return <<<PHP
<?php

// Config file for multiple domains created by local_devassist.
\$configs = glob(__DIR__ . DIRECTORY_SEPARATOR . "config.*.php");

foreach (\$configs as \$i => \$configfile) {
    \$domain = str_replace(__DIR__ . DIRECTORY_SEPARATOR, "", \$configfile);
    \$domain = substr(\$domain, strpos(\$domain, ".") + 1);
    \$domain = substr(\$domain, 0, strpos(\$domain, ".php"));
    \$domain = str_replace(['__', '..'], [':', '/'], \$domain);
    unset(\$configs[\$i]);
    \$configs[\$domain] = \$configfile;
}

\$target = '';
if (php_sapi_name() === 'cli') {
    \$target = getenv('MOODLE_DOMAIN') ?: '';
    if (!isset(\$argv)) {
        \$argv = \$_SERVER['argv'] ?? [];
    }
    for (\$i = 1; \$i < count(\$argv); \$i++) {
        if (strpos(\$argv[\$i], '--domain=') === 0) {
            \$target = substr(\$argv[\$i], 9);
            putenv('MOODLE_DOMAIN=' . \$target);
            unset(\$argv[\$i]);
            \$_SERVER['argv'] = \$argv = array_values(\$argv);
            break;
        }
    }
    \$target = trim(preg_replace('#^https?://#i', '', \$target), '/');
} else {
    if (!empty(\$_SERVER['HTTP_HOST'])) {
        \$hostport = explode(':', \$_SERVER['HTTP_HOST']);
        \$target = reset(\$hostport);
        if (\$_SERVER['SERVER_PORT'] != 80 && \$_SERVER['SERVER_PORT'] != '443') {
            \$target .= ':' . \$_SERVER['SERVER_PORT'];
        }
        if (isset(\$_SERVER['SCRIPT_NAME'], \$_SERVER['SCRIPT_FILENAME'])) {
            \$webroot = is_dir(__DIR__ . DIRECTORY_SEPARATOR . 'public') ? __DIR__ . DIRECTORY_SEPARATOR . 'public' : __DIR__;
            \$target .= explode(substr(\$_SERVER['SCRIPT_FILENAME'], strlen(\$webroot)), \$_SERVER['SCRIPT_NAME'])[0];
        }
    }
}

if (!\$target && '$defaultsite' !== '') {
    \$target = '$defaultsite';
}

if (\$target && isset(\$configs[\$target])) {
    require_once(\$configs[\$target]);
} else if (file_exists(__DIR__ . DIRECTORY_SEPARATOR . 'config-backup000.php')) {
    require_once(__DIR__ . DIRECTORY_SEPARATOR . 'config-backup000.php');
} else if (!empty(\$configs)) {
    require_once(reset(\$configs));
} else {
    throw new \Exception('No configuration file could be resolved.');
}
PHP;
}

