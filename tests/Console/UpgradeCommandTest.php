<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Console;

use Laravel\Prompts\{Key, Prompt};
use Mockery;
use PHPUnit\Framework\Attributes\{CoversClass, DataProviderExternal, RequiresOperatingSystem};
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;
use yii2\framework\installer\Console\{Application, UpgradeCommand};
use yii2\framework\installer\Process\{Executables, Launcher};
use yii2\framework\installer\tests\Provider\UpgradeCommandProvider;
use yii2\framework\installer\tests\Support\{FakePlatform, Leap, RecordingRunner};

use function array_column;
use function array_filter;
use function array_map;
use function array_slice;
use function array_unique;
use function array_values;
use function bin2hex;
use function chmod;
use function count;
use function file_get_contents;
use function file_put_contents;
use function getcwd;
use function implode;
use function is_file;
use function mkdir;
use function random_bytes;
use function rmdir;
use function str_replace;
use function str_starts_with;
use function substr;
use function sys_get_temp_dir;
use function unlink;

use const PHP_OS_FAMILY;

/**
 * Unit tests for {@see UpgradeCommand}: the order of the steps, what stops them and what the user is told, with the
 * external commands recorded instead of run.
 *
 * {@see UpgradeCommandProvider} for test case data providers.
 */
#[CoversClass(UpgradeCommand::class)]
final class UpgradeCommandTest extends TestCase
{
    /**
     * Application of the test.
     */
    private string $application = '';

    public function testApplicationHandsItsLauncherToTheCommand(): void
    {
        $runner = $this->runner();
        $command = (new Application($runner, new Launcher('/opt/yii-installer', ''), new FakePlatform()))->get('upgrade');

        (new CommandTester($command))->execute(['directory' => $this->application], ['interactive' => false]);

        self::assertSame(
            [
                '/opt/yii-installer',
                '__composer',
                'require',
                '--dev',
                'yii2-extensions/leap',
                '--no-interaction',
            ],
            $runner->runs[2]['command'] ?? null,
            'The bundled Composer should install leap.',
        );
    }

    public function testApplicationWithoutAnythingToChangeNeedsNoAnswer(): void
    {
        $runner = $this->runner(
            [
                UpgradeCommandProvider::CHECK => [[0, Leap::report()]],
                UpgradeCommandProvider::ANALYZE => [[0, Leap::rector()]],
                UpgradeCommandProvider::PHPSTAN => [[0, Leap::phpstan()]],
            ],
        );

        [$exitCode, $display] = $this->execute($runner, ['--yes' => true]);

        self::assertSame(
            [
                0,
                [
                    ...UpgradeCommandProvider::PREPARED,
                    UpgradeCommandProvider::CHECK,
                    UpgradeCommandProvider::ANALYZE,
                    UpgradeCommandProvider::CHECK,
                    UpgradeCommandProvider::PHPSTAN,
                ],
            ],
            [
                $exitCode,
                self::commands($runner),
            ],
            'Neither Rector nor Composer should change anything.',
        );
        self::assertSame(
            "  ✔ Upgrade tools installed\n"
            . "  ✔ Rector and PHPStan configured\n"
            . "  ✔ Environment checked\n"
            . "    No finding\n"
            . "  ✔ Sources analyzed\n"
            . "    No file needs a rewrite\n"
            . "  ✔ Environment checked\n"
            . "  ✔ Sources checked with PHPStan\n"
            . "    No finding is left\n"
            . "\n  Upgraded in 0 s\n\n"
            . "    Files  0 rewritten\n"
            . "    Next   run the tests of the application and review \"git diff\"\n",
            $display,
            'Only the rows that say something should close the output.',
        );
    }

    public function testAutoloadRuleAloneIsFollowedByANewAutoloader(): void
    {
        $runner = $this->runner(
            [
                UpgradeCommandProvider::CHECK => [
                    [1, Leap::report(Leap::rule('app\\', ''))],
                    [0, Leap::report()],
                ],
                UpgradeCommandProvider::ANALYZE => [[0, Leap::rector()]],
                UpgradeCommandProvider::PHPSTAN => [[0, Leap::phpstan()]],
            ],
        );

        [$exitCode, $display] = $this->execute($runner, ['--yes' => true]);

        self::assertSame(
            [
                0,
                'composer dump-autoload --no-interaction',
            ],
            [
                $exitCode,
                self::commands($runner)[4] ?? null,
            ],
            'Without an update, Composer should write the autoloader.',
        );
        self::assertStringContainsString(
            "  ✔ Autoloader written\n",
            $display,
            'The step should be named.',
        );
        self::assertStringContainsString(
            "    Rules  app\\\n",
            $display,
            'The rule should close the output.',
        );
    }

    #[RequiresOperatingSystem('Linux|Darwin')]
    public function testAutoloadRuleThatCannotBeWrittenStopsTheUpgrade(): void
    {
        chmod("{$this->application}/composer.json", 0o444);

        [$exitCode, $display] = $this->execute($this->runner(), ['--yes' => true]);

        chmod("{$this->application}/composer.json", 0o644);

        self::assertSame(
            1,
            $exitCode,
            'The packages should not be raised without the rule.',
        );
        self::assertStringEndsWith(
            "Could not write the autoload rules in \"{$this->application}/composer.json\".\n",
            $display,
            'The file should be named.',
        );
    }

    public function testClosingLineOfAReviewHasItsOwnColor(): void
    {
        $done = $this->runner(UpgradeCommandProvider::finished());

        [, $review] = $this->execute($this->runner(), ['--yes' => true], options: ['decorated' => true]);
        [, $finished] = $this->execute($done, ['--yes' => true], options: ['decorated' => true]);

        self::assertStringContainsString(
            "  \e[33mReview needed: ",
            $review,
            'Something left should be yellow.',
        );
        self::assertStringContainsString(
            "  \e[32mUpgraded in ",
            $finished,
            'Nothing left should be green.',
        );
    }

    /**
     * @param Launcher|null $launcher Launcher of the bundled PHP.
     * @param string $php Expected start of the commands of the tools.
     * @param string $composer Expected Composer.
     * @param string $debug Expected end of the command of PHPStan.
     * @param string $family Operating system family.
     */
    #[DataProviderExternal(UpgradeCommandProvider::class, 'typed')]
    public function testCommandsToTypeRunOnTheMachineOfTheRun(
        Launcher|null $launcher,
        string $php,
        string $composer,
        string $debug,
        string $family,
    ): void {
        $prefix = $launcher === null ? 'php' : implode(' ', $launcher->php());
        $update = $launcher === null ? 'composer' : implode(' ', $launcher->composer());

        $check = $prefix . substr(UpgradeCommandProvider::CHECK, 3);
        $analyse = $prefix . substr(UpgradeCommandProvider::PHPSTAN, 3) . $debug;

        $before = [
            1,
            Leap::unconfigured(...Leap::changes()),
        ];
        $after = [
            1,
            Leap::report(Leap::npm('jquery', '~3.6.4')),
        ];
        [, $reviewed] = $this->execute(
            $this->runner([$check => [$before, $after], $analyse => [[0, Leap::phpstan()]]], $launcher),
            ['--yes' => true],
            launcher: $launcher,
            family: $family,
        );
        [, $crashed] = $this->execute(
            $this->runner([$check => [$before, [255, 'crashed']]], $launcher),
            ['--yes' => true],
            launcher: $launcher,
            family: $family,
        );
        [, $conflict] = $this->execute(
            $this->runner(["{$update} update --with-all-dependencies --no-interaction" => [[2, '']]], $launcher),
            ['--yes' => true],
            launcher: $launcher,
            family: $family,
        );

        self::assertStringContainsString(
            "To run them: {$php}vendor/bin/leap check 22.0 --config=<file>\n",
            $reviewed,
            'Advice about the console configuration.',
        );
        self::assertStringContainsString(
            "    Check  {$php}vendor/bin/leap check 22.0\n",
            $reviewed,
            'Row of a review.',
        );
        self::assertStringContainsString(
            "    Check  {$php}vendor/bin/leap check 22.0; {$php}vendor/bin/phpstan analyse "
            . "--configuration=phpstan-leap.neon --memory-limit=1G{$debug}\n",
            $crashed,
            'Row of checks that did not complete.',
        );
        self::assertStringContainsString(
            "run \"{$composer} update --with-all-dependencies\".\n",
            $conflict,
            'Advice about a conflict.',
        );
    }

    /**
     * @param Launcher|null $launcher Launcher of the bundled PHP.
     * @param list<string> $ignored Platform requirements to ignore.
     * @param string $family Operating system family.
     * @param string $typed Expected command to type.
     */
    #[DataProviderExternal(UpgradeCommandProvider::class, 'conflicts')]
    public function testConflictAdviceKeepsTheIgnoredRequirements(
        Launcher|null $launcher,
        array $ignored,
        string $family,
        string $typed,
    ): void {
        $update = implode(
            ' ',
            [
                ...($launcher?->composer() ?? ['composer']),
                'update',
                '--with-all-dependencies',
                '--no-interaction',
                ...Executables::ignoring($ignored),
            ],
        );

        [$exitCode, $display] = $this->execute(
            $this->runner([$update => [[2, '']]], $launcher),
            [
                '--yes' => true,
                '--ignore-platform-req' => $ignored,
            ],
            launcher: $launcher,
            family: $family,
        );

        self::assertSame(
            2,
            $exitCode,
            'Exit code of Composer.',
        );
        self::assertStringEndsWith(
            "run \"{$typed}\".\n",
            $display,
            'Command to type.',
        );
    }

    /**
     * @param array<string, non-empty-list<array{int, string}>> $replies Answers of the tools.
     * @param int $exitCode Expected exit code.
     * @param int $runs Number of commands that run after the ones that check git.
     * @param non-empty-string $end End of the expected output.
     */
    #[DataProviderExternal(UpgradeCommandProvider::class, 'failures')]
    public function testFailedToolStopsTheUpgrade(array $replies, int $exitCode, int $runs, string $end): void
    {
        $runner = $this->runner($replies);

        [$code, $display] = $this->execute($runner, ['--yes' => true]);

        self::assertSame(
            [
                $exitCode,
                $runs,
            ],
            [
                $code,
                count(self::commands($runner)),
            ],
            'No step should follow the failed one.',
        );
        self::assertStringEndsWith(
            $end,
            $display,
            'The output should end with the reason.',
        );
    }

    /**
     * @param string $report Report of leap.
     * @param bool $keep Whether the packages are not raised.
     * @param bool $verbose Whether everything is shown.
     * @param string $lines Expected lines about the findings.
     */
    #[DataProviderExternal(UpgradeCommandProvider::class, 'explanations')]
    public function testFirstCheckTellsWhatHappensToEachFinding(
        string $report,
        bool $keep,
        bool $verbose,
        string $lines,
    ): void {
        [, $display] = $this->execute(
            $this->runner([UpgradeCommandProvider::CHECK => [[1, $report]]]),
            ['--no-composer' => $keep],
            options: $verbose ? ['verbosity' => OutputInterface::VERBOSITY_VERBOSE] : [],
        );

        self::assertStringContainsString(
            "  ✔ Environment checked\n{$lines}  " . ($verbose ? 'Looking' : '✔'),
            $display,
            'Every finding should be told once, and a skipped check should not count.',
        );
    }

    /**
     * @param array<string, mixed> $input Options of the run.
     * @param list<string> $commands Commands that follow the first check.
     */
    #[DataProviderExternal(UpgradeCommandProvider::class, 'skippedStages')]
    public function testOptionsSkipStages(array $input, array $commands): void
    {
        $runner = $this->runner();

        $this->execute($runner, $input);

        self::assertSame(
            $commands,
            array_slice(self::commands($runner), 3),
            'Only the stages that are asked for should run.',
        );
    }

    /**
     * @param array<string, string> $files Files of the application.
     * @param array<string, non-empty-list<array{int, string}>> $replies Answers of git.
     * @param string $php Version of PHP.
     * @param string $message Expected message, with `{directory}` for the application.
     */
    #[DataProviderExternal(UpgradeCommandProvider::class, 'preconditions')]
    public function testPreconditionStopsBeforeAnythingIsWritten(
        array $files,
        array $replies,
        string $php,
        string $message,
    ): void {
        unlink("{$this->application}/composer.json");

        foreach ($files as $file => $content) {
            file_put_contents("{$this->application}/{$file}", $content);
        }

        $runner = $this->runner($replies);

        [$exitCode, $display] = $this->execute($runner, ['--yes' => true], php: $php);

        self::assertSame(
            [
                1,
                $message,
                [],
            ],
            [
                $exitCode,
                str_replace($this->application, '{directory}', $display),
                self::commands($runner),
            ],
            'One sentence should tell what to do, and only git should have run.',
        );
    }

    public function testRunAllowsUncommittedChangesWhenToldSo(): void
    {
        $runner = $this->runner(['git status --porcelain -- .' => [[0, " M composer.json\n"]]]);

        [$exitCode] = $this->execute($runner, ['--allow-dirty' => true]);

        self::assertSame(
            [
                0,
                UpgradeCommandProvider::PREPARED[0],
            ],
            [
                $exitCode,
                self::commands($runner)[0] ?? null,
            ],
            'The upgrade should start.',
        );
    }

    public function testRunInATerminalAsksBeforeItRewrites(): void
    {
        $declined = $this->runner();
        $confirmed = $this->runner();
        $composerLess = $this->runner();

        [$declinedCode, $display] = $this->execute($declined, answers: ['']);
        [$confirmedCode] = $this->execute($confirmed, answers: ['yes']);
        [, $rectorOnly] = $this->execute($composerLess, ['--no-composer' => true], answers: ['no']);

        self::assertSame(
            [
                0,
                UpgradeCommandProvider::ANALYZE,
                78,
                UpgradeCommandProvider::REWRITE,
            ],
            [
                $declinedCode,
                self::commands($declined)[3] ?? null,
                $confirmedCode,
                self::commands($confirmed)[4] ?? null,
            ],
            'Only "yes" should let Rector write.',
        );
        self::assertStringContainsString(
            " \"git diff\" shows the changes afterwards, and git can undo them.\n"
            . ' Rewrite the files and raise the Composer packages? (yes/no) [no]:',
            $display,
            'The question should say what follows.',
        );
        self::assertStringEndsWith(
            UpgradeCommandProvider::UNAPPLIED,
            $display,
            'The way to apply it should follow.',
        );
        self::assertStringContainsString(
            ' Rewrite the files? (yes/no) [no]:',
            $rectorOnly,
            'Composer should be left out.',
        );
    }

    public function testRunInATerminalAsksNothingWhenNoFileNeedsARewrite(): void
    {
        $runner = $this->runner([UpgradeCommandProvider::ANALYZE => [[0, Leap::rector()]]]);

        [$exitCode, $display] = $this->execute($runner, answers: []);

        self::assertSame(
            78,
            $exitCode,
            'The packages should be raised.',
        );
        self::assertStringNotContainsString(
            '(yes/no)',
            $display,
            'There is nothing to confirm.',
        );
    }

    public function testRunShowsTheBannerAndAsksAPlainQuestionByDefault(): void
    {
        $tester = new CommandTester(new UpgradeCommand($this->runner()));

        $tester->setInputs(['no']);
        $tester->execute(['directory' => $this->application], ['interactive' => true, 'decorated' => true]);

        $display = $tester->getDisplay(true);

        self::assertStringStartsWith(
            "\n  \e[34;1mYii 22.0\e[39;22m\n\n",
            $display,
            'The banner should open the output.',
        );
        self::assertStringContainsString(
            '(yes/no)',
            $display,
            'The question should be answered by typing a line.',
        );
    }

    public function testRunWithTheKeyboardAsksWithABoxedPrompt(): void
    {
        Prompt::fake([Key::ENTER]);

        [$exitCode] = $this->execute($this->runner(), answers: []);

        self::assertSame(
            0,
            $exitCode,
            'Enter alone should not apply the upgrade.',
        );

        Prompt::assertStrippedOutputContains('Rewrite the files and raise the Composer packages?');
    }

    /**
     * @param Launcher|null $launcher Launcher of the bundled PHP.
     * @param list<string> $command Expected command.
     */
    #[DataProviderExternal(UpgradeCommandProvider::class, 'launchers')]
    public function testStaticBinaryRunsPhpstanWithoutWorkers(Launcher|null $launcher, array $command): void
    {
        $runner = $this->runner(launcher: $launcher);

        $this->execute($runner, ['--yes' => true, '--no-rector' => true, '--no-composer' => true], launcher: $launcher);

        self::assertSame(
            $command,
            array_column($runner->runs, 'command')[count($runner->runs) - 1] ?? null,
            'Only a PHP without an executable should need "--debug".',
        );
    }

    /**
     * @param string $printed What Composer prints for the directory of the tools.
     * @param string $bin Expected directory.
     */
    #[DataProviderExternal(UpgradeCommandProvider::class, 'binaries')]
    public function testToolsRunAndAreNamedInTheDirectoryComposerTells(string $printed, string $bin): void
    {
        $replies = [UpgradeCommandProvider::BIN => [[0, $printed]]];

        foreach (UpgradeCommandProvider::replies() as $command => $answers) {
            $replies[str_replace('vendor/bin', $bin, $command)] ??= $answers;
        }

        $replies["php {$bin}/leap check 22.0 --format=json"] = [
            [
                1,
                Leap::unconfigured(...Leap::changes()),
            ],
            [
                1,
                Leap::report(Leap::npm('jquery', '~3.6.4')),
            ],
            [
                1,
                Leap::report(...Leap::changes()),
            ],
            [
                0,
                'odd',
            ],
        ];
        $runner = $this->runner($replies);

        [$exitCode, $display] = $this->execute($runner, ['--yes' => true]);
        [, $unread] = $this->execute($runner, ['--yes' => true, '--no-rector' => true]);

        $commands = array_map(static fn(array $run): string => implode(' ', $run['command']), $runner->runs);

        self::assertSame(
            [
                78,
                UpgradeCommandProvider::BIN,
                [
                    "php {$bin}/leap init 22.0",
                    "php {$bin}/leap check 22.0 --format=json",
                    "php {$bin}/rector process --dry-run --output-format=json --no-progress-bar",
                    "php {$bin}/rector process --output-format=json --no-progress-bar",
                    "php {$bin}/leap check 22.0 --format=json",
                    str_replace('vendor/bin', $bin, UpgradeCommandProvider::PHPSTAN),
                ],
            ],
            [
                $exitCode,
                $commands[3] ?? null,
                array_slice(
                    array_values(array_filter($commands, static fn(string $command): bool => str_starts_with($command, 'php '))),
                    0,
                    6,
                ),
            ],
            'Composer should be asked once leap is installed, and every tool should run in its answer.',
        );
        self::assertStringContainsString(
            "To run them: {$bin}/leap check 22.0 --config=<file>\n",
            $display,
            'Advice.',
        );
        self::assertStringContainsString(
            "    Check  {$bin}/leap check 22.0\n",
            $display,
            'Closing row.',
        );
        self::assertStringContainsString(
            "    Check  {$bin}/leap check 22.0; {$bin}/phpstan analyse ",
            $unread,
            'Failure.',
        );
    }

    /**
     * @param array<string, non-empty-list<array{int, string}>> $replies Answers of the tools.
     * @param int $exitCode Expected exit code.
     * @param non-empty-string $end Expected end of the output.
     */
    #[DataProviderExternal(UpgradeCommandProvider::class, 'unchecked')]
    public function testToolThatFailsAfterTheUpgradeGivesItsExitCode(array $replies, int $exitCode, string $end): void
    {
        [$code, $display] = $this->execute($this->runner($replies), ['--yes' => true]);

        self::assertSame(
            $exitCode,
            $code,
            'The code of the first tool that failed should be kept.',
        );
        self::assertStringEndsWith(
            $end,
            $display,
            'The upgrade should not be told as checked.',
        );
        self::assertStringNotContainsString(
            'No finding is left',
            $display,
            'Nothing should be told as clean.',
        );
    }

    public function testUnconfirmedRunStopsAfterTheAnalysisAndTellsHowToApplyIt(): void
    {
        $manifest = file_get_contents("{$this->application}/composer.json");
        $runner = $this->runner();

        [$exitCode, $display] = $this->execute($runner);

        self::assertSame(
            [
                0,
                $manifest,
                [
                    ...UpgradeCommandProvider::PREPARED,
                    UpgradeCommandProvider::CHECK,
                    UpgradeCommandProvider::ANALYZE,
                ],
                [$this->application],
            ],
            [
                $exitCode,
                file_get_contents("{$this->application}/composer.json"),
                self::commands($runner),
                array_unique(array_column($runner->runs, 'directory')),
            ],
            'Nothing of the application should change.',
        );
        self::assertSame(
            "  ✔ Upgrade tools installed\n"
            . "  ✔ Rector and PHPStan configured\n"
            . "  ✔ Environment checked\n"
            . "    Fixed by the upgrade: 3 (\"-v\" lists them)\n"
            . "    Left for you: 1\n"
            . "    - npm-packages jquery: act on jquery.\n"
            . "  ✔ Sources analyzed\n"
            . "    Files to rewrite: 1\n"
            . "    - controllers/<info>.php\n"
            . UpgradeCommandProvider::UNAPPLIED,
            $display,
            'What stays for the person and the files should be listed, and no diff.',
        );
    }

    public function testUpgradeRunsEveryStageInOrderAndClosesWithWhatIsLeft(): void
    {
        $runner = $this->runner();

        [$exitCode, $display] = $this->execute(
            $runner,
            [
                '--yes' => true,
                '--ignore-platform-req' => ['php'],
                '--path-repository' => ['../leap', '/srv/leap'],
            ],
        );

        self::assertSame(
            [
                78,
                [
                    'composer config --no-interaction repositories.' . getcwd() . '/../leap path ' . getcwd()
                    . '/../leap',
                    'composer config --no-interaction repositories./srv/leap path /srv/leap',
                    'composer require --dev yii2-extensions/leap --no-interaction --ignore-platform-req=php',
                    'php vendor/bin/leap init 22.0',
                    UpgradeCommandProvider::CHECK,
                    UpgradeCommandProvider::ANALYZE,
                    UpgradeCommandProvider::REWRITE,
                    'composer require --no-update --no-interaction yiisoft/yii2:22.0.x-dev '
                    . 'yiisoft/yii2-bootstrap5:22.x-dev --ignore-platform-req=php',
                    'composer require --dev --no-update --no-interaction yiisoft/yii2-gii:22.x-dev '
                    . '--ignore-platform-req=php',
                    'composer update --with-all-dependencies --no-interaction --ignore-platform-req=php',
                    UpgradeCommandProvider::CHECK,
                    UpgradeCommandProvider::PHPSTAN,
                ],
            ],
            [
                $exitCode,
                self::commands($runner),
            ],
            'The sources should be rewritten before the packages are raised, and checked at the end.',
        );
        self::assertStringEndsWith(
            "  ✔ Sources rewritten\n"
            . "  ✔ Packages raised\n"
            . "  ✔ Environment checked\n"
            . "  ✔ Sources checked with PHPStan\n"
            . "    Left to review: 2\n"
            . "    - mssql-session data: act on data.\n"
            . "    - controllers/<info>.php:6 Reference to <info>.\n"
            . "    Warnings\n"
            . "    - alias-npm @npm: act on @npm.\n"
            . "\n  Review needed: 2 findings and 2 NPM packages left; upgraded in 0 s\n\n"
            . "    Files  1 rewritten\n"
            . "    Raised yiisoft/yii2:22.0.x-dev, yiisoft/yii2-bootstrap5:22.x-dev, yiisoft/yii2-gii:22.x-dev\n"
            . "    Rules  app\\\n"
            . "    NPM    npm install \"jquery@~3.6.4\" \"bootstrap@^5.3.2\"\n"
            . '    Alias  point @npm to node_modules of the application, in every configuration file that defines the '
            . "alias (web, console and tests in the basic template); the check reads only the console one\n"
            . "    Option yiisoft/yii2-jquery:^1.0@dev\n"
            . "    Check  vendor/bin/leap check 22.0\n"
            . "    Next   run the tests of the application and review \"git diff\"\n",
            $display,
            'What changed and what is left should close the output.',
        );
        self::assertStringContainsString(
            '"app\\\\": ""',
            (string) file_get_contents("{$this->application}/composer.json"),
            'The autoload rule should be written.',
        );
    }

    /**
     * @param array<string, non-empty-list<array{int, string}>> $replies Answers of the tools after the upgrade.
     * @param int $exitCode Expected exit code.
     * @param string $left Expected lines about what is left.
     */
    #[DataProviderExternal(UpgradeCommandProvider::class, 'remains')]
    public function testUpgradeThatLeavesSomethingHasAnExitCodeOfItsOwn(array $replies, int $exitCode, string $left): void
    {
        [$code, $display] = $this->execute($this->runner($replies), ['--yes' => true]);

        self::assertSame(
            $exitCode,
            $code,
            'Missing NPM packages and findings should need a review.',
        );
        self::assertStringContainsString(
            $left,
            $display,
            'What is left should be told.',
        );
        self::assertStringContainsString(
            'pgraded in 0 s',
            $display,
            'The upgrade itself should be done.',
        );
    }

    public function testVerboseRunShowsTheTitlesAndTheDiffs(): void
    {
        [, $display] = $this->execute($this->runner(), options: ['verbosity' => OutputInterface::VERBOSITY_VERBOSE]);

        self::assertStringContainsString(
            "  Looking for code to rewrite\n"
            . "  ✔ Sources analyzed\n"
            . "    Files to rewrite: 1\n"
            . "    - controllers/<info>.php\n"
            . "--- controllers/<info>.php\n+<info>\n"
            . UpgradeCommandProvider::UNAPPLIED,
            $display,
            'The diffs should follow the files.',
        );
        self::assertStringContainsString(
            "  Checking the environment for Yii 22.0\n",
            $display,
            'The target should be named.',
        );
    }

    /**
     * @param string $printed What leap prints when it writes the configuration.
     * @param bool $overwrite Whether the files are replaced.
     * @param bool $verbose Whether everything is shown.
     * @param string $lines Expected lines about the configuration.
     */
    #[DataProviderExternal(UpgradeCommandProvider::class, 'configurations')]
    public function testWrittenConfigurationTellsWhichFileIsKept(
        string $printed,
        bool $overwrite,
        bool $verbose,
        string $lines,
    ): void {
        $init = UpgradeCommandProvider::PREPARED[1] . ($overwrite ? ' --overwrite' : '');
        $runner = $this->runner([$init => [[0, $printed]]]);

        [, $display] = $this->execute(
            $runner,
            ['--overwrite-config' => $overwrite],
            options: $verbose ? ['verbosity' => OutputInterface::VERBOSITY_VERBOSE] : [],
        );

        self::assertSame(
            $init,
            self::commands($runner)[1] ?? null,
            'leap should always write what is missing.',
        );
        self::assertStringContainsString(
            "  ✔ Rector and PHPStan configured\n{$lines}  " . ($verbose ? 'Checking' : '✔'),
            $display,
            'The option of the installer should be named, not the one of leap.',
        );
    }

    protected function setUp(): void
    {
        $this->application = sys_get_temp_dir() . '/yii-installer-upgrade-' . bin2hex(random_bytes(6));

        mkdir($this->application);
        file_put_contents("{$this->application}/composer.json", UpgradeCommandProvider::MANIFEST);
    }

    protected function tearDown(): void
    {
        if (is_file("{$this->application}/composer.json")) {
            unlink("{$this->application}/composer.json");
        }

        rmdir($this->application);

        Mockery::close();
        Prompt::interactive();
    }

    /**
     * Returns the commands that ran after the ones that check git, without the question for the directory of the tools.
     *
     * @return list<string>
     */
    private static function commands(RecordingRunner $runner): array
    {
        $commands = array_map(
            static fn(array $run): string => implode(' ', $run['command']),
            $runner->runs,
        );

        return array_values(array_filter($commands, static fn(string $command): bool => !str_starts_with($command, 'git ')
            && $command !== UpgradeCommandProvider::BIN));
    }

    /**
     * Runs the command with one line per step and a clock that stands still.
     *
     * @param array<string, mixed> $input Options of the command.
     * @param list<string>|null $answers Lines typed at the question, none for a boxed prompt, or `null` for a run
     * without a terminal.
     * @param array<string, mixed> $options Options of the tester.
     *
     * @return array{int, string} Exit code and output.
     */
    private function execute(
        RecordingRunner $runner,
        array $input = [],
        array|null $answers = null,
        string $php = '8.3.0',
        Launcher|null $launcher = null,
        array $options = [],
        string $family = PHP_OS_FAMILY,
    ): array {
        $keyboard = $answers === null || $answers === [];
        $tester = new CommandTester(
            new UpgradeCommand($runner, $launcher, $keyboard, $php, static fn(): float => 0.0, $family),
        );

        $tester->setInputs($answers ?? []);

        $exitCode = $tester->execute(
            [
                'directory' => $this->application,
                ...$input,
            ],
            [
                'interactive' => $answers !== null,
                ...$options,
            ],
        );

        return [$exitCode, $tester->getDisplay(true)];
    }

    /**
     * Returns a runner that answers as the tools do for an application that needs every stage.
     *
     * @param array<string, non-empty-list<array{int, string}>> $replies Answers that replace the default ones.
     */
    private function runner(array $replies = [], Launcher|null $launcher = null): RecordingRunner
    {
        return new RecordingRunner(replies: [...UpgradeCommandProvider::replies($launcher), ...$replies]);
    }
}
