<?php

declare(strict_types=1);

namespace yii2\framework\installer\Process;

use const PHP_BINARY;

/**
 * Builds the commands that start the installer again as Composer or as a PHP interpreter, so an installation needs
 * neither of them on the machine.
 *
 * The entry script answers both modes before it starts the console application. Inside a static binary there is no
 * PHP executable (`PHP_BINARY` is empty) and the binary runs itself; otherwise the PHP executable that runs the
 * installer runs the entry script.
 */
final readonly class Launcher
{
    /**
     * First argument that makes the entry script run the bundled Composer with the remaining arguments.
     */
    public const string COMPOSER = '__composer';

    /**
     * First argument that makes the entry script run the PHP script named by the next argument.
     */
    public const string PHP = '__php';

    /**
     * Creates the launcher.
     *
     * @param string $entry Absolute path of the entry script, or of the archive or binary that contains it.
     * @param string $php PHP executable that runs the installer; empty when the installer is a static binary.
     */
    public function __construct(private string $entry, private string $php = PHP_BINARY) {}

    /**
     * Tells whether the installer is a static binary that contains PHP.
     *
     * @return bool `true` when no PHP executable runs the installer, so the machine may have none.
     */
    public function bundlesPhp(): bool
    {
        return $this->php === '';
    }

    /**
     * Returns the command that runs the bundled Composer.
     *
     * @return list<string> Command to put before the Composer arguments.
     */
    public function composer(): array
    {
        return $this->php === '' ? [$this->entry, self::COMPOSER] : [$this->php, $this->entry, self::COMPOSER];
    }

    /**
     * Returns the command that runs a PHP script.
     *
     * @return list<string> Command to put before the script and its arguments.
     */
    public function php(): array
    {
        return $this->php === '' ? [$this->entry, self::PHP] : [$this->php];
    }
}
