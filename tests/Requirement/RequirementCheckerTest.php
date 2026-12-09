<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Requirement;

use PHPUnit\Framework\Attributes\{CoversClass, DataProviderExternal};
use PHPUnit\Framework\TestCase;
use yii2\framework\installer\Project\{Catalogue, Layer};
use yii2\framework\installer\Requirement\{Requirement, RequirementChecker};
use yii2\framework\installer\tests\Provider\RequirementCheckerProvider;
use yii2\framework\installer\tests\Support\FakePlatform;

use function array_map;

/**
 * Unit tests for {@see RequirementChecker} and {@see Requirement}: what an installation and a layer need from the
 * machine.
 *
 * {@see RequirementCheckerProvider} for test case data providers.
 */
#[CoversClass(Requirement::class)]
#[CoversClass(RequirementChecker::class)]
final class RequirementCheckerTest extends TestCase
{
    /**
     * @param list<string> $extensions Loaded extensions besides the ones the application needs.
     * @param list<string> $executables Executables on the `PATH`.
     */
    #[DataProviderExternal(RequirementCheckerProvider::class, 'archiveTools')]
    public function testArchiveExtractionNeedsOneOfThreeTools(array $extensions, array $executables, bool $met): void
    {
        $checker = new RequirementChecker(
            new FakePlatform(
                '8.4.1',
                [
                    ...Catalogue::EXTENSIONS,
                    ...$extensions,
                ],
                $executables,
            ),
        );

        $requirements = $checker->check();

        $archive = $requirements[12] ?? null;

        self::assertSame(
            [
                'archive extraction',
                $met,
                'Install the PHP extension "zip", or "unzip" or "7z" on the PATH.',
                true,
            ],
            [
                $archive?->name,
                $archive?->met,
                $archive?->hint,
                $archive?->required,
            ],
            'The extension or either executable should be enough, and none of them should be reported.',
        );
    }

    public function testChecksPhpItsExtensionsAndTheDirectoryInOrder(): void
    {
        $platform = new FakePlatform();
        $requirements = (new RequirementChecker($platform))->check('/srv/app');

        self::assertSame(
            [
                [
                    'PHP 8.4.1',
                    true,
                    'PHP 8.3.0 or higher is required.',
                    true,
                ],
                [
                    'PHP version allowed by every dependency',
                    true,
                    'Some dependencies do not allow PHP 8.4.1 yet; pass "--ignore-platform-req=php" if Composer refuses it.',
                    false,
                ],
                [
                    'ext-ctype',
                    true,
                    'Install or enable the PHP extension "ctype".',
                    true,
                ],
                [
                    'ext-dom',
                    true,
                    'Install or enable the PHP extension "dom".',
                    true,
                ],
                [
                    'ext-filter',
                    true,
                    'Install or enable the PHP extension "filter".',
                    true,
                ],
                [
                    'ext-iconv',
                    true,
                    'Install or enable the PHP extension "iconv".',
                    true,
                ],
                [
                    'ext-intl',
                    true,
                    'Install or enable the PHP extension "intl".',
                    true,
                ],
                [
                    'ext-mbstring',
                    true,
                    'Install or enable the PHP extension "mbstring".',
                    true,
                ],
                [
                    'ext-openssl',
                    true,
                    'Install or enable the PHP extension "openssl".',
                    true,
                ],
                [
                    'ext-pdo',
                    true,
                    'Install or enable the PHP extension "pdo".',
                    true,
                ],
                [
                    'ext-pdo_sqlite',
                    true,
                    'Install or enable the PHP extension "pdo_sqlite".',
                    true,
                ],
                [
                    'ext-tokenizer',
                    true,
                    'Install or enable the PHP extension "tokenizer".',
                    true,
                ],
                [
                    'archive extraction',
                    true,
                    'Install the PHP extension "zip", or "unzip" or "7z" on the PATH.',
                    true,
                ],
                [
                    'writable directory',
                    true,
                    '"/srv/app" cannot be created or written.',
                    true,
                ],
            ],
            self::rows($requirements),
            'Every requirement should be reported once, with its hint, in a fixed order.',
        );
        self::assertSame(
            ['/srv/app'],
            $platform->directories,
            'The directory of the project should be the one checked.',
        );
    }

    /**
     * @param list<string> $ignored Platform requirements Composer is told to ignore.
     * @param list<string> $checked Names of the requirements that are still checked.
     */
    #[DataProviderExternal(RequirementCheckerProvider::class, 'ignoredRequirements')]
    public function testIgnoredPlatformRequirementsAreMatchedAsComposerMatchesThem(array $ignored, array $checked): void
    {
        $checker = new RequirementChecker(new FakePlatform('8.6.0'));

        self::assertSame(
            $checked,
            array_map(
                static fn(Requirement $requirement): string => $requirement->name,
                $checker->check(null, true, $ignored),
            ),
            'Only what Composer would ignore should be left out; no directory was given.',
        );
    }

    public function testMissingExtensionAndDirectoryAreReportedAsNotMet(): void
    {
        $checker = new RequirementChecker(
            new FakePlatform(
                '8.4.1',
                [
                    'ctype',
                    'zip',
                ],
                [],
                false,
            ),
        );

        $unmet = [];

        $requirements = $checker->check('/srv/app');

        foreach ($requirements as $requirement) {
            if (!$requirement->met) {
                $unmet[] = $requirement->name;
            }
        }

        self::assertSame(
            [
                'ext-dom',
                'ext-filter',
                'ext-iconv',
                'ext-intl',
                'ext-mbstring',
                'ext-openssl',
                'ext-pdo',
                'ext-pdo_sqlite',
                'ext-tokenizer',
                'writable directory',
            ],
            $unmet,
            'Everything the machine lacks should be reported, and nothing it has.',
        );
    }

    public function testPhpOfAnotherComposerIsNotChecked(): void
    {
        $checker = new RequirementChecker(new FakePlatform('5.6.0', []));

        self::assertSame(
            [],
            $checker->check(null, false),
            'Nothing should be checked when another PHP runs Composer and no directory is given.',
        );
    }

    #[DataProviderExternal(RequirementCheckerProvider::class, 'phpVersions')]
    public function testPhpVersionHasAMinimumAndAWarningForVersionsDependenciesDoNotAllow(
        string $version,
        bool $supported,
        bool $allowed,
    ): void {
        $requirements = (new RequirementChecker(new FakePlatform($version)))->check();

        self::assertSame(
            [
                [
                    "PHP {$version}",
                    $supported,
                    true,
                ],
                [
                    'PHP version allowed by every dependency',
                    $allowed,
                    false,
                ],
            ],
            [
                [
                    $requirements[0]->name ?? null,
                    $requirements[0]->met ?? null,
                    $requirements[0]->required ?? null,
                ],
                [
                    $requirements[1]->name ?? null,
                    $requirements[1]->met ?? null,
                    $requirements[1]->required ?? null,
                ],
            ],
            'The minimum should be required, and a version dependencies do not allow should only warn.',
        );
    }

    public function testToolsOfALayerAreCheckedInTheOrderTheManifestNamesThem(): void
    {
        $checker = new RequirementChecker(new FakePlatform('8.4.1', [], ['npm']));

        self::assertSame(
            [
                [
                    'npm',
                    true,
                    'The layer "assets" needs "npm" on the PATH.',
                    true,
                ],
                [
                    'docker',
                    false,
                    'The layer "assets" needs "docker" on the PATH.',
                    true,
                ],
            ],
            self::rows($checker->tools(new Layer('acme/layers', 'assets', 'Assets.', ['npm', 'docker']))),
            'Each executable should be one required row with its hint.',
        );
    }

    /**
     * Returns the requirements as plain rows.
     *
     * @param list<Requirement> $requirements Results of a check.
     *
     * @return list<array{string, bool, string, bool}>
     */
    private static function rows(array $requirements): array
    {
        return array_map(
            static fn(Requirement $requirement): array => [
                $requirement->name,
                $requirement->met,
                $requirement->hint,
                $requirement->required,
            ],
            $requirements,
        );
    }
}
