<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Console;

use PHPUnit\Framework\Attributes\{CoversClass, DataProvider, RequiresOperatingSystem};
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use yii2\framework\installer\Console\{Application, NewCommand};
use yii2\framework\installer\Project\{Catalogue, RootManifest};
use yii2\framework\installer\tests\Support\RecordingRunner;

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
use function mkdir;
use function random_bytes;
use function rmdir;
use function scandir;
use function sys_get_temp_dir;
use function umask;
use function unlink;

/**
 * Unit tests for {@see NewCommand} and {@see Application}: the files a new project gets and the commands that
 * install it, with the external commands recorded instead of run.
 */
#[CoversClass(Application::class)]
#[CoversClass(NewCommand::class)]
final class NewCommandTest extends TestCase
{
    /**
     * Temporary directory of the test.
     */
    private string $workspace = '';

    /**
     * @return iterable<string, array{array<string, mixed>, bool, string}>
     */
    public static function rejectedInputs(): iterable
    {
        yield 'directory that is not empty' => [[], true, 'exists and is not empty.'];
        yield 'unknown layer' => [['--layer' => ['tailwind']], false, 'Unknown layer "tailwind". Available layers: bootstrap.'];
        yield 'package name without vendor' => [['--name' => 'site'], false, '"site" is not a valid Composer package name; use "vendor/name".'];
        yield 'package name with uppercase' => [['--name' => 'Acme/Site'], false, '"Acme/Site" is not a valid Composer package name'];
        yield 'package name with a leading invalid character' => [['--name' => '!acme/site'], false, '"!acme/site" is not a valid Composer package name'];
        yield 'package name with a trailing invalid character' => [['--name' => 'acme/site!'], false, '"acme/site!" is not a valid Composer package name'];
    }

    public function testApplicationRegistersTheCommandAndReportsItsVersion(): void
    {
        $application = new Application(new RecordingRunner());

        self::assertSame(
            ['Yii Installer', Application::VERSION, true],
            [$application->getName(), $application->getVersion(), $application->has('new')],
            "The application should be named, versioned and offer the 'new' command.",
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
                        'command' => ['/opt/composer', 'run-script', '--no-interaction', 'post-create-project-cmd'],
                        'directory' => $target,
                    ],
                    ['command' => ['/opt/php', 'yii', 'migrate', '--interactive=0'], 'directory' => $target],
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
            . "  /opt/php -S localhost:8080 -t public public/router.php\n",
            $display,
            'The output should name every step and how to start the application.',
        );
    }

    public function testDirectoryThatCannotBeCreatedIsReported(): void
    {
        file_put_contents("{$this->workspace}/file", 'x');

        [$exitCode, $display] = $this->execute(new RecordingRunner(), ['directory' => "{$this->workspace}/file/app"]);

        self::assertSame(
            [1, "Could not write the project files in \"{$this->workspace}/file/app\".\n"],
            [$exitCode, $display],
            'A directory that cannot be created should be reported.',
        );
    }

    public function testEmptyExistingDirectoryIsUsedAndABlankDirectoryIsRejected(): void
    {
        $runner = new RecordingRunner();
        $target = "{$this->workspace}/---";
        $previous = (string) getcwd();

        mkdir($target);

        [$exitCode] = $this->execute($runner, ['directory' => $target, '--no-install' => true]);

        // a relative directory resolves against the working directory, which must not be the repository.
        chdir($this->workspace);

        try {
            [$blankCode, $blankDisplay] = $this->execute($runner, ['directory' => ' ']);
        } finally {
            chdir($previous);
        }

        self::assertSame(
            [0, RootManifest::encode('app/app', []), 1, "The directory must not be empty.\n"],
            [$exitCode, file_get_contents("{$target}/composer.json"), $blankCode, $blankDisplay],
            'An empty directory should be used, with a fallback name; a blank one should be rejected.',
        );
    }

    public function testFailingStepStopsTheInstallationWithItsExitCode(): void
    {
        $runner = new RecordingRunner([0, 3]);

        [$exitCode, $display] = $this->execute($runner, ['directory' => "{$this->workspace}/app"]);

        self::assertSame(
            [3, 2],
            [$exitCode, count($runner->runs)],
            'The second step should stop the installation and no later step may run.',
        );
        self::assertStringContainsString(
            '"composer run-script --no-interaction post-create-project-cmd" failed with exit code 3.',
            $display,
            'The failed command and its exit code should be named.',
        );
        self::assertStringNotContainsString('The application is ready.', $display, 'Success must not be claimed.');
    }

    /**
     * @param array<string, mixed> $input Command input without the directory.
     */
    #[DataProvider('rejectedInputs')]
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
            [1, [], false],
            [$exitCode, $runner->runs, is_file("{$target}/composer.json")],
            'The command should fail without writing the manifest or running a command.',
        );
        self::assertStringContainsString($message, $display, 'The reason should be shown.');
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
            [0, 0o775, 0o775],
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
            ['directory' => "{$this->workspace}/app", '--name' => 'acme/site', '--no-install' => true],
        );

        self::assertSame(
            [0, [], RootManifest::encode('acme/site', []), true],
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

        [$exitCode] = $this->execute($runner, ['directory' => "{$this->workspace}/app", '--no-migrate' => true]);

        self::assertSame(
            [0, [['composer', 'install', '--no-interaction'], ['composer', 'run-script', '--no-interaction', 'post-create-project-cmd']]],
            [$exitCode, array_column($runner->runs, 'command')],
            'Only the two Composer steps should run, with the default executable.',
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
     * Runs the command and returns its exit code and output.
     *
     * @param array<string, mixed> $input Command input.
     *
     * @return array{int, string}
     */
    private function execute(RecordingRunner $runner, array $input): array
    {
        $tester = new CommandTester(new NewCommand($runner));

        return [$tester->execute($input), $tester->getDisplay(true)];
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
