<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Provider;

/**
 * Data provider for {@see \yii2\framework\installer\tests\Project\CatalogueTest} test cases.
 *
 * Provides the files of an installed base application, and the packages of layers or the PHP constraint they give.
 */
final class CatalogueProvider
{
    /**
     * @return iterable<string, array{array<string, string>, list<string>}>
     */
    public static function layerPackages(): iterable
    {
        yield 'base application that is not installed' => [
            [],
            [],
        ];
        yield 'base application without a layers file' => [
            ['composer.json' => '{"name": "yii2-framework/starter"}'],
            [],
        ];
        yield 'packages in their order' => [
            [
                'layers.json' => <<<JSON
                {
                    "packages": [
                        "yii2-framework/starter-runtime",
                        "yii2-framework/starter-frontend"
                    ]
                }
                JSON,
            ],
            ['yii2-framework/starter-runtime', 'yii2-framework/starter-frontend'],
        ];
        yield 'entries that are not names' => [
            ['layers.json' => '{"packages": [5, "acme/theme", null, "acme/runtime"]}'],
            ['acme/theme', 'acme/runtime'],
        ];
        yield 'packages that are not a list' => [
            ['layers.json' => '{"packages": "acme/theme"}'],
            [],
        ];
        yield 'file without packages' => [
            ['layers.json' => '{}'],
            [],
        ];
    }

    /**
     * @return iterable<string, array{array<string, string>, string|null}>
     */
    public static function phpConstraints(): iterable
    {
        yield 'base application that is not installed' => [
            [],
            null,
        ];
        yield 'constraint of the base application' => [
            [
                'composer.json' => <<<JSON
                {
                    "name": "yii2-framework/starter",
                    "require": {
                        "php": ">=8.3"
                    }
                }
                JSON,
            ],
            '>=8.3',
        ];
        yield 'require without PHP' => [
            ['composer.json' => '{"require": {"yiisoft/yii2": "^22.0"}}'],
            null,
        ];
        yield 'require that is not an object' => [
            ['composer.json' => '{"require": "php"}'],
            null,
        ];
        yield 'PHP constraint that is not a string' => [
            ['composer.json' => '{"require": {"php": 8.3}}'],
            null,
        ];
        yield 'composer.json that is not JSON' => [
            ['composer.json' => '{"require": '],
            null,
        ];
    }
}
