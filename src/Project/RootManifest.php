<?php

declare(strict_types=1);

namespace yii2\framework\installer\Project;

use Composer\Json\JsonManipulator;
use Exception;
use stdClass;

use function array_map;
use function file_get_contents;
use function file_put_contents;
use function json_encode;

/**
 * Builds the root `composer.json` of a new project, and takes packages out of it again.
 *
 * The root requires no package and names no version: the installer adds each package with `composer require`, so
 * Composer picks the newest version compatible with what is installed and writes its constraint. Only the base
 * application is an allowed scaffold provider. A package of layers is allowed, with its layer, by
 * `vendor/bin/scaffold add`, which also writes what the layer needs into the manifest.
 */
final class RootManifest
{
    /**
     * Returns the manifest as the array Composer reads.
     *
     * @param string $name Composer package name of the project, for example `acme/app`.
     * @param list<string> $repositories Directories of local packages, each added as a Composer path repository.
     *
     * @return array<string, mixed> Root `composer.json` of the project; `require` is an empty object.
     */
    public static function build(string $name, array $repositories = []): array
    {
        return [
            'name' => $name,
            'type' => 'project',
            'license' => 'proprietary',
            // settings, not versions: Composer may pick a development version where no stable one exists yet.
            'minimum-stability' => 'dev',
            'prefer-stable' => true,
            // a path repository is listed before Packagist, so its package is the one installed.
            ...($repositories === [] ? [] : [
                'repositories' => array_map(
                    static fn(string $path): array => ['type' => 'path', 'url' => $path],
                    $repositories,
                ),
            ]),
            'require' => new stdClass(),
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
     * @param list<string> $repositories Directories of local packages, each added as a Composer path repository.
     *
     * @return string Pretty-printed JSON document that ends with a line break.
     */
    public static function encode(string $name, array $repositories = []): string
    {
        return json_encode(
            self::build($name, $repositories),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        ) . "\n";
    }

    /**
     * Takes packages out of the `require` of a project's `composer.json` and leaves the rest of the file as it is.
     *
     * The file is edited the way `composer remove --no-update` edits it, so the constraints Composer wrote and the
     * changes of `vendor/bin/scaffold add` stay as they are.
     *
     * @param string $file Path of the `composer.json` of the project.
     * @param list<string> $packages Composer package names to take out; a package that is not required is skipped.
     *
     * @return bool `true` when the file was edited and written; `false` when it cannot be read or written, or is not a
     * JSON object whose `require` can be edited.
     */
    public static function remove(string $file, array $packages): bool
    {
        $contents = @file_get_contents($file);

        if ($contents === false) {
            return false;
        }

        try {
            $manipulator = new JsonManipulator($contents);

            foreach ($packages as $package) {
                if (!$manipulator->removeLink('require', $package)) {
                    return false;
                }
            }
        } catch (Exception) {
            return false;
        }

        return @file_put_contents($file, $manipulator->getContents()) !== false;
    }
}
