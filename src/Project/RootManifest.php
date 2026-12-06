<?php

declare(strict_types=1);

namespace yii2\framework\installer\Project;

use function array_map;
use function json_encode;
use function ksort;

/**
 * Builds the root `composer.json` of a new project: the base application, the chosen layers and the settings Composer
 * and Yii need to install and run them.
 */
final class RootManifest
{
    /**
     * Returns the manifest as the array Composer reads.
     *
     * @param string $name Composer package name of the project, for example `acme/app`.
     * @param list<Layer> $layers Layers the project adds, in the order they are applied.
     *
     * @return array<string, mixed> Root `composer.json` of the project.
     */
    public static function build(string $name, array $layers): array
    {
        $require = [
            'php' => '>=8.3',
            'php-forge/scaffold' => Catalogue::SCAFFOLD_CONSTRAINT,
            Catalogue::BASE_PACKAGE => Catalogue::BASE_CONSTRAINT,
        ];
        $plugins = [
            'php-forge/scaffold' => true,
            'yiisoft/yii2-composer' => true,
        ];

        foreach ($layers as $layer) {
            $require[$layer->package] = $layer->constraint;

            foreach ($layer->plugins as $plugin) {
                $plugins[$plugin] = true;
            }
        }

        ksort($require);
        ksort($plugins);

        return [
            'name' => $name,
            'type' => 'project',
            'license' => 'proprietary',
            'minimum-stability' => 'dev',
            'prefer-stable' => true,
            'require' => $require,
            'autoload' => [
                'psr-4' => ['app\\' => 'src'],
            ],
            'extra' => [
                'scaffold' => [
                    // the base comes first; a layer that declares `extends` is applied after it in any case.
                    'allowed-packages' => [
                        Catalogue::BASE_PACKAGE,
                        ...array_map(static fn(Layer $layer): string => $layer->package, $layers),
                    ],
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
                'allow-plugins' => $plugins,
                'sort-packages' => true,
            ],
            'scripts' => [
                // the installer runs this script once, after the first install.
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
     * @param list<Layer> $layers Layers the project adds, in the order they are applied.
     *
     * @return string Pretty-printed JSON document that ends with a line break.
     */
    public static function encode(string $name, array $layers): string
    {
        return json_encode(
            self::build($name, $layers),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        ) . "\n";
    }
}
