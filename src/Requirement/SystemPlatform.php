<?php

declare(strict_types=1);

namespace yii2\framework\installer\Requirement;

use Symfony\Component\Process\ExecutableFinder;

use function dirname;
use function extension_loaded;
use function file_exists;
use function is_dir;
use function is_writable;

use const PHP_VERSION;

/**
 * Reads what the machine offers from the running PHP, the `PATH` and the file system.
 */
final class SystemPlatform implements Platform
{
    public function hasExecutable(string $name): bool
    {
        return (new ExecutableFinder())->find($name) !== null;
    }

    public function hasExtension(string $name): bool
    {
        return extension_loaded($name);
    }

    public function isWritable(string $directory): bool
    {
        while (!file_exists($directory) && dirname($directory) !== $directory) {
            $directory = dirname($directory);
        }

        // creating an entry needs search permission too, which only a path inside the directory proves.
        return is_dir("{$directory}/.") && is_writable($directory);
    }

    public function phpVersion(): string
    {
        return PHP_VERSION;
    }
}
