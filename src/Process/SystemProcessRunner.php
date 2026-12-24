<?php

declare(strict_types=1);

namespace yii2\framework\installer\Process;

use Closure;

use function fgets;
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

        // the output and the errors are read as they come, whichever has a line ready, until both are closed.
        while ($pipes !== []) {
            $ready = $pipes;
            $write = $except = null;

            stream_select($ready, $write, $except, null);

            foreach ($ready as $index => $pipe) {
                $line = fgets($pipe);

                if ($line === false) {
                    unset($pipes[$index]);
                } else {
                    $output .= $line;
                    // pipe 1 is the standard output, pipe 2 the error output.
                    $stdout .= $index === 1 ? $line : '';

                    $progress($line);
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
