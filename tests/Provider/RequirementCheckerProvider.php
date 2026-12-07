<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Provider;

/**
 * Data provider for {@see \yii2\framework\installer\tests\Requirement\RequirementCheckerTest} test cases.
 */
final class RequirementCheckerProvider
{
    /**
     * @return iterable<string, array{list<string>, list<string>, bool}>
     */
    public static function archiveTools(): iterable
    {
        yield 'zip extension' => [['zip'], [], true];
        yield 'unzip executable' => [[], ['unzip'], true];
        yield '7z executable' => [[], ['7z'], true];
        yield 'none of them' => [[], ['npm'], false];
    }

    /**
     * @return iterable<string, array{string, bool, bool}>
     */
    public static function phpVersions(): iterable
    {
        yield 'below the minimum' => ['8.2.30', false, true];
        yield 'the minimum' => ['8.3.0', true, true];
        yield 'last allowed by every dependency' => ['8.5.99', true, true];
        yield 'first not allowed by every dependency' => ['8.6.0', true, false];
    }
}
