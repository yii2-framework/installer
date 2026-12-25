<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Provider;

use yii2\framework\installer\Process\Launcher;

/**
 * Data provider for {@see \yii2\framework\installer\tests\Process\ExecutablesTest} test cases.
 */
final class ExecutablesProvider
{
    /**
     * @return iterable<string, array{Launcher|null, mixed, mixed, array{list<string>, list<string>}}>
     */
    public static function sources(): iterable
    {
        $launcher = new Launcher('/opt/yii-installer.phar', '/usr/bin/php');

        yield 'nothing bundled and no option' => [
            null,
            null,
            null,
            [
                ['composer'],
                ['php'],
            ],
        ];
        yield 'bundled' => [
            $launcher,
            null,
            null,
            [
                [
                    '/usr/bin/php',
                    '/opt/yii-installer.phar',
                    '__composer',
                ],
                ['/usr/bin/php'],
            ],
        ];
        yield 'static binary' => [
            new Launcher('/opt/yii-installer', ''),
            null,
            null,
            [
                [
                    '/opt/yii-installer',
                    '__composer',
                ],
                [
                    '/opt/yii-installer',
                    '__php',
                ],
            ],
        ];
        yield 'Composer option' => [
            $launcher,
            '/opt/composer',
            null,
            [
                ['/opt/composer'],
                ['/usr/bin/php'],
            ],
        ];
        yield 'PHP option' => [
            $launcher,
            null,
            '/opt/php',
            [
                [
                    '/usr/bin/php',
                    '/opt/yii-installer.phar',
                    '__composer',
                ],
                ['/opt/php'],
            ],
        ];
    }

    /**
     * @return iterable<string, array{list<string>, string, string}>
     */
    public static function typed(): iterable
    {
        yield 'nothing to quote' => [
            [
                '/opt/a_b/yii',
                '--req=ext-intl',
                'yii2-x/leap:22.0.x-dev@dev',
                '50%',
                'a+b,C',
            ],
            'Linux',
            '/opt/a_b/yii --req=ext-intl yii2-x/leap:22.0.x-dev@dev 50% a+b,C',
        ];
        yield 'space' => [
            [
                '/opt/Yii Tools/yii-installer',
                '__php',
            ],
            'Darwin',
            "'/opt/Yii Tools/yii-installer' __php",
        ];
        yield 'single quote' => [
            [
                "/home/o'brien/yii",
                'check',
            ],
            'Linux',
            "'/home/o'\\''brien/yii' check",
        ];
        yield 'characters a shell expands' => [
            [
                'yii',
                '^1.0',
                'ext-*',
                '$HOME',
                '~x',
                'a;b',
            ],
            'Linux',
            "yii '^1.0' 'ext-*' '\$HOME' '~x' 'a;b'",
        ];
        yield 'empty argument and line break at the end' => [
            ['yii', '', "a\n"],
            'Linux',
            "yii '' 'a\n'",
        ];
        yield 'Windows' => [
            [
                'C:\\Yii Tools\\php.exe',
                'vendor/bin/leap',
            ],
            'Windows',
            'C:\\Yii Tools\\php.exe vendor/bin/leap',
        ];
    }
}
