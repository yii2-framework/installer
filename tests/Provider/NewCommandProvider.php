<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Provider;

/**
 * Data provider for {@see \yii2\framework\installer\tests\Console\NewCommandTest} test cases.
 */
final class NewCommandProvider
{
    /**
     * @return iterable<string, array{array<string, mixed>, bool, string}>
     */
    public static function rejectedInputs(): iterable
    {
        yield 'directory that is not empty' => [
            [],
            true,
            'exists and is not empty.',
        ];
        yield 'unknown layer' => [
            ['--layer' => ['tailwind']],
            false,
            'Unknown layer "tailwind". Available layers: bootstrap.',
        ];
        yield 'package name without vendor' => [
            ['--name' => 'site'],
            false,
            '"site" is not a valid Composer package name; use "vendor/name".',
        ];
        yield 'package name with uppercase' => [
            ['--name' => 'Acme/Site'],
            false,
            '"Acme/Site" is not a valid Composer package name',
        ];
        yield 'package name with a leading invalid character' => [
            ['--name' => '!acme/site'],
            false,
            '"!acme/site" is not a valid Composer package name',
        ];
        yield 'package name with a trailing invalid character' => [
            ['--name' => 'acme/site!'],
            false,
            '"acme/site!" is not a valid Composer package name',
        ];
    }
}
