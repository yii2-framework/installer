<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Provider;

/**
 * Data provider for {@see \yii2\framework\installer\tests\Console\Prompt\LaravelPrompterTest} test cases.
 */
final class LaravelPrompterProvider
{
    private const string FEATURES = 'Yii extensions installed and configured in the application.';
    private const string RUNTIME = 'The server that runs the application with Docker Compose.';

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function heights(): iterable
    {
        yield 'every layer and a hint of two lines' => [
            12,
            6,
        ];
        yield 'one line less' => [
            11,
            5,
        ];
        yield 'half of the layers' => [
            9,
            3,
        ];
        yield 'one layer at least' => [
            5,
            1,
        ];
    }

    /**
     * @return iterable<string, array{int, bool, string, string}>
     */
    public static function hints(): iterable
    {
        yield 'checkboxes in 80 columns' => [
            80,
            true,
            self::FEATURES,
            '  ' . self::FEATURES . " The space bar\n  selects; none adds none.\n",
        ];
        yield 'checkboxes in 96 columns' => [
            96,
            true,
            self::FEATURES,
            '  ' . self::FEATURES . " The space bar selects; none\n  adds none.\n",
        ];
        yield 'checkboxes, hint as wide as the line' => [
            104,
            true,
            self::FEATURES,
            '  ' . self::FEATURES . " The space bar selects; none adds none.\n",
        ];
        yield 'checkboxes, hint one column wider' => [
            103,
            true,
            self::FEATURES,
            '  ' . self::FEATURES . " The space bar selects; none adds\n  none.\n",
        ];
        yield 'one layer in 80 columns' => [
            80,
            false,
            self::RUNTIME,
            '  ' . self::RUNTIME . " \"none\" adds\n  none.\n",
        ];
        yield 'one layer in 96 columns' => [
            96,
            false,
            self::RUNTIME,
            '  ' . self::RUNTIME . " \"none\" adds none.\n",
        ];
    }
}
