<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Support;

use yii2\framework\installer\Process\ProcessRunner;

use function array_shift;

/**
 * Records the commands the installer asks to run and answers each one with the next exit code it was given.
 */
final class RecordingRunner implements ProcessRunner
{
    /**
     * @var list<array{command: list<string>, directory: string}> Commands in the order they were run.
     */
    public array $runs = [];

    /**
     * @param list<int> $exitCodes Exit codes to answer with, in order; `0` once they run out.
     */
    public function __construct(private array $exitCodes = []) {}

    public function run(array $command, string $directory): int
    {
        $this->runs[] = ['command' => $command, 'directory' => $directory];

        return array_shift($this->exitCodes) ?? 0;
    }
}
