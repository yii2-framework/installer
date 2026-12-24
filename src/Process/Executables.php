<?php

declare(strict_types=1);

namespace yii2\framework\installer\Process;

use function array_map;
use function is_string;

/**
 * Resolves how a command runs Composer and PHP: the executable an option names, otherwise the ones bundled with the
 * installer, otherwise the `composer` and `php` of the machine.
 */
final readonly class Executables
{
    /**
     * @var list<string> Command to put before the Composer arguments.
     */
    public array $composer;

    /**
     * @var list<string> Command to put before a PHP script and its arguments.
     */
    public array $php;

    /**
     * Resolves both executables.
     *
     * @param Launcher|null $launcher Starts the bundled Composer and PHP; `null` when nothing is bundled.
     * @param mixed $composer Value of the `--composer` option; anything but a string is an option not given.
     * @param mixed $php Value of the `--php` option; anything but a string is an option not given.
     */
    public function __construct(Launcher|null $launcher, mixed $composer = null, mixed $php = null)
    {
        $this->composer = is_string($composer) ? [$composer] : $launcher?->composer() ?? ['composer'];
        $this->php = is_string($php) ? [$php] : $launcher?->php() ?? ['php'];
    }

    /**
     * Returns the Composer options that ignore platform requirements.
     *
     * @param list<string> $requirements Values of the `--ignore-platform-req` option of the installer.
     *
     * @return list<string> One option per requirement.
     */
    public static function ignoring(array $requirements): array
    {
        return array_map(
            static fn(string $requirement): string => "--ignore-platform-req={$requirement}",
            $requirements,
        );
    }
}
