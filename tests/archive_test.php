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

use local_devassist\local\archive;
use local_devassist\local\backup_set;

/**
 * Tests of the tar formats and of backups split into parts.
 *
 * @package    local_devassist
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_devassist\local\archive
 * @covers     \local_devassist\local\backup_set
 */
final class archive_test extends \basic_testcase {
    /** @var string temporary directory. */
    private string $root;

    protected function setUp(): void {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/devassist_' . uniqid();
        mkdir($this->root);
    }

    protected function tearDown(): void {
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->root);
        parent::tearDown();
    }

    public function test_round_trip_in_every_tar_format(): void {
        $long = '/sub/' . str_repeat('a', 60) . '/' . str_repeat('b', 60) . '.txt';
        $contents = [$long => random_bytes(100000), 'empty.txt' => '', 'block.bin' => str_repeat('x', 1024)];
        $files = [];
        foreach (array_values($contents) as $i => $content) {
            file_put_contents("{$this->root}/in$i", $content);
            $files[array_keys($contents)[$i]] = "{$this->root}/in$i";
        }

        foreach (array_diff(archive::formats(), ['zip']) as $format) {
            archive::pack($format, $files, "{$this->root}/a.$format");
            $this->assertSame($format, archive::detect("{$this->root}/a.$format"));
            archive::unpack($format, "{$this->root}/a.$format", "{$this->root}/out_$format");
            foreach ($contents as $name => $content) {
                $this->assertSame($content, file_get_contents("{$this->root}/out_$format/" . ltrim($name, '/')));
            }
        }
    }

    public function test_paths_outside_the_target_are_refused(): void {
        file_put_contents("{$this->root}/in", 'x');
        archive::pack('tar.gz', ['../evil.txt' => "{$this->root}/in"], "{$this->root}/bad");
        $this->expectException(\RuntimeException::class);
        archive::unpack('tar.gz', "{$this->root}/bad", "{$this->root}/out");
    }

    public function test_a_cut_off_archive_is_refused(): void {
        file_put_contents("{$this->root}/in", str_repeat('x', 2000));
        archive::pack('tar.gz', ['a' => "{$this->root}/in", 'b' => "{$this->root}/in"], "{$this->root}/whole");
        $tar = gzdecode(file_get_contents("{$this->root}/whole"));
        file_put_contents("{$this->root}/cut", gzencode(substr($tar, 0, 2560)));
        $this->expectException(\RuntimeException::class);
        archive::unpack('tar.gz', "{$this->root}/cut", "{$this->root}/out");
    }

    public function test_parts_are_grouped_and_joined_in_order(): void {
        $names = ['files_100_chunk_0001.zip' => 'def', 'files_100_chunk_0000.zip' => 'abc',
            'plugins_200_chunk_0000.tar.gz' => 'p', 'note.txt' => 'n'];
        foreach ($names as $name => $content) {
            file_put_contents("{$this->root}/$name", $content);
        }

        $sets = backup_set::find($this->root);
        $this->assertSame(['plugins_200', 'files_100'], array_keys($sets));
        $this->assertSame('files', backup_set::thing(array_keys($sets['files_100']->files)));
        $this->assertNull(backup_set::thing(['other.zip']));

        backup_set::join($sets['files_100']->files, "{$this->root}/joined");
        $this->assertSame('abcdef', file_get_contents("{$this->root}/joined"));
    }

    public function test_a_missing_part_is_refused(): void {
        $this->expectException(\UnexpectedValueException::class);
        backup_set::join(['files_1_chunk_0000.zip' => 'x', 'files_1_chunk_0002.zip' => 'y'], "{$this->root}/joined");
    }
}
