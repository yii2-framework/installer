<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Requirement;

use PHPUnit\Framework\Attributes\{CoversClass, RequiresOperatingSystem, RequiresPhpExtension};
use PHPUnit\Framework\TestCase;
use yii2\framework\installer\Requirement\SystemPlatform;

use function bin2hex;
use function chmod;
use function file_put_contents;
use function getenv;
use function mkdir;
use function posix_geteuid;
use function putenv;
use function random_bytes;
use function rmdir;
use function sys_get_temp_dir;
use function unlink;

use const PHP_VERSION;

/**
 * Unit tests for {@see SystemPlatform} reading the running PHP, the `PATH` and the file system.
 */
#[CoversClass(SystemPlatform::class)]
final class SystemPlatformTest extends TestCase
{
    /**
     * Temporary directory of the test.
     */
    private string $workspace = '';

    #[RequiresOperatingSystem('Linux|Darwin')]
    #[RequiresPhpExtension('posix')]
    public function testDirectoryWithoutWriteOrSearchPermissionIsNotWritable(): void
    {
        $platform = new SystemPlatform();

        mkdir("{$this->workspace}/read-only", 0o555);
        mkdir("{$this->workspace}/no-search", 0o600);

        try {
            $results = [
                $platform->isWritable("{$this->workspace}/read-only/app"),
                $platform->isWritable("{$this->workspace}/no-search"),
                $platform->isWritable("{$this->workspace}/no-search/app"),
            ];
        } finally {
            rmdir("{$this->workspace}/read-only");
            rmdir("{$this->workspace}/no-search");
        }

        self::assertSame(
            [false, false, false],
            $results,
            'A parent that cannot be written, or cannot be searched, should not accept a new directory.',
        );
    }

    #[RequiresOperatingSystem('Linux|Darwin')]
    public function testFindsAnExecutableOnThePathOnly(): void
    {
        $platform = new SystemPlatform();
        $path = (string) getenv('PATH');

        file_put_contents("{$this->workspace}/yii-installer-tool", "#!/bin/sh\n");
        chmod("{$this->workspace}/yii-installer-tool", 0o755);

        $before = $platform->hasExecutable('yii-installer-tool');

        putenv("PATH={$this->workspace}");

        try {
            $after = $platform->hasExecutable('yii-installer-tool');
        } finally {
            putenv("PATH={$path}");
            unlink("{$this->workspace}/yii-installer-tool");
        }

        self::assertSame([false, true], [$before, $after], 'The executable should be found once its directory is on the PATH.');
    }

    public function testReportsTheRunningPhpAndItsExtensions(): void
    {
        $platform = new SystemPlatform();

        self::assertSame(
            [PHP_VERSION, true, false],
            [$platform->phpVersion(), $platform->hasExtension('spl'), $platform->hasExtension('no_such_extension')],
            'The version and the loaded extensions should be the ones of the running PHP.',
        );
    }

    public function testWritableDirectoryIsDecidedByTheNearestExistingParent(): void
    {
        $platform = new SystemPlatform();

        file_put_contents("{$this->workspace}/file", 'x');

        try {
            $results = [
                $platform->isWritable($this->workspace),
                $platform->isWritable("{$this->workspace}/a/b/c"),
                $platform->isWritable("{$this->workspace}/file"),
                $platform->isWritable("{$this->workspace}/file/app"),
                $platform->isWritable(''),
            ];
        } finally {
            unlink("{$this->workspace}/file");
        }

        self::assertSame(
            [true, true, false, false, false],
            $results,
            'A missing directory should follow its nearest parent; a file, or no path, should fail.',
        );
    }

    protected function setUp(): void
    {
        $this->workspace = sys_get_temp_dir() . '/yii-installer-platform-' . bin2hex(random_bytes(6));

        mkdir($this->workspace);
    }

    protected function tearDown(): void
    {
        rmdir($this->workspace);
    }
}
