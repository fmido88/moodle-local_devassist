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

namespace local_devassist;

use local_devassist\local\change_set;
use local_devassist\local\lib_callbacks;
use local_devassist\local\plugin_files;
use local_devassist\local\scaffold;

/**
 * Tests of the parts added to a plugin.
 *
 * @package    local_devassist
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_devassist\local\scaffold
 * @covers     \local_devassist\local\lib_callbacks
 * @covers     \local_devassist\local\version_file
 */
final class scaffold_test extends \advanced_testcase {
    /** @var string directory of the plugin. */
    private string $root;

    /**
     * An empty plugin and the planned changes of it.
     *
     * @return change_set
     */
    private function changes(): change_set {
        return new change_set(new plugin_files('local_demo', $this->root, make_request_directory()));
    }

    /**
     * Add one part and write it.
     *
     * @param mixed ...$arguments of scaffold::add()
     */
    private function add(...$arguments): void {
        $changes = $this->changes();
        (new scaffold('local_demo', $changes))->add(...$arguments);
        $changes->apply($changes->fingerprint());
    }

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->root = make_request_directory() . '/demo';
        mkdir($this->root);
        file_put_contents("{$this->root}/version.php", "<?php\n\$plugin->version = 2026010100;\n");
    }

    /**
     * Every php file of the plugin must at least parse.
     */
    private function assert_all_parse(): void {
        foreach ((new plugin_files('local_demo', $this->root))->files() as $file) {
            $this->assertNull(plugin_files::syntax_error($file, file_get_contents("{$this->root}/$file")), $file);
        }
    }

    public function test_observers_and_hooks_get_their_class_and_method(): void {
        $this->add('observer', 'viewed', '\\core\\event\\course_viewed');
        $this->add('observer', 'created', \core\event\course_created::class);
        $this->add('hook', 'footer', \core\hook\output\before_footer_html_generation::class);
        $this->assert_all_parse();

        $class = file_get_contents("{$this->root}/classes/observer.php");
        $this->assertStringContainsString('public static function viewed(\\core\\event\\course_viewed $event)', $class);
        $this->assertStringContainsString('public static function created(\\core\\event\\course_created $event)', $class);

        $events = file_get_contents("{$this->root}/db/events.php");
        $this->assertStringContainsString("'eventname' => '\\\\core\\\\event\\\\course_viewed',", $events);
        // The description and the empty line of the file block are two lines.
        $this->assertMatchesRegularExpression('/^ \* Add description here\R \*\R \* @package/m', $events);

        $observers = [];
        include("{$this->root}/db/events.php");
        $this->assertSame('\\local_demo\\observer::viewed', $observers[0]['callback']);
        $this->assertCount(2, $observers);
        $callbacks = [];
        include("{$this->root}/db/hooks.php");
        $this->assertSame(['local_demo\\hook_callbacks', 'footer'], $callbacks[0]['callback']);

        $this->expectException(\moodle_exception::class);
        $this->add('observer', 'viewed', '\\core\\event\\course_viewed');
    }

    public function test_tasks_services_and_the_rest(): void {
        foreach (['task', 'webservice', 'event', 'message', 'cache', 'route'] as $kind) {
            $this->add($kind, "my_$kind");
        }
        $this->add('payment');
        $this->add('privacy');
        $this->assert_all_parse();

        $string = [];
        include("{$this->root}/lang/en/local_demo.php");
        $sorted = array_keys($string);
        sort($sorted, SORT_STRING);
        $this->assertSame($sorted, array_keys($string));
        $this->assertSame('My task', $string['task_my_task']);

        $tasks = $functions = [];
        include("{$this->root}/db/tasks.php");
        include("{$this->root}/db/services.php");
        $this->assertSame('local_demo\\task\\my_task', $tasks[0]['classname']);
        $this->assertArrayHasKey('local_demo_my_webservice', $functions);
        $this->assertFileExists("{$this->root}/classes/external/my_webservice.php");

        $this->expectException(\moodle_exception::class);
        $this->add('task', 'my_task');
    }

    public function test_callbacks_are_added_once(): void {
        foreach (array_keys(lib_callbacks::for_type('local')) as $callback) {
            $this->add('callback', 'form', '', $callback);
        }
        $this->assert_all_parse();
        $lib = file_get_contents("{$this->root}/lib.php");
        $this->assertStringContainsString('function local_demo_pluginfile(', $lib);
        $this->assertStringContainsString('function local_demo_output_fragment_form(', $lib);
        $this->assertArrayNotHasKey('add_instance', lib_callbacks::for_type('local'));
        $this->assertArrayHasKey('add_instance', lib_callbacks::for_type('mod'));

        $this->expectException(\moodle_exception::class);
        $this->add('callback', '', '', 'pluginfile');
    }

    public function test_classes_are_listed_without_loading_them(): void {
        $events = scaffold::class_names('local_demo', 'event');
        $this->assertContains('core\\event\\course_viewed', $events);
        $this->assertContains(
            'core\\hook\\output\\before_footer_html_generation',
            scaffold::class_names('local_demo', 'hook')
        );
    }

    public function test_upgrade_step_raises_the_version(): void {
        $this->add('upgradestep');
        $this->add('upgradestep');
        $this->assert_all_parse();
        $upgrade = file_get_contents("{$this->root}/db/upgrade.php");
        $this->assertSame(2, substr_count($upgrade, 'upgrade_plugin_savepoint(true, '));
        $plugin = new \stdClass();
        include("{$this->root}/version.php");
        $this->assertStringContainsString("if (\$oldversion < {$plugin->version}) {", $upgrade);
    }
}
