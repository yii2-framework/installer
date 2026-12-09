<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Provider;

/**
 * Data provider for {@see \yii2\framework\installer\tests\Console\NewCommandTest} test cases.
 */
final class NewCommandProvider
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function composeFiles(): iterable
    {
        yield 'compose.yaml' => ['compose.yaml'];
        yield 'compose.yml' => ['compose.yml'];
        yield 'docker-compose.yaml' => ['docker-compose.yaml'];
        yield 'docker-compose.yml' => ['docker-compose.yml'];
    }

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
        yield 'layer without a package' => [
            ['--layer' => ['bootstrap']],
            false,
            '"bootstrap" names no layer; use "--layer=<package>:<name>".',
        ];
        yield 'layer without a name' => [
            ['--layer' => ['yii2-framework/starter-frontend:']],
            false,
            '"yii2-framework/starter-frontend:" names no layer;',
        ];
        yield 'layer of a package the installer does not know' => [
            ['--layer' => ['acme/theme:dark']],
            false,
            '"acme/theme" is not a package of layers. Packages: yii2-framework/starter-frontend, '
            . 'yii2-framework/starter-runtime.',
        ];
        yield 'two layers of one package' => [
            ['--layer' => ['yii2-framework/starter-runtime:nginx', 'yii2-framework/starter-runtime:apache']],
            false,
            'A project takes one layer of "yii2-framework/starter-runtime", and "--layer" names two.',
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

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function undeclaredLayers(): iterable
    {
        yield 'layer the package does not declare' => [
            <<<JSON
            {
                "layers": {
                    "bootstrap": {},
                    "plain": {}
                }
            }
            JSON,
            'tailwind',
            '"yii2-framework/starter-frontend" has no layer "tailwind". Available layers: bootstrap, plain.',
        ];
        yield 'package that declares no layer' => [
            '{"copy": ["src"]}',
            'bootstrap',
            '"yii2-framework/starter-frontend" has no layer "bootstrap". Available layers: none.',
        ];
    }
}
