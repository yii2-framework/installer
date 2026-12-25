<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Process;

use PHPUnit\Framework\Attributes\{CoversClass, DataProviderExternal, RequiresOperatingSystem};
use PHPUnit\Framework\TestCase;
use yii2\framework\installer\Process\SystemProcessRunner;
use yii2\framework\installer\tests\Provider\SystemProcessRunnerProvider;

use function count;
use function implode;
use function readlink;
use function sys_get_temp_dir;

use const PHP_BINARY;
use const PHP_OS_FAMILY;
use const PHP_VERSION_ID;

/**
 * Unit tests for {@see SystemProcessRunner} running a child process and reporting how it ended.
 *
 * {@see SystemProcessRunnerProvider} for test case data providers.
 */
#[CoversClass(SystemProcessRunner::class)]
final class SystemProcessRunnerTest extends TestCase
{
    /**
     * @param string $first Stream that gets text without the end of its line.
     * @param string $second Stream that gets more than a pipe holds meanwhile.
     * @param string $rest How the first stream ends: `line` ends its line, `text` does not.
     * @param string $stdout Expected standard output.
     * @param list<string> $ends Expected first and last lines.
     */
    #[DataProviderExternal(SystemProcessRunnerProvider::class, 'partialLines')]
    public function testCaptureReadsAStreamWhileALineOfTheOtherOneIsNotComplete(
        string $first,
        string $second,
        string $rest,
        string $stdout,
        array $ends,
    ): void {
        if (PHP_OS_FAMILY === 'Windows' && PHP_VERSION_ID < 80500) {
            self::markTestSkipped('PHP tells whether a pipe has data on Windows from PHP 8.5 on.');
        }

        $lines = [];

        $result = (new SystemProcessRunner())->capture(
            [
                PHP_BINARY,
                '-r',
                SystemProcessRunnerProvider::SCRIPT,
                $first,
                $second,
                $rest,
            ],
            sys_get_temp_dir(),
            static function (string $line) use (&$lines): void {
                $lines[] = $line;
            },
        );

        // the texts are compared here because PHPUnit is slow to print the difference between two of 1 MiB.
        self::assertSame(
            [
                0,
                true,
                true,
                SystemProcessRunnerProvider::LINES + 1,
                $ends,
            ],
            [
                $result['code'],
                $result['stdout'] === $stdout,
                $result['output'] === implode('', $lines),
                count($lines),
                [$lines[0] ?? '', $lines[count($lines) - 1] ?? ''],
            ],
            "The command should not wait for a reader, which it reports with the exit code '9'.",
        );
    }
    public function testCaptureReportsACommandThatCannotBeStarted(): void
    {
        $called = false;

        $result = (new SystemProcessRunner())->capture(
            ['/no/such/yii-installer-command'],
            sys_get_temp_dir(),
            static function () use (&$called): void {
                $called = true;
            },
        );

        self::assertSame(
            [
                [
                    'code' => SystemProcessRunner::NOT_STARTED,
                    'output' => '',
                    'stdout' => '',
                ],
                false,
            ],
            [$result, $called],
            "A command that does not exist should give the exit code '127' and no output.",
        );
    }

    public function testCaptureReturnsOutputAndErrorsInOrderAndReportsEachLine(): void
    {
        $lines = [];

        $script = 'echo "a\n"; usleep(50000); fwrite(STDERR, "e1\n"); usleep(50000); echo "b\n"; usleep(50000);'
            . ' fwrite(STDERR, "e2\n"); usleep(50000); echo getcwd() === realpath($argv[1]) ? "here" : "elsewhere"; exit(3);';

        $result = (new SystemProcessRunner())->capture(
            [
                PHP_BINARY,
                '-r',
                $script, sys_get_temp_dir(),
            ],
            sys_get_temp_dir(),
            static function (string $line) use (&$lines): void {
                $lines[] = $line;
            },
        );

        self::assertSame(
            [['code' => 3, 'output' => "a\ne1\nb\ne2\nhere", 'stdout' => "a\nb\nhere"], ["a\n", "e1\n", "b\n", "e2\n", 'here']],
            [$result, $lines],
            'Both streams should be captured line by line, in the order written, with the exit code.',
        );
    }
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
            [
                0,
                3,
                5,
            ],
            [
                $runner->run(
                    [
                        PHP_BINARY,
                        '-r',
                        'exit(0);',
                    ],
                    $directory,
                ),
                $runner->run(
                    [
                        PHP_BINARY,
                        '-r',
                        'exit(3);',
                    ],
                    $directory,
                ),
                $runner->run(
                    [
                        PHP_BINARY,
                        '-r',
                        'exit(realpath(getcwd()) === realpath($argv[1]) ? 5 : 6);',
                        $directory,
                    ],
                    $directory,
                ),
            ],
            'The exit code of each command should be returned, and the command should run in the directory.',
        );
    }
}
