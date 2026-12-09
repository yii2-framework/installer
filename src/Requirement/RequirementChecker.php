<?php

declare(strict_types=1);

namespace yii2\framework\installer\Requirement;

use yii2\framework\installer\Project\Layer;

use function sprintf;

/**
 * Checks what the installer itself needs from the machine: a way for the bundled Composer to unpack archives, a
 * writable directory, and later the executables a chosen layer needs.
 *
 * The PHP version and the extensions are not checked here: each package declares them in its `require`, and Composer
 * checks them against the PHP that runs it when it installs the package.
 */
final readonly class RequirementChecker
{
    /**
     * Creates the checker.
     *
     * @param Platform $platform Answers what the machine offers.
     */
    public function __construct(private Platform $platform) {}

    /**
     * Checks every requirement of an installation that is known before anything is installed.
     *
     * @param string|null $directory Directory of the project, or `null` to leave the directory out.
     * @param bool $composer Whether the bundled Composer runs on the PHP that runs the installer; `false` leaves out
     * the way to unpack archives, because another Composer checks its own.
     *
     * @return list<Requirement> One result per check, in the order they are reported.
     */
    public function check(string|null $directory = null, bool $composer = true): array
    {
        $requirements = [];

        if ($composer) {
            $requirements[] = new Requirement(
                'archive extraction',
                $this->platform->hasExtension('zip')
                    || $this->platform->hasExecutable('unzip')
                    || $this->platform->hasExecutable('7z'),
                'Install the PHP extension "zip", or "unzip" or "7z" on the PATH.',
            );
        }

        if ($directory !== null) {
            $requirements[] = new Requirement(
                'writable directory',
                $this->platform->isWritable($directory),
                sprintf('"%s" cannot be created or written.', $directory),
                group: Requirement::PROJECT,
            );
        }

        return $requirements;
    }

    /**
     * Checks the executables a layer needs, which its scaffold manifest names once its package is installed.
     *
     * @param Layer $layer Layer to add.
     *
     * @return list<Requirement> One result per executable, in the order the manifest names them.
     */
    public function tools(Layer $layer): array
    {
        $requirements = [];

        foreach ($layer->tools as $tool) {
            $requirements[] = new Requirement(
                $tool,
                $this->platform->hasExecutable($tool),
                sprintf(
                    'The layer "%s" needs "%s" on the PATH.',
                    $layer->name,
                    $tool,
                ),
            );
        }

        return $requirements;
    }
}
