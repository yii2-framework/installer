<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Process;

use PHPUnit\Framework\Attributes\{CoversClass, RequiresOperatingSystem};
use PHPUnit\Framework\TestCase;
use yii2\framework\installer\Process\SystemProcessRunner;

use function readlink;
use function sys_get_temp_dir;

/**
 * Unit tests for {@see SystemProcessRunner} running a child process and reporting how it ended.
 */
#[CoversClass(SystemProcessRunner::class)]
final class SystemProcessRunnerTest extends TestCase
{
    #[RequiresOperatingSystem('Linux')]
    public function testChildSharesTheStandardStreamsOfTheInstaller(): void
    {
        $streams = [
            (string) readlink('/proc/self/fd/0'),
            (string) readlink('/proc/self/fd/1'),
            (string) readlink('/proc/self/fd/2'),
        ];
        $script = 'foreach ([0, 1, 2] as $fd) { if (readlink("/proc/self/fd/{$fd}") !== $argv[$fd + 1]) { exit($fd + 10); } }';

        self::assertSame(
            0,
            (new SystemProcessRunner())->run([PHP_BINARY, '-r', $script, ...$streams], sys_get_temp_dir()),
            'The input, output and error streams of the child should be the ones of the installer, in that order.',
        );
    }
    public function testReportsACommandThatCannotBeStarted(): void
    {
        self::assertSame(
            SystemProcessRunner::NOT_STARTED,
            (new SystemProcessRunner())->run(['/no/such/yii-installer-command'], sys_get_temp_dir()),
            "A command that does not exist should be reported with the exit code '127'.",
        );
    }

    public function testReturnsTheExitCodeOfTheCommandRunInTheGivenDirectory(): void
    {
        $runner = new SystemProcessRunner();
        $directory = sys_get_temp_dir();

        self::assertSame(
            [0, 3, 5],
            [
                $runner->run([PHP_BINARY, '-r', 'exit(0);'], $directory),
                $runner->run([PHP_BINARY, '-r', 'exit(3);'], $directory),
                $runner->run(
                    [PHP_BINARY, '-r', 'exit(realpath(getcwd()) === realpath($argv[1]) ? 5 : 6);', $directory],
                    $directory,
                ),
            ],
            'The exit code of each command should be returned, and the command should run in the directory.',
        );
    }
}
