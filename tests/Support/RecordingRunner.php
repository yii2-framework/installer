<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Support;

use Closure;

use yii2\framework\installer\Process\ProcessRunner;

use function array_shift;
use function count;
use function implode;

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
     * @param list<string> $lines Lines every captured command prints, unless `$printed` names the command.
     * @param (Closure(list<string>, string): void)|null $effect Called with the command and its directory when a
     * command runs, to leave in the project what the real command would.
     * @param array<string, list<string>> $printed Lines a captured command prints instead of `$lines`, keyed by its
     * arguments joined with spaces.
     * @param array<string, non-empty-list<array{int, string}>> $replies Exit code and standard output of each run of a
     * captured command, before both of the above, keyed the same way; the last one answers every further run.
     */
    public function __construct(
        private array $exitCodes = [],
        private readonly array $lines = [],
        private readonly Closure|null $effect = null,
        private readonly array $printed = [],
        private array $replies = [],
    ) {}

    public function capture(array $command, string $directory, Closure $progress): array
    {
        $code = $this->run($command, $directory);
        $key = implode(' ', $command);
        $lines = $this->printed[$key] ?? $this->lines;

        if (isset($this->replies[$key])) {
            [$code, $stdout] = $this->replies[$key][0];
            $lines = [$stdout];

            if (count($this->replies[$key]) > 1) {
                array_shift($this->replies[$key]);
            }
        }

        foreach ($lines as $line) {
            $progress($line);
        }

        return [
            'code' => $code,
            'output' => implode('', $lines),
            'stdout' => implode('', $lines),
        ];
    }

    public function run(array $command, string $directory): int
    {
        $this->runs[] = ['command' => $command, 'directory' => $directory];

        if ($this->effect !== null) {
            ($this->effect)($command, $directory);
        }

        return array_shift($this->exitCodes) ?? 0;
    }
}
