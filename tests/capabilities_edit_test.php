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
 * Tests of the capabilities editor.
 *
 * @package    local_devassist
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_devassist\capabilities_edit
 */
final class capabilities_edit_test extends \basic_testcase {
    /** @var string temporary access.php file. */
    private string $path;

    /** @var string directory of the plugin. */
    private string $root;

    protected function setUp(): void {
        parent::setUp();
        $this->root = make_request_directory();
        mkdir("{$this->root}/db");
        $this->path = "{$this->root}/db/access.php";
        file_put_contents($this->path, <<<'PHP'
<?php
// Header.
defined('MOODLE_INTERNAL') || die();

$capabilities = [
    'local/demo:view' => [
        'riskbitmask' => RISK_XSS | RISK_SPAM,
        'captype' => 'read',
        'contextlevel' => CONTEXT_COURSE,
        'archetypes' => ['manager' => CAP_ALLOW],
    ],
];

$deprecatedcapabilities = ['local/demo:old' => ['replacement' => 'local/demo:view']];
PHP);
    }

    /**
     * Write the rows as the page does.
     *
     * @param capabilities_edit $editor
     * @param array $rows
     */
    private function save(capabilities_edit $editor, array $rows): void {
        $changes = new change_set(new plugin_files('local_demo', $this->root, make_request_directory()));
        $editor->plan($rows, $changes);
        $changes->apply($changes->fingerprint());
    }

    public function test_save_keeps_the_rest_of_the_file(): void {
        $editor = new capabilities_edit('local', 'demo', $this->path);
        $rows = $editor->rows();
        $rows[] = ['name' => 'edit', 'captype' => 'write', 'contextlevel' => CONTEXT_SYSTEM,
            'risks' => 0, 'archetypes' => ['manager' => CAP_ALLOW, 'student' => CAP_INHERIT], 'clonefrom' => ''];
        $this->save($editor, $rows);

        $content = file_get_contents($this->path);
        $this->assertStringContainsString('$deprecatedcapabilities', $content);
        $this->assertStringContainsString('// Header.', $content);
        $this->assertStringContainsString("'riskbitmask' => RISK_XSS | RISK_SPAM,", $content);
        $this->assertStringContainsString("'contextlevel' => CONTEXT_COURSE,", $content);
        $this->assertSame(['view', 'edit'], array_column($editor->rows(), 'name'));
        $this->assertSame(['manager' => CAP_ALLOW], $editor->rows()[1]['archetypes']);
    }

    public function test_deleting_every_row(): void {
        $editor = new capabilities_edit('local', 'demo', $this->path);
        $this->save($editor, []);
        $this->assertSame([], $editor->rows());
    }

    public function test_names_are_checked(): void {
        $editor = new capabilities_edit('local', 'demo', $this->path);
        $row = ['name' => "a' => 1, phpinfo(), '", 'captype' => 'read', 'contextlevel' => CONTEXT_SYSTEM];
        $this->expectException(\UnexpectedValueException::class);
        $editor->content([$row]);
    }
}
