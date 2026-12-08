<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Project;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use yii2\framework\installer\Project\{Catalogue, Layer, RootManifest};

use function array_keys;
use function is_array;
use function json_decode;

/**
 * Unit tests for {@see RootManifest} and {@see Catalogue}: the root `composer.json` of a new project.
 */
#[CoversClass(Catalogue::class)]
#[CoversClass(Layer::class)]
#[CoversClass(RootManifest::class)]
final class RootManifestTest extends TestCase
{
    public function testBaseProjectRequiresTheStarterAndAllowsOnlyItsPlugins(): void
    {
        $manifest = RootManifest::build('acme/app', []);

        self::assertSame(
            [
                'acme/app',
                'project',
                'dev',
                true,
                [
                    'php' => '>=8.3',
                    'php-forge/scaffold' => '^0.4',
                    'yii2-framework/starter' => '^0.1@dev',
                ],
                ['psr-4' => ['app\\' => 'src']],
                ['allowed-packages' => ['yii2-framework/starter']],
                [
                    'allow-plugins' => [
                        'php-forge/scaffold' => true,
                        'yiisoft/yii2-composer' => true],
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
                $manifest['require'] ?? null,
                $manifest['autoload'] ?? null,
                self::at($manifest, 'extra', 'scaffold'),
                $manifest['config'] ?? null,
                self::at($manifest, 'extra', 'yii\\composer\\Installer::postCreateProject'),
                self::at($manifest, 'extra', 'yii\\composer\\Installer::postInstall'),
                $manifest['scripts'] ?? null,
            ],
            'The base project should require the starter and the scaffold plugin, allow the two plugins it needs, and '
            . 'carry the Yii installer settings and scripts.',
        );
    }
    public function testBootstrapIsTheRecommendedLayerAndALayerIsNotRecommendedUnlessToldSo(): void
    {
        self::assertSame(
            [
                true,
                false,
            ],
            [
                Catalogue::layer('bootstrap')->recommended,
                (new Layer('plain', 'acme/plain', '^1.0', 'Plain layer.'))->recommended,
            ],
            'Only a layer declared as recommended should be offered already chosen.',
        );
    }

    public function testEncodedManifestIsPrettyJsonThatComposerCanRead(): void
    {
        $json = RootManifest::encode('acme/app', [Catalogue::layer('bootstrap')]);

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
            '"yii2-framework/starter-bootstrap": "^0.1@dev"',
            $json,
            'Slashes should not be escaped.',
        );
        self::assertSame(
            RootManifest::build('acme/app', [Catalogue::layer('bootstrap')]),
            json_decode($json, true, flags: JSON_THROW_ON_ERROR),
            'The document should decode to the manifest.',
        );
    }

    public function testLayersAreRequiredListedAfterTheBaseAndTheirPluginsAllowed(): void
    {
        $extra = new Layer('extra', 'acme/extra', '^1.0', 'Extra.', ['acme/a-plugin', 'php-forge/foxy']);

        $manifest = RootManifest::build('acme/app', [Catalogue::layer('bootstrap'), $extra]);

        self::assertSame(
            [
                [
                    'acme/extra' => '^1.0',
                    'php' => '>=8.3',
                    'php-forge/scaffold' => '^0.4',
                    'yii2-framework/starter' => '^0.1@dev',
                    'yii2-framework/starter-bootstrap' => '^0.1@dev',
                ],
                [
                    'yii2-framework/starter',
                    'yii2-framework/starter-bootstrap',
                    'acme/extra',
                ],
                [
                    'acme/a-plugin' => true,
                    'php-forge/foxy' => true,
                    'php-forge/scaffold' => true,
                    'yiisoft/yii2-composer' => true,
                ],
            ],
            [
                $manifest['require'] ?? null,
                self::at($manifest, 'extra', 'scaffold', 'allowed-packages'),
                self::at($manifest, 'config', 'allow-plugins'),
            ],
            'Each layer should be required, listed after the base in the given order, and its plugins allowed once.',
        );
    }

    public function testUnknownLayerIsRejectedWithTheAvailableOnes(): void
    {
        self::assertSame(
            [
                ['bootstrap'],
                'yii2-framework/starter-bootstrap',
                ['php-forge/foxy'],
                ['npm'],
            ],
            [
                array_keys(Catalogue::layers()),
                Catalogue::layer('bootstrap')->package,
                Catalogue::layer('bootstrap')->plugins,
                Catalogue::layer('bootstrap')->tools,
            ],
            'The catalogue should describe the Bootstrap layer.',
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'Unknown layer "tailwind". Available layers: bootstrap.',
        );

        Catalogue::layer('tailwind');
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
