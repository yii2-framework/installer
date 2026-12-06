<?php

declare(strict_types=1);

namespace yii2\framework\installer\Process;

/**
 * Runs an external command for the installer, so the steps of an installation can be tested without Composer or PHP.
 */
interface ProcessRunner
{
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
