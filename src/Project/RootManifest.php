<?php

declare(strict_types=1);

namespace yii2\framework\installer\Project;

use function array_map;
use function json_encode;
use function ksort;

/**
 * Builds the root `composer.json` of a new project: the base application, the packages whose layers it takes, and the
 * settings Composer and Yii need to install and run them.
 *
 * Only the base application is an allowed scaffold provider. A package of layers is allowed, with its layer, by
 * `vendor/bin/scaffold add`, which also writes what the layer needs into the manifest.
 */
final class RootManifest
{
    /**
     * Returns the manifest as the array Composer reads.
     *
     * @param string $name Composer package name of the project, for example `acme/app`.
     * @param array<string, string> $packages Packages of layers the project requires, mapped to their version
     * constraints.
     * @param list<string> $repositories Directories of local packages, each added as a Composer path repository.
     *
     * @return array<string, mixed> Root `composer.json` of the project.
     */
    public static function build(string $name, array $packages = [], array $repositories = []): array
    {
        $require = [
            'php' => '>=8.3',
            'php-forge/scaffold' => Catalogue::SCAFFOLD_CONSTRAINT,
            Catalogue::BASE_PACKAGE => Catalogue::BASE_CONSTRAINT,
            ...$packages,
        ];

        ksort($require);

        return [
            'name' => $name,
            'type' => 'project',
            'license' => 'proprietary',
            'minimum-stability' => 'dev',
            'prefer-stable' => true,
            // a path repository is listed before Packagist, so its package is the one installed.
            ...($repositories === [] ? [] : [
                'repositories' => array_map(
                    static fn(string $path): array => ['type' => 'path', 'url' => $path],
                    $repositories,
                ),
            ]),
            'require' => $require,
            'autoload' => [
                'psr-4' => ['app\\' => 'src'],
            ],
            'extra' => [
                'scaffold' => [
                    'allowed-packages' => [Catalogue::BASE_PACKAGE],
                ],
                'yii\\composer\\Installer::postCreateProject' => [
                    'setPermission' => [
                        ['runtime' => '0775', 'public/assets' => '0775', 'yii' => '0755'],
                    ],
                ],
                'yii\\composer\\Installer::postInstall' => [
                    'generateCookieValidationKey' => ['config/params.php'],
                ],
            ],
            'config' => [
                'allow-plugins' => [
                    'php-forge/scaffold' => true,
                    'yiisoft/yii2-composer' => true,
                ],
                'sort-packages' => true,
            ],
            'scripts' => [
                // the installer runs this script once, after the last Composer run.
                'post-create-project-cmd' => [
                    'yii\\composer\\Installer::postCreateProject',
                    'yii\\composer\\Installer::postInstall',
                ],
                'post-install-cmd' => [
                    'yii\\composer\\Installer::postInstall',
                ],
                'post-update-cmd' => [
                    'yii\\composer\\Installer::postInstall',
                ],
            ],
        ];
    }

    /**
     * Returns the manifest as the content of `composer.json`.
     *
     * @param string $name Composer package name of the project.
     * @param array<string, string> $packages Packages of layers the project requires, mapped to their version
     * constraints.
     * @param list<string> $repositories Directories of local packages, each added as a Composer path repository.
     *
     * @return string Pretty-printed JSON document that ends with a line break.
     */
    public static function encode(string $name, array $packages = [], array $repositories = []): string
    {
        return json_encode(
            self::build($name, $packages, $repositories),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        ) . "\n";
    }
}
