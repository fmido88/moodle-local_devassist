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

namespace local_devassist\local;

use core_component;
use local_devassist\common;
use moodle_exception;
use PhpToken;

/**
 * Adds the usual parts of a plugin: class files, entries of db files, strings and lib.php callbacks.
 *
 * Nothing which is already there is replaced. Everything is planned in a change set, to be shown before it is written.
 *
 * @package    local_devassist
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scaffold {
    /** @var string[] what can be added, and the fields each needs. */
    public const KINDS = [
        'observer' => ['name', 'target'],
        'hook' => ['name', 'target'],
        'task' => ['name'],
        'webservice' => ['name'],
        'event' => ['name'],
        'message' => ['name'],
        'cache' => ['name'],
        'callback' => ['callback', 'name'],
        'route' => ['name'],
        'payment' => [],
        'privacy' => [],
        'upgradestep' => [],
    ];

    /** @var string type of the plugin. */
    protected string $type;

    /** @var string name of the plugin without its type. */
    protected string $plugin;

    /**
     * Construct.
     *
     * @param string $component
     * @param change_set $changes of the plugin.
     */
    public function __construct(
        /** @var string component */
        protected string $component,
        /** @var change_set changes */
        protected change_set $changes,
    ) {
        [$this->type, $this->plugin] = core_component::normalize_component($component);
    }

    /**
     * The classes of a namespace in core, its subsystems and one plugin. Read from the file names, so that none is loaded.
     *
     * @param string $component
     * @param string $namespace such as event or hook.
     * @return string[]
     */
    public static function class_names(string $component, string $namespace): array {
        global $CFG;
        $places = ['core' => "{$CFG->libdir}/classes"];
        foreach (core_component::get_core_subsystems() as $subsystem => $directory) {
            if ($directory) {
                $places["core_$subsystem"] = "$directory/classes";
            }
        }
        $places[$component] = core_component::get_component_directory($component) . '/classes';

        $names = [];
        foreach ($places as $owner => $directory) {
            if (!is_dir("$directory/$namespace")) {
                continue;
            }
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator("$directory/$namespace", \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($files as $file) {
                if ($file->getExtension() === 'php') {
                    $relative = substr($file->getPathname(), strlen("$directory/"), -4);
                    $names[] = "$owner\\" . str_replace(['/', '\\'], '\\', $relative);
                }
            }
        }
        sort($names);
        return $names;
    }

    /**
     * Plan one addition.
     *
     * @param string $kind one of KINDS.
     * @param string $name of the class method, task, message or cache.
     * @param string $target the event or hook class to listen to.
     * @param string $callback one of the lib.php callbacks.
     */
    public function add(string $kind, string $name = '', string $target = '', string $callback = ''): void {
        if (!isset(self::KINDS[$kind])) {
            throw new moodle_exception('invalidparameter', 'debug');
        }
        $needsname = in_array('name', self::KINDS[$kind])
            && ($kind !== 'callback' || str_ends_with($callback, 'output_fragment'));
        if ($needsname && !preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
            throw new moodle_exception('invalidname', 'local_devassist');
        }
        $this->{"add_$kind"}($name, ltrim($target, '\\'), $callback);
    }

    /**
     * An event observer: the method and its line in db/events.php.
     *
     * @param string $name method name.
     * @param string $event class of the event.
     */
    protected function add_observer(string $name, string $event): void {
        if (!class_exists($event) || !is_subclass_of($event, \core\event\base::class)) {
            throw new moodle_exception('noevent', 'local_devassist');
        }
        $this->method('observer', $name, <<<CODE
/**
 * Observer of $event.
 *
 * @param \\$event \$event
 */
public static function $name(\\$event \$event): void {
}
CODE);
        $eventname = str_replace('\\', '\\\\', "\\$event");
        $this->entry('observers', "[\n    'eventname' => '$eventname',\n"
            . "    'callback' => '\\\\{$this->component}\\\\observer::$name',\n]");
    }

    /**
     * A hook callback: the method and its line in db/hooks.php.
     *
     * @param string $name method name.
     * @param string $hook class of the hook.
     */
    protected function add_hook(string $name, string $hook): void {
        if (!class_exists($hook)) {
            throw new moodle_exception('nohook', 'local_devassist');
        }
        $this->method('hook_callbacks', $name, <<<CODE
/**
 * Callback of $hook.
 *
 * @param \\$hook \$hook
 */
public static function $name(\\$hook \$hook): void {
}
CODE);
        $this->entry('hooks', "[\n    'hook' => \\$hook::class,\n"
            . "    'callback' => [\\{$this->component}\\hook_callbacks::class, '$name'],\n]");
    }

    /**
     * A scheduled task.
     *
     * @param string $name class name.
     */
    protected function add_task(string $name): void {
        $this->new_class("task\\$name", "Scheduled task $name.", <<<CODE
class $name extends \\core\\task\\scheduled_task {
    /**
     * Name shown to the administrator.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task_$name', '{$this->component}');
    }

    /**
     * Do the work.
     */
    public function execute() {
    }
}
CODE);
        $this->string("task_$name", $this->words($name));
        $this->entry('tasks', "[\n    'classname' => '{$this->component}\\\\task\\\\$name',\n    'blocking' => 0,\n"
            . "    'minute' => 'R',\n    'hour' => '2',\n    'day' => '*',\n    'month' => '*',\n    'dayofweek' => '*',\n]");
    }

    /**
     * A web service function.
     *
     * @param string $name class name.
     */
    protected function add_webservice(string $name): void {
        $this->new_class("external\\$name", "Web service $name.", <<<CODE
class $name extends \\core_external\\external_api {
    /**
     * Parameters.
     *
     * @return \\core_external\\external_function_parameters
     */
    public static function execute_parameters(): \\core_external\\external_function_parameters {
        return new \\core_external\\external_function_parameters([]);
    }

    /**
     * Run the function.
     *
     * @return array
     */
    public static function execute(): array {
        \$context = \\core\\context\\system::instance();
        self::validate_context(\$context);
        // Check the capability which this function needs before you return anything.
        require_capability('moodle/site:config', \$context);
        return [];
    }

    /**
     * What is returned.
     *
     * @return \\core_external\\external_single_structure
     */
    public static function execute_returns(): \\core_external\\external_single_structure {
        return new \\core_external\\external_single_structure([]);
    }
}
CODE);
        $this->entry('functions', "'{$this->component}_$name' => [\n"
            . "    'classname' => '{$this->component}\\\\external\\\\$name',\n"
            . "    'description' => '" . $this->words($name) . ".',\n    'type' => 'read',\n    'ajax' => true,\n]");
    }

    /**
     * An event of the plugin.
     *
     * @param string $name class name.
     */
    protected function add_event(string $name): void {
        $this->new_class("event\\$name", "Event $name.", <<<CODE
class $name extends \\core\\event\\base {
    /**
     * Set the basic facts of the event.
     */
    protected function init() {
        \$this->data['crud'] = 'r';
        \$this->data['edulevel'] = self::LEVEL_OTHER;
        \$this->context = \\core\\context\\system::instance();
    }

    /**
     * Name of the event.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event_$name', '{$this->component}');
    }

    /**
     * What happened.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '{\$this->userid}' did something.";
    }
}
CODE);
        $this->string("event_$name", $this->words($name));
    }

    /**
     * A message provider.
     *
     * @param string $name
     */
    protected function add_message(string $name): void {
        $this->string("messageprovider:$name", $this->words($name));
        $this->entry('messages', "'$name' => [\n    'defaults' => [\n"
            . "        'popup' => MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED,\n        'email' => MESSAGE_PERMITTED,\n    ],\n]");
    }

    /**
     * A cache definition.
     *
     * @param string $name
     */
    protected function add_cache(string $name): void {
        $this->string("cachedef_$name", $this->words($name));
        $this->entry('caches', "'$name' => [\n    'mode' => \\cache_store::MODE_APPLICATION,\n]");
    }

    /**
     * A function of lib.php.
     *
     * @param string $name name of the fragment, for the fragment callback.
     * @param string $target unused.
     * @param string $callback
     */
    protected function add_callback(string $name, string $target, string $callback): void {
        $templates = lib_callbacks::for_type($this->type);
        if (!isset($templates[$callback])) {
            throw new moodle_exception('invalidparameter', 'debug');
        }
        $prefix = $this->type === 'mod' ? $this->plugin : $this->component;
        $function = "{$prefix}_" . $callback . ($callback === 'output_fragment' ? "_$name" : '');
        $content = $this->changes->get('lib.php') ?? $this->header('Callbacks of the plugin.');
        if ($this->declares($content, $function)) {
            throw new moodle_exception('alreadythere', 'local_devassist', '', $function);
        }
        $code = str_replace(['{function}', '{component}'], [$function, $this->component], $templates[$callback]);
        $content = preg_replace('/\?>\s*$/', '', $content);
        $this->changes->put('lib.php', rtrim($content) . "\n\n" . $code . "\n");
    }

    /**
     * A page of the router.
     *
     * @param string $name class name.
     */
    protected function add_route(string $name): void {
        $path = str_replace('_', '-', $name);
        $this->new_class("route\\controller\\$name", "Page at /{$this->component}/$path.", <<<CODE
class $name {
    use \\core\\router\\route_controller;

    /**
     * The page.
     *
     * @param \\Psr\\Http\\Message\\ServerRequestInterface \$request
     * @param \\Psr\\Http\\Message\\ResponseInterface \$response
     * @return \\Psr\\Http\\Message\\ResponseInterface
     */
    #[\\core\\router\\route(
        path: '/$path',
        method: ['GET'],
        requirelogin: new \\core\\router\\require_login(requirelogin: true),
    )]
    public function page(
        \\Psr\\Http\\Message\\ServerRequestInterface \$request,
        \\Psr\\Http\\Message\\ResponseInterface \$response,
    ): \\Psr\\Http\\Message\\ResponseInterface {
        \$response->getBody()->write('$name');
        return \$response;
    }
}
CODE);
    }

    /**
     * The payment service provider.
     */
    protected function add_payment(): void {
        $this->new_class('payment\\service_provider', 'What the payment subsystem asks this plugin.', <<<CODE
class service_provider implements \\core_payment\\local\\callback\\service_provider {
    /**
     * Price and account of an item.
     *
     * @param string \$paymentarea
     * @param int \$itemid
     * @return \\core_payment\\local\\entities\\payable
     */
    public static function get_payable(string \$paymentarea, int \$itemid): \\core_payment\\local\\entities\\payable {
        throw new \\core\\exception\\coding_exception('get_payable is not written yet');
    }

    /**
     * Where the user goes after paying.
     *
     * @param string \$paymentarea
     * @param int \$itemid
     * @return \\moodle_url
     */
    public static function get_success_url(string \$paymentarea, int \$itemid): \\moodle_url {
        return new \\moodle_url('/');
    }

    /**
     * Give the user what was paid for.
     *
     * @param string \$paymentarea
     * @param int \$itemid
     * @param int \$paymentid
     * @param int \$userid
     * @return bool
     */
    public static function deliver_order(string \$paymentarea, int \$itemid, int \$paymentid, int \$userid): bool {
        return false;
    }
}
CODE);
    }

    /**
     * A privacy provider for a plugin which stores no personal data.
     */
    protected function add_privacy(): void {
        $this->new_class('privacy\\provider', 'This plugin stores no personal data.', <<<CODE
class provider implements \\core_privacy\\local\\metadata\\null_provider {
    /**
     * Why there is nothing to report.
     *
     * @return string
     */
    public static function get_reason(): string {
        return 'privacy:metadata';
    }
}
CODE);
        $this->string('privacy:metadata', 'The plugin stores no personal data.');
    }

    /**
     * An empty upgrade step with its savepoint and the new version.
     */
    protected function add_upgradestep(): void {
        $version = version_file::bump($this->changes, $this->component);
        $savepoint = $this->type === 'mod' ? "upgrade_mod_savepoint(true, $version, '{$this->plugin}');"
            : ($this->type === 'block' ? "upgrade_block_savepoint(true, $version, '{$this->plugin}');"
            : "upgrade_plugin_savepoint(true, $version, '{$this->type}', '{$this->plugin}');");
        $step = "    if (\$oldversion < $version) {\n        $savepoint\n    }\n\n";

        $content = $this->changes->get('db/upgrade.php');
        if ($content === null) {
            $function = $this->type === 'mod' ? "xmldb_{$this->plugin}_upgrade" : "xmldb_{$this->component}_upgrade";
            $content = $this->header('Upgrade steps.') . "\n/**\n * Upgrade the plugin.\n *\n"
                . " * @param int \$oldversion\n * @return bool\n */\nfunction $function(\$oldversion) {\n    return true;\n}\n";
        }
        $position = strrpos($content, '    return true;');
        if ($position === false) {
            throw new moodle_exception('noreturn', 'local_devassist');
        }
        $this->changes->put('db/upgrade.php', substr_replace($content, $step, $position, 0));
    }

    /**
     * Start of a new php file.
     *
     * @param string $description
     * @return string
     */
    protected function header(string $description): string {
        return "<?php\n" . rtrim(common::get_standard_moodle_boilerplate()) . "\n\n/**\n * $description\n *\n"
            . " * @package    {$this->component}\n * @copyright  " . date('Y') . "\n"
            . " * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later\n */\n";
    }

    /**
     * A new class file, refused if it is there.
     *
     * @param string $class name below the namespace of the plugin.
     * @param string $description
     * @param string $code of the class.
     */
    protected function new_class(string $class, string $description, string $code): void {
        $file = 'classes/' . str_replace('\\', '/', $class) . '.php';
        if ($this->changes->get($file) !== null) {
            throw new moodle_exception('alreadythere', 'local_devassist', '', $file);
        }
        $parts = explode('\\', $class);
        array_pop($parts);
        $namespace = implode('\\', array_merge([$this->component], $parts));
        $docs = "/**\n * $description\n *\n * @package    {$this->component}\n * @copyright  " . date('Y') . "\n"
            . " * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later\n */\n";
        $this->changes->put($file, $this->header($description) . "\nnamespace $namespace;\n\n$docs$code\n");
    }

    /**
     * Add a method to a class of the plugin, making the class if it is not there.
     *
     * @param string $class
     * @param string $name of the method.
     * @param string $code of the method with its comment.
     */
    protected function method(string $class, string $name, string $code): void {
        $file = "classes/$class.php";
        $indented = preg_replace('/^(?=.)/m', '    ', str_replace("\r\n", "\n", $code));
        $content = $this->changes->get($file);
        if ($content === null) {
            $this->new_class($class, 'Callbacks of the plugin.', "class $class {\n$indented\n}");
            return;
        }
        if ($this->declares($content, $name)) {
            throw new moodle_exception('alreadythere', 'local_devassist', '', "$class::$name");
        }
        // The class must be the last thing of the file, so its last brace is where the method goes.
        $code = array_values(array_filter(PhpToken::tokenize($content), fn($token) => !$token->isIgnorable()));
        $classes = array_filter(
            $code,
            fn($token, $i) => $token->is(T_CLASS) && !($code[$i - 1] ?? null)?->is(T_DOUBLE_COLON),
            ARRAY_FILTER_USE_BOTH
        );
        $last = end($code);
        if (count($classes) !== 1 || !$last || $last->text !== '}') {
            throw new moodle_exception('notoneclass', 'local_devassist', '', $file);
        }
        $before = rtrim(substr($content, 0, $last->pos));
        $glue = str_ends_with($before, '{') ? "\n" : "\n\n";
        $this->changes->put($file, $before . $glue . $indented . "\n" . substr($content, $last->pos));
    }

    /**
     * Whether the code declares a function of this name.
     *
     * @param string $content
     * @param string $name
     * @return bool
     */
    protected function declares(string $content, string $name): bool {
        $code = array_values(array_filter(PhpToken::tokenize($content), fn($token) => !$token->isIgnorable()));
        foreach ($code as $i => $token) {
            if ($token->is(T_FUNCTION) && strcasecmp(($code[$i + 1] ?? null)?->text ?? '', $name) === 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Add an entry to a db file.
     *
     * @param string $kind one of db_file::KINDS.
     * @param string $code
     */
    protected function entry(string $kind, string $code): void {
        [$file, $variable] = db_file::KINDS[$kind];
        $content = $this->changes->get($file) ?? change_page::new_db_file($this->component);
        try {
            $this->changes->put($file, (new db_file($variable))->append($content, $code));
        } catch (\UnexpectedValueException $e) {
            throw new moodle_exception('notplainarray', 'local_devassist', '', "$file: \$$variable");
        }
    }

    /**
     * Add an English string where the alphabet puts it, one which is there is kept.
     *
     * @param string $identifier
     * @param string $text
     */
    protected function string(string $identifier, string $text): void {
        $file = 'lang/en/' . ($this->type === 'mod' ? $this->plugin : $this->component) . '.php';
        $content = $this->changes->get($file) ?? $this->header('English strings.') . "\n";
        if (preg_match('/^\$string\[\'' . preg_quote($identifier, '/') . '\'\]/m', $content)) {
            return;
        }
        $line = "\$string['$identifier'] = '" . addcslashes($text, "'\\") . "';\n";
        preg_match_all('/^\$string\[\'([^\']+)\'\]/m', $content, $found, PREG_OFFSET_CAPTURE);
        foreach ($found[1] as $i => [$other]) {
            if (strcmp($other, $identifier) > 0) {
                $this->changes->put($file, substr_replace($content, $line, $found[0][$i][1], 0));
                return;
            }
        }
        $this->changes->put($file, rtrim($content) . "\n" . ($found[0] ? '' : "\n") . $line);
    }

    /**
     * A name as words.
     *
     * @param string $name
     * @return string
     */
    protected function words(string $name): string {
        return ucfirst(str_replace('_', ' ', $name));
    }
}
