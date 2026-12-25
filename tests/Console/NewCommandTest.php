<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Console;

use PHPUnit\Framework\Attributes\{CoversClass, DataProviderExternal, RequiresOperatingSystem};
use Closure;
use Laravel\Prompts\{Key, Prompt};
use Mockery;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;
use yii2\framework\installer\Console\{Application, Banner, NewCommand, RequirementReport};
use yii2\framework\installer\Console\Prompt\{LaravelPrompter, SymfonyPrompter};
use yii2\framework\installer\Process\{DockerCompose, Launcher};
use yii2\framework\installer\Project\{Catalogue, RootManifest};
use yii2\framework\installer\Requirement\RequirementChecker;
use yii2\framework\installer\tests\Provider\NewCommandProvider;
use yii2\framework\installer\tests\Support\{FakePlatform, RecordingRunner, Vendor};

use function array_column;
use function array_filter;
use function array_map;
use function array_shift;
use function array_slice;
use function array_values;
use function bin2hex;
use function chdir;
use function chmod;
use function count;
use function dirname;
use function file_get_contents;
use function file_put_contents;
use function fileperms;
use function getcwd;
use function implode;
use function in_array;
use function is_array;
use function is_dir;
use function is_file;
use function json_decode;
use function mb_str_split;
use function mkdir;
use function random_bytes;
use function rmdir;
use function scandir;
use function str_contains;
use function str_repeat;
use function str_replace;
use function strpos;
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
     * Command that starts the containers of a runtime layer when `--start-timeout` is not given.
     */
    private const array START = [
        'docker',
        'compose',
        'up',
        '--detach',
        '--wait',
        '--wait-timeout',
        '120',
    ];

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

        $tester->setInputs([$target, '']);

        $exitCode = $tester->execute(
            ['--no-install' => true],
            ['interactive' => true],
        );

        self::assertSame(
            [
                0,
                RootManifest::encode('app/plain'),
            ],
            [
                $exitCode,
                file_get_contents("{$target}/composer.json"),
            ],
            'Typed lines should answer the questions of an application created with its defaults.',
        );
        self::assertStringNotContainsString(
            'Yii 22.0',
            $tester->getDisplay(),
            'Plain output should get no banner.',
        );
    }

    public function testApplicationChecksTheMachineWithItsPlatform(): void
    {
        $runner = new RecordingRunner();
        $application = new Application($runner, null, new FakePlatform([], []));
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
                'require',
                'yii2-framework/starter',
                '--no-interaction',
            ],
            $runner->runs[0]['command'] ?? null,
            'The installation should start the bundled Composer.',
        );
        self::assertStringEndsWith(
            "\n"
            . "    Start  php yii serve\n"
            . "    In     {$this->workspace}/app/\n"
            . "    Needs  PHP\n",
            $tester->getDisplay(true),
            'Without a readable base application, PHP should be named without a version.',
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
                $application->has('new') && $application->has('check') && $application->has('upgrade'),
            ],
            'The application should be named, versioned and offer its three commands.',
        );
    }

    public function testBrowserIsOpenedBeforeTheServerStartsUnlessToldNotTo(): void
    {
        $input = ['--name' => 'acme/shop'];

        $opened = new RecordingRunner();
        $kept = new RecordingRunner();
        $application = new Application($opened, null, new FakePlatform(), false, ['DISPLAY' => ':0']);
        $tester = new CommandTester($application->get('new'));

        $tester->setInputs([]);
        $tester->execute(
            [
                'directory' => "{$this->workspace}/a",
                ...$input,
            ],
            ['interactive' => true],
        );

        $quiet = new CommandTester(new NewCommand($kept, null, null, false, ['DISPLAY' => ':0'], 'Linux'));

        $quiet->setInputs([]);
        $quiet->execute(
            [
                'directory' => "{$this->workspace}/b",
                '--no-open' => true,
                ...$input,
            ],
            ['interactive' => true],
        );

        self::assertSame(
            [
                [
                    [
                        'sh',
                        '-c',
                        '(sleep 1; "$0" "$1") > /dev/null 2>&1 &',
                        'xdg-open',
                        'http://localhost:8080',
                    ],
                    "{$this->workspace}/a",
                    [
                        'php',
                        'yii',
                        'serve',
                    ],
                ],
                [
                    4,
                    [
                        'php',
                        'yii',
                        'serve',
                    ],
                ],
            ],
            [
                [
                    PHP_OS_FAMILY === 'Linux' ? ($opened->runs[3]['command'] ?? null) : null,
                    $opened->runs[3]['directory'] ?? null,
                    $opened->runs[count($opened->runs) - 1]['command'] ?? null,
                ],
                [
                    count($kept->runs),
                    $kept->runs[3]['command'] ?? null,
                ],
            ],
            "The browser should be opened right before the server, and '--no-open' should leave it closed.",
        );
    }

    /**
     * @param string $file Name of the Docker Compose file the runtime layer writes.
     */
    #[DataProviderExternal(NewCommandProvider::class, 'composeFiles')]
    public function testComposeFileOfALayerReplacesTheBuiltInServer(string $file): void
    {
        $runner = new RecordingRunner(effect: Vendor::effect($file));

        $target = "{$this->workspace}/app";

        [$exitCode, $display] = $this->execute(
            $runner,
            [
                'directory' => $target,
                '--layer' => ['yii2-framework/starter-runtime:nginx'],
                '--name' => 'acme/shop',
                '--no-serve' => true,
            ],
            answers: [''],
        );

        self::assertSame(
            [
                0,
                [
                    [
                        'composer',
                        'require',
                        'yii2-framework/starter',
                        '--no-interaction',
                    ],
                    [
                        'composer',
                        'require',
                        'yii2-framework/starter-frontend',
                        'yii2-framework/starter-runtime',
                        '--no-interaction',
                    ],
                    [
                        'php',
                        'vendor/bin/scaffold',
                        'add',
                        'yii2-framework/starter-frontend',
                        '--layer=bootstrap',
                        '--yes',
                    ],
                    [
                        'php',
                        'vendor/bin/scaffold',
                        'add',
                        'yii2-framework/starter-runtime',
                        '--layer=nginx',
                        '--yes',
                    ],
                    [
                        'composer',
                        'update',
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
            'The given layer should be added without a question, after the answered one, and no server started.',
        );
        self::assertStringEndsWith(
            "  ✔ Database migrations applied\n\n"
            . "  Ready in 0 s\n\n"
            . "    Start  docker compose up --detach\n"
            . "    In     {$target}/\n",
            $display,
            'The closing lines should tell how Docker Compose starts it.',
        );
        self::assertSame(
            [0, 1],
            [
                substr_count($display, 'Runtime ['),
                substr_count($display, 'Frontend ['),
            ],
            'Only the package the command line leaves out should be asked about.',
        );
    }

    /**
     * @param array<string, mixed> $input Command input without the directory, the name and the layers.
     * @param bool $interactive Whether the run is interactive.
     * @param int $steps Number of commands the run starts.
     */
    #[DataProviderExternal(NewCommandProvider::class, 'unstartedContainers')]
    public function testContainersAreNotStartedWhenToldSoOrWithoutATerminal(
        array $input,
        bool $interactive,
        int $steps,
    ): void {
        $runner = new RecordingRunner(effect: Vendor::effect());

        [$exitCode, $display] = $this->executeStart(
            $runner,
            $input,
            $interactive,
        );

        self::assertSame(
            [
                0,
                $steps,
                false,
            ],
            [
                $exitCode,
                count($runner->runs),
                in_array(self::START, array_column($runner->runs, 'command'), true),
            ],
            'Docker Compose should not run.',
        );
        self::assertStringEndsWith(
            "\n"
            . "    Start  docker compose up --detach\n"
            . "    In     {$this->workspace}/app/\n",
            $display,
            'The way to start it should still close the output.',
        );
    }

    public function testContainersStartedFromAStaticBinaryNeedNoPhp(): void
    {
        $runner = new RecordingRunner(effect: Vendor::effect());

        [$exitCode, $display] = $this->executeStart(
            $runner,
            launcher: new Launcher('/opt/yii-installer', ''),
        );

        self::assertSame(
            [
                0,
                self::START,
            ],
            [
                $exitCode,
                $runner->runs[7]['command'] ?? null,
            ],
            'The binary should start the containers after the migrations.',
        );
        self::assertStringNotContainsString(
            'Needs',
            $display,
            'No PHP should be asked for.',
        );
    }

    public function testCreatesTheProjectInstallsItAddsTheLayerAndAppliesTheMigrations(): void
    {
        $runner = new RecordingRunner(effect: Vendor::effect());

        $target = "{$this->workspace}/My App_2";

        [$exitCode, $display] = $this->execute(
            $runner,
            [
                'directory' => $target,
                '--layer' => ['yii2-framework/starter-frontend:bootstrap'],
                '--composer' => '/opt/composer',
                '--php' => '/opt/php',
                '--ignore-platform-req' => ['php', 'ext-intl'],
            ],
        );

        self::assertSame(
            [
                0,
                "# composer\n/vendor/\n\n# runtime\n/runtime/*\n!/runtime/.gitignore\n\n"
                . "# published assets\n/public/assets/*\n!/public/assets/.gitignore\n",
                [
                    [
                        'command' => [
                            '/opt/composer',
                            'require',
                            'yii2-framework/starter',
                            '--no-interaction',
                            '--ignore-platform-req=php',
                            '--ignore-platform-req=ext-intl',
                        ],
                        'directory' => $target,
                    ],
                    [
                        'command' => [
                            '/opt/composer',
                            'require',
                            'yii2-framework/starter-frontend',
                            'yii2-framework/starter-runtime',
                            '--no-interaction',
                            '--ignore-platform-req=php',
                            '--ignore-platform-req=ext-intl',
                        ],
                        'directory' => $target,
                    ],
                    [
                        'command' => [
                            '/opt/php',
                            'vendor/bin/scaffold',
                            'add',
                            'yii2-framework/starter-frontend',
                            '--layer=bootstrap',
                            '--yes',
                        ],
                        'directory' => $target,
                    ],
                    [
                        'command' => [
                            '/opt/composer',
                            'update',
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
                file_get_contents("{$target}/.gitignore"),
                $runner->runs,
            ],
            'The project files should be written and the six steps run in order, in the project directory.',
        );
        self::assertSame(
            [
                'yii2-framework/starter' => Vendor::CONSTRAINT,
                'yii2-framework/starter-frontend' => Vendor::CONSTRAINT,
            ],
            self::required($target),
            'Only the constraints Composer wrote should be required.',
        );
        self::assertSame(
            "  Installing the application with Composer\n"
            . "  ✔ Application installed\n"
            . "  Installing the packages of layers with Composer\n"
            . "  ✔ Layer packages installed\n"
            . "  Adding the layer bootstrap\n"
            . "  ✔ Layers added   bootstrap\n"
            . "  Updating the dependencies with Composer\n"
            . "  ✔ Dependencies updated\n"
            . "  Setting permissions and the cookie validation key\n"
            . "  ✔ Permissions and cookie validation key set\n"
            . "  Applying the database migrations\n"
            . "  ✔ Database migrations applied\n\n"
            . "  Ready in 0 s\n\n"
            . "    Start  /opt/php yii serve\n"
            . "    In     {$target}/\n",
            $display,
            'The output should name every step while it runs, mark it once done, and tell how to start the application.',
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
                        'require',
                        'yii2-framework/starter',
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
            "    Start  php yii serve\n    In     {$target}/\n",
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
                RootManifest::encode('app/app'),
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

    /**
     * @param array<string, mixed> $input Command input that completes the default one.
     * @param int $code Exit code of the start.
     * @param list<string> $command Command that starts the containers.
     * @param string $cause Line that names the cause of the failure.
     */
    #[DataProviderExternal(NewCommandProvider::class, 'failedStarts')]
    public function testFailedStartOfTheContainersExitsWithItsOwnCodeAndLeavesTheProjectInstalled(
        array $input,
        int $code,
        array $command,
        string $cause,
    ): void {
        $runner = new RecordingRunner([0, 0, 0, 0, 0, 0, 0, $code], effect: Vendor::effect());

        [$exitCode, $display] = $this->executeStart(
            $runner,
            $input,
        );

        self::assertSame(
            [
                75,
                8,
                $command,
            ],
            [
                $exitCode,
                count($runner->runs),
                $runner->runs[7]['command'] ?? null,
            ],
            "The start should be the last command, so nothing is removed, and its failure should exit with '75'.",
        );
        self::assertStringEndsWith(
            "  Starting the application with Docker Compose\n"
            . "{$cause}Start it with \"docker compose up --detach\" once the cause is fixed.\n\n"
            . "  Ready in 0 s\n\n"
            . "    Start  docker compose up --detach\n"
            . "    In     {$this->workspace}/app/\n",
            $display,
            'The failure should say the project is installed, and the closing lines how to start it by hand.',
        );
    }

    /**
     * @param string $family Operating system family.
     * @param string $composer Value of the `--composer` option.
     * @param string $typed Expected text of the executable.
     */
    #[DataProviderExternal(NewCommandProvider::class, 'typed')]
    public function testFailedStepNamesItsCommandForTheShellOfTheSystem(
        string $family,
        string $composer,
        string $typed,
    ): void {
        [, $display] = $this->executeWith(
            new NewCommand(new RecordingRunner([4]), null, null, true, [], $family),
            [
                'directory' => "{$this->workspace}/app",
                '--composer' => $composer,
            ],
        );

        self::assertStringEndsWith(
            "\"{$typed} require yii2-framework/starter --no-interaction\" failed with exit code 4.\n",
            $display,
            'Command of the failed step.',
        );
    }

    public function testFailingStepStopsTheInstallationWithItsExitCode(): void
    {
        $runner = new RecordingRunner([0, 2]);

        [$exitCode, $display] = $this->execute(
            $runner,
            ['directory' => "{$this->workspace}/app"],
        );

        self::assertSame(
            [
                2,
                2,
            ],
            [
                $exitCode,
                count($runner->runs),
            ],
            'The second step should stop the installation and no later step may run.',
        );
        self::assertStringEndsWith(
            "  Setting permissions and the cookie validation key\n"
            . "\"composer run-script --no-interaction post-create-project-cmd\" failed with exit code 2.\n",
            $display,
            'The failed command and its exit code should follow its title, without a mark or advice about the platform.',
        );
        self::assertStringNotContainsString(
            'Ready',
            $display,
            'Success must not be claimed.',
        );
    }

    public function testFinishedStepShowsItsDurationFromOneSecondAndTheEndTheWholeTime(): void
    {
        $frontend = <<<JSON
        {
            "layers": {
                "bootstrap-with-a-long-name-for-the-test": {
                    "summary": "Bootstrap with a long name."
                }
            }
        }
        JSON;

        [$exitCode, $display] = $this->executeWith(
            new NewCommand(
                new RecordingRunner(effect: Vendor::effect(frontend: $frontend)),
                null,
                null,
                true,
                clock: self::clock(100.0, 100.0, 112.4, 112.4, 116.0, 116.0, 117.0, 117.0, 117.99, 117.99, 118.5, 141.9),
            ),
            [
                'directory' => "{$this->workspace}/app/",
                '--layer' => ['yii2-framework/starter-frontend:bootstrap-with-a-long-name-for-the-test'],
                '--no-migrate' => true,
            ],
        );

        self::assertSame(
            [
                0,
                "  ✔ Application installed                       12 s\n"
                . "  ✔ Layer packages installed                     3 s\n"
                . "  ✔ Layers added   bootstrap-with-a-long-name-for-the-test  1 s\n"
                . "  ✔ Dependencies updated\n"
                . "  ✔ Permissions and cookie validation key set\n\n"
                . "  Ready in 41 s\n\n"
                . "    Start  php yii serve\n"
                . "    In     {$this->workspace}/app/\n",
            ],
            [$exitCode, $display],
            'A step of a second or more should end its line with its whole seconds, at least two spaces after its '
            . 'text, and the closing lines should give the time since the start and the directory once.',
        );
    }

    public function testGivenLayersAnswerEveryGroupOfTheirPackage(): void
    {
        $runner = new RecordingRunner(effect: Vendor::effect(runtime: Vendor::RUNTIME_GROUPS));

        [$exitCode, $display] = $this->execute(
            $runner,
            [
                'directory' => "{$this->workspace}/app",
                '--layer' => [
                    'yii2-framework/starter-frontend:none',
                    'yii2-framework/starter-runtime:yaml',
                    'yii2-framework/starter-runtime:soap',
                ],
            ],
        );

        self::assertSame(
            [
                0,
                [
                    'php',
                    'vendor/bin/scaffold',
                    'add',
                    'yii2-framework/starter-runtime',
                    '--layer=nginx',
                    '--layer=soap',
                    '--layer=yaml',
                    '--yes',
                ],
            ],
            [
                $exitCode,
                $runner->runs[2]['command'] ?? null,
            ],
            'A group the options skip should take its recommended layer, and every layer should be added in one step.',
        );
        self::assertStringContainsString(
            "  Adding the layers nginx, soap, yaml\n  ✔ Layers added   nginx, soap, yaml\n",
            $display,
            'The step should name every layer it adds, while it runs and once done.',
        );
    }

    /**
     * @param string $manifest Scaffold manifest of the frontend package.
     * @param string $layer Layer the command line names after `bootstrap`.
     * @param string $message Error that ends the output.
     */
    #[DataProviderExternal(NewCommandProvider::class, 'undeclaredLayers')]
    public function testGivenLayerThatThePackageDoesNotDeclareStopsAfterTheInstallation(
        string $manifest,
        string $layer,
        string $message,
    ): void {
        $runner = new RecordingRunner(effect: Vendor::effect(frontend: $manifest));

        [$exitCode, $display] = $this->execute(
            $runner,
            [
                'directory' => "{$this->workspace}/app",
                '--layer' => [
                    'yii2-framework/starter-frontend:bootstrap',
                    "yii2-framework/starter-frontend:{$layer}",
                ],
            ],
        );

        self::assertSame(
            [
                1,
                2,
            ],
            [
                $exitCode,
                count($runner->runs),
            ],
            'Nothing should run after the package is installed.',
        );
        self::assertStringEndsWith("{$message}\n", $display, 'The layers the package declares should be named.');
    }

    public function testGivenLayerWhoseToolIsMissingStopsUnlessTheCheckIsSkipped(): void
    {
        $input = [
            '--layer' => [
                'yii2-framework/starter-frontend:none',
                'yii2-framework/starter-runtime:nginx',
            ],
        ];
        $stopped = new RecordingRunner(effect: Vendor::effect());
        $skipped = new RecordingRunner(effect: Vendor::effect());

        [$exitCode, $display] = $this->execute(
            $stopped,
            ['directory' => "{$this->workspace}/a", ...$input],
            null,
            new FakePlatform(),
        );
        [$skippedCode] = $this->execute(
            $skipped,
            ['directory' => "{$this->workspace}/b", '--no-check' => true, ...$input],
            null,
            new FakePlatform(),
        );

        self::assertSame(
            [
                1,
                2,
                0,
                [
                    'php',
                    'vendor/bin/scaffold',
                    'add',
                    'yii2-framework/starter-runtime',
                    '--layer=nginx',
                    '--yes',
                ],
            ],
            [
                $exitCode,
                count($stopped->runs),
                $skippedCode,
                $skipped->runs[2]['command'] ?? null,
            ],
            "A missing tool should stop the run, and '--no-check' should add the layer anyway.",
        );
        self::assertStringEndsWith(
            "  ✘ docker: The layer \"nginx\" needs \"docker\" on the PATH.\n"
            . "This machine cannot add the layer \"nginx\" of \"yii2-framework/starter-runtime\".\n",
            $display,
            'The missing tool and the layer should be named.',
        );
    }

    /**
     * @param string $manifest Scaffold manifest of the frontend package.
     * @param list<string> $names Layers the command line names, `none` among them.
     * @param string $message Error that ends the output.
     */
    #[DataProviderExternal(NewCommandProvider::class, 'declinedAndNamedGroups')]
    public function testGivenNoneWithALayerOfTheOnlyGroupStopsAfterTheInstallation(
        string $manifest,
        array $names,
        string $message,
    ): void {
        $runner = new RecordingRunner(effect: Vendor::effect(frontend: $manifest));

        [$exitCode, $display] = $this->execute(
            $runner,
            [
                'directory' => "{$this->workspace}/app",
                '--layer' => array_map(
                    static fn(string $name): string => "yii2-framework/starter-frontend:{$name}",
                    $names,
                ),
            ],
        );

        self::assertSame([1, 2], [$exitCode, count($runner->runs)], 'No layer should be added.');
        self::assertStringEndsWith("{$message}\n", $display, 'The contradiction should be named.');
    }

    /**
     * @param string|null $layers Content of `layers.json` of the base application, or `null` for a base application
     * that is not installed by the recorded Composer.
     * @param string $message Error that ends the output.
     */
    #[DataProviderExternal(NewCommandProvider::class, 'unlistedPackages')]
    public function testGivenPackageThatTheBaseApplicationDoesNotListStopsAfterItsInstallation(
        string|null $layers,
        string $message,
    ): void {
        $runner = new RecordingRunner(effect: $layers === null ? null : Vendor::effect(layers: $layers));

        [$exitCode, $display] = $this->execute(
            $runner,
            [
                'directory' => "{$this->workspace}/app",
                '--layer' => [
                    'yii2-framework/starter-frontend:bootstrap',
                    'acme/theme:dark',
                ],
            ],
        );

        self::assertSame(
            [
                1,
                1,
            ],
            [
                $exitCode,
                count($runner->runs),
            ],
            'Nothing should run after the base application is installed.',
        );
        self::assertStringEndsWith(
            "{$message}\n",
            $display,
            'The packages the base application lists should be named.',
        );
    }

    /**
     * @param string $manifest Scaffold manifest of the frontend package.
     * @param string $message Error that ends the output.
     */
    #[DataProviderExternal(NewCommandProvider::class, 'twoLayersOfAGroup')]
    public function testGivenTwoLayersOfAGroupThatTakesOneStopAfterTheInstallation(string $manifest, string $message): void
    {
        $runner = new RecordingRunner(effect: Vendor::effect(frontend: $manifest));

        [$exitCode, $display] = $this->execute(
            $runner,
            [
                'directory' => "{$this->workspace}/app",
                '--layer' => [
                    'yii2-framework/starter-frontend:plain',
                    'yii2-framework/starter-frontend:bootstrap',
                ],
            ],
        );

        self::assertSame(
            [
                1,
                2,
            ],
            [
                $exitCode,
                count($runner->runs),
            ],
            'Nothing should run after the package is installed.',
        );
        self::assertStringEndsWith("{$message}\n", $display, 'The group that takes one layer should be named.');
    }

    public function testInteractiveRunAsksForADirectoryThatIsGivenBlank(): void
    {
        $target = "{$this->workspace}/app";

        [$exitCode, $display] = $this->execute(
            new RecordingRunner(),
            [
                'directory' => ' ',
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
                substr_count($display, 'Project directory'),
            ],
            'A blank directory should be asked for, and the answer used.',
        );
    }

    #[RequiresOperatingSystem('Linux|Darwin')]
    public function testInteractiveRunAsksForTheDirectoryAndTheNameThatAreMissing(): void
    {
        $target = "{$this->workspace}/My Shop";

        [$exitCode, $display] = $this->execute(
            new RecordingRunner(),
            ['--no-install' => true],
            answers: [
                '',
                '  ',
                $target,
                'acme/shop',
            ],
        );

        self::assertSame(
            [
                0,
                RootManifest::encode('acme/shop'),
            ],
            [
                $exitCode,
                file_get_contents("{$target}/composer.json"),
            ],
            'The answers should give the directory and the package name of the project.',
        );
        self::assertSame(
            [
                3,
                2,
                1,
                0,
            ],
            [
                substr_count($display, 'Project directory'),
                substr_count($display, 'The directory must not be empty.'),
                substr_count($display, 'Composer package name'),
                substr_count($display, 'Frontend ['),
            ],
            'An empty directory should be asked again, the name once, and no layer without an installation.',
        );
    }

    public function testInteractiveRunAsksNothingAboutADeclinedPackage(): void
    {
        $runner = new RecordingRunner(effect: Vendor::effect());

        [$exitCode, $display] = $this->execute(
            $runner,
            [
                'directory' => "{$this->workspace}/app",
                '--layer' => [
                    'yii2-framework/starter-frontend:none',
                    'yii2-framework/starter-runtime:none',
                ],
                '--name' => 'acme/shop',
                '--no-serve' => true,
            ],
            answers: [],
        );

        self::assertSame(
            [0, [Catalogue::BASE_PACKAGE => Vendor::CONSTRAINT], false],
            [$exitCode, self::required("{$this->workspace}/app"), str_contains($display, 'Layers of')],
            'Both packages should leave the project without a question.',
        );
    }

    public function testInteractiveRunAsksNothingThatTheCommandLineGives(): void
    {
        $target = "{$this->workspace}/app";

        [$exitCode, $display] = $this->execute(
            new RecordingRunner(),
            [
                'directory' => $target,
                '--layer' => [
                    'yii2-framework/starter-frontend:bootstrap',
                    'yii2-framework/starter-runtime:nginx:alpine',
                    'yii2-framework/starter-runtime:yaml',
                ],
                '--name' => 'acme/shop',
                '--no-install' => true,
            ],
            answers: [],
        );

        self::assertSame(
            [
                0,
                "Created acme/shop in \"{$target}\".\n"
                . "Run \"composer require yii2-framework/starter\" in the project to install it.\n"
                . "Then add the layers and install what they need:\n"
                . "  composer require yii2-framework/starter-frontend yii2-framework/starter-runtime\n"
                . "  vendor/bin/scaffold add yii2-framework/starter-frontend --layer=bootstrap --yes\n"
                . "  vendor/bin/scaffold add yii2-framework/starter-runtime --layer=nginx:alpine --layer=yaml --yes\n"
                . "  composer update\n",
                RootManifest::encode('acme/shop'),
            ],
            [$exitCode, $display, file_get_contents("{$target}/composer.json")],
            'A complete command line should print no question, and the commands that add the given layers.',
        );
    }

    public function testInteractiveRunAsksOneQuestionPerGroupAndAddsTheLayersOfAPackageAtOnce(): void
    {
        $runner = new RecordingRunner(effect: Vendor::effect(runtime: Vendor::RUNTIME_GROUPS));

        [$exitCode, $display] = $this->execute(
            $runner,
            [
                'directory' => "{$this->workspace}/app",
                '--name' => 'acme/shop',
            ],
            null,
            new FakePlatform(['zip'], ['npm', 'docker']),
            ['', 'apache', 'soap,yaml', 'vscode'],
        );

        self::assertSame(
            [
                0,
                [
                    'php',
                    'vendor/bin/scaffold',
                    'add',
                    'yii2-framework/starter-runtime',
                    '--layer=apache',
                    '--layer=soap',
                    '--layer=yaml',
                    '--layer=vscode',
                    '--yes',
                ],
            ],
            [
                $exitCode,
                $runner->runs[3]['command'] ?? null,
            ],
            'The answers of every group should be added in one step.',
        );
        self::assertSame(
            [
                1,
                1,
                1,
            ],
            [
                substr_count(
                    $display,
                    " The server that runs the application. \"none\" adds none.\n Runtime [nginx with PHP-FPM.]",
                ),
                substr_count($display, 'PHP extensions to build into the image. Separate names with commas;'),
                substr_count(
                    $display,
                    " Layers of yii2-framework/starter-runtime. \"none\" adds none.\n IDE [Add none of these layers.]",
                ),
            ],
            'Each group should be asked by its name, with its summary or the package as the hint, and its recommended '
            . 'layers chosen.',
        );
    }

    public function testInteractiveRunAsksOneQuestionPerPackageOnceItIsInstalled(): void
    {
        $runner = new RecordingRunner(effect: Vendor::effect());
        $target = "{$this->workspace}/app";

        [$exitCode, $display] = $this->execute(
            $runner,
            [
                'directory' => $target,
                '--name' => 'acme/shop',
            ],
            null,
            new FakePlatform(['zip'], ['npm', 'docker']),
            ['', 'nginx'],
        );

        self::assertSame(
            [
                0,
                [
                    'yii2-framework/starter' => Vendor::CONSTRAINT,
                    'yii2-framework/starter-frontend' => Vendor::CONSTRAINT,
                    'yii2-framework/starter-runtime' => Vendor::CONSTRAINT,
                ],
                [
                    [
                        'composer',
                        'require',
                        'yii2-framework/starter',
                        '--no-interaction',
                    ],
                    [
                        'composer',
                        'require',
                        'yii2-framework/starter-frontend',
                        'yii2-framework/starter-runtime',
                        '--no-interaction',
                    ],
                    [
                        'php',
                        'vendor/bin/scaffold',
                        'add',
                        'yii2-framework/starter-frontend',
                        '--layer=bootstrap',
                        '--yes',
                    ],
                    [
                        'php',
                        'vendor/bin/scaffold',
                        'add',
                        'yii2-framework/starter-runtime',
                        '--layer=nginx',
                        '--yes',
                    ],
                    [
                        'composer',
                        'update',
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
                    self::START,
                    DockerCompose::LIST,
                ],
            ],
            [
                $exitCode,
                self::required($target),
                array_column($runner->runs, 'command'),
            ],
            'Both packages should stay required, each answer should be added before the update, and the containers start.',
        );
        self::assertSame(
            [
                1,
                1,
                1,
                true,
            ],
            [
                substr_count($display, 'Frontend [Bootstrap 6 views, styles and scripts.]'),
                substr_count($display, 'Runtime [Leave the package out of the project.]'),
                substr_count($display, '[nginx      ] nginx with PHP-FPM, run with Docker Compose.'),
                strpos($display, 'Layer packages installed') < strpos($display, 'Frontend ['),
            ],
            'The recommended layer should be offered chosen, "none" without one, and only after the installation.',
        );
    }

    public function testInteractiveRunDoesNotAskAGroupWhoseRequiredGroupHasNoLayer(): void
    {
        $target = "{$this->workspace}/app";

        [$exitCode, $display] = $this->execute(
            new RecordingRunner(effect: Vendor::effect(runtime: Vendor::RUNTIME_GROUPS)),
            [
                'directory' => $target,
                '--name' => 'acme/shop',
            ],
            answers: ['', 'none'],
        );

        self::assertSame(
            [
                0,
                [
                    'yii2-framework/starter' => Vendor::CONSTRAINT,
                    'yii2-framework/starter-frontend' => Vendor::CONSTRAINT,
                ],
                false,
                false,
            ],
            [
                $exitCode,
                self::required($target),
                str_contains($display, 'PHP extensions'),
                str_contains($display, 'IDE ['),
            ],
            'Without a runtime the groups that require one should not be asked, and the package should leave.',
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
            answers: [''],
        );

        self::assertSame(
            [
                0,
                RootManifest::encode('app/my-shop'),
            ],
            [
                $exitCode,
                file_get_contents("{$target}/composer.json"),
            ],
            'The name derived from the directory should be the default.',
        );
        self::assertStringContainsString(
            '[app/my-shop]',
            $display,
            'The suggested name should be shown.',
        );
        self::assertStringNotContainsString(
            'Project directory',
            $display,
            'A given directory must not be asked.',
        );
    }

    public function testInteractiveRunOffersNoneChosenWhenNoLayerIsRecommended(): void
    {
        $runner = new RecordingRunner(
            effect: Vendor::effect(
                frontend: <<<JSON
                {
                    "layers": {
                        "bootstrap": {
                            "summary": "Bootstrap 6 views, styles and scripts.",
                            "recommended": false
                        }
                    }
                }
                JSON,
            ),
        );
        $target = "{$this->workspace}/app";

        [$exitCode, $display] = $this->execute(
            $runner,
            [
                'directory' => $target,
                '--name' => 'acme/shop',
            ],
            answers: ['', ''],
        );

        self::assertSame(
            [
                0,
                ['yii2-framework/starter' => Vendor::CONSTRAINT],
                1,
            ],
            [
                $exitCode,
                self::required($target),
                substr_count($display, 'Frontend [Leave the package out of the project.]'),
            ],
            'A single layer that is not recommended should not be chosen for the person.',
        );
    }

    public function testInteractiveRunStartsTheContainersAndOpensTheAddressDockerPublished(): void
    {
        $list = implode(' ', DockerCompose::LIST);
        $printed = [$list => [self::fixture('ps-franken-php-worker.jsonl')]];
        $opened = new RecordingRunner(effect: Vendor::effect(), printed: $printed);
        $closed = new RecordingRunner(effect: Vendor::effect(), printed: $printed);

        [$exitCode, $display] = $this->executeStart($opened);
        [, $closedDisplay] = $this->executeStart(
            $closed,
            [
                'directory' => "{$this->workspace}/b",
                '--no-open' => true,
            ],
        );

        $target = "{$this->workspace}/app";

        self::assertSame(
            [
                0,
                [
                    [
                        'php',
                        'yii',
                        'migrate',
                        '--interactive=0',
                    ],
                    [
                        'docker',
                        'compose',
                        'up',
                        '--detach',
                        '--wait',
                        '--wait-timeout',
                        '120',
                    ],
                    [
                        'docker',
                        'compose',
                        'ps',
                        '--format',
                        'json',
                    ],
                    [
                        'sh',
                        '-c',
                        '(sleep 1; "$0" "$1") > /dev/null 2>&1 &',
                        'xdg-open',
                        'http://localhost:8080',
                    ],
                ],
                [
                    $target,
                    $target,
                ],
                DockerCompose::LIST,
            ],
            [
                $exitCode,
                array_slice(array_column($opened->runs, 'command'), 6),
                [$opened->runs[7]['directory'] ?? null, $opened->runs[8]['directory'] ?? null],
                $closed->runs[count($closed->runs) - 1]['command'] ?? null,
            ],
            'The containers should start in the project after the migrations, the address Docker published should be '
            . "opened, and '--no-open' should leave it closed.",
        );
        self::assertStringEndsWith(
            "  ✔ Database migrations applied\n"
            . "  Starting the application with Docker Compose\n"
            . "  ✔ Started with Docker Compose\n\n"
            . "  Ready in 0 s\n\n"
            . "    Open   http://localhost:8080\n"
            . "    Stop   docker compose down\n"
            . "    In     {$target}/\n",
            $display,
            'The address and the way to stop it should close the output.',
        );
        self::assertStringEndsWith(
            "    Open   http://localhost:8080\n    Stop   docker compose down\n    In     {$this->workspace}/b/\n",
            $closedDisplay,
            "'--no-open' should not change the closing lines.",
        );
    }

    public function testInteractiveRunStartsTheServerOfTheProjectWhenItEnds(): void
    {
        $given = ['--name' => 'acme/shop'];

        $served = new RecordingRunner([0, 0, 0, 9]);
        $withPhp = new RecordingRunner();
        $static = new RecordingRunner(effect: Vendor::effect(layers: '{"packages": []}'));

        [$exitCode, $display] = $this->execute(
            $served,
            [
                'directory' => "{$this->workspace}/a",
                ...$given,
            ],
            answers: [],
        );

        $this->execute(
            $withPhp,
            [
                'directory' => "{$this->workspace}/b",
                '--php' => '/opt/php',
                ...$given,
            ],
            new Launcher('/opt/yii-installer', ''),
            answers: [],
        );
        [, $staticDisplay] = $this->execute(
            $static,
            [
                'directory' => "{$this->workspace}/c",
                ...$given,
            ],
            new Launcher('/opt/yii-installer', ''),
            answers: [],
        );

        self::assertSame(
            [
                0,
                [
                    'php',
                    'yii',
                    'serve',
                ],
                "{$this->workspace}/a",
                [
                    '/opt/php',
                    'yii',
                    'serve',
                ],
                [
                    3,
                    [
                        '/opt/yii-installer',
                        '__php',
                        'yii',
                        'migrate',
                        '--interactive=0',
                    ],
                ],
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
            "  ✔ Database migrations applied\n\n"
            . "  Ready in 0 s\n\n"
            . "    Open   http://localhost:8080\n"
            . "    Stop   Ctrl+C\n"
            . "    In     {$this->workspace}/a/\n",
            $display,
            'The address and the way to stop the server should be printed before the server takes the terminal.',
        );
        self::assertStringEndsWith(
            "\n"
            . "    Start  php yii serve\n"
            . "    In     {$this->workspace}/c/\n"
            . "    Needs  PHP >=8.3, as yii2-framework/starter requires\n",
            $staticDisplay,
            'A static binary should start nothing and name the PHP the base application requires.',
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

        [$exitCode, $display] = $this->execute(
            $runner,
            [
                'directory' => $target,
                ...$input,
            ],
        );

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

        Prompt::fake([...mb_str_split($target), Key::ENTER, Key::ENTER]);

        $application = new Application(new RecordingRunner(), null, new FakePlatform(), true);
        $tester = new CommandTester($application->get('new'));

        $exitCode = $tester->execute(['--no-install' => true], ['interactive' => true, 'decorated' => true]);

        Mockery::close();

        self::assertSame(
            [0, RootManifest::encode('app/shop')],
            [$exitCode, file_get_contents("{$target}/composer.json")],
            'The keys should give the directory, and Enter the suggested name.',
        );
        self::assertStringContainsString(
            "  \e[34;1mYii 22.0\e[39;22m\n",
            $tester->getDisplay(),
            'A decorated run should open with the banner.',
        );
    }

    #[RequiresOperatingSystem('Linux|Darwin')]
    public function testKeyboardRunAsksAboutTheLayersWithTheArrowKeys(): void
    {
        $target = "{$this->workspace}/shop";

        $runner = new RecordingRunner(effect: Vendor::effect());

        Prompt::fake([...mb_str_split($target), Key::ENTER, Key::ENTER, Key::ENTER, Key::ENTER]);

        $application = new Application($runner, null, new FakePlatform(), true);
        $tester = new CommandTester($application->get('new'));

        $exitCode = $tester->execute(
            [],
            ['interactive' => true],
        );

        Mockery::close();

        self::assertSame(
            [
                0,
                [
                    'yii2-framework/starter' => Vendor::CONSTRAINT,
                    'yii2-framework/starter-frontend' => Vendor::CONSTRAINT,
                ],
                [
                    'php',
                    'vendor/bin/scaffold',
                    'add',
                    'yii2-framework/starter-frontend',
                    '--layer=bootstrap',
                    '--yes',
                ],
                [
                    'php',
                    'yii',
                    'serve',
                ],
            ],
            [
                $exitCode,
                self::required($target),
                $runner->runs[2]['command'] ?? null,
                $runner->runs[count($runner->runs) - 1]['command'] ?? null,
            ],
            'Enter should keep the recommended frontend layer and "none" for the runtime, which then leaves the project.',
        );

        Prompt::assertStrippedOutputContains(
            '┌ Runtime ─',
        );
        Prompt::assertStrippedOutputContains(
            'franken-php: FrankenPHP in classic mode, run with Docker Compose.',
        );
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
            "  ✔ Requirements checked\n",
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
            "  ✔ Application installed\n",
            $display,
            'A step that ends well should get its mark.',
        );
        self::assertStringContainsString(
            "  ✔ Permissions and cookie validation key set\n",
            $display,
            'So should the second step.',
        );
        self::assertStringContainsString(
            '  Ready in ',
            $display,
            'The run should end as usual.',
        );
    }

    public function testKeyboardRunKeepsWhatASuccessfulStepPrintedToItself(): void
    {
        [$exitCode, $display] = $this->executeWith(
            new NewCommand(new RecordingRunner([], ["hidden\n"]), null, null, true, clock: self::clock()),
            [
                'directory' => "{$this->workspace}/app",
                '--no-migrate' => true,
            ],
        );

        self::assertSame(
            [
                0,
                "  ✔ Application installed\n"
                . "  ✔ Permissions and cookie validation key set\n\n"
                . "  Ready in 0 s\n\n"
                . "    Start  php yii serve\n"
                . "    In     {$this->workspace}/app/\n",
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
            [
                'directory' => "{$this->workspace}/app",
                '--no-migrate' => true,
            ],
            [
                'interactive' => false,
                'capture_stderr_separately' => true,
                'decorated' => true,
            ],
        );

        $display = $tester->getDisplay(true);

        self::assertStringContainsString(
            "  \e[33m⠋\e[39m Installing the application with Composer \e[90mone\e[39m\n"
            . "\e[1A\e[0J  \e[32m✔\e[39m Application installed\n",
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
            . "\"composer require yii2-framework/starter --no-interaction\" failed with exit code 4.\n",
            $display,
            'The mark, everything the command printed, as it printed it, and the error should close the output.',
        );
        self::assertStringNotContainsString(
            '⠋',
            $display,
            'Output that is not a console should get no indicator.',
        );
        self::assertStringNotContainsString(
            'Requirements checked',
            $display,
            'No check, no mark for it.',
        );
    }

    /**
     * @param array<string, mixed> $input Command input that completes the default one.
     * @param string $start Command that starts the containers, its arguments joined with spaces.
     * @param list<string> $printed Lines Docker prints before it fails.
     */
    #[DataProviderExternal(NewCommandProvider::class, 'failedStartOutputs')]
    public function testKeyboardRunShowsWhatDockerPrintedWhenTheStartFails(
        array $input,
        string $start,
        array $printed,
    ): void {
        $runner = new RecordingRunner([0, 0, 0, 0, 0, 0, 0, 1], ["done\n"], Vendor::effect(), [$start => $printed]);

        [$exitCode, $display] = $this->executeStart($runner, $input, keyboard: true);

        self::assertSame(
            75,
            $exitCode,
            'The failed start should have an exit code of its own.',
        );
        self::assertStringEndsWith(
            "  ✔ Database migrations applied\n"
            . "  ✘ Starting the application with Docker Compose\n"
            . implode('', $printed)
            . "Docker Compose could not start it (exit code 1), but the project is installed.\n"
            . "Start it with \"docker compose up --detach\" once the cause is fixed.\n"
            . "\n  Ready in 0 s\n\n"
            . "    Start  docker compose up --detach\n"
            . "    In     {$this->workspace}/app/\n",
            $display,
            'The mark, everything Docker printed and the way to start it by hand should close the output.',
        );
    }

    public function testKeyboardRunWithVerbosityShowsEverythingAsAScriptSeesIt(): void
    {
        $runner = new RecordingRunner([], ["hidden\n"]);

        [$exitCode, $display] = $this->executeWith(
            new NewCommand($runner, null, null, true, clock: self::clock()),
            [
                'directory' => "{$this->workspace}/app",
                '--no-migrate' => true,
            ],
            ['verbosity' => OutputInterface::VERBOSITY_VERBOSE],
        );

        self::assertSame(
            [
                0,
                "  Installing the application with Composer\n"
                . "  ✔ Application installed\n"
                . "  Setting permissions and the cookie validation key\n"
                . "  ✔ Permissions and cookie validation key set\n\n"
                . "  Ready in 0 s\n\n"
                . "    Start  php yii serve\n"
                . "    In     {$this->workspace}/app/\n",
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
                        'require',
                        'yii2-framework/starter',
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
                        'require',
                        'yii2-framework/starter',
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
            "    Start  php yii serve\n    In     {$this->workspace}/app/\n",
            $display,
            "The start command should close the output and name 'php', not the command of the launcher.",
        );
    }

    public function testMissingRequirementStopsBeforeAnythingIsWritten(): void
    {
        $runner = new RecordingRunner();
        $platform = new FakePlatform([], ['npm']);

        $target = "{$this->workspace}/app";

        [$exitCode, $display] = $this->execute(
            $runner,
            ['directory' => $target],
            null,
            $platform,
        );

        self::assertSame(
            [
                1,
                "  ✘ archive extraction: Install the PHP extension \"zip\", or \"unzip\" or \"7z\" on the PATH.\n"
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

    public function testMissingToolIsReportedAndTheQuestionAskedAgainWithNoneOffered(): void
    {
        $runner = new RecordingRunner(effect: Vendor::effect());

        $target = "{$this->workspace}/app";

        [$exitCode, $display] = $this->execute(
            $runner,
            ['directory' => $target, '--name' => 'acme/shop'],
            null,
            new FakePlatform(['zip'], []),
            ['', '', 'nginx', 'none'],
        );

        self::assertSame(
            [
                0,
                ['yii2-framework/starter' => Vendor::CONSTRAINT],
                [
                    'composer',
                    'update',
                    '--no-interaction',
                ],
            ],
            [
                $exitCode,
                self::required($target),
                $runner->runs[2]['command'] ?? null,
            ],
            'No layer should be added, and both packages should leave the project.',
        );
        self::assertSame(
            [
                1,
                1,
                1,
                1,
                2,
            ],
            [
                substr_count($display, "  ✘ npm: The layer \"bootstrap\" needs \"npm\" on the PATH.\n"),
                substr_count($display, "  ✘ docker: The layer \"nginx\" needs \"docker\" on the PATH.\n"),
                substr_count($display, 'Frontend [Bootstrap 6 views, styles and scripts.]'),
                substr_count($display, 'Frontend [Leave the package out of the project.]'),
                substr_count($display, 'Runtime [Leave the package out of the project.]'),
            ],
            'Each missing tool should be named and its question asked again with "none" offered.',
        );
    }

    #[RequiresOperatingSystem('Linux|Darwin')]
    public function testNewDirectoriesAreCreatedGroupWritable(): void
    {
        $previous = umask(0);

        try {
            [$exitCode] = $this->execute(
                new RecordingRunner(),
                [
                    'directory' => "{$this->workspace}/nested/app",
                    '--no-install' => true,
                ],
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

    public function testNoInstallNamesNoPackageThatIsOnlyDeclined(): void
    {
        $input = ['directory' => "{$this->workspace}/app", '--name' => 'acme/site', '--no-install' => true];

        [, $declined] = $this->execute(
            new RecordingRunner(),
            [...$input, '--layer' => ['yii2-framework/starter-frontend:none']],
        );
        [, $mixed] = $this->execute(
            new RecordingRunner(),
            [
                ...$input,
                'directory' => "{$this->workspace}/mixed",
                '--layer' => [
                    'yii2-framework/starter-frontend:none',
                    'yii2-framework/starter-runtime:none',
                    'yii2-framework/starter-runtime:skills',
                ],
            ],
        );

        self::assertStringEndsWith(
            "Run \"composer require yii2-framework/starter\" in the project to install it.\n",
            $declined,
            'Nothing is left to add.',
        );
        self::assertStringEndsWith(
            "  composer require yii2-framework/starter-runtime\n"
            . "  vendor/bin/scaffold add yii2-framework/starter-runtime --layer=skills --yes\n"
            . "  composer update\n",
            $mixed,
            "The commands should name the layers without 'none'.",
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
                RootManifest::encode('acme/site'),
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
            "Created acme/site in \"{$this->workspace}/app\".\n"
            . "Run \"composer require yii2-framework/starter\" in the project to install it.\n",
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
                        'require',
                        'yii2-framework/starter',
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

    public function testNoneLeavesThePackageOutAndTheBuiltInServerServesTheProject(): void
    {
        $runner = new RecordingRunner(effect: Vendor::effect());
        $target = "{$this->workspace}/app";

        [$exitCode, $display] = $this->execute(
            $runner,
            [
                'directory' => $target,
                '--name' => 'acme/shop',
            ],
            answers: ['none', ''],
        );

        self::assertSame(
            [
                0,
                ['yii2-framework/starter' => Vendor::CONSTRAINT],
                [
                    [
                        'composer',
                        'require',
                        'yii2-framework/starter',
                        '--no-interaction',
                    ],
                    [
                        'composer',
                        'require',
                        'yii2-framework/starter-frontend',
                        'yii2-framework/starter-runtime',
                        '--no-interaction',
                    ],
                    [
                        'composer',
                        'update',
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
                    [
                        'php',
                        'yii',
                        'serve',
                    ],
                ],
            ],
            [
                $exitCode,
                self::required($target),
                array_column($runner->runs, 'command'),
            ],
            'The packages answered with "none" should leave the manifest, and the update should remove them.',
        );
        self::assertStringNotContainsString(
            'Layers added',
            $display,
            'No layer should be added.',
        );
    }

    public function testOptionsNameThePackagesOfLayersAndExplainTheLocalPackages(): void
    {
        $definition = (new NewCommand(new RecordingRunner()))->getDefinition();

        self::assertSame(
            [
                'Layer to add, as <package>:<name>; repeat it for another layer. The packages are the ones '
                . 'yii2-framework/starter lists in its layers.json. Without questions the recommended layers are added '
                . 'too; <package>:none declines those of a package.',
                'Directory of a local package, such as a checkout of a template, added to the project as a Composer '
                . 'path repository; repeat it for several.',
            ],
            [
                $definition->getOption('layer')->getDescription(),
                $definition->getOption('path-repository')->getDescription(),
            ],
            'The help should say where the packages of layers come from and what a local package becomes.',
        );
    }

    public function testOptionsThatSkipTheStartCoverBothWaysOfStarting(): void
    {
        $definition = (new NewCommand(new RecordingRunner()))->getDefinition();

        self::assertSame(
            [
                'Do not open the application in the browser when it starts.',
                'Do not start the application when the installation ends, neither with the PHP built-in server nor, '
                . 'with a runtime layer, with Docker Compose.',
            ],
            [
                $definition->getOption('no-open')->getDescription(),
                $definition->getOption('no-serve')->getDescription(),
            ],
            'The help should name the built-in server and Docker Compose.',
        );
    }

    public function testPathRepositoriesAreTakenFromTheWorkingDirectory(): void
    {
        $previous = (string) getcwd();

        chdir($this->workspace);

        try {
            [$exitCode] = $this->execute(
                new RecordingRunner(),
                [
                    'directory' => 'app',
                    '--no-install' => true,
                    '--path-repository' => [
                        '/srv/starter',
                        'checkouts/starter-runtime',
                        'C:\starter',
                        '\\\\server\starter',
                    ],
                ],
            );

            $directory = (string) getcwd();
        } finally {
            chdir($previous);
        }

        self::assertSame(
            [
                0,
                RootManifest::encode(
                    'app/app',
                    [
                        '/srv/starter',
                        "{$directory}/checkouts/starter-runtime",
                        'C:\starter',
                        '\\\\server\starter',
                    ],
                ),
            ],
            [
                $exitCode,
                file_get_contents("{$this->workspace}/app/composer.json"),
            ],
            'Absolute paths should stay as given, and a relative one should start at the working directory.',
        );
    }

    /**
     * @param array<string, mixed> $input Command input that completes the default one.
     * @param list<string> $commands Commands of the script a layer contributes.
     */
    #[DataProviderExternal(NewCommandProvider::class, 'skippedPostMigrateScripts')]
    public function testPostMigrateScriptIsNotRunWithoutCommandsOrMigrations(array $input, array $commands): void
    {
        $runner = new RecordingRunner(effect: Vendor::scriptEffect($commands));

        [$exitCode, $display] = $this->execute(
            $runner,
            [
                'directory' => "{$this->workspace}/app",
                '--layer' => ['yii2-framework/starter-frontend:bootstrap'],
                ...$input,
            ],
        );

        self::assertSame(
            0,
            $exitCode,
            'The project should be created.',
        );
        self::assertNotContains(
            ['composer', 'run-script', '--no-interaction', 'post-migrate-cmd'],
            array_column($runner->runs, 'command'),
            'Composer should not be asked for the script.',
        );
        self::assertStringNotContainsStringIgnoringCase(
            'post-migrat',
            $display,
            'The output should not mention the script.',
        );
    }

    /**
     * @param bool $keyboard Whether each step is one line.
     * @param int $code Exit code of the script.
     * @param non-empty-string $display End of the expected output, with `{directory}` for the project.
     */
    #[DataProviderExternal(NewCommandProvider::class, 'postMigrateScripts')]
    public function testPostMigrateScriptRunsAfterTheMigrationsWithItsOutputShown(
        bool $keyboard,
        int $code,
        string $display,
    ): void {
        $runner = new RecordingRunner(
            [0, 0, 0, 0, 0, 0, $code],
            ["printed\n"],
            Vendor::scriptEffect(['@php yii seed']),
        );

        [$exitCode, $printed] = $this->executeWith(
            new NewCommand($runner, null, null, $keyboard, clock: self::clock()),
            [
                'directory' => "{$this->workspace}/app",
                '--layer' => ['yii2-framework/starter-frontend:bootstrap'],
            ],
        );

        self::assertSame(
            [
                $code,
                [
                    [
                        'command' => ['php', 'yii', 'migrate', '--interactive=0'],
                        'directory' => "{$this->workspace}/app",
                    ],
                    [
                        'command' => ['composer', 'run-script', '--no-interaction', 'post-migrate-cmd'],
                        'directory' => "{$this->workspace}/app",
                    ],
                ],
            ],
            [
                $exitCode,
                array_slice($runner->runs, 5),
            ],
            'The script should run last, in the project, and its exit code should be the one of the run.',
        );
        self::assertStringEndsWith(
            $display,
            str_replace("{$this->workspace}/app", '{directory}', $printed),
            'What the script prints should be a block under its title.',
        );
    }

    /**
     * @param list<string> $printed Lines Composer prints before it fails.
     * @param string $advice Lines that follow the failed command.
     */
    #[DataProviderExternal(NewCommandProvider::class, 'refusedPlatforms')]
    public function testQuietRunNamesThePlatformRequirementsComposerRefused(array $printed, string $advice): void
    {
        [$exitCode, $display] = $this->executeWith(
            new NewCommand(new RecordingRunner([2], $printed), null, null, true),
            ['directory' => "{$this->workspace}/app"],
        );

        self::assertSame(
            2,
            $exitCode,
            'The exit code of Composer should be the one of the run.',
        );
        self::assertStringEndsWith(
            "\"composer require yii2-framework/starter --no-interaction\" failed with exit code 2.\n{$advice}",
            $display,
            'The advice should follow the failed command and name the option of the installer.',
        );
    }

    /**
     * @param string $frontend Scaffold manifest of the frontend package.
     * @param string $runtime Scaffold manifest of the runtime package.
     * @param list<string> $layers Values of `--layer`, without the vendor of the package.
     * @param array<string, list<string>> $added Names of the layers added, keyed by package.
     */
    #[DataProviderExternal(NewCommandProvider::class, 'recommendedLayers')]
    public function testRecommendedLayersAreAddedWithoutQuestionsUnlessDeclined(
        string $frontend,
        string $runtime,
        array $layers,
        array $added,
    ): void {
        $runner = new RecordingRunner(effect: Vendor::effect(frontend: $frontend, runtime: $runtime));

        [$exitCode] = $this->execute(
            $runner,
            [
                'directory' => "{$this->workspace}/app",
                '--layer' => array_map(static fn(string $layer): string => "yii2-framework/{$layer}", $layers),
            ],
        );

        $commands = [];
        $required = [Catalogue::BASE_PACKAGE => Vendor::CONSTRAINT];

        foreach ($added as $package => $names) {
            $commands[] = [
                'php',
                'vendor/bin/scaffold',
                'add',
                $package,
                ...array_map(static fn(string $name): string => "--layer={$name}", $names),
                '--yes',
            ];
            $required[$package] = Vendor::CONSTRAINT;
        }

        self::assertSame(
            [0, $commands, $required],
            [
                $exitCode,
                array_values(
                    array_filter(
                        array_column($runner->runs, 'command'),
                        static fn(array $command): bool => in_array('add', $command, true),
                    ),
                ),
                self::required("{$this->workspace}/app"),
            ],
            'Only the expected layers and their packages should be in the project.',
        );
    }

    public function testRecommendedLayerWhoseToolIsMissingStopsAndTellsHowToDeclineIt(): void
    {
        $message = "This machine cannot add the layer \"nginx\" of \"yii2-framework/starter-runtime\".\n";

        [$exitCode, $display] = $this->execute(
            new RecordingRunner(effect: Vendor::effect(runtime: Vendor::RUNTIME_GROUPS)),
            ['directory' => "{$this->workspace}/a"],
            null,
            new FakePlatform(),
        );
        [$namedCode, $named] = $this->execute(
            new RecordingRunner(effect: Vendor::effect(runtime: Vendor::RUNTIME_GROUPS)),
            ['directory' => "{$this->workspace}/b", '--layer' => ['yii2-framework/starter-runtime:soap']],
            null,
            new FakePlatform(),
        );

        self::assertSame([1, 1], [$exitCode, $namedCode], 'A missing tool should stop the run.');
        self::assertStringEndsWith(
            "{$message}It is recommended, so it is added by default; "
            . "\"--layer=yii2-framework/starter-runtime:none\" declines it.\n",
            $display,
            'The way to decline a layer nobody named should follow the error.',
        );
        self::assertStringEndsWith($message, $named, 'The advice would contradict a named layer.');
    }

    public function testRequirementsAreNotCheckedWhenToldSoOrWhenNothingIsInstalled(): void
    {
        $platform = new FakePlatform([], [], false);

        [$skipped] = $this->execute(
            new RecordingRunner(),
            [
                'directory' => "{$this->workspace}/skipped",
                '--no-check' => true,
            ],
            null,
            $platform,
        );
        [$written] = $this->execute(
            new RecordingRunner(),
            [
                'directory' => "{$this->workspace}/written",
                '--no-install' => true,
            ],
            null,
            $platform,
        );

        self::assertSame(
            [0, 0, []],
            [
                $skipped,
                $written,
                $platform->directories,
            ],
            "Neither '--no-check' nor '--no-install' should ask the platform anything.",
        );
    }

    public function testRequirementsLeaveOutTheArchiveToolsOfAnotherComposer(): void
    {
        [$external] = $this->execute(
            new RecordingRunner(),
            [
                'directory' => "{$this->workspace}/external",
                '--composer' => '/opt/composer',
            ],
            null,
            new FakePlatform([], []),
        );
        [$bundled] = $this->execute(
            new RecordingRunner(),
            ['directory' => "{$this->workspace}/bundled"],
            null,
            new FakePlatform([], []),
        );

        self::assertSame(
            [
                0,
                1,
            ],
            [
                $external,
                $bundled,
            ],
            'Only the bundled Composer should need a way to unpack archives from this PHP.',
        );
    }

    /**
     * @param list<int> $exitCodes Exit codes of the steps, the last one failed.
     * @param string $command Command of the failed step.
     * @param bool $advised Whether the failed step resolves requirements, and so gets the advice.
     */
    #[DataProviderExternal(NewCommandProvider::class, 'unresolvedSteps')]
    public function testResolutionFailureOfAComposerStepIsFollowedByAdvice(
        array $exitCodes,
        string $command,
        bool $advised,
    ): void {
        [$exitCode, $display] = $this->execute(
            new RecordingRunner($exitCodes, [], Vendor::effect()),
            [
                'directory' => "{$this->workspace}/app",
                '--layer' => ['yii2-framework/starter-frontend:bootstrap'],
            ],
        );

        self::assertSame(
            2,
            $exitCode,
            'The exit code of the failed step should be the one of the run.',
        );
        self::assertStringEndsWith(
            "\"{$command}\" failed with exit code 2.\n"
            . ($advised
                ? 'If Composer names a PHP version or an extension this PHP lacks, install it, or, if the application '
                    . "runs elsewhere,\nsuch as in Docker, run the installer again in an empty directory with "
                    . "--ignore-platform-req=<requirement>.\n"
                : ''),
            $display,
            'Only a step in which Composer resolves requirements should be followed by the general advice.',
        );
    }

    #[RequiresOperatingSystem('Linux|Darwin')]
    public function testRewrittenManifestThatCannotBeWrittenIsReported(): void
    {
        $install = Vendor::effect();

        $runner = new RecordingRunner(
            effect: static function (array $command, string $directory) use ($install): void {
                $install($command, $directory);

                // once the packages of layers are required, the manifest can no longer be changed.
                if (in_array('yii2-framework/starter-runtime', $command, true)) {
                    chmod("{$directory}/composer.json", 0o444);
                }
            },
        );
        $target = "{$this->workspace}/app";

        [$exitCode, $display] = $this->execute(
            $runner,
            [
                'directory' => $target,
                '--name' => 'acme/shop',
            ],
            answers: ['none', 'none'],
        );

        chmod("{$target}/composer.json", 0o644);

        self::assertSame(
            [
                1,
                2,
                [
                    'yii2-framework/starter' => Vendor::CONSTRAINT,
                    'yii2-framework/starter-frontend' => Vendor::CONSTRAINT,
                    'yii2-framework/starter-runtime' => Vendor::CONSTRAINT,
                ],
            ],
            [
                $exitCode,
                count($runner->runs),
                self::required($target),
            ],
            'The run should stop with the manifest it could not change.',
        );
        self::assertStringEndsWith(
            "Could not write the project files in \"{$target}\".\n",
            $display,
            'The failed write should be reported.',
        );
    }

    public function testScriptRequiresThePackagesInTheOrderOfTheLayersFile(): void
    {
        $runner = new RecordingRunner(effect: Vendor::effect());

        [$exitCode] = $this->execute(
            $runner,
            [
                'directory' => "{$this->workspace}/app",
                '--layer' => [
                    'yii2-framework/starter-runtime:nginx',
                    'yii2-framework/starter-frontend:bootstrap',
                ],
            ],
        );

        self::assertSame(
            [
                0,
                [
                    'composer',
                    'require',
                    'yii2-framework/starter-frontend',
                    'yii2-framework/starter-runtime',
                    '--no-interaction',
                ],
                [
                    'php',
                    'vendor/bin/scaffold',
                    'add',
                    'yii2-framework/starter-frontend',
                    '--layer=bootstrap',
                    '--yes',
                ],
                [
                    'php',
                    'vendor/bin/scaffold',
                    'add',
                    'yii2-framework/starter-runtime',
                    '--layer=nginx',
                    '--yes',
                ],
            ],
            [
                $exitCode,
                $runner->runs[1]['command'] ?? null,
                $runner->runs[2]['command'] ?? null,
                $runner->runs[3]['command'] ?? null,
            ],
            'The packages and their layers should follow the order of the base application, not of the options.',
        );
    }

    public function testServerIsNotStartedWhenToldSoOrWhenTheMigrationsAreSkipped(): void
    {
        $given = ['--name' => 'acme/shop'];

        $noServe = new RecordingRunner();
        $noMigrate = new RecordingRunner();

        [, $display] = $this->execute(
            $noServe,
            [
                'directory' => "{$this->workspace}/a",
                '--no-serve' => true,
                ...$given,
            ],
            answers: [],
        );
        $this->execute(
            $noMigrate,
            [
                'directory' => "{$this->workspace}/b",
                '--no-migrate' => true,
                ...$given,
            ],
            answers: [],
        );

        self::assertSame(
            [
                3,
                2,
            ],
            [
                count($noServe->runs),
                count($noMigrate->runs),
            ],
            "Neither '--no-serve' nor '--no-migrate' should start the server.",
        );
        self::assertStringEndsWith(
            "    Start  php yii serve\n    In     {$this->workspace}/a/\n",
            $display,
            'The way to start it should still be printed.',
        );
    }

    /**
     * @param string $printed What `docker compose ps --format json` printed.
     */
    #[DataProviderExternal(NewCommandProvider::class, 'unknownAddresses')]
    public function testStartedContainersWithoutOneAddressAreNotOpened(string $printed): void
    {
        $runner = new RecordingRunner(
            effect: Vendor::effect(),
            printed: [implode(' ', DockerCompose::LIST) => [$printed]],
        );

        [$exitCode, $display] = $this->executeStart($runner);

        self::assertSame(
            [
                0,
                DockerCompose::LIST,
            ],
            [
                $exitCode,
                $runner->runs[count($runner->runs) - 1]['command'] ?? null,
            ],
            'No browser should be opened after the containers are listed.',
        );
        self::assertStringEndsWith(
            "  ✔ Started with Docker Compose\n\n"
            . "  Ready in 0 s\n\n"
            . "    Ports  docker compose ps\n"
            . "    Stop   docker compose down\n"
            . "    In     {$this->workspace}/app/\n",
            $display,
            'The closing lines should say where to find the address.',
        );
    }

    /**
     * @param string $seconds Value of the option.
     */
    #[DataProviderExternal(NewCommandProvider::class, 'startTimeouts')]
    public function testStartTimeoutIsPassedToDockerComposeAsGiven(string $seconds): void
    {
        $runner = new RecordingRunner(effect: Vendor::effect());

        [$exitCode] = $this->executeStart(
            $runner,
            ['--start-timeout' => $seconds],
        );

        self::assertSame(
            [
                0,
                [
                    'docker',
                    'compose',
                    'up',
                    '--detach',
                    '--wait',
                    '--wait-timeout',
                    $seconds,
                ],
            ],
            [
                $exitCode,
                $runner->runs[7]['command'] ?? null,
            ],
            "The seconds should follow '--wait-timeout' unchanged.",
        );
    }

    public function testStartTimeoutOptionExplainsTheWaitAndDefaultsToTwoMinutes(): void
    {
        $application = new Application(new RecordingRunner());
        $help = new CommandTester($application->get('help'));

        $help->execute(['command_name' => 'new']);

        $option = $application
            ->get('new')
            ->getDefinition()
            ->getOption('start-timeout');

        self::assertSame(
            [
                'Seconds Docker Compose waits for the containers of a runtime layer to run, or to be healthy where '
                . 'they declare a health check, before the start fails; the build is not counted.',
                '120',
            ],
            [
                $option->getDescription(),
                $option->getDefault(),
            ],
            'The option should say what it bounds and default to two minutes.',
        );
        self::assertMatchesRegularExpression(
            '~\n {6}--start-timeout=START-TIMEOUT +Seconds Docker Compose waits [^\n]+ \[default: "120"]\n~',
            $help->getDisplay(true),
            'The help should list the option with its default.',
        );
    }

    public function testUnreadableLayersFileStopsAfterTheBaseApplicationIsInstalled(): void
    {
        $runner = new RecordingRunner(effect: Vendor::effect(layers: '{"packages": '));
        $target = "{$this->workspace}/app";

        [$exitCode, $display] = $this->execute(
            $runner,
            ['directory' => $target],
        );

        self::assertSame(
            [
                1,
                1,
            ],
            [
                $exitCode,
                count($runner->runs),
            ],
            'Nothing should run after the base application is installed.',
        );
        self::assertStringContainsString(
            "\"{$target}/vendor/yii2-framework/starter/layers.json\" is not valid JSON",
            $display,
            'The file that cannot be read should be named.',
        );
    }

    public function testUnreadableManifestStopsAfterTheInstallation(): void
    {
        $runner = new RecordingRunner(effect: Vendor::effect(frontend: '{"layers": '));
        $target = "{$this->workspace}/app";

        [$exitCode, $display] = $this->execute(
            $runner,
            [
                'directory' => $target,
                '--layer' => ['yii2-framework/starter-frontend:bootstrap'],
            ],
        );

        self::assertSame(
            [
                1,
                2,
            ],
            [
                $exitCode,
                count($runner->runs),
            ],
            'Nothing should run after the package is installed.',
        );
        self::assertStringContainsString(
            "\"{$target}/vendor/yii2-framework/starter-frontend/scaffold.json\" is not valid JSON",
            $display,
            'The file that cannot be read should be named.',
        );
    }

    public function testUnreadableProjectManifestStopsAfterTheMigrations(): void
    {
        $runner = new RecordingRunner(
            effect: static function (array $command, string $directory): void {
                if (in_array('migrate', $command, true)) {
                    file_put_contents("{$directory}/composer.json", '{');
                }
            },
        );

        [$exitCode, $display] = $this->execute($runner, ['directory' => "{$this->workspace}/app"]);

        self::assertSame(
            1,
            $exitCode,
            'Whether there is a script to run cannot be known.',
        );
        self::assertStringContainsString(
            "  ✔ Database migrations applied\n"
            . "\"{$this->workspace}/app/composer.json\" is not valid JSON: ",
            $display,
            'The file should be named.',
        );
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
     * Returns a clock that gives the times in order, then the last one again.
     *
     * @param float ...$times Times in seconds; none for a clock that stays at `0`.
     *
     * @return Closure(): float
     */
    private static function clock(float ...$times): Closure
    {
        return static function () use (&$times): float {
            return count($times) > 1 ? array_shift($times) : $times[0] ?? 0.0;
        };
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

        $tester = new CommandTester(new NewCommand($runner, $launcher, $checker, clock: self::clock()));

        $tester->setInputs($answers ?? []);

        return [
            $tester->execute(
                $input,
                ['interactive' => $answers !== null],
            ),
            $tester->getDisplay(true),
        ];
    }

    /**
     * Runs the command for a project with the Bootstrap layer and a runtime layer, both given, on Linux with a
     * graphical session, so nothing is asked, and returns its exit code and output.
     *
     * @param array<string, mixed> $input Command input that replaces or completes the default one.
     * @param bool $interactive Whether the run is interactive.
     * @param bool $keyboard Whether each step is one line.
     *
     * @return array{int, string}
     */
    private function executeStart(
        RecordingRunner $runner,
        array $input = [],
        bool $interactive = true,
        bool $keyboard = false,
        Launcher|null $launcher = null,
    ): array {
        $tester = new CommandTester(
            new NewCommand($runner, $launcher, null, $keyboard, ['DISPLAY' => ':0'], 'Linux', self::clock()),
        );

        $exitCode = $tester->execute(
            [
                'directory' => "{$this->workspace}/app",
                '--name' => 'acme/shop',
                '--layer' => [
                    'yii2-framework/starter-frontend:bootstrap',
                    'yii2-framework/starter-runtime:franken-php',
                ],
                ...$input,
            ],
            ['interactive' => $interactive],
        );

        return [$exitCode, $tester->getDisplay(true)];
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

        return [
            $tester->execute(
                $input,
                ['interactive' => false, ...$options],
            ),
            $tester->getDisplay(true),
        ];
    }

    /**
     * Returns a recorded output of `docker compose ps --format json`.
     *
     * @param string $name File name under `tests/Fixture/docker-compose`.
     */
    private static function fixture(string $name): string
    {
        return (string) file_get_contents(dirname(__DIR__) . "/Fixture/docker-compose/{$name}");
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

    /**
     * Returns the `require` section of the `composer.json` of a project.
     */
    private static function required(string $project): mixed
    {
        $manifest = json_decode(
            (string) file_get_contents("{$project}/composer.json"),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        return is_array($manifest)
            ? $manifest['require'] ?? null
            : null;
    }
}
