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

namespace local_devassist\local;

/**
 * Tar archives with stronger compression than zip.
 * Zip archives are handled by the zip packer of moodle.
 *
 * @package    local_devassist
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class archive {
    /** @var array<string, string> first bytes of each format. */
    protected const MAGIC = [
        'zip'     => "PK",
        'tar.gz'  => "\x1f\x8b",
        'tar.bz2' => "BZh",
        'tar.xz'  => "\xfd7zXZ\x00",
        'tar.zst' => "\x28\xb5\x2f\xfd",
    ];

    /**
     * Get the formats this server can write and read.
     *
     * @return string[]
     */
    public static function formats(): array {
        $formats = ['zip'];
        if (function_exists('gzopen')) {
            $formats[] = 'tar.gz';
        }
        if (function_exists('bzopen')) {
            $formats[] = 'tar.bz2';
        }
        foreach (['tar.xz' => 'xz', 'tar.zst' => 'zstd'] as $format => $program) {
            if (self::run([$program, '--version'])) {
                $formats[] = $format;
            }
        }
        return $formats;
    }

    /**
     * Find the format of a file from its first bytes.
     *
     * @param string $path
     * @return string|null
     */
    public static function detect(string $path): ?string {
        $start = (string)file_get_contents($path, false, null, 0, 6);
        foreach (self::MAGIC as $format => $magic) {
            if (str_starts_with($start, $magic)) {
                return $format;
            }
        }
        return null;
    }

    /**
     * Create a compressed tar archive.
     *
     * @param string $format one of the tar formats.
     * @param string[] $files path on disk keyed by the path inside the archive.
     * @param string $destination
     */
    public static function pack(string $format, array $files, string $destination): void {
        $tar = $destination . '.tar';
        $out = self::open($tar, 'wb');
        foreach ($files as $name => $path) {
            $name = ltrim(str_replace('\\', '/', (string)$name), '/');
            $size = filesize($path);
            if (strlen($name) > 100) {
                fwrite($out, self::header('././@LongLink', strlen($name) + 1, 'L'));
                fwrite($out, self::pad($name . "\0"));
            }
            fwrite($out, self::header(substr($name, 0, 100), $size, '0'));
            $in = self::open($path, 'rb');
            $copied = stream_copy_to_stream($in, $out, $size);
            fclose($in);
            if ($copied !== $size) {
                throw new \RuntimeException("Could not read $path");
            }
            fwrite($out, str_repeat("\0", (512 - $size % 512) % 512));
        }
        fwrite($out, str_repeat("\0", 1024));
        fclose($out);

        try {
            self::compress($format, $tar, $destination);
        } finally {
            unlink($tar);
        }
    }

    /**
     * Extract a compressed tar archive.
     *
     * @param string $format one of the tar formats.
     * @param string $source
     * @param string|null $directory null to only read the names.
     * @return string[] names of the files.
     */
    public static function unpack(string $format, string $source, ?string $directory): array {
        $tar = tempnam(sys_get_temp_dir(), 'tar');
        try {
            self::decompress($format, $source, $tar);
            $in = self::open($tar, 'rb');
            $longname = null;
            $header = '';
            $names = [];
            while (strlen($header = (string)fread($in, 512)) === 512 && trim($header, "\0") !== '') {
                $size = octdec(trim(substr($header, 124, 12), " \0"));
                $type = $header[156];
                if ($type === 'L') {
                    $longname = rtrim((string)fread($in, $size), "\0");
                    fseek($in, (512 - $size % 512) % 512, SEEK_CUR);
                    continue;
                }
                $name = $longname ?? rtrim(substr($header, 0, 100), "\0");
                $longname = null;
                if (preg_match('#(^|/)\.\.(/|$)|^/|^[a-z]:|\\\\#i', $name)) {
                    throw new \RuntimeException("Unsafe path in the archive: $name");
                }
                $names[] = $name;
                if ($directory === null || ($type !== '0' && $type !== "\0")) {
                    fseek($in, $size + (512 - $size % 512) % 512, SEEK_CUR);
                    continue;
                }
                $path = $directory . '/' . $name;
                if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0777, true)) {
                    throw new \RuntimeException("Could not create the directory of $name");
                }
                $out = self::open($path, 'wb');
                $copied = $size ? stream_copy_to_stream($in, $out, $size) : 0;
                fclose($out);
                if ($copied !== $size) {
                    throw new \RuntimeException('The archive is not complete.');
                }
                fseek($in, (512 - $size % 512) % 512, SEEK_CUR);
            }
            fclose($in);
            // An archive which was cut off has no closing block.
            if (strlen($header) !== 512 || trim($header, "\0") !== '') {
                throw new \RuntimeException('The archive is not complete.');
            }
            return $names;
        } finally {
            @unlink($tar);
        }
    }

    /**
     * Build the header of a tar entry.
     *
     * @param string $name
     * @param int $size
     * @param string $type
     * @return string
     */
    protected static function header(string $name, int $size, string $type): string {
        $header = pack(
            'a100a8a8a8a12a12a8a1a100a6a2a32a32a8a8a155a12',
            $name,
            '0000644',
            '0000000',
            '0000000',
            sprintf('%011o', $size),
            sprintf('%011o', time()),
            '        ',
            $type,
            '',
            'ustar',
            '00',
            '',
            '',
            '',
            '',
            '',
            ''
        );
        $checksum = array_sum(array_map('ord', str_split($header)));
        return substr_replace($header, sprintf("%06o\0 ", $checksum), 148, 8);
    }

    /**
     * Fill the last block of an entry.
     *
     * @param string $data
     * @return string
     */
    protected static function pad(string $data): string {
        return $data . str_repeat("\0", (512 - strlen($data) % 512) % 512);
    }

    /**
     * Compress a file.
     *
     * @param string $format
     * @param string $source
     * @param string $destination
     */
    protected static function compress(string $format, string $source, string $destination): void {
        if ($format === 'tar.gz' || $format === 'tar.bz2') {
            $in = self::open($source, 'rb');
            $out = $format === 'tar.gz' ? gzopen($destination, 'wb9') : bzopen($destination, 'w');
            while (!feof($in)) {
                $data = (string)fread($in, 1048576);
                $written = $format === 'tar.gz' ? gzwrite($out, $data) : bzwrite($out, $data);
                if ($written !== strlen($data)) {
                    throw new \RuntimeException('Could not write the archive, is the disk full?');
                }
            }
            fclose($in);
            $format === 'tar.gz' ? gzclose($out) : bzclose($out);
            return;
        }
        $command = $format === 'tar.xz' ? ['xz', '-9', '-T0', '-c', $source] : ['zstd', '-19', '-T0', '-q', '-c', $source];
        if (!self::run($command, $destination)) {
            throw new \RuntimeException("Compression to $format failed.");
        }
    }

    /**
     * Decompress a file.
     *
     * @param string $format
     * @param string $source
     * @param string $destination
     */
    protected static function decompress(string $format, string $source, string $destination): void {
        if (!in_array($format, self::formats(), true)) {
            throw new \RuntimeException("This server cannot read $format archives.");
        }
        if ($format === 'tar.gz' || $format === 'tar.bz2') {
            $in = $format === 'tar.gz' ? gzopen($source, 'rb') : bzopen($source, 'r');
            $out = self::open($destination, 'wb');
            while (true) {
                $data = $format === 'tar.gz' ? gzread($in, 1048576) : bzread($in, 8192);
                if ($data === false) {
                    throw new \RuntimeException('The archive is damaged.');
                }
                if ($data === '') {
                    break;
                }
                fwrite($out, $data);
            }
            fclose($out);
            $format === 'tar.gz' ? gzclose($in) : bzclose($in);
            return;
        }
        $program = $format === 'tar.xz' ? 'xz' : 'zstd';
        if (!self::run([$program, '-d', '-q', '-c', $source], $destination)) {
            throw new \RuntimeException('The archive is damaged.');
        }
    }

    /**
     * Open a file or fail.
     *
     * @param string $path
     * @param string $mode
     * @return resource
     */
    protected static function open(string $path, string $mode) {
        $handle = fopen($path, $mode);
        if (!$handle) {
            throw new \RuntimeException("Could not open $path");
        }
        return $handle;
    }

    /**
     * Run a program without a shell.
     *
     * @param string[] $command
     * @param string|null $output file which receives the standard output.
     * @return bool true if it ran and succeeded.
     */
    protected static function run(array $command, ?string $output = null): bool {
        if (!function_exists('proc_open')) {
            return false;
        }
        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $descriptors = [1 => ['file', $output ?? $null, 'w'], 2 => ['file', $null, 'w']];
        $process = @proc_open($command, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
        return is_resource($process) && proc_close($process) === 0;
    }
}
