<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Provider;

/**
 * Data provider for {@see \yii2\framework\installer\tests\Requirement\RequirementCheckerTest} test cases.
 *
 * Provides the extensions and executables of a machine, and whether Composer can unpack archives on it.
 */
final class RequirementCheckerProvider
{
    /**
     * @return iterable<string, array{list<string>, list<string>, bool}>
     */
    public static function archiveTools(): iterable
    {
        yield 'zip extension' => [
            ['zip'],
            [],
            true,
        ];
        yield 'unzip executable' => [
            [],
            ['unzip'],
            true,
        ];
        yield '7z executable' => [
            [],
            ['7z'],
            true,
        ];
        yield 'none of them' => [
            [],
            ['npm'],
            false,
        ];
    }
}
