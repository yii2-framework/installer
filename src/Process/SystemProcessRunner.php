<?php

declare(strict_types=1);

namespace yii2\framework\installer\Process;

use Closure;

use function explode;
use function feof;
use function fread;
use function is_resource;
use function proc_close;
use function proc_open;
use function stream_select;

/**
 * Runs a command as a child process that shares the terminal of the installer, so its output and questions reach the
 * user directly.
 */
final class SystemProcessRunner implements ProcessRunner
{
    /**
     * Exit code reported when the command could not be started, as a shell reports a missing executable.
     */
    public const int NOT_STARTED = 127;

    /**
     * Bytes to read at once from a pipe.
     */
    private const int CHUNK = 8192;

    public function capture(array $command, string $directory, Closure $progress): array
    {
        $process = @proc_open($command, [STDIN, ['pipe', 'w'], ['pipe', 'w']], $pipes, $directory);

        if (!is_resource($process)) {
            return [
                'code' => self::NOT_STARTED,
                'output' => '',
                'stdout' => '',
            ];
        }

        $output = $stdout = '';
        // text of each pipe after its last line break; pipe 1 is the standard output, pipe 2 the error output.
        $partial = ['', '', ''];

        $print = static function (int $index, string $line) use (&$output, &$stdout, $progress): void {
            $output .= $line;
            $stdout .= $index === 1 ? $line : '';

            $progress($line);
        };

        // each pipe is read as its data comes, never up to the end of a line: the command may be waiting for the other one.
        while ($pipes !== []) {
            $ready = $pipes;
            $write = $except = null;

            stream_select($ready, $write, $except, null);

            foreach ($ready as $index => $pipe) {
                foreach (explode("\n", (string) fread($pipe, self::CHUNK)) as $ended => $text) {
                    if ($ended > 0) {
                        $print($index, "{$partial[$index]}\n");

                        $partial[$index] = '';
                    }

                    $partial[$index] .= $text;
                }

                if (feof($pipe)) {
                    unset($pipes[$index]);

                    if ($partial[$index] !== '') {
                        $print($index, $partial[$index]);
                    }
                }
            }
        }

        return [
            'code' => proc_close($process),
            'output' => $output,
            'stdout' => $stdout,
        ];
    }

    public function run(array $command, string $directory): int
    {
        $process = @proc_open($command, [STDIN, STDOUT, STDERR], $pipes, $directory);

        return is_resource($process)
            ? proc_close($process)
            : self::NOT_STARTED;
    }
}
