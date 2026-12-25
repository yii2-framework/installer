<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Provider;

use function str_repeat;

/**
 * Data provider for {@see \yii2\framework\installer\tests\Process\SystemProcessRunnerTest} test cases.
 */
final class SystemProcessRunnerProvider
{
    /**
     * Lines of 64 bytes that {@see SCRIPT} writes to the second stream: 1 MiB, more than a pipe holds.
     */
    public const int LINES = 16384;
    /**
     * Writes a part of a line to the first stream, {@see LINES} to the second one, then the rest of the line.
     *
     * It ends with the exit code `9` when nobody reads for five seconds, so a reader that waits fails instead of hanging.
     */
    public const string SCRIPT = <<<'PHP'
        [$first, $second] = [fopen($argv[1], 'w'), fopen($argv[2], 'w')];
        fwrite($first, 'start');
        usleep(50000);
        stream_set_blocking($second, false);
        $left = str_repeat(str_repeat('x', 63) . "\n", 16384);
        $end = microtime(true) + 5;
        while ($left !== '') {
            $written = (int) @fwrite($second, $left);
            $left = substr($left, $written);
            if ($written > 0) {
                $end = microtime(true) + 5;
            } elseif (microtime(true) > $end) {
                exit(9);
            } else {
                usleep(1000);
            }
        }
        usleep(50000);
        fwrite($first, $argv[3] === 'line' ? " end\n" : ' end');
        PHP;

    /**
     * @return iterable<string, array{string, string, string, string, list<string>}>
     */
    public static function partialLines(): iterable
    {
        $line = str_repeat('x', 63) . "\n";

        yield 'output not complete' => [
            'php://stdout',
            'php://stderr',
            'text',
            'start end',
            [
                $line,
                'start end',
            ],
        ];
        yield 'output completed later' => [
            'php://stdout',
            'php://stderr',
            'line',
            "start end\n",
            [
                $line,
                "start end\n",
            ],
        ];
        yield 'errors not complete' => [
            'php://stderr',
            'php://stdout',
            'text',
            str_repeat($line, self::LINES),
            [
                $line,
                'start end',
            ],
        ];
        yield 'errors completed later' => [
            'php://stderr',
            'php://stdout',
            'line',
            str_repeat($line, self::LINES),
            [
                $line,
                "start end\n",
            ],
        ];
    }
}
