<?php

declare(strict_types=1);

namespace yii2\framework\installer\Process;

use Closure;

/**
 * Runs an external command for the installer, so the steps of an installation can be tested without Composer or PHP.
 */
interface ProcessRunner
{
    /**
     * Runs a command without showing what it prints, and waits for it to finish.
     *
     * @param list<string> $command Executable followed by its arguments; no shell interprets them.
     * @param string $directory Working directory of the command.
     * @param Closure(string): void $progress Called with every line the command prints, as it prints it.
     *
     * @return array{code: int, output: string, stdout: string} Exit code of the command, `127` when it could not be
     * started, everything it printed on its standard output and error, and what it printed on its standard output.
     */
    public function capture(array $command, string $directory, Closure $progress): array;
    /**
     * Runs a command and waits for it to finish.
     *
     * @param list<string> $command Executable followed by its arguments; no shell interprets them.
     * @param string $directory Working directory of the command.
     *
     * @return int Exit code of the command; `127` when it could not be started.
     */
    public function run(array $command, string $directory): int;
}
