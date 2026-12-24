<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Provider;

/**
 * Data provider for {@see \yii2\framework\installer\tests\Project\JsonFileTest} test cases.
 *
 * Provides what a tool prints with the JSON document it holds.
 */
final class JsonFileProvider
{
    /**
     * @return iterable<string, array{string, array<mixed>|null}>
     */
    public static function documents(): iterable
    {
        yield 'document alone' => ['{"a": 1}', ['a' => 1]];
        yield 'document over several lines' => ["{\n    \"a\": {\n        \"b\": 1\n    }\n}\n", ['a' => ['b' => 1]]];
        yield 'files listed before it, as PHPStan does with --debug' => ["/app/a.php\n/app/b.php\n{\"a\": 1}\n", ['a' => 1]];
        yield 'line that starts like a document' => ["{closure} is deprecated\n{\"a\": 1}", ['a' => 1]];
        yield 'document inside a line' => ['Result: {"a": 1}', null];
        yield 'document cut short' => ['{"a": 1', null];
        yield 'nothing' => ['', null];
    }
}
