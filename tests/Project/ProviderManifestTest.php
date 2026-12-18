<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Project;

use PHPUnit\Framework\Attributes\{CoversClass, DataProviderExternal};
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;
use yii2\framework\installer\Project\{JsonFile, Layer, ProviderManifest};
use yii2\framework\installer\tests\Provider\ProviderManifestProvider;

use function array_keys;
use function array_map;
use function array_values;
use function bin2hex;
use function file_put_contents;
use function is_dir;
use function mkdir;
use function random_bytes;
use function rmdir;
use function scandir;
use function sys_get_temp_dir;
use function unlink;

/**
 * Unit tests for {@see ProviderManifest}: the layers an installed package declares in its scaffold manifest.
 *
 * {@see ProviderManifestProvider} for test case data providers.
 */
#[CoversClass(JsonFile::class)]
#[CoversClass(Layer::class)]
#[CoversClass(ProviderManifest::class)]
final class ProviderManifestTest extends TestCase
{
    /**
     * Temporary project directory of the test.
     */
    private string $workspace = '';

    public function testLayersAreKeyedByNameAndKnowTheirPackage(): void
    {
        $this->install(
            <<<JSON
            {
                "extra": {
                    "scaffold": {
                        "layers": {
                            "nginx": {
                                "summary": "nginx."
                            },
                            "apache": {}
                        }
                    }
                }
            }
            JSON,
            null,
        );

        $layers = ProviderManifest::layers($this->workspace, 'acme/layers');

        self::assertSame(
            [
                ['nginx', 'apache'],
                ['acme/layers', 'acme/layers'],
            ],
            [
                array_map(static fn(Layer $layer): string => $layer->name, array_values($layers)),
                array_map(static fn(Layer $layer): string => $layer->package, array_values($layers)),
            ],
            'Order: as declared; package: the one read.',
        );
        self::assertSame(
            ['nginx', 'apache'],
            array_keys($layers),
            'Keys should be the layer names.',
        );
    }

    public function testLayerWithANameOnlyHasNoSummaryNoToolsNoGroupAndIsNotRecommended(): void
    {
        $layer = new Layer('acme/layers', 'plain');

        self::assertSame(
            ['', [], false, '', [], false, ''],
            [
                $layer->summary,
                $layer->tools,
                $layer->recommended,
                $layer->group,
                $layer->requiresGroups,
                $layer->multiple,
                $layer->groupSummary,
            ],
            'The optional properties should default to empty, one layer of the unnamed group and not recommended.',
        );
    }

    /**
     * @param list<array{string, string, list<string>, bool, string}> $expected Name, group, required groups, whether
     * the group takes several layers, and the summary of the group, of each layer.
     */
    #[DataProviderExternal(ProviderManifestProvider::class, 'groups')]
    public function testReadsTheGroupsOfTheLayers(string $manifest, array $expected): void
    {
        $this->install('{"extra": {"scaffold": {"manifest": "scaffold.json"}}}', $manifest);

        self::assertSame(
            $expected,
            array_values(
                array_map(
                    static fn(Layer $layer): array => [
                        $layer->name,
                        $layer->group,
                        $layer->requiresGroups,
                        $layer->multiple,
                        $layer->groupSummary,
                    ],
                    ProviderManifest::layers($this->workspace, 'acme/layers'),
                ),
            ),
            'Each layer should carry its group, the groups it requires and what its group declares, nothing malformed.',
        );
    }

    /**
     * @param list<array{string, string, list<string>, bool}> $expected Name, summary, tools and recommendation of each
     * layer.
     */
    #[DataProviderExternal(ProviderManifestProvider::class, 'layers')]
    public function testReadsTheLayersOfAnInstalledPackage(string|null $package, string|null $manifest, array $expected): void
    {
        if ($package !== null) {
            $this->install($package, $manifest);
        }

        self::assertSame(
            $expected,
            array_values(
                array_map(
                    static fn(Layer $layer): array => [$layer->name, $layer->summary, $layer->tools, $layer->recommended],
                    ProviderManifest::layers($this->workspace, 'acme/layers'),
                ),
            ),
            'Each layer should carry its name, summary, tools and recommendation, and nothing malformed.',
        );
    }

    #[DataProviderExternal(ProviderManifestProvider::class, 'unreadable')]
    public function testThrowUnexpectedValueExceptionForAnUnreadableManifest(
        string $package,
        string|null $manifest,
        string $message,
    ): void {
        $this->install($package, $manifest);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage($message);

        ProviderManifest::layers($this->workspace, 'acme/layers');
    }

    protected function setUp(): void
    {
        $this->workspace = sys_get_temp_dir() . '/yii-installer-manifest-' . bin2hex(random_bytes(6));

        mkdir($this->workspace);
    }

    protected function tearDown(): void
    {
        self::remove($this->workspace);
    }

    /**
     * Installs `acme/layers` into the project with the given `composer.json` and, when given, `scaffold.json`.
     */
    private function install(string $package, string|null $manifest): void
    {
        $root = "{$this->workspace}/vendor/acme/layers";

        mkdir($root, 0o777, true);
        file_put_contents("{$root}/composer.json", $package);

        if ($manifest !== null) {
            file_put_contents("{$root}/scaffold.json", $manifest);
        }
    }

    /**
     * Removes a directory of the test with everything in it.
     */
    private static function remove(string $path): void
    {
        foreach ((array) scandir($path) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            is_dir("{$path}/{$entry}") ? self::remove("{$path}/{$entry}") : unlink("{$path}/{$entry}");
        }

        rmdir($path);
    }
}
