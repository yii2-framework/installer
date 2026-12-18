<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Entry;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use yii2\framework\installer\Console\Application;
use yii2\framework\installer\Process\Launcher;
use yii2\framework\installer\Project\RootManifest;

use function array_map;
use function basename;
use function bin2hex;
use function dirname;
use function escapeshellarg;
use function exec;
use function file_get_contents;
use function file_put_contents;
use function implode;
use function random_bytes;
use function realpath;
use function rmdir;
use function sys_get_temp_dir;
use function unlink;

use const PHP_BINARY;

/**
 * Functional tests for the entry script `bin/yii-installer` in its three modes: the console application, the
 * bundled Composer and the PHP interpreter.
 */
#[CoversNothing]
final class EntryScriptTest extends TestCase
{
    /**
     * Script the interpreter mode runs.
     */
    private string $script = '';

    public function testComposerModeRunsTheBundledComposer(): void
    {
        [$exitCode, $output] = $this->command(
            [
                ...$this->launcher()->composer(),
                '--version',
                '--no-ansi',
            ],
        );

        self::assertSame(
            0,
            $exitCode,
            'The bundled Composer should end without an error.',
        );
        self::assertStringStartsWith(
            'Composer version 2.',
            $output[0] ?? '',
            'Composer should answer, not the installer.',
        );
    }

    public function testConsoleModeRunsTheInstaller(): void
    {
        [$exitCode, $output] = $this->command(
            [
                PHP_BINARY,
                self::entry(),
                '--version',
                '--no-ansi',
            ],
        );

        self::assertSame(
            [0, ['Yii Installer ' . Application::VERSION]],
            [$exitCode, $output],
            'Without a mode the installer should answer.',
        );
    }

    public function testInputThatIsNotATerminalIsNeverReadAsAnswers(): void
    {
        $target = "{$this->script}.project";

        $command = implode(
            ' ',
            array_map(escapeshellarg(...), [PHP_BINARY, self::entry(), 'new', $target, '--no-install', '--no-ansi']),
        );

        // the pipe makes the standard input something else than a terminal, whatever runs the tests.
        exec("echo yes | {$command} 2>&1", $output, $exitCode);

        $manifest = (string) file_get_contents("{$target}/composer.json");

        unlink("{$target}/composer.json");
        unlink("{$target}/.gitignore");
        rmdir($target);

        self::assertSame(
            [0, RootManifest::encode('app/' . basename($target, '.php.project') . '-php-project')],
            [$exitCode, $manifest],
            'Piped input should not give a name or require a package of layers: the project gets the defaults.',
        );
        self::assertStringNotContainsString(
            'Composer package name of the project',
            implode("\n", $output),
            'No question should be printed.',
        );
    }

    public function testInterpreterModeAppliesTheSettingsComposerPassesBeforeTheScript(): void
    {
        file_put_contents(
            $this->script,
            "<?php\n"
            . 'echo ini_get("memory_limit"), "|", $argv[0] === __FILE__ ? "self" : "other", "|";'
            . 'echo implode("|", array_slice($argv, 1));'
            . 'exit(3);',
        );

        [$exitCode, $output] = $this->command(
            [
                PHP_BINARY,
                self::entry(),
                '-d',
                'allow_url_fopen=1',
                '-d',
                'memory_limit=77M',
                $this->script,
                '-d',
                'yaml',
            ],
        );

        self::assertSame(
            [3, ['77M|self|-d|yaml']],
            [$exitCode, $output],
            'A leading "-d" should run the script with the settings, and leave the arguments after it to the script.',
        );
    }

    public function testInterpreterModeReportsAScriptThatDoesNotExist(): void
    {
        [$exitCode, $output] = $this->command(
            [
                PHP_BINARY,
                self::entry(),
                Launcher::PHP,
                "{$this->script}.missing",
            ],
        );

        self::assertSame(
            [1, ['Could not open the PHP script to run.']],
            [$exitCode, $output],
            'A missing script should end with an error message.',
        );
    }

    public function testInterpreterModeRunsTheScriptWithItsOwnArgumentsAndExitCode(): void
    {
        file_put_contents(
            $this->script,
            "#!/usr/bin/env php\n<?php\n"
            . 'echo implode("|", [$argv[0] === __FILE__ ? "self" : "other", ...array_slice($_SERVER["argv"], 1)]), "\n";'
            . 'echo class_exists(Composer\Autoload\ClassLoader::class, false) ? "loaded" : "clean", "\n";'
            . 'exit(7);',
        );

        [$exitCode, $output] = $this->command(
            [
                PHP_BINARY,
                self::entry(),
                Launcher::PHP,
                $this->script,
                'migrate',
                '--interactive=0',
            ],
        );

        self::assertSame(
            [7, ['self|migrate|--interactive=0', 'clean']],
            [$exitCode, $output],
            'The script should see itself as the program, get its arguments and meet no class of the installer.',
        );
    }

    protected function setUp(): void
    {
        $this->script = sys_get_temp_dir() . '/yii-installer-script-' . bin2hex(random_bytes(6)) . '.php';
    }

    protected function tearDown(): void
    {
        @unlink($this->script);
    }

    /**
     * Runs a command and returns its exit code and the lines it printed, standard error included.
     *
     * @param list<string> $command Executable followed by its arguments.
     *
     * @return array{int, list<string>}
     */
    private function command(array $command): array
    {
        exec(implode(' ', array_map(escapeshellarg(...), $command)) . ' 2>&1', $output, $exitCode);

        return [$exitCode, $output];
    }

    /**
     * Returns the absolute path of the entry script.
     */
    private static function entry(): string
    {
        return (string) realpath(dirname(__DIR__, 2) . '/bin/yii-installer');
    }

    /**
     * Returns the launcher the entry script builds when it runs from the sources.
     */
    private function launcher(): Launcher
    {
        return new Launcher(self::entry());
    }
}
