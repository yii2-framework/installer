<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Provider;

use function str_repeat;

/**
 * Data provider for {@see \yii2\framework\installer\tests\Console\StepRunnerTest} test cases.
 */
final class StepRunnerProvider
{
    /**
     * @return iterable<string, array{float, string, string}>
     */
    public static function durations(): iterable
    {
        yield 'under a second' => [
            10.99,
            'Done',
            '  ✔ Done',
        ];
        yield 'one second' => [
            11.0,
            'Done',
            '  ✔ Done' . str_repeat(' ', 41) . '1 s',
        ];
        yield 'whole seconds of a longer step' => [
            22.9,
            'Done',
            '  ✔ Done' . str_repeat(' ', 40) . '12 s',
        ];
        yield 'characters of several bytes' => [
            11.0,
            'Añadido',
            '  ✔ Añadido' . str_repeat(' ', 38) . '1 s',
        ];
        yield 'text as long as the line' => [
            11.0,
            str_repeat('x', 50),
            '  ✔ ' . str_repeat('x', 50) . '  1 s',
        ];
    }

    /**
     * @return iterable<string, array{bool, int}>
     */
    public static function failuresWithoutAdvice(): iterable
    {
        yield 'code of a failed resolution in a step that resolves nothing' => [
            false,
            2,
        ];
        yield 'another code of a step that resolves' => [
            true,
            1,
        ];
    }

    /**
     * @return iterable<string, array{bool, int, array{code: int, output: string, stdout: string, command: list<string>}, string}>
     */
    public static function readSteps(): iterable
    {
        $read = [
            'code' => 0,
            'output' => "{}\n{}\n",
            'stdout' => "{}\n{}\n",
            'command' => [],
        ];
        $failed = [
            'code' => 1,
            'output' => "{}\n",
            'stdout' => "{}\n",
            'command' => ['two'],
        ];

        yield 'accepted code' => [
            true,
            2,
            $read,
            "  ✔ Read\n",
        ];
        yield 'accepted code, everything shown' => [
            false,
            2,
            $read,
            "  Reading one\n  Reading two\n  ✔ Read\n",
        ];
        yield 'other code' => [
            true,
            1,
            $failed,
            "  ✘ Reading two\n",
        ];
        yield 'other code, everything shown' => [
            false,
            1,
            $failed,
            "  Reading one\n  Reading two\n",
        ];
    }

    /**
     * @return iterable<string, array{bool, int, list<string>, string}>
     */
    public static function shownSteps(): iterable
    {
        $lines = [
            "Once <info>:\n",
            "\n",
            "  Name: a \r\n",
            'end',
        ];

        $block = "\n    Once <info>:\n\n      Name: a \n    end\n\n";

        yield 'one line per step' => [
            true,
            0,
            $lines,
            "  Doing\n{$block}  ✔ Done\n",
        ];
        yield 'everything the steps print' => [
            false,
            0,
            $lines,
            "  Doing\n{$block}  ✔ Done\n",
        ];
        yield 'failure' => [
            true,
            3,
            $lines,
            "  Doing\n{$block}\"one\" failed with exit code 3.\n",
        ];
        yield 'nothing printed' => [
            true,
            0,
            [],
            "  Doing\n  ✔ Done\n",
        ];
    }

    /**
     * @return iterable<string, array{string, list<string>, string}>
     */
    public static function typed(): iterable
    {
        $command = [
            '/opt/Yii Tools/yii-installer',
            '__php',
            'one',
        ];

        yield 'Linux' => [
            'Linux',
            $command,
            "'/opt/Yii Tools/yii-installer' __php one",
        ];
        yield 'macOS' => [
            'Darwin',
            $command,
            "'/opt/Yii Tools/yii-installer' __php one",
        ];
        yield 'Windows' => [
            'Windows',
            $command,
            '/opt/Yii Tools/yii-installer __php one',
        ];
        yield 'Windows path' => [
            'Windows',
            [
                'C:\\php\\php.exe',
                'one',
            ],
            'C:\\php\\php.exe one',
        ];
    }
}
