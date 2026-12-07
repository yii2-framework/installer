<?php

declare(strict_types=1);

namespace yii2\framework\installer\Process;

use function is_resource;
use function proc_close;
use function proc_open;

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

    public function run(array $command, string $directory): int
    {
        $process = @proc_open($command, [STDIN, STDOUT, STDERR], $pipes, $directory);

        return is_resource($process)
            ? proc_close($process)
            : self::NOT_STARTED;
    }
}
