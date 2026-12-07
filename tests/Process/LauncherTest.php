<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Process;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use yii2\framework\installer\Process\Launcher;

use const PHP_BINARY;

/**
 * Unit tests for {@see Launcher} building the commands that start the installer as Composer or as PHP.
 */
#[CoversClass(Launcher::class)]
final class LauncherTest extends TestCase
{
    public function testPhpExecutableDefaultsToTheOneThatRunsTheInstaller(): void
    {
        self::assertSame(
            [PHP_BINARY],
            (new Launcher('/opt/yii-installer.phar'))->php(),
            'The running PHP executable should be the default.',
        );
    }

    public function testPhpExecutableRunsTheEntryScriptAndTheScriptsOfTheProject(): void
    {
        $launcher = new Launcher('/opt/yii-installer.phar', '/usr/bin/php');

        self::assertSame(
            [['/usr/bin/php', '/opt/yii-installer.phar', '__composer'], ['/usr/bin/php'], false],
            [$launcher->composer(), $launcher->php(), $launcher->bundlesPhp()],
            'Composer should run through the entry script, and a script directly with PHP.',
        );
    }

    public function testStaticBinaryRunsItselfInBothModes(): void
    {
        $launcher = new Launcher('/opt/yii-installer', '');

        self::assertSame(
            [['/opt/yii-installer', '__composer'], ['/opt/yii-installer', '__php'], true],
            [$launcher->composer(), $launcher->php(), $launcher->bundlesPhp()],
            'Without a PHP executable the binary should start itself with the mode as first argument.',
        );
    }
}
