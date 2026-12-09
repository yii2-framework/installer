<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Requirement;

use PHPUnit\Framework\Attributes\{CoversClass, DataProviderExternal};
use PHPUnit\Framework\TestCase;
use yii2\framework\installer\Project\Layer;
use yii2\framework\installer\Requirement\{Requirement, RequirementChecker};
use yii2\framework\installer\tests\Provider\RequirementCheckerProvider;
use yii2\framework\installer\tests\Support\FakePlatform;

use function array_map;

/**
 * Unit tests for {@see RequirementChecker} and {@see Requirement}: what the installer and a layer need from the
 * machine.
 *
 * {@see RequirementCheckerProvider} for test case data providers.
 */
#[CoversClass(Requirement::class)]
#[CoversClass(RequirementChecker::class)]
final class RequirementCheckerTest extends TestCase
{
    /**
     * @param list<string> $extensions Loaded extensions.
     * @param list<string> $executables Executables on the `PATH`.
     */
    #[DataProviderExternal(RequirementCheckerProvider::class, 'archiveTools')]
    public function testArchiveExtractionNeedsOneOfThreeTools(array $extensions, array $executables, bool $met): void
    {
        $checker = new RequirementChecker(new FakePlatform($extensions, $executables));

        self::assertSame(
            [
                [
                    'archive extraction',
                    $met,
                    'Install the PHP extension "zip", or "unzip" or "7z" on the PATH.',
                    Requirement::TOOLS,
                ],
            ],
            self::rows($checker->check()),
            'The extension or either executable should be enough, and none of them should be reported.',
        );
    }

    public function testChecksTheArchiveToolsAndTheDirectoryInOrder(): void
    {
        $platform = new FakePlatform([], [], false);
        $requirements = (new RequirementChecker($platform))->check('/srv/app');

        self::assertSame(
            [
                [
                    'archive extraction',
                    false,
                    'Install the PHP extension "zip", or "unzip" or "7z" on the PATH.',
                    Requirement::TOOLS,
                ],
                [
                    'writable directory',
                    false,
                    '"/srv/app" cannot be created or written.',
                    Requirement::PROJECT,
                ],
            ],
            self::rows($requirements),
            'Each requirement should be reported once, with its hint and group, in a fixed order.',
        );
        self::assertSame(
            ['/srv/app'],
            $platform->directories,
            'The directory of the project should be the one checked.',
        );
    }

    public function testComposerOfAnotherPhpLeavesOnlyTheDirectory(): void
    {
        $checker = new RequirementChecker(new FakePlatform([], []));

        self::assertSame(
            [
                [],
                [
                    [
                        'writable directory',
                        true,
                        '"/srv/app" cannot be created or written.',
                        Requirement::PROJECT,
                    ],
                ],
            ],
            [
                self::rows($checker->check(null, false)),
                self::rows($checker->check('/srv/app', false)),
            ],
            'Nothing of this PHP should be checked when another Composer runs.',
        );
    }

    public function testToolsOfALayerAreCheckedInTheOrderTheManifestNamesThem(): void
    {
        $checker = new RequirementChecker(new FakePlatform([], ['npm']));

        self::assertSame(
            [
                [
                    'npm',
                    true,
                    'The layer "assets" needs "npm" on the PATH.',
                    Requirement::TOOLS,
                ],
                [
                    'docker',
                    false,
                    'The layer "assets" needs "docker" on the PATH.',
                    Requirement::TOOLS,
                ],
            ],
            self::rows($checker->tools(new Layer('acme/layers', 'assets', 'Assets.', ['npm', 'docker']))),
            'Each executable should be one row with its hint.',
        );
    }

    /**
     * Returns the requirements as plain rows.
     *
     * @param list<Requirement> $requirements Results of a check.
     *
     * @return list<array{string, bool, string, string}>
     */
    private static function rows(array $requirements): array
    {
        return array_map(
            static fn(Requirement $requirement): array => [
                $requirement->name,
                $requirement->met,
                $requirement->hint,
                $requirement->group,
            ],
            $requirements,
        );
    }
}
