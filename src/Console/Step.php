<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console;

/**
 * Represents a step of a command: one or more external commands the user sees as one line once they all succeed.
 */
final readonly class Step
{
    /**
     * Creates the step.
     *
     * @param string $done What the step did, in the past tense, as its line tells once it ends.
     * @param list<array{string, list<string>}> $commands What each command does, as its line shows while it runs, and
     * the command.
     * @param string $detail What the line names after `$done`; empty for nothing.
     * @param bool $resolves Whether Composer resolves requirements in the step, so a failure to do so gets advice.
     * @param bool $shown Whether what the commands print is shown as an indented block, in a quiet run too.
     * @param bool $read Whether the command that runs the step reads what the commands print, instead of the user.
     * @param list<int> $accepts Exit codes that are no failure.
     */
    public function __construct(
        public string $done,
        public array $commands,
        public string $detail = '',
        public bool $resolves = false,
        public bool $shown = false,
        public bool $read = false,
        public array $accepts = [0],
    ) {}
}
