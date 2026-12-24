<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Provider;

use yii2\framework\installer\Process\Launcher;

/**
 * Data provider for {@see \yii2\framework\installer\tests\Process\ExecutablesTest} test cases.
 *
 * Provides the launcher and the options of a command with the commands that run Composer and PHP.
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
            [['composer'], ['php']],
        ];
        yield 'bundled' => [
            $launcher,
            null,
            null,
            [['/usr/bin/php', '/opt/yii-installer.phar', '__composer'], ['/usr/bin/php']],
        ];
        yield 'static binary' => [
            new Launcher('/opt/yii-installer', ''),
            null,
            null,
            [['/opt/yii-installer', '__composer'], ['/opt/yii-installer', '__php']],
        ];
        yield 'Composer option' => [
            $launcher,
            '/opt/composer',
            null,
            [['/opt/composer'], ['/usr/bin/php']],
        ];
        yield 'PHP option' => [
            $launcher,
            null,
            '/opt/php',
            [['/usr/bin/php', '/opt/yii-installer.phar', '__composer'], ['/opt/php']],
        ];
    }
}
