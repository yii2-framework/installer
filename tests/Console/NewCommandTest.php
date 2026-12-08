<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Console;

use PHPUnit\Framework\Attributes\{CoversClass, DataProviderExternal, RequiresOperatingSystem};
use Laravel\Prompts\{Key, Prompt};
use Mockery;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;
use yii2\framework\installer\Console\{Application, Banner, NewCommand, RequirementReport};
use yii2\framework\installer\Console\Prompt\{LaravelPrompter, SymfonyPrompter};
use yii2\framework\installer\Process\Launcher;
use yii2\framework\installer\Project\{Catalogue, RootManifest};
use yii2\framework\installer\Requirement\RequirementChecker;
use yii2\framework\installer\tests\Provider\NewCommandProvider;
use yii2\framework\installer\tests\Support\{FakePlatform, RecordingRunner};

use function array_column;
use function bin2hex;
use function chdir;
use function count;
use function file_get_contents;
use function file_put_contents;
use function fileperms;
use function getcwd;
use function is_dir;
use function is_file;
use function mb_str_split;
use function mkdir;
use function random_bytes;
use function rmdir;
use function scandir;
use function str_repeat;
use function substr_count;
use function sys_get_temp_dir;
use function umask;

use function unlink;

use const PHP_OS_FAMILY;

/**
 * Unit tests for {@see NewCommand} and {@see Application}: the files a new project gets and the commands that
 * install it, with the external commands recorded instead of run.
 *
 * {@see NewCommandProvider} for test case data providers.
 */
#[CoversClass(Application::class)]
#[CoversClass(Banner::class)]
#[CoversClass(LaravelPrompter::class)]
#[CoversClass(NewCommand::class)]
#[CoversClass(SymfonyPrompter::class)]
#[CoversClass(RequirementReport::class)]
final class NewCommandTest extends TestCase
{
    /**
     * Temporary directory of the test.
     */
    private string $workspace = '';

    public function testAddressOfTheServerIsALinkOnADecoratedTerminal(): void
    {
        $tester = new CommandTester(new NewCommand(new RecordingRunner()));

        $tester->setInputs([]);
        $tester->execute(
            [
                'directory' => "{$this->workspace}/app",
                '--layer' => ['bootstrap'],
                '--name' => 'acme/shop',
            ],
            [
                'interactive' => true,
                'decorated' => true,
            ],
        );

        self::assertStringContainsString(
            "\e]8;;http://localhost:8080\e\\http://localhost:8080\e]8;;\e\\",
            $tester->getDisplay(true),
            'The address should be wrapped in a terminal hyperlink to itself.',
        );
    }

    public function testApplicationAsksPlainQuestionsUnlessToldToUseTheKeyboard(): void
    {
        $target = "{$this->workspace}/plain";
        $application = new Application(new RecordingRunner(), null, new FakePlatform());
        $tester = new CommandTester($application->get('new'));

        $tester->setInputs([$target, 'yes', '']);

        $exitCode = $tester->execute(['--no-install' => true], ['interactive' => true]);

        self::assertSame(
            [
                0,
                RootManifest::encode('app/plain', [Catalogue::layer('bootstrap')]),
            ],
            [
                $exitCode,
                file_get_contents("{$target}/composer.json"),
            ],
            'Typed lines should answer the questions of an application created with its defaults.',
        );
        self::assertStringNotContainsString(
            '██',
            $tester->getDisplay(),
            'Plain output should get no banner.',
        );
    }

    public function testApplicationChecksTheMachineWithItsPlatform(): void
    {
        $runner = new RecordingRunner();
        $application = new Application($runner, null, new FakePlatform('8.2.0'));
        $new = new CommandTester($application->get('new'));
        $check = new CommandTester($application->get('check'));

        self::assertSame(
            [
                1,
                1,
                [],
            ],
            [
                $new->execute(['directory' => "{$this->workspace}/app"], ['interactive' => false]),
                $check->execute([]),
                $runner->runs,
            ],
            'Both commands should check the platform the application was given.',
        );
    }

    public function testApplicationHandsItsLauncherToTheCommand(): void
    {
        $runner = new RecordingRunner();
        $application = new Application($runner, new Launcher('/opt/yii-installer', ''), new FakePlatform());
        $tester = new CommandTester($application->get('new'));

        $tester->execute(
            [
                'directory' => "{$this->workspace}/app",
                '--no-migrate' => true,
            ],
            ['interactive' => false],
        );

        self::assertSame(
            [
                '/opt/yii-installer',
                '__composer',
                'install',
                '--no-interaction',
            ],
            $runner->runs[0]['command'] ?? null,
            'The installation should start the bundled Composer.',
        );
        self::assertStringEndsWith(
            "  php yii serve\n"
            . "The installer does not serve it: PHP 8.3.0 or higher does.\n",
            $tester->getDisplay(true),
            'A static binary should say that PHP is still needed to serve the application.',
        );
    }

    public function testApplicationRegistersTheCommandAndReportsItsVersion(): void
    {
        $application = new Application(new RecordingRunner());

        self::assertSame(
            [
                'Yii Installer',
                Application::VERSION,
                true,
            ],
            [
                $application->getName(),
                $application->getVersion(),
                $application->has('new') && $application->has('check'),
            ],
            "The application should be named, versioned and offer the 'new' and 'check' commands.",
        );
    }

    public function testBrowserIsOpenedBeforeTheServerStartsUnlessToldNotTo(): void
    {
        $input = ['--layer' => ['bootstrap'], '--name' => 'acme/shop'];
        $opened = new RecordingRunner();
        $kept = new RecordingRunner();
        $application = new Application($opened, null, new FakePlatform(), false, ['DISPLAY' => ':0']);
        $tester = new CommandTester($application->get('new'));

        $tester->setInputs([]);
        $tester->execute(['directory' => "{$this->workspace}/a", ...$input], ['interactive' => true]);

        $quiet = new CommandTester(new NewCommand($kept, null, null, false, ['DISPLAY' => ':0'], 'Linux'));

        $quiet->setInputs([]);
        $quiet->execute(['directory' => "{$this->workspace}/b", '--no-open' => true, ...$input], ['interactive' => true]);

        self::assertSame(
            [
                [
                    ['sh', '-c', '(sleep 1; "$0" "$1") > /dev/null 2>&1 &', 'xdg-open', 'http://localhost:8080'],
                    "{$this->workspace}/a",
                    ['php', 'yii', 'serve'],
                ],
                [4, ['php', 'yii', 'serve']],
            ],
            [
                [
                    PHP_OS_FAMILY === 'Linux' ? ($opened->runs[3]['command'] ?? null) : null,
                    $opened->runs[3]['directory'] ?? null,
                    $opened->runs[count($opened->runs) - 1]['command'] ?? null,
                ],
                [count($kept->runs), $kept->runs[3]['command'] ?? null],
            ],
            "The browser should be opened right before the server, and '--no-open' should leave it closed.",
        );
    }

    public function testCreatesTheProjectInstallsItAndAppliesTheMigrations(): void
    {
        $runner = new RecordingRunner();

        $target = "{$this->workspace}/My App_2";

        [$exitCode, $display] = $this->execute(
            $runner,
            [
                'directory' => $target,
                '--layer' => ['bootstrap'],
                '--composer' => '/opt/composer',
                '--php' => '/opt/php',
                '--ignore-platform-req' => ['php', 'ext-intl'],
            ],
        );

        self::assertSame(
            [
                0,
                RootManifest::encode('app/my-app-2', [Catalogue::layer('bootstrap')]),
                "# composer\n/vendor/\n\n# runtime\n/runtime/*\n!/runtime/.gitignore\n\n"
                . "# published assets\n/public/assets/*\n!/public/assets/.gitignore\n",
                [
                    [
                        'command' => [
                            '/opt/composer',
                            'install',
                            '--no-interaction',
                            '--ignore-platform-req=php',
                            '--ignore-platform-req=ext-intl',
                        ],
                        'directory' => $target,
                    ],
                    [
                        'command' => [
                            '/opt/composer',
                            'run-script',
                            '--no-interaction',
                            'post-create-project-cmd',
                        ],
                        'directory' => $target,
                    ],
                    [
                        'command' => [
                            '/opt/php',
                            'yii',
                            'migrate',
                            '--interactive=0',
                        ],
                        'directory' => $target,
                    ],
                ],
            ],
            [
                $exitCode,
                file_get_contents("{$target}/composer.json"),
                file_get_contents("{$target}/.gitignore"),
                $runner->runs,
            ],
            'The project files should be written and the three steps run in order, in the project directory.',
        );
        self::assertSame(
            "Created app/my-app-2 in \"{$target}\".\n"
            . "  + yii2-framework/starter-bootstrap: Bootstrap 6 views, styles and scripts.\n"
            . "Installing the application with Composer\n"
            . "Setting permissions and the cookie validation key\n"
            . "Applying the database migrations\n"
            . "The application is ready.\n"
            . "  cd {$target}\n"
            . "  /opt/php yii serve\n",
            $display,
            'The output should name every step and how to start the application.',
        );
    }

    public function testDefaultsToTheExecutablesOfTheMachineWithoutALauncher(): void
    {
        $runner = new RecordingRunner();

        $target = "{$this->workspace}/app";

        [$exitCode, $display] = $this->execute(
            $runner,
            ['directory' => $target],
        );

        self::assertSame(
            [
                0,
                [
                    [
                        'composer',
                        'install',
                        '--no-interaction',
                    ],
                    [
                        'composer',
                        'run-script',
                        '--no-interaction',
                        'post-create-project-cmd',
                    ],
                    [
                        'php',
                        'yii',
                        'migrate',
                        '--interactive=0',
                    ],
                ],
            ],
            [
                $exitCode,
                array_column($runner->runs, 'command'),
            ],
            "The steps should run 'composer' and 'php' as found on the machine.",
        );
        self::assertStringEndsWith(
            "  cd {$target}\n  php yii serve\n",
            $display,
            "The start command should name 'php'.",
        );
    }

    public function testDirectoryThatCannotBeCreatedIsReported(): void
    {
        file_put_contents("{$this->workspace}/file", 'x');

        [$exitCode, $display] = $this->execute(
            new RecordingRunner(),
            ['directory' => "{$this->workspace}/file/app"],
        );

        self::assertSame(
            [
                1,
                "Could not write the project files in \"{$this->workspace}/file/app\".\n",
            ],
            [
                $exitCode,
                $display,
            ],
            'A directory that cannot be created should be reported.',
        );
    }

    public function testEmptyExistingDirectoryIsUsedAndABlankDirectoryIsRejected(): void
    {
        $runner = new RecordingRunner();

        $target = "{$this->workspace}/---";

        $previous = (string) getcwd();

        mkdir($target);

        [$exitCode] = $this->execute(
            $runner,
            [
                'directory' => $target,
                '--no-install' => true,
            ],
        );

        // a relative directory resolves against the working directory, which must not be the repository.
        chdir($this->workspace);

        try {
            [$blankCode, $blankDisplay] = $this->execute(
                $runner,
                ['directory' => ' '],
            );
        } finally {
            chdir($previous);
        }

        self::assertSame(
            [
                0,
                RootManifest::encode('app/app', []),
                1,
                "The directory must not be empty.\n",
            ],
            [
                $exitCode,
                file_get_contents("{$target}/composer.json"),
                $blankCode,
                $blankDisplay,
            ],
            'An empty directory should be used, with a fallback name; a blank one should be rejected.',
        );
    }

    public function testFailingStepStopsTheInstallationWithItsExitCode(): void
    {
        $runner = new RecordingRunner([0, 3]);

        [$exitCode, $display] = $this->execute(
            $runner,
            ['directory' => "{$this->workspace}/app"],
        );

        self::assertSame(
            [
                3,
                2,
            ],
            [
                $exitCode,
                count($runner->runs),
            ],
            'The second step should stop the installation and no later step may run.',
        );
        self::assertStringContainsString(
            '"composer run-script --no-interaction post-create-project-cmd" failed with exit code 3.',
            $display,
            'The failed command and its exit code should be named.',
        );
        self::assertStringNotContainsString(
            'The application is ready.',
            $display,
            'Success must not be claimed.',
        );
    }

    public function testInteractiveRunAsksForADirectoryThatIsGivenBlank(): void
    {
        $target = "{$this->workspace}/app";

        [$exitCode, $display] = $this->execute(
            new RecordingRunner(),
            [
                'directory' => ' ',
                '--layer' => ['bootstrap'],
                '--name' => 'acme/shop',
                '--no-install' => true,
            ],
            answers: [$target],
        );

        self::assertSame(
            [
                0,
                true,
                1,
            ],
            [
                $exitCode,
                is_file("{$target}/composer.json"),
                substr_count($display, 'Directory to create the project in'),
            ],
            'A blank directory should be asked for, and the answer used.',
        );
    }

    #[RequiresOperatingSystem('Linux|Darwin')]
    public function testInteractiveRunAsksForTheDirectoryTheLayersAndTheNameThatAreMissing(): void
    {
        $target = "{$this->workspace}/My Shop";

        [$exitCode, $display] = $this->execute(
            new RecordingRunner(),
            ['--no-install' => true],
            answers: [
                '',
                '  ',
                $target,
                'yes',
                'acme/shop',
            ],
        );

        self::assertSame(
            [
                0,
                RootManifest::encode('acme/shop', [Catalogue::layer('bootstrap')]),
            ],
            [
                $exitCode,
                file_get_contents("{$target}/composer.json"),
            ],
            'The answers should give the directory, the layer and the package name of the project.',
        );
        self::assertSame(
            [
                3,
                2,
                1,
                1,
            ],
            [
                substr_count($display, 'Directory to create the project in'),
                substr_count($display, 'The directory must not be empty.'),
                substr_count($display, 'Add the layer "bootstrap"? Bootstrap 6 views, styles and scripts.'),
                substr_count($display, 'Composer package name of the project'),
            ],
            'An empty directory should be asked again, and every other question asked once.',
        );
    }

    public function testInteractiveRunAsksNothingThatTheCommandLineGives(): void
    {
        $target = "{$this->workspace}/app";

        [$exitCode, $display] = $this->execute(
            new RecordingRunner(),
            [
                'directory' => $target,
                '--layer' => ['bootstrap'],
                '--name' => 'acme/shop',
                '--no-install' => true,
            ],
            answers: [],
        );

        self::assertSame(
            [
                0,
                "Created acme/shop in \"{$target}\".\n"
                . "  + yii2-framework/starter-bootstrap: Bootstrap 6 views, styles and scripts.\n"
                . "Run \"composer install\" in the project to install it.\n",
            ],
            [$exitCode, $display],
            'A complete command line should print no question.',
        );
    }

    public function testInteractiveRunKeepsTheDefaultsWhenTheAnswersAreEmpty(): void
    {
        $target = "{$this->workspace}/My Shop";

        [$exitCode, $display] = $this->execute(
            new RecordingRunner(),
            [
                'directory' => $target,
                '--no-install' => true,
            ],
            answers: ['', ''],
        );

        self::assertSame(
            [
                0,
                RootManifest::encode('app/my-shop', [Catalogue::layer('bootstrap')]),
            ],
            [
                $exitCode,
                file_get_contents("{$target}/composer.json"),
            ],
            'The recommended layer and the name derived from the directory should be the defaults.',
        );
        self::assertStringContainsString(
            '[app/my-shop]',
            $display,
            'The suggested name should be shown.',
        );
        self::assertStringNotContainsString(
            'Directory to create',
            $display,
            'A given directory must not be asked.',
        );
    }

    public function testInteractiveRunStartsTheServerOfTheProjectWhenItEnds(): void
    {
        $given = ['--layer' => ['bootstrap'], '--name' => 'acme/shop'];
        $served = new RecordingRunner([0, 0, 0, 9]);
        $withPhp = new RecordingRunner();
        $static = new RecordingRunner();

        [$exitCode, $display] = $this->execute($served, ['directory' => "{$this->workspace}/a", ...$given], answers: []);

        $this->execute(
            $withPhp,
            ['directory' => "{$this->workspace}/b", '--php' => '/opt/php', ...$given],
            new Launcher('/opt/yii-installer', ''),
            answers: [],
        );
        [, $staticDisplay] = $this->execute(
            $static,
            ['directory' => "{$this->workspace}/c", ...$given],
            new Launcher('/opt/yii-installer', ''),
            answers: [],
        );

        self::assertSame(
            [
                0,
                ['php', 'yii', 'serve'],
                "{$this->workspace}/a",
                ['/opt/php', 'yii', 'serve'],
                [3, ['/opt/yii-installer', '__php', 'yii', 'migrate', '--interactive=0']],
            ],
            [
                $exitCode,
                $served->runs[3]['command'] ?? null,
                $served->runs[3]['directory'] ?? null,
                $withPhp->runs[3]['command'] ?? null,
                [count($static->runs), $static->runs[2]['command'] ?? null],
            ],
            'The server should start in the project with the PHP of the steps, whatever it exits with, and a static '
            . 'binary without a PHP should stop after the migrations.',
        );
        self::assertStringEndsWith(
            "The application is ready.\n  cd {$this->workspace}/a\n  php yii serve\n"
            . "Starting it now at http://localhost:8080; press Ctrl+C to stop the server.\n",
            $display,
            'The way to start it again should be printed before the server takes the terminal.',
        );
        self::assertStringEndsWith(
            "The installer does not serve it: PHP 8.3.0 or higher does.\n",
            $staticDisplay,
            'A static binary should say why it starts nothing.',
        );
    }

    /**
     * @param array<string, mixed> $input Command input without the directory.
     */
    #[DataProviderExternal(NewCommandProvider::class, 'rejectedInputs')]
    public function testInvalidInputIsRejectedBeforeAnythingIsWritten(array $input, bool $occupied, string $message): void
    {
        $runner = new RecordingRunner();
        $target = "{$this->workspace}/app";

        if ($occupied) {
            mkdir($target);
            file_put_contents("{$target}/keep.txt", 'mine');
        }

        [$exitCode, $display] = $this->execute($runner, ['directory' => $target, ...$input]);

        self::assertSame(
            [
                1,
                [],
                false,
            ],
            [
                $exitCode,
                $runner->runs,
                is_file("{$target}/composer.json"),
            ],
            'The command should fail without writing the manifest or running a command.',
        );
        self::assertStringContainsString($message, $display, 'The reason should be shown.');
    }

    public function testKeyboardPromptsAskForWhatIsMissingAndTheBannerOpensADecoratedRun(): void
    {
        $target = "{$this->workspace}/shop";

        Prompt::fake([...mb_str_split($target), Key::ENTER, Key::ENTER, Key::ENTER]);

        $application = new Application(new RecordingRunner(), null, new FakePlatform(), true);
        $tester = new CommandTester($application->get('new'));

        $exitCode = $tester->execute(['--no-install' => true], ['interactive' => true, 'decorated' => true]);

        Mockery::close();

        self::assertSame(
            [0, RootManifest::encode('app/shop', [Catalogue::layer('bootstrap')])],
            [$exitCode, file_get_contents("{$target}/composer.json")],
            'The keys should give the directory, and Enter the recommended layer and the suggested name.',
        );
        self::assertStringContainsString('██╗   ██╗██╗██╗', $tester->getDisplay(), 'A decorated run should open with the banner.');
    }

    public function testKeyboardRunHidesWhatTheStepsPrintBehindOneLineEach(): void
    {
        $long = str_repeat('x', 70);

        $runner = new RecordingRunner([], ["  first <line>\n", "{$long}\n"]);
        $tester = new CommandTester(new NewCommand($runner, null, new RequirementChecker(new FakePlatform()), true));

        $exitCode = $tester->execute(
            [
                'directory' => "{$this->workspace}/app",
                '--no-migrate' => true,
            ],
            [
                'interactive' => false,
                'capture_stderr_separately' => true,
            ],
        );

        $display = $tester->getDisplay(true);

        self::assertSame(
            [
                0,
                2,
            ],
            [
                $exitCode,
                count($runner->runs),
            ],
            'Both steps should run.',
        );
        self::assertStringContainsString(
            "  ✔ Checking the requirements\n",
            $display,
            'The check should get its mark.',
        );
        self::assertStringContainsString(
            '  ⠋ Installing the application with Composer first <line>',
            $display,
            'The first frame should show the title and the line the command printed, trimmed and not parsed as a tag.',
        );
        self::assertStringContainsString(
            '  ⠙ Installing the application with Composer ' . str_repeat('x', 33) . "…\n",
            $display,
            'The next frame should follow, with a long line cut so the whole line fits in 80 columns.',
        );
        self::assertStringContainsString(
            "  ✔ Installing the application with Composer\n",
            $display,
            'A step that ends well should get its mark.',
        );
        self::assertStringContainsString(
            "  ✔ Setting permissions and the cookie validation key\n",
            $display,
            'So should the second step.',
        );
        self::assertStringContainsString(
            "The application is ready.\n",
            $display,
            'The run should end as usual.',
        );
    }

    public function testKeyboardRunKeepsWhatASuccessfulStepPrintedToItself(): void
    {
        [$exitCode, $display] = $this->executeWith(
            new NewCommand(new RecordingRunner([], ["hidden\n"]), null, null, true),
            [
                'directory' => "{$this->workspace}/app",
                '--no-migrate' => true,
            ],
        );

        self::assertSame(
            [
                0,
                "Created app/app in \"{$this->workspace}/app\".\n"
                . "  ✔ Installing the application with Composer\n"
                . "  ✔ Setting permissions and the cookie validation key\n"
                . "The application is ready.\n"
                . "  cd {$this->workspace}/app\n"
                . "  php yii serve\n",
            ],
            [
                $exitCode,
                $display,
            ],
            'Output that is not a console should get one marked line per step and nothing a step printed.',
        );
    }

    public function testKeyboardRunReplacesTheIndicatorOfAStepWithItsMark(): void
    {
        $tester = new CommandTester(new NewCommand(new RecordingRunner([0, 5], ["one\n"]), null, null, true));

        $tester->execute(
            ['directory' => "{$this->workspace}/app", '--no-migrate' => true],
            ['interactive' => false, 'capture_stderr_separately' => true, 'decorated' => true],
        );

        $display = $tester->getDisplay(true);

        self::assertStringContainsString(
            "  \e[33m⠋\e[39m Installing the application with Composer \e[90mone\e[39m\n"
            . "\e[1A\e[0J  \e[32m✔\e[39m Installing the application with Composer\n",
            $display,
            'The line of the indicator should be erased and written again with the mark, not followed by it.',
        );
        self::assertStringContainsString(
            "\e[1A\e[0J  \e[31m✘\e[39m Setting permissions and the cookie validation key\none\n",
            $display,
            'A failed step should get its mark the same way, followed by what it printed.',
        );
    }

    public function testKeyboardRunShowsWhatAFailedStepPrinted(): void
    {
        $runner = new RecordingRunner([4], ["Your requirements could not be resolved.\n", "<warning>raw</warning>\n"]);

        [$exitCode, $display] = $this->executeWith(
            new NewCommand($runner, null, null, true),
            ['directory' => "{$this->workspace}/app"],
        );

        self::assertSame(
            [
                4,
                1,
            ],
            [
                $exitCode,
                count($runner->runs),
            ],
            'The failed step should stop the run with its exit code.',
        );
        self::assertStringEndsWith(
            "  ✘ Installing the application with Composer\n"
            . "Your requirements could not be resolved.\n<warning>raw</warning>\n"
            . "\"composer install --no-interaction\" failed with exit code 4.\n",
            $display,
            'The mark, everything the command printed, as it printed it, and the error should close the output.',
        );
        self::assertStringNotContainsString(
            '⠋',
            $display,
            'Output that is not a console should get no indicator.',
        );
        self::assertStringNotContainsString(
            'Checking the requirements',
            $display,
            'No check, no mark for it.',
        );
    }

    public function testKeyboardRunWithVerbosityShowsEverythingAsAScriptSeesIt(): void
    {
        $runner = new RecordingRunner([], ["hidden\n"]);

        [$exitCode, $display] = $this->executeWith(
            new NewCommand($runner, null, null, true),
            [
                'directory' => "{$this->workspace}/app",
                '--no-migrate' => true,
            ],
            ['verbosity' => OutputInterface::VERBOSITY_VERBOSE],
        );

        self::assertSame(
            [
                0,
                "Created app/app in \"{$this->workspace}/app\".\n"
                . "Installing the application with Composer\n"
                . "Setting permissions and the cookie validation key\n"
                . "The application is ready.\n"
                . "  cd {$this->workspace}/app\n"
                . "  php yii serve\n",
            ],
            [$exitCode, $display],
            'Verbose output should name the steps and leave their output to the terminal.',
        );
    }

    public function testLauncherRunsEveryStepAndTheOptionsReplaceIt(): void
    {
        $bundled = new RecordingRunner();
        $replaced = new RecordingRunner();
        $launcher = new Launcher('/opt/yii-installer', '/usr/bin/php');

        [$exitCode, $display] = $this->execute(
            $bundled,
            ['directory' => "{$this->workspace}/app"],
            $launcher,
        );

        $this->execute(
            $replaced,
            [
                'directory' => "{$this->workspace}/other",
                '--composer' => '/opt/composer',
                '--php' => '/opt/php',
            ],
            $launcher,
        );

        self::assertSame(
            [
                0,
                [
                    [
                        '/usr/bin/php',
                        '/opt/yii-installer',
                        '__composer',
                        'install',
                        '--no-interaction',
                    ],
                    [
                        '/usr/bin/php',
                        '/opt/yii-installer',
                        '__composer',
                        'run-script',
                        '--no-interaction',
                        'post-create-project-cmd',
                    ],
                    [
                        '/usr/bin/php',
                        'yii',
                        'migrate',
                        '--interactive=0',
                    ],
                ],
                [
                    [
                        '/opt/composer',
                        'install',
                        '--no-interaction',
                    ],
                    [
                        '/opt/composer',
                        'run-script',
                        '--no-interaction',
                        'post-create-project-cmd',
                    ],
                    [
                        '/opt/php',
                        'yii',
                        'migrate',
                        '--interactive=0',
                    ],
                ],
            ],
            [
                $exitCode,
                array_column($bundled->runs, 'command'),
                array_column($replaced->runs, 'command'),
            ],
            'The launcher should start every step, unless an option names another executable.',
        );
        self::assertStringEndsWith(
            "  php yii serve\n",
            $display,
            "The start command should end the output and name 'php', not the command of the launcher.",
        );
    }

    public function testMissingRequirementStopsBeforeAnythingIsWritten(): void
    {
        $runner = new RecordingRunner();
        $platform = new FakePlatform('8.6.0', [...Catalogue::EXTENSIONS, 'zip'], []);
        $target = "{$this->workspace}/app";

        [$exitCode, $display] = $this->execute(
            $runner,
            [
                'directory' => $target,
                '--layer' => ['bootstrap'],
            ],
            null,
            $platform,
        );

        self::assertSame(
            [
                1,
                '  ! PHP version allowed by every dependency: Some dependencies do not allow PHP 8.6.0 yet; pass '
                . "\"--ignore-platform-req=php\" if Composer refuses it.\n"
                . "  ✘ npm: The layer \"bootstrap\" needs \"npm\" on the PATH.\n"
                . "This machine cannot install the application yet; nothing was written.\n",
                [],
                false,
                [$target],
            ],
            [
                $exitCode,
                $display,
                $runner->runs,
                is_dir($target),
                $platform->directories,
            ],
            'Only what is not met should be listed, and no file may be written or command run.',
        );
    }

    #[RequiresOperatingSystem('Linux|Darwin')]
    public function testNewDirectoriesAreCreatedGroupWritable(): void
    {
        $previous = umask(0);

        try {
            [$exitCode] = $this->execute(
                new RecordingRunner(),
                ['directory' => "{$this->workspace}/nested/app", '--no-install' => true],
            );
        } finally {
            umask($previous);
        }

        self::assertSame(
            [
                0,
                0o775,
                0o775,
            ],
            [
                $exitCode,
                fileperms("{$this->workspace}/nested") & 0o777,
                fileperms("{$this->workspace}/nested/app") & 0o777,
            ],
            "The project directory and its missing parents should be created with the mode '0775'.",
        );
    }

    public function testNoInstallWritesTheFilesAndRunsNothing(): void
    {
        $runner = new RecordingRunner();

        [$exitCode, $display] = $this->execute(
            $runner,
            [
                'directory' => "{$this->workspace}/app",
                '--name' => 'acme/site',
                '--no-install' => true,
            ],
        );

        self::assertSame(
            [
                0,
                [],
                RootManifest::encode('acme/site', []),
                true,
            ],
            [
                $exitCode,
                $runner->runs,
                file_get_contents("{$this->workspace}/app/composer.json"),
                is_file("{$this->workspace}/app/.gitignore"),
            ],
            'The files should be written with the given name and no command may run.',
        );
        self::assertSame(
            "Created acme/site in \"{$this->workspace}/app\".\nRun \"composer install\" in the project to install it.\n",
            $display,
            'The output should tell how to install the project.',
        );
    }

    public function testNoMigrateSkipsTheMigrationStep(): void
    {
        $runner = new RecordingRunner();

        [$exitCode] = $this->execute(
            $runner,
            [
                'directory' => "{$this->workspace}/app",
                '--no-migrate' => true,
            ],
        );

        self::assertSame(
            [
                0,
                [
                    [
                        'composer',
                        'install',
                        '--no-interaction',
                    ],
                    [
                        'composer',
                        'run-script',
                        '--no-interaction',
                        'post-create-project-cmd',
                    ],
                ],
            ],
            [
                $exitCode,
                array_column($runner->runs, 'command'),
            ],
            'Only the two Composer steps should run.',
        );
    }

    public function testRequirementsAreNotCheckedWhenToldSoOrWhenNothingIsInstalled(): void
    {
        $platform = new FakePlatform('8.2.0', [], [], false);

        [$skipped] = $this->execute(
            new RecordingRunner(),
            ['directory' => "{$this->workspace}/skipped", '--no-check' => true],
            null,
            $platform,
        );
        [$written] = $this->execute(
            new RecordingRunner(),
            ['directory' => "{$this->workspace}/written", '--no-install' => true],
            null,
            $platform,
        );

        self::assertSame(
            [0, 0, []],
            [$skipped, $written, $platform->directories],
            "Neither '--no-check' nor '--no-install' should ask the platform anything.",
        );
    }

    public function testRequirementsLeaveOutWhatComposerIgnoresAndThePhpOfAnotherComposer(): void
    {
        $withoutIntl = [
            ...Catalogue::EXTENSIONS,
            'zip',
        ];

        unset($withoutIntl[4]);

        [$ignored, $ignoredDisplay] = $this->execute(
            new RecordingRunner(),
            [
                'directory' => "{$this->workspace}/ignored",
                '--ignore-platform-req' => ['php', 'ext-intl'],
            ],
            null,
            new FakePlatform('8.6.0', [...$withoutIntl]),
        );
        [$external] = $this->execute(
            new RecordingRunner(),
            [
                'directory' => "{$this->workspace}/external",
                '--composer' => '/opt/composer',
            ],
            null,
            new FakePlatform('5.6.0', []),
        );
        [$bundled] = $this->execute(
            new RecordingRunner(),
            ['directory' => "{$this->workspace}/bundled"],
            null,
            new FakePlatform('5.6.0', []),
        );

        self::assertSame(
            [
                0,
                0,
                1,
            ],
            [
                $ignored,
                $external,
                $bundled,
            ],
            'Ignored requirements and the PHP of another Composer should not stop the installation.',
        );
        self::assertStringNotContainsString(
            'warning',
            $ignoredDisplay,
            "Ignoring 'php' should silence its warning.",
        );
    }

    public function testServerIsNotStartedWhenToldSoOrWhenTheMigrationsAreSkipped(): void
    {
        $given = ['--layer' => ['bootstrap'], '--name' => 'acme/shop'];
        $noServe = new RecordingRunner();
        $noMigrate = new RecordingRunner();

        [, $display] = $this->execute(
            $noServe,
            ['directory' => "{$this->workspace}/a", '--no-serve' => true, ...$given],
            answers: [],
        );
        $this->execute($noMigrate, ['directory' => "{$this->workspace}/b", '--no-migrate' => true, ...$given], answers: []);

        self::assertSame(
            [3, 2],
            [count($noServe->runs), count($noMigrate->runs)],
            "Neither '--no-serve' nor '--no-migrate' should start the server.",
        );
        self::assertStringEndsWith("  php yii serve\n", $display, 'The way to start it should still be printed.');
    }

    protected function setUp(): void
    {
        $this->workspace = sys_get_temp_dir() . '/yii-installer-' . bin2hex(random_bytes(6));

        mkdir($this->workspace);
    }

    protected function tearDown(): void
    {
        self::remove($this->workspace);
    }

    /**
     * Runs the command and returns its exit code and output.
     *
     * @param array<string, mixed> $input Command input.
     * @param list<string>|null $answers Lines typed at the questions of an interactive run, or `null` for a run that
     * asks nothing.
     *
     * @return array{int, string}
     */
    private function execute(
        RecordingRunner $runner,
        array $input,
        Launcher|null $launcher = null,
        FakePlatform|null $platform = null,
        array|null $answers = null,
    ): array {
        $checker = $platform === null ? null : new RequirementChecker($platform);

        $tester = new CommandTester(new NewCommand($runner, $launcher, $checker));

        $tester->setInputs($answers ?? []);

        return [
            $tester->execute($input, ['interactive' => $answers !== null]),
            $tester->getDisplay(true),
        ];
    }

    /**
     * Runs a command that asks nothing and returns its exit code and output.
     *
     * @param array<string, mixed> $input Command input.
     * @param array<string, mixed> $options Options of the tester.
     *
     * @return array{int, string}
     */
    private function executeWith(NewCommand $command, array $input, array $options = []): array
    {
        $tester = new CommandTester($command);

        return [$tester->execute($input, ['interactive' => false, ...$options]), $tester->getDisplay(true)];
    }

    /**
     * Removes a directory of the test with everything in it.
     */
    private static function remove(string $path): void
    {
        foreach ((array) scandir($path) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            is_dir("{$path}/{$entry}") ? self::remove("{$path}/{$entry}") : unlink("{$path}/{$entry}");
        }

        rmdir($path);
    }
}
