<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Provider;

use yii2\framework\installer\tests\Support\Leap;

/**
 * Data provider for {@see \yii2\framework\installer\tests\Upgrade\LeapReportTest} and
 * {@see \yii2\framework\installer\tests\Upgrade\ToolReportTest} test cases.
 *
 * Provides what leap, Rector and PHPStan print, with a report and without one.
 */
final class UpgradeReportProvider
{
    /**
     * @return iterable<string, array{string, list<string>|null}>
     */
    public static function findings(): iterable
    {
        yield 'findings of two files' => [
            Leap::phpstan(
                [
                    '/app/a.php' => [['First.', 3], ['Second.', null]],
                    '/other/b.php' => [['Third.', 5]],
                ],
                ['Ignored error pattern was not matched.'],
            ),
            [
                'a.php:3 First.',
                'a.php Second.',
                '/other/b.php:5 Third.',
                'Ignored error pattern was not matched.',
            ],
        ];
        yield 'directory of the application again inside a path' => [
            Leap::phpstan(
                [
                    '/app/src/app/Foo.php' => [['First.', 3]],
                    '/other/app/Bar.php' => [['Second.', 5]],
                ],
            ),
            [
                'src/app/Foo.php:3 First.',
                '/other/app/Bar.php:5 Second.',
            ],
        ];
        yield 'no finding' => [Leap::phpstan(), []];
        yield 'entries of another type' => [
            '{"files": {"/app/a.php": 1, "/app/b.php": {"messages": [1, {"message": 2}, {"message": "Kept."}]}}}',
            ['b.php Kept.'],
        ];
        yield 'no report' => ['Child process error', null];
        yield 'files of another type' => ['{"files": 1}', null];
    }

    /**
     * @return iterable<string, array{string, array{files: list<string>, diffs: list<string>, errors: list<string>}|null}>
     */
    public static function rewrites(): iterable
    {
        yield 'one file' => [
            Leap::rector('a.php'),
            [
                'files' => ['a.php'],
                'diffs' => ["--- a.php\n+<info>\n"],
                'errors' => [],
            ],
        ];
        yield 'no file' => [
            Leap::rector(),
            [
                'files' => [],
                'diffs' => [],
                'errors' => [],
            ],
        ];
        yield 'values of another type' => [
            '{"totals": {}, "changed_files": [1, "a.php"], "file_diffs": 1, "errors": 1}',
            [
                'files' => ['a.php'],
                'diffs' => [],
                'errors' => [],
            ],
        ];
        yield 'files that cannot be processed' => [
            Leap::rectorErrors(
                ['message' => 'First.', 'file' => 'b.php', 'line' => 3],
                ['message' => 'Second.', 'file' => 'c.php'],
                ['message' => 'Third.'],
                ['file' => 'd.php'],
            ),
            [
                'files' => ['a.php'],
                'diffs' => [],
                'errors' => ['b.php:3 First.', 'c.php Second.', 'Third.'],
            ],
        ];
        yield 'errors of another type' => [
            '{"totals": {}, "errors": [1, {"message": 2, "file": "a.php"}, {"message": "Kept.", "file": 1, "line": 3}]}',
            [
                'files' => [],
                'diffs' => [],
                'errors' => ['Kept.'],
            ],
        ];
        yield 'no report' => ['Fatal error', null];
        yield 'another document' => ['{"message": "x"}', null];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadable(): iterable
    {
        yield 'text' => ["The console configuration 'config/console.php' does not exist"];
        yield 'another document' => ['{"message": "x"}'];
        yield 'results of another type' => ['{"results": 1}'];
    }
}
