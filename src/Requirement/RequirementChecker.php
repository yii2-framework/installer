<?php

declare(strict_types=1);

namespace yii2\framework\installer\Requirement;

use Composer\Filter\PlatformRequirementFilter\IgnoreListPlatformRequirementFilter;
use yii2\framework\installer\Project\{Catalogue, Layer};

use function sprintf;
use function version_compare;

/**
 * Checks that the machine can install a project: the PHP version and extensions, a way to unpack archives and a
 * writable directory, and later the executables a chosen layer needs.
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
     * @param bool $php Whether the PHP that runs the installer also runs Composer; `false` leaves out its version and
     * extensions, because another PHP does the work.
     * @param list<string> $ignored Platform requirements Composer is told to ignore, in the form Composer accepts:
     * `php`, `ext-intl`, `ext-*`, or `php+` for the upper bound only. They are not checked.
     *
     * @return list<Requirement> One result per check, in the order they are reported.
     */
    public function check(string|null $directory = null, bool $php = true, array $ignored = []): array
    {
        $requirements = $php ? $this->php($ignored) : [];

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

    /**
     * Checks the PHP that runs the installer.
     *
     * @param list<string> $ignored Platform requirements that are not checked.
     *
     * @return list<Requirement> Results for the version, the extensions and the way to unpack archives.
     */
    private function php(array $ignored): array
    {
        $version = $this->platform->phpVersion();

        $filter = new IgnoreListPlatformRequirementFilter($ignored);

        $requirements = [];

        if (!$filter->isIgnored('php')) {
            $requirements[] = new Requirement(
                "PHP {$version}",
                version_compare($version, Catalogue::PHP_MINIMUM, '>='),
                sprintf('PHP %s or higher is required.', Catalogue::PHP_MINIMUM),
                group: Requirement::PHP,
            );
        }

        if (!$filter->isUpperBoundIgnored('php')) {
            $requirements[] = new Requirement(
                'PHP version allowed by every dependency',
                version_compare($version, Catalogue::PHP_UNTESTED, '<'),
                sprintf(
                    'Some dependencies do not allow PHP %s yet; pass "--ignore-platform-req=php" if Composer refuses it.',
                    $version,
                ),
                false,
                Requirement::PHP,
            );
        }

        foreach (Catalogue::EXTENSIONS as $extension) {
            if (!$filter->isIgnored("ext-{$extension}")) {
                $requirements[] = new Requirement(
                    "ext-{$extension}",
                    $this->platform->hasExtension($extension),
                    sprintf('Install or enable the PHP extension "%s".', $extension),
                    group: Requirement::EXTENSIONS,
                );
            }
        }

        $requirements[] = new Requirement(
            'archive extraction',
            $this->platform->hasExtension('zip')
                || $this->platform->hasExecutable('unzip')
                || $this->platform->hasExecutable('7z'),
            'Install the PHP extension "zip", or "unzip" or "7z" on the PATH.',
        );

        return $requirements;
    }
}
