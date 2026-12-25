<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console;

use Closure;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\{ConsoleOutputInterface, ConsoleSectionOutput, OutputInterface};
use yii2\framework\installer\Process\{Executables, ProcessRunner};

use function array_keys;
use function array_map;
use function array_unique;
use function array_unshift;
use function count;
use function implode;
use function in_array;
use function max;
use function mb_strimwidth;
use function mb_strwidth;
use function preg_match_all;
use function rtrim;
use function sprintf;
use function str_contains;
use function str_pad;
use function str_repeat;
use function trim;

use const PHP_OS_FAMILY;

/**
 * Runs the steps of a command in the directory of a project and prints them, then the lines that close the output.
 *
 * A quiet run shows one line per step and what a command printed only when it fails, except for the steps marked as
 * shown; otherwise every command prints to the terminal under a line that tells what it does.
 */
final readonly class StepRunner
{
    /**
     * @var list<string> Frames of the indicator a step shows while it runs.
     */
    private const array FRAMES = [
        '⠋',
        '⠙',
        '⠹',
        '⠸',
        '⠼',
        '⠴',
        '⠦',
        '⠧',
        '⠇',
        '⠏',
    ];
    /**
     * Exit code of Composer when the requirements of the packages cannot be resolved, a missing PHP extension included.
     */
    private const int RESOLUTION_FAILED = 2;
    /**
     * Columns a step line takes up to the end of its duration.
     */
    private const int WIDTH = 52;

    /**
     * Creates the runner.
     *
     * @param ProcessRunner $runner Runs the commands of the steps.
     * @param Closure(): float $clock Returns the current time in seconds, which times the steps.
     * @param OutputInterface $output Command output.
     * @param bool $quiet Whether each command is one line instead of everything it prints.
     * @param string $directory Directory of the project, where the commands run.
     * @param string $family Operating system family, which decides how a failed command is quoted.
     */
    public function __construct(
        private ProcessRunner $runner,
        private Closure $clock,
        private OutputInterface $output,
        private bool $quiet,
        private string $directory,
        private string $family = PHP_OS_FAMILY,
    ) {}

    /**
     * Runs the commands of a step in order and, once they all succeed, marks the step with one line in the past tense
     * and its duration.
     *
     * A command that fails stops the step: in a quiet run its line gets a cross, followed by what it printed, which a
     * shown step has printed already and a step that is read leaves to the caller. The caller reports the failure;
     * {@see run()} does it for steps that need no message of their own.
     *
     * @param Step $step Step to run.
     *
     * @return array{code: int, output: string, stdout: string, command: list<string>} Exit code of the command that
     * failed, what it printed when it was captured, its standard output alone, and the command; when every one succeeded,
     * `0`, what a step that is read printed, and an empty command.
     */
    public function attempt(Step $step): array
    {
        $started = ($this->clock)();
        $quiet = $this->quiet && !$step->shown;
        // only a console can rewrite a line it has printed; elsewhere the step shows its result alone.
        $line = $quiet && $this->output instanceof ConsoleOutputInterface ? $this->output->section() : null;

        $output = $stdout = '';

        foreach ($step->commands as [$title, $command]) {
            if (!$quiet) {
                $this->output->writeln("  <comment>{$title}</comment>");
            } elseif ($step->read) {
                // a tool that prints one report is silent until it ends, so the line tells what runs from the start.
                $line?->overwrite(sprintf('  <comment>%s</comment> %s', self::FRAMES[0], $title));
            }

            $result = match (true) {
                $step->shown => $this->block($command),
                $quiet || $step->read => $this->captured($step->read ? null : $line, $title, $command),
                default => [
                    'code' => $this->runner->run($command, $this->directory),
                    'output' => '',
                    'stdout' => '',
                ],
            };

            if (!in_array($result['code'], $step->accepts, true)) {
                if ($quiet) {
                    $this->mark($line, "  <fg=red>✘</> {$title}");
                }

                if (!$step->read) {
                    $this->output->write($result['output'], false, OutputInterface::OUTPUT_RAW);
                }

                return [
                    ...$result,
                    'command' => $command,
                ];
            }

            if ($step->read) {
                $output .= $result['output'];
                $stdout .= $result['stdout'];
            }
        }

        $text = $step->detail === '' ? $step->done : "{$step->done}   {$step->detail}";
        $seconds = (int) (($this->clock)() - $started);
        $time = "{$seconds} s";

        // a step shorter than a second shows no duration; a longer one shows it at the end of the line.
        $this->mark(
            $line,
            $seconds < 1
                ? "  <info>✔</info> {$text}"
                : "  <info>✔</info> {$text}"
                    . str_repeat(' ', max(2, self::WIDTH - 4 - mb_strwidth($text) - mb_strwidth($time)))
                    . $time,
        );

        return [
            'code' => 0,
            'output' => $output,
            'stdout' => $stdout,
            'command' => [],
        ];
    }

    /**
     * Closes the output: how long the command took, then what to do with the application, one row each.
     *
     * @param float $started Time the command started at, in seconds.
     * @param array<string, string> $rows What each row tells, keyed by its label.
     * @param string $state What the application is now.
     * @param bool $pending Whether something is left that needs a person, which changes the color of the first line.
     */
    public function close(float $started, array $rows, string $state = 'Ready', bool $pending = false): void
    {
        $style = $pending ? 'comment' : 'info';

        $this->output->writeln(
            [
                '',
                sprintf('  <%1$s>%2$s in %3$d s</%1$s>', $style, $state, (int) (($this->clock)() - $started)),
                '',
                ...array_map(
                    fn(string $label, string $value): string => Paragraph::hang(
                        $this->output,
                        '    ' . str_pad($label, 7),
                        $value,
                    ),
                    array_keys($rows),
                    $rows,
                ),
            ],
        );
    }

    /**
     * Names the command that failed and its exit code.
     *
     * @param array{code: int, output: string, stdout: string, command: list<string>} $result Result of {@see attempt()}.
     */
    public function report(array $result): void
    {
        $this->output->writeln(
            sprintf(
                '<error>"%s" failed with exit code %d.</error>',
                Executables::typed($result['command'], $this->family),
                $result['code'],
            ),
        );
    }

    /**
     * Runs steps in order and stops at the first one that fails, naming its command.
     *
     * @param Step ...$steps Steps to run.
     *
     * @return int `0` when every step succeeded; otherwise the exit code of the command that failed.
     */
    public function run(Step ...$steps): int
    {
        foreach ($steps as $step) {
            $result = $this->attempt($step);

            if ($result['code'] !== 0) {
                $this->report($result);

                if ($step->resolves && $result['code'] === self::RESOLUTION_FAILED) {
                    $this->output->writeln(self::platformHint($result['output']));
                }

                return $result['code'];
            }
        }

        return 0;
    }

    /**
     * Runs a command of a step and shows every line it prints as it comes, indented and between two empty lines.
     *
     * "--quiet" does not hide the lines, because a command may print them only once.
     *
     * @param list<string> $command Command to run.
     *
     * @return array{code: int, output: string, stdout: string} Exit code of the command, and nothing of what it printed.
     */
    private function block(array $command): array
    {
        $always = OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_QUIET;
        $printed = false;

        $result = $this->runner->capture(
            $command,
            $this->directory,
            function (string $line) use ($always, &$printed): void {
                $text = rtrim($line, "\r\n");

                if (!$printed) {
                    $this->output->writeln('', $always);
                }

                $this->output->writeln($text === '' ? '' : "    {$text}", $always);

                $printed = true;
            },
        );

        if ($printed) {
            $this->output->writeln('', $always);
        }

        return [
            'code' => $result['code'],
            'output' => '',
            'stdout' => '',
        ];
    }

    /**
     * Runs a command of a step and keeps what it prints, whose last line the indicator shows while the command runs.
     *
     * @param ConsoleSectionOutput|null $line Line of the indicator; `null` where nothing is shown.
     * @param string $title What the command does.
     * @param list<string> $command Command to run.
     *
     * @return array{code: int, output: string, stdout: string} Exit code of the command and what it printed.
     */
    private function captured(ConsoleSectionOutput|null $line, string $title, array $command): array
    {
        $ticks = 0;

        return $this->runner->capture(
            $command,
            $this->directory,
            static function (string $printed) use ($line, $title, &$ticks): void {
                $line?->overwrite(
                    sprintf(
                        '  <comment>%s</comment> %s <fg=gray>%s</>',
                        self::FRAMES[$ticks++ % count(self::FRAMES)],
                        $title,
                        // what the command printed takes what the title leaves of a line of 80 columns, so it never wraps.
                        OutputFormatter::escape(mb_strimwidth(trim($printed), 0, 74 - mb_strwidth($title), '…')),
                    ),
                );
            },
        );
    }

    /**
     * Writes the line of a step, over its indicator when the output can rewrite it.
     *
     * @param ConsoleSectionOutput|null $line Line of the indicator; `null` where no line can be rewritten.
     * @param string $text Line to write.
     */
    private function mark(ConsoleSectionOutput|null $line, string $text): void
    {
        if ($line !== null) {
            $line->overwrite($text);
        } else {
            $this->output->writeln($text);
        }
    }

    /**
     * Returns what to do when Composer cannot install the packages on this PHP.
     *
     * Composer suggests `--ignore-platform-req` for each missing extension and says "your php version" when it refuses
     * the PHP version; those requirements are named when what Composer printed was captured, otherwise the advice is
     * general.
     *
     * @param string $printed What Composer printed; empty when it went to the terminal.
     *
     * @return list<string> Lines of advice that name the `--ignore-platform-req` option of the installer.
     */
    private static function platformHint(string $printed): array
    {
        preg_match_all('~--ignore-platform-req=([^\s`\'"]+)~', $printed, $matches);

        $requirements = array_unique($matches[1]);

        if (str_contains($printed, 'your php version') && !in_array('php', $requirements, true)) {
            array_unshift($requirements, 'php');
        }

        if ($requirements === []) {
            return [
                '<comment>If Composer names a PHP version or an extension this PHP lacks, install it, or, if the '
                . 'application runs elsewhere,</comment>',
                '<comment>such as in Docker, run the installer again in an empty directory with '
                . '--ignore-platform-req=\\<requirement>.</comment>',
            ];
        }

        return [
            sprintf(
                '<comment>This PHP does not meet what a package requires: %s.</comment>',
                implode(', ', $requirements),
            ),
            sprintf(
                '<comment>Install it, or, if the application runs elsewhere, such as in Docker, run the installer again '
                . 'in an empty directory with %s.</comment>',
                implode(
                    ' ',
                    array_map(
                        static fn(string $requirement): string => "--ignore-platform-req={$requirement}",
                        $requirements,
                    ),
                ),
            ),
        ];
    }
}
