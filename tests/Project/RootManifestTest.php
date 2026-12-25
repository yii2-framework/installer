<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Project;

use PHPUnit\Framework\Attributes\{CoversClass, DataProviderExternal, RequiresOperatingSystem};
use PHPUnit\Framework\TestCase;
use stdClass;
use yii2\framework\installer\Project\RootManifest;
use yii2\framework\installer\tests\Provider\RootManifestProvider;

use function array_key_exists;
use function bin2hex;
use function chmod;
use function file_get_contents;
use function file_put_contents;
use function is_array;
use function is_file;
use function json_decode;
use function json_encode;
use function random_bytes;
use function sys_get_temp_dir;
use function unlink;

/**
 * Unit tests for {@see RootManifest}: the root `composer.json` of a new project, the packages taken out of it and
 * the scripts it defines.
 *
 * {@see RootManifestProvider} for test case data providers.
 */
#[CoversClass(RootManifest::class)]
final class RootManifestTest extends TestCase
{
    /**
     * Temporary `composer.json` of the test.
     */
    private string $file = '';

    #[DataProviderExternal(RootManifestProvider::class, 'autoloads')]
    public function testAutoloadRulesJoinTheOnesTheProjectHas(string $content, string $expected): void
    {
        file_put_contents($this->file, $content);

        self::assertSame(
            [
                true,
                $expected,
            ],
            [
                RootManifest::autoload($this->file, ['app\\' => '']),
                file_get_contents($this->file),
            ],
            'The rule should be added and the rest of the file kept.',
        );
    }

    public function testAutoloadRulesOfAMissingManifestAreReported(): void
    {
        self::assertFalse(
            RootManifest::autoload($this->file, ['app\\' => '']),
            "A file that does not exist should give 'false'.",
        );
    }

    public function testBaseProjectRequiresNothingAndAllowsOnlyTheStarterAndItsPlugins(): void
    {
        $manifest = RootManifest::build('acme/app');

        self::assertEquals(
            new stdClass(),
            $manifest['require'] ?? null,
            "Nothing should be required before Composer requires it: 'require' must be an empty object.",
        );
        self::assertSame(
            [
                'acme/app',
                'project',
                'dev',
                true,
                false,
                ['psr-4' => ['app\\' => 'src']],
                ['allowed-packages' => ['yii2-framework/starter']],
                [
                    'allow-plugins' => [
                        'php-forge/scaffold' => true,
                        'yiisoft/yii2-composer' => true,
                    ],
                    'sort-packages' => true,
                ],
                [
                    'setPermission' => [
                        [
                            'runtime' => '0775',
                            'public/assets' => '0775',
                            'yii' => '0755',
                        ],
                    ],
                ],
                ['generateCookieValidationKey' => ['config/params.php']],
                [
                    'post-create-project-cmd' => [
                        'yii\\composer\\Installer::postCreateProject',
                        'yii\\composer\\Installer::postInstall',
                    ],
                    'post-install-cmd' => ['yii\\composer\\Installer::postInstall'],
                    'post-update-cmd' => ['yii\\composer\\Installer::postInstall'],
                ],
            ],
            [
                $manifest['name'] ?? null,
                $manifest['type'] ?? null,
                $manifest['minimum-stability'] ?? null,
                $manifest['prefer-stable'] ?? null,
                array_key_exists('repositories', $manifest),
                $manifest['autoload'] ?? null,
                self::at($manifest, 'extra', 'scaffold'),
                $manifest['config'] ?? null,
                self::at($manifest, 'extra', 'yii\\composer\\Installer::postCreateProject'),
                self::at($manifest, 'extra', 'yii\\composer\\Installer::postInstall'),
                $manifest['scripts'] ?? null,
            ],
            'The settings, the allowed provider, the two plugins and the Yii installer scripts should be all it holds.',
        );
    }

    public function testEncodedManifestIsPrettyJsonThatComposerCanRead(): void
    {
        $repositories = ['/srv/starter'];

        $json = RootManifest::encode('acme/app', $repositories);

        self::assertStringStartsWith(
            "{\n    \"name\": \"acme/app\",\n",
            $json,
            'The document should be pretty-printed.',
        );
        self::assertStringEndsWith(
            "}\n",
            $json,
            'The document should end with a line break.',
        );
        self::assertStringContainsString(
            "\"url\": \"/srv/starter\"\n        }\n    ],\n    \"require\": {},\n",
            $json,
            "Slashes should not be escaped, and 'require' should be an empty object after the repositories.",
        );
        self::assertEquals(
            json_decode((string) json_encode(RootManifest::build('acme/app', $repositories))),
            json_decode($json),
            'The document should decode to the manifest.',
        );
    }

    #[DataProviderExternal(RootManifestProvider::class, 'paths')]
    public function testRelativePathIsTakenFromTheWorkingDirectory(string $path, string $expected): void
    {
        self::assertSame($expected, RootManifest::absolute($path), 'Only a relative path should change.');
    }

    public function testRemovedPackagesLeaveTheRestOfTheFileAsItWas(): void
    {
        file_put_contents(
            $this->file,
            <<<JSON
            {
                "name": "acme/app",
                "require": {
                    "acme/theme": "^1.0",
                    "yii2-framework/starter": "^0.1@dev",
                    "yii2-framework/starter-frontend": "^0.1@dev",
                    "yii2-framework/starter-runtime": "^0.1@dev"
                },
                "extra": {
                    "scaffold": {
                        "allowed-packages": ["yii2-framework/starter"]
                    }
                }
            }

            JSON,
        );

        self::assertTrue(
            RootManifest::remove($this->file, ['yii2-framework/starter-runtime', 'acme/missing', 'acme/theme']),
            'The file should be edited.',
        );
        self::assertSame(
            <<<JSON
            {
                "name": "acme/app",
                "require": {
                    "yii2-framework/starter": "^0.1@dev",
                    "yii2-framework/starter-frontend": "^0.1@dev"
                },
                "extra": {
                    "scaffold": {
                        "allowed-packages": ["yii2-framework/starter"]
                    }
                }
            }

            JSON,
            file_get_contents($this->file),
            'Only the required packages should go, and a package that is not required should be skipped.',
        );
    }

    public function testRepositoriesAreListedAsPathRepositoriesInTheGivenOrder(): void
    {
        $manifest = RootManifest::build('acme/app', ['/srv/starter', '/srv/starter-runtime']);

        self::assertSame(
            [
                ['type' => 'path', 'url' => '/srv/starter'],
                ['type' => 'path', 'url' => '/srv/starter-runtime'],
            ],
            $manifest['repositories'] ?? null,
            'Each directory should be one path repository, with the default symlink option.',
        );
    }

    /**
     * @param string|null $content Content of `composer.json`, or `null` for no file.
     * @param bool $defined Whether `post-migrate-cmd` has a command to run.
     */
    #[DataProviderExternal(RootManifestProvider::class, 'scripts')]
    public function testScriptIsDefinedOnceItHasACommand(string|null $content, bool $defined): void
    {
        if ($content !== null) {
            file_put_contents($this->file, $content);
        }

        self::assertSame(
            $defined,
            RootManifest::hasScript($this->file, 'post-migrate-cmd'),
            'Only a script Composer can run should count as defined.',
        );
    }

    /**
     * @param string|null $content Content of `composer.json`, or `null` for a file that does not exist.
     */
    #[DataProviderExternal(RootManifestProvider::class, 'uneditable')]
    public function testUneditableManifestIsReportedAndLeftAsItWas(string|null $content): void
    {
        if ($content !== null) {
            file_put_contents($this->file, $content);
        }

        self::assertSame(
            [
                false,
                $content,
            ],
            [
                RootManifest::remove($this->file, ['acme/theme']),
                is_file($this->file) ? file_get_contents($this->file) : null,
            ],
            "The edit should report 'false' and leave the file untouched.",
        );
    }

    #[RequiresOperatingSystem('Linux|Darwin')]
    public function testUnwritableManifestIsReported(): void
    {
        file_put_contents($this->file, "{\n    \"require\": {\n        \"acme/theme\": \"^1.0\"\n    }\n}\n");
        chmod($this->file, 0o444);

        $removed = RootManifest::remove($this->file, ['acme/theme']);

        chmod($this->file, 0o644);

        self::assertFalse(
            $removed,
            "A file that cannot be written should give 'false'.",
        );
    }

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/yii-installer-root-' . bin2hex(random_bytes(6)) . '.json';
    }

    protected function tearDown(): void
    {
        if (is_file($this->file)) {
            unlink($this->file);
        }
    }

    /**
     * Returns the value under a path of keys, or `null` when a step is missing.
     */
    private static function at(mixed $value, string ...$keys): mixed
    {
        foreach ($keys as $key) {
            $value = is_array($value) ? ($value[$key] ?? null) : null;
        }

        return $value;
    }
}
