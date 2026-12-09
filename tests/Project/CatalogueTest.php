<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Project;

use PHPUnit\Framework\Attributes\{CoversClass, DataProviderExternal};
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;
use yii2\framework\installer\Project\{Catalogue, JsonFile};
use yii2\framework\installer\tests\Provider\CatalogueProvider;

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
 * Unit tests for {@see Catalogue}: what the installer reads from the base application installed in a project.
 *
 * {@see CatalogueProvider} for test case data providers.
 */
#[CoversClass(Catalogue::class)]
#[CoversClass(JsonFile::class)]
final class CatalogueTest extends TestCase
{
    /**
     * Temporary project directory of the test.
     */
    private string $workspace = '';

    /**
     * @param array<string, string> $files Contents keyed by the path of each file inside the base application.
     * @param list<string> $expected Packages of layers.
     */
    #[DataProviderExternal(CatalogueProvider::class, 'layerPackages')]
    public function testLayerPackagesAreReadFromTheInstalledBaseApplication(array $files, array $expected): void
    {
        $this->install($files);

        self::assertSame(
            $expected,
            Catalogue::layerPackages($this->workspace),
            'The packages should keep the order of the file, without entries that are not names.',
        );
    }

    /**
     * @param array<string, string> $files Contents keyed by the path of each file inside the base application.
     */
    #[DataProviderExternal(CatalogueProvider::class, 'phpConstraints')]
    public function testPhpConstraintIsReadFromTheInstalledBaseApplication(array $files, string|null $expected): void
    {
        $this->install($files);

        self::assertSame(
            $expected,
            Catalogue::phpConstraint($this->workspace),
            "Only a 'php' constraint that can be read should be returned.",
        );
    }

    public function testThrowUnexpectedValueExceptionForALayersFileThatIsNotAnObject(): void
    {
        $this->install(['layers.json' => '"text"']);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('/vendor/yii2-framework/starter/layers.json" is not a JSON object.');

        Catalogue::layerPackages($this->workspace);
    }

    protected function setUp(): void
    {
        $this->workspace = sys_get_temp_dir() . '/yii-installer-catalogue-' . bin2hex(random_bytes(6));

        mkdir($this->workspace);
    }

    protected function tearDown(): void
    {
        self::remove($this->workspace);
    }

    /**
     * Installs the base application into the project with the given files, unless there is none.
     *
     * @param array<string, string> $files Contents keyed by the path of each file inside the base application.
     */
    private function install(array $files): void
    {
        $root = "{$this->workspace}/vendor/yii2-framework/starter";

        if ($files !== []) {
            mkdir($root, 0o777, true);
        }

        foreach ($files as $file => $content) {
            file_put_contents("{$root}/{$file}", $content);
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
