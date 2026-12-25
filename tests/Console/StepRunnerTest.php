<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Console;

use PHPUnit\Framework\Attributes\{CoversClass, DataProviderExternal};
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\{BufferedOutput, OutputInterface};
use Symfony\Component\Console\Tester\CommandTester;
use yii2\framework\installer\Console\{Step, StepRunner};
use yii2\framework\installer\tests\Provider\{NewCommandProvider, StepRunnerProvider};
use yii2\framework\installer\tests\Support\RecordingRunner;

use function array_shift;
use function str_repeat;

/**
 * Unit tests for {@see StepRunner} running the commands of each {@see Step} and printing its lines, with the external
 * commands recorded instead of run.
 *
 * {@see NewCommandProvider} and {@see StepRunnerProvider} for test case data providers.
 */
#[CoversClass(Step::class)]
#[CoversClass(StepRunner::class)]
final class StepRunnerTest extends TestCase
{
    public function testAttemptGivesNoCommandOnceEveryOneSucceeds(): void
    {
        $output = new BufferedOutput();
        $runner = new RecordingRunner([], ["hidden\n"]);

        $result = self::steps($runner, $output, true)->attempt(
            new Step('Both done', [['Doing one', ['one']], ['Doing two', ['two']]], 'alpha, beta'),
        );

        self::assertSame(
            [
                [
                    'code' => 0,
                    'output' => '',
                    'stdout' => '',
                    'command' => [],
                ],
                "  ✔ Both done   alpha, beta\n",
                [
                    ['command' => ['one'], 'directory' => '/project'],
                    ['command' => ['two'], 'directory' => '/project'],
                ],
            ],
            [
                $result,
                $output->fetch(),
                $runner->runs,
            ],
            'One line should name the step and its detail, and hide what the commands printed.',
        );
    }
    public function testAttemptGivesTheFailedCommandAndWhatItPrintedWithoutReportingIt(): void
    {
        $output = new BufferedOutput();
        $steps = self::steps(new RecordingRunner([0, 3], ["<b>raw</b>\n"]), $output, true);

        $result = $steps->attempt(
            new Step('Both done', [['Doing one', ['one']], ['Doing two', ['two', '-n']], ['Doing three', ['three']]]),
        );

        self::assertSame(
            [
                [
                    'code' => 3,
                    'output' => "<b>raw</b>\n",
                    'stdout' => "<b>raw</b>\n",
                    'command' => ['two', '-n'],
                ],
                "  ✘ Doing two\n<b>raw</b>\n",
            ],
            [
                $result,
                $output->fetch(),
            ],
            'The first failure should stop the step, with a cross and the raw output of the command only.',
        );
    }

    public function testCloseGivesTheWholeTimeAndOneRowPerLabel(): void
    {
        $output = new BufferedOutput();

        self::steps(new RecordingRunner(), $output, true, 141.9)->close(100.0, ['Start' => 'php yii serve', 'In' => 'a/']);

        self::assertSame(
            "\n  Ready in 41 s\n\n    Start  php yii serve\n    In     a/\n",
            $output->fetch(),
            'The time should be cut to whole seconds and the values aligned.',
        );
    }

    public function testCloseTellsAPendingStateByItsColor(): void
    {
        $output = new BufferedOutput(decorated: true);

        $steps = self::steps(new RecordingRunner(), $output, true);

        $steps->close(0.0, [], 'Upgraded');
        $steps->close(0.0, [], 'Review needed; upgraded', true);

        self::assertSame(
            "\n  \e[32mUpgraded in 0 s\e[39m\n\n\n  \e[33mReview needed; upgraded in 0 s\e[39m\n\n",
            $output->fetch(),
            'Only a finished run should be green.',
        );
    }

    /**
     * @param float $ended Time the step ends at; it starts at `10`.
     * @param string $done What the step did.
     * @param string $line Expected line.
     */
    #[DataProviderExternal(StepRunnerProvider::class, 'durations')]
    public function testDurationClosesTheLineFromOneSecond(float $ended, string $done, string $line): void
    {
        $output = new BufferedOutput();

        self::steps(new RecordingRunner(), $output, true, 10.0, $ended)->attempt(new Step($done, [['Doing', ['one']]]));

        self::assertSame("{$line}\n", $output->fetch(), 'Whole seconds should end in the same column.');
    }

    /**
     * @param string $family Operating system family.
     * @param list<string> $command Command that fails.
     * @param string $typed Expected text of the command.
     */
    #[DataProviderExternal(StepRunnerProvider::class, 'typed')]
    public function testFailedCommandIsNamedAsAPersonTypesIt(string $family, array $command, string $typed): void
    {
        $output = new BufferedOutput();

        (new StepRunner(new RecordingRunner([4]), static fn(): float => 0.0, $output, true, '/project', $family))
            ->run(new Step('Done', [['Doing', $command]]));

        self::assertSame(
            "  ✘ Doing\n\"{$typed}\" failed with exit code 4.\n",
            $output->fetch(),
            'The command should be quoted for the shell of the system.',
        );
    }

    public function testFailedCommandOfALoudRunIsNotMarkedAgain(): void
    {
        $output = new BufferedOutput();

        $exitCode = self::steps(new RecordingRunner([4], ["to the terminal\n"]), $output, false)->run(
            new Step('Done', [['Doing one', ['one', '-n']]]),
            new Step('Never', [['Doing two', ['two']]]),
        );

        self::assertSame(
            [
                4,
                "  Doing one\n\"one -n\" failed with exit code 4.\n",
            ],
            [
                $exitCode,
                $output->fetch(),
            ],
            'The title and the failed command should be all, and the next step should not run.',
        );
    }

    /**
     * @param list<string> $printed Lines Composer prints before it fails.
     * @param string $advice Lines that follow the failed command.
     */
    #[DataProviderExternal(NewCommandProvider::class, 'refusedPlatforms')]
    public function testFailedResolutionIsFollowedByAdvice(array $printed, string $advice): void
    {
        $output = new BufferedOutput();

        self::steps(new RecordingRunner([2], $printed), $output, true)
            ->run(new Step('Done', [['Doing', ['composer', 'update']]], resolves: true));

        self::assertStringEndsWith(
            "\"composer update\" failed with exit code 2.\n{$advice}",
            $output->fetch(),
            'The refused requirements should be named with the option that ignores them.',
        );
    }

    /**
     * @param bool $resolves Whether Composer resolves requirements in the step.
     * @param int $code Exit code of the command.
     */
    #[DataProviderExternal(StepRunnerProvider::class, 'failuresWithoutAdvice')]
    public function testOtherFailuresGetNoAdvice(bool $resolves, int $code): void
    {
        $output = new BufferedOutput();

        $step = $resolves
            ? new Step('Done', [['Doing', ['one']]], resolves: true)
            : new Step('Done', [['Doing', ['one']]]);

        $exitCode = self::steps(new RecordingRunner([$code]), $output, true)->run($step);

        self::assertSame(
            [
                $code,
                "  ✘ Doing\n\"one\" failed with exit code {$code}.\n",
            ],
            [
                $exitCode,
                $output->fetch(),
            ],
            'Only a failed resolution should be followed by advice.',
        );
    }

    public function testQuietRunOnAConsoleRewritesTheLineOfTheStep(): void
    {
        $tester = new CommandTester(
            (new Command('steps'))->setCode(
                static fn(InputInterface $input, OutputInterface $output): int => self::steps(
                    new RecordingRunner([0, 5], ["  first <line>\n", str_repeat('x', 80) . "\n"]),
                    $output,
                    true,
                )->run(
                    new Step('One done', [['Doing one', ['one']]]),
                    new Step('Two done', [['Doing two', ['two']]]),
                ),
            ),
        );

        $exitCode = $tester->execute([], ['capture_stderr_separately' => true, 'decorated' => true]);

        $cut = str_repeat('x', 64) . '…';

        self::assertSame(
            5,
            $exitCode,
            'The code of the failed command should be the one of the run.',
        );
        self::assertSame(
            "  \e[33m⠋\e[39m Doing one \e[90mfirst <line>\e[39m\n"
            . "\e[1A\e[0J  \e[33m⠙\e[39m Doing one \e[90m{$cut}\e[39m\n"
            . "\e[1A\e[0J  \e[32m✔\e[39m One done\n"
            . "  \e[33m⠋\e[39m Doing two \e[90mfirst <line>\e[39m\n"
            . "\e[1A\e[0J  \e[33m⠙\e[39m Doing two \e[90m{$cut}\e[39m\n"
            . "\e[1A\e[0J  \e[31m✘\e[39m Doing two\n"
            . '  first <line>' . "\n" . str_repeat('x', 80) . "\n"
            . "\e[37;41m\"two\" failed with exit code 5.\e[39;49m\n",
            $tester->getDisplay(true),
            'Each frame should replace the one before, and the mark the last frame.',
        );
    }

    public function testReadStepOnAConsoleTellsWhatRunsAndNothingOfWhatItPrints(): void
    {
        $tester = new CommandTester(
            (new Command('steps'))->setCode(
                static fn(InputInterface $input, OutputInterface $output): int => self::steps(
                    new RecordingRunner([], ["{}\n"]),
                    $output,
                    true,
                )->run(new Step('Read', [['Reading', ['one']]], read: true)),
            ),
        );

        $tester->execute([], ['capture_stderr_separately' => true, 'decorated' => true]);

        self::assertSame(
            "  \e[33m⠋\e[39m Reading\n\e[1A\e[0J  \e[32m✔\e[39m Read\n",
            $tester->getDisplay(true),
            'The report of the command should not reach the line.',
        );
    }

    /**
     * @param bool $quiet Whether each command is one line.
     * @param int $code Exit code of the second command.
     * @param array{code: int, output: string, stdout: string, command: list<string>} $result Expected result.
     * @param string $display Expected output of the installer.
     */
    #[DataProviderExternal(StepRunnerProvider::class, 'readSteps')]
    public function testReadStepReturnsWhatItsCommandsPrintAndTakesTheExitCodesItAccepts(
        bool $quiet,
        int $code,
        array $result,
        string $display,
    ): void {
        $output = new BufferedOutput();

        $read = self::steps(new RecordingRunner([0, $code], ["{}\n"]), $output, $quiet)->attempt(
            new Step('Read', [['Reading one', ['one']], ['Reading two', ['two']]], read: true, accepts: [0, 2]),
        );

        self::assertSame(
            [$result, $display],
            [$read, $output->fetch()],
            'The report should go to the caller alone, also when the command fails.',
        );
    }

    public function testRunNamesEveryCommandOfALoudRunAndSucceeds(): void
    {
        $output = new BufferedOutput();

        $exitCode = self::steps(new RecordingRunner(), $output, false)->run(
            new Step('One done', [['Doing one', ['one']]]),
            new Step('Two done', [['Doing two', ['two']]]),
        );

        self::assertSame(
            [
                0,
                "  Doing one\n  ✔ One done\n  Doing two\n  ✔ Two done\n",
            ],
            [
                $exitCode,
                $output->fetch(),
            ],
            'Every step should run in order, each under its title and closed by its mark.',
        );
    }

    /**
     * @param bool $quiet Whether each command is one line.
     * @param int $code Exit code of the command.
     * @param list<string> $lines Lines the command prints.
     * @param string $display Expected output of the installer.
     */
    #[DataProviderExternal(StepRunnerProvider::class, 'shownSteps')]
    public function testShownStepPrintsAnIndentedBlock(bool $quiet, int $code, array $lines, string $display): void
    {
        $output = new BufferedOutput();

        $exitCode = self::steps(new RecordingRunner([$code], $lines), $output, $quiet)
            ->run(new Step('Done', [['Doing', ['one']]], shown: true));

        self::assertSame(
            [
                $code,
                $display,
            ],
            [
                $exitCode,
                $output->fetch(),
            ],
            'Every line should be shown once, indented and otherwise as it was printed.',
        );
    }

    public function testShownStepPrintsItsBlockWithoutAnyOtherOutput(): void
    {
        $output = new BufferedOutput(OutputInterface::VERBOSITY_QUIET);

        self::steps(new RecordingRunner([], ["Password: x\n"]), $output, true)
            ->run(new Step('Done', [['Doing', ['one']]], shown: true));

        self::assertSame("\n    Password: x\n\n", $output->fetch(), 'What is told only once should not be lost.');
    }

    /**
     * Returns a runner of steps in `/project` whose clock gives each time in turn, then `0`.
     *
     * @param float ...$times Times in seconds, one per reading of the clock.
     */
    private static function steps(
        RecordingRunner $runner,
        OutputInterface $output,
        bool $quiet,
        float ...$times,
    ): StepRunner {
        $clock = static function () use (&$times): float {
            return array_shift($times) ?? 0.0;
        };

        return new StepRunner($runner, $clock, $output, $quiet, '/project');
    }
}
