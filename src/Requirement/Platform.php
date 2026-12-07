<?php

declare(strict_types=1);

namespace yii2\framework\installer\Requirement;

/**
 * Answers what the machine offers, so the requirements of an installation can be checked without depending on the
 * machine that runs the tests.
 */
interface Platform
{
    /**
     * Tells whether an executable can be started by name.
     *
     * @param string $name Name of the executable, for example `npm`.
     *
     * @return bool `true` when the executable is found on the `PATH`.
     */
    public function hasExecutable(string $name): bool;

    /**
     * Tells whether a PHP extension is loaded.
     *
     * @param string $name Name of the extension, for example `intl`.
     *
     * @return bool `true` when the PHP that runs the installer has the extension.
     */
    public function hasExtension(string $name): bool;

    /**
     * Tells whether a directory can be created or written.
     *
     * @param string $directory Directory that may not exist yet.
     *
     * @return bool `true` when the directory, or its nearest existing parent, is a writable directory.
     */
    public function isWritable(string $directory): bool;

    /**
     * Returns the version of the PHP that runs the installer.
     *
     * @return string Version such as `8.4.1`.
     */
    public function phpVersion(): string;
}
