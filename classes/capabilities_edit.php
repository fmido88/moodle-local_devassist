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

use local_devassist\local\change_set;
use local_devassist\local\plugin_files;

/**
 * Reads, checks and rewrites the capabilities of a plugin.
 *
 * @package    local_devassist
 * @copyright  2024 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class capabilities_edit {
    /** @var string[] names of the risk constants. */
    protected const RISKS = ['RISK_MANAGETRUST', 'RISK_CONFIG', 'RISK_XSS', 'RISK_PERSONAL', 'RISK_SPAM', 'RISK_DATALOSS'];

    /** @var string[] names of the context constants. */
    protected const CONTEXTS = [
        'CONTEXT_SYSTEM', 'CONTEXT_USER', 'CONTEXT_COURSECAT', 'CONTEXT_COURSE', 'CONTEXT_MODULE', 'CONTEXT_BLOCK',
    ];

    /** @var string[] names of the permission constants. */
    protected const PERMISSIONS = ['CAP_ALLOW', 'CAP_PREVENT', 'CAP_PROHIBIT', 'CAP_INHERIT'];

    /**
     * Construct.
     *
     * @param string $type plugin type.
     * @param string $plugin plugin name.
     * @param string $path path of db/access.php.
     */
    public function __construct(
        /** @var string plugin type */
        protected string $type,
        /** @var string plugin name */
        protected string $plugin,
        /** @var string path of db/access.php */
        protected string $path,
    ) {
    }

    /**
     * Get an editor for an installed plugin.
     *
     * @param string $component
     * @return self
     * @throws \moodle_exception if the plugin does not exist.
     */
    public static function for_component(string $component): self {
        $info = \core_plugin_manager::instance()->get_plugin_info($component);
        if ($info === null) {
            throw new \moodle_exception('invalidrecord', 'error', '', $component);
        }
        [$type, $plugin] = \core_component::normalize_component($component);
        return new self($type, $plugin, $info->rootdir . '/db/access.php');
    }

    /**
     * The part of a capability name before its own name.
     *
     * @return string
     */
    public function prefix(): string {
        return "{$this->type}/{$this->plugin}:";
    }

    /**
     * Get the capabilities of the file as rows of the editor.
     *
     * @return array[]
     * @throws \UnexpectedValueException if the file has a capability of another plugin.
     */
    public function rows(): array {
        $capabilities = [];
        if (is_file($this->path)) {
            include($this->path);
        }

        $rows = [];
        foreach ($capabilities as $name => $capability) {
            if (!str_starts_with($name, $this->prefix())) {
                throw new \UnexpectedValueException("The capability $name does not belong to this plugin.");
            }
            $known = array_flip(['riskbitmask', 'captype', 'contextlevel', 'archetypes', 'clonepermissionsfrom']);
            $rows[] = [
                'name'         => substr($name, strlen($this->prefix())),
                'captype'      => $capability['captype'] ?? 'read',
                'contextlevel' => (int)($capability['contextlevel'] ?? CONTEXT_SYSTEM),
                'risks'        => (int)($capability['riskbitmask'] ?? 0),
                'archetypes'   => $capability['archetypes'] ?? [],
                'clonefrom'    => $capability['clonepermissionsfrom'] ?? '',
                'extra'        => array_diff_key($capability, $known),
            ];
        }
        return $rows;
    }

    /**
     * Turn rows into the capabilities array, checking every value.
     *
     * @param array $rows
     * @return array
     * @throws \UnexpectedValueException on a wrong value.
     */
    public function capabilities(array $rows): array {
        $capabilities = [];
        foreach ($rows as $row) {
            $short = trim((string)($row['name'] ?? ''));
            if ($short === '') {
                continue;
            }
            if (!preg_match('/^[a-z0-9_]+$/', $short)) {
                throw new \UnexpectedValueException("Invalid capability name $short");
            }
            $name = $this->prefix() . $short;
            if (isset($capabilities[$name])) {
                throw new \UnexpectedValueException("The capability $short is there twice.");
            }
            if (!in_array($row['captype'] ?? '', ['read', 'write'], true)) {
                throw new \UnexpectedValueException("Invalid capability type of $short");
            }

            $capability = [];
            if (!empty($row['risks'])) {
                $capability['riskbitmask'] = (int)$row['risks'];
            }
            $capability['captype'] = $row['captype'];
            $capability['contextlevel'] = (int)$row['contextlevel'];
            $capability['archetypes'] = [];
            foreach ((array)($row['archetypes'] ?? []) as $archetype => $permission) {
                if (!preg_match('/^[a-z0-9_]+$/', (string)$archetype) || !is_numeric($permission)) {
                    throw new \UnexpectedValueException("Invalid permission of $short");
                }
                if ((int)$permission !== CAP_INHERIT) {
                    $capability['archetypes'][$archetype] = (int)$permission;
                }
            }
            if (!empty($row['clonefrom'])) {
                if (!preg_match('#^[a-z0-9_]+/[a-z0-9_]+:[a-z0-9_]+$#', $row['clonefrom'])) {
                    throw new \UnexpectedValueException("Invalid capability to clone for $short");
                }
                $capability['clonepermissionsfrom'] = $row['clonefrom'];
            }
            $capabilities[$name] = $capability + (array)($row['extra'] ?? []);
        }
        return $capabilities;
    }

    /**
     * Get the new content of the file, the code around the capabilities array is kept.
     *
     * @param array $rows
     * @return string
     */
    public function content(array $rows): string {
        [$header, $footer] = $this->surroundings();
        return $header . "\n\n" . $this->export($this->capabilities($rows)) . $footer;
    }

    /**
     * Plan the new db/access.php. The content is run once, to be sure that it gives the capabilities of the rows.
     *
     * @param array $rows
     * @param change_set $changes of the plugin.
     * @throws \UnexpectedValueException on a wrong value, or if the code around the array changes the result.
     */
    public function plan(array $rows, change_set $changes): void {
        $expected = $this->capabilities($rows);
        $content = $this->content($rows);
        if (plugin_files::syntax_error('access.php', $content) === null) {
            $temp = make_request_directory() . '/access.php';
            file_put_contents($temp, $content);
            $capabilities = [];
            include($temp);
            if ($capabilities != $expected) {
                throw new \UnexpectedValueException(get_string('file_edit_error', 'local_devassist'));
            }
        }
        $changes->put('db/access.php', $content);
    }

    /**
     * Get the code before and after the capabilities array.
     *
     * @return string[]
     */
    protected function surroundings(): array {
        if (!is_file($this->path)) {
            $header = "<?php\n" . common::get_standard_moodle_boilerplate()
                . common::get_default_file_doc_block("{$this->type}_{$this->plugin}")
                . common::get_moodle_internal_check();
            return [rtrim($header), ''];
        }

        $content = str_replace(["\r\n", "\r"], "\n", file_get_contents($this->path));
        $header = '';
        $footer = '';
        $state = 'before';
        $depth = 0;
        foreach (token_get_all($content) as $token) {
            $text = is_array($token) ? $token[1] : $token;
            if ($state === 'before' && is_array($token) && $token[0] === T_VARIABLE && $text === '$capabilities') {
                $state = 'inside';
            }
            if ($state === 'before') {
                $header .= $text;
            } else if ($state === 'after') {
                $footer .= $text;
            } else if ($token === '[' || $token === '(') {
                $depth++;
            } else if ($token === ']' || $token === ')') {
                $depth--;
            } else if ($token === ';' && $depth === 0) {
                $state = 'after';
            }
        }
        $footer = trim($footer);
        return [rtrim($header), $footer === '' ? '' : "\n" . $footer . "\n"];
    }

    /**
     * Export the capabilities as php code using the constants of moodle.
     *
     * @param array $capabilities
     * @return string
     */
    protected function export(array $capabilities): string {
        $constant = function (int $value, array $names): string {
            foreach ($names as $name) {
                if (defined($name) && constant($name) === $value) {
                    return $name;
                }
            }
            return (string)$value;
        };

        $output = '$capabilities = [' . "\n";
        foreach ($capabilities as $name => $capability) {
            $output .= "    '$name' => [\n";
            foreach ($capability as $key => $value) {
                if ($key === 'riskbitmask') {
                    $names = array_filter(self::RISKS, fn($risk) => defined($risk) && ($value & constant($risk)));
                    $code = $names ? implode(' | ', $names) : (string)$value;
                } else if ($key === 'contextlevel') {
                    $code = $constant($value, self::CONTEXTS);
                } else if ($key === 'archetypes') {
                    $code = "[\n";
                    foreach ($value as $archetype => $permission) {
                        $code .= "            '$archetype' => " . $constant($permission, self::PERMISSIONS) . ",\n";
                    }
                    $code .= '        ]';
                } else {
                    $code = var_export($value, true);
                }
                $output .= '        ' . var_export((string)$key, true) . " => $code,\n";
            }
            $output .= "    ],\n";
        }
        return $output . "];\n";
    }
}
