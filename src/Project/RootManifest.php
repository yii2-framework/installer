<?php

declare(strict_types=1);

namespace yii2\framework\installer\Project;

use Closure;
use Composer\Json\JsonManipulator;
use Exception;
use stdClass;
use UnexpectedValueException;

use function array_map;
use function count;
use function file_get_contents;
use function file_put_contents;
use function getcwd;
use function in_array;
use function is_array;
use function json_encode;
use function preg_match;

/**
 * Builds the root `composer.json` of a new project, and reads and edits the one of a project that exists.
 *
 * The root requires no package and names no version: the installer adds each package with `composer require`, so
 * Composer picks the newest version compatible with what is installed and writes its constraint. Only the base
 * application is an allowed scaffold provider. A package of layers is allowed, with its layer, by
 * `vendor/bin/scaffold add`, which also writes what the layer needs into the manifest.
 */
final class RootManifest
{
    /**
     * Returns the path of a local package as Composer must read it: a relative path is taken from the working directory
     * of the installer, not from the project.
     *
     * @param string $path Path as given on the command line.
     *
     * @return string Absolute path.
     */
    public static function absolute(string $path): string
    {
        return preg_match('~^([/\\\\]|[A-Za-z]:)~', $path) === 1 ? $path : getcwd() . "/{$path}";
    }

    /**
     * Adds PSR-4 autoload rules to a project's `composer.json` and leaves the rest of the file as it is.
     *
     * A namespace that the project maps already keeps its paths, and the new one is searched after them.
     *
     * @param string $file Path of the `composer.json` of the project.
     * @param array<string, string> $rules Paths keyed by namespace.
     *
     * @throws UnexpectedValueException when the file is not a JSON object.
     *
     * @return bool `true` when the file was edited and written.
     */
    public static function autoload(string $file, array $rules): bool
    {
        $autoload = JsonFile::decode($file)['autoload'] ?? null;
        $declared = is_array($autoload) ? $autoload['psr-4'] ?? null : null;
        $declared = is_array($declared) ? $declared : [];

        foreach ($rules as $namespace => $path) {
            $paths = (array) ($declared[$namespace] ?? []);

            if (!in_array($path, $paths, true)) {
                $paths[] = $path;
            }

            $declared[$namespace] = count($paths) === 1 ? $path : $paths;
        }

        return self::edit(
            $file,
            static fn(JsonManipulator $manipulator): bool => $manipulator->addSubNode('autoload', 'psr-4', $declared),
        );
    }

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
     * Tells whether a project's `composer.json` defines a Composer script.
     *
     * @param string $file Path of the `composer.json` of the project.
     * @param string $name Name of the script, for example `post-migrate-cmd`.
     *
     * @throws UnexpectedValueException when the file is not a JSON object.
     *
     * @return bool `true` when the script has a command to run; `false` when it has none, or the file does not exist.
     */
    public static function hasScript(string $file, string $name): bool
    {
        $scripts = JsonFile::decode($file)['scripts'] ?? null;

        // Composer refuses to run a script without commands as it refuses one that is not defined.
        return is_array($scripts) && ($scripts[$name] ?? []) !== [];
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
        return self::edit(
            $file,
            static function (JsonManipulator $manipulator) use ($packages): bool {
                foreach ($packages as $package) {
                    if (!$manipulator->removeLink('require', $package)) {
                        return false;
                    }
                }

                return true;
            },
        );
    }

    /**
     * Edits a `composer.json` in place, keeping its formatting.
     *
     * @param string $file Path of the file.
     * @param Closure(JsonManipulator): bool $change Makes the change and tells whether it could.
     *
     * @return bool `true` when the file was read, changed and written.
     */
    private static function edit(string $file, Closure $change): bool
    {
        $contents = @file_get_contents($file);

        if ($contents === false) {
            return false;
        }

        try {
            $manipulator = new JsonManipulator($contents);

            if (!$change($manipulator)) {
                return false;
            }
        } catch (Exception) {
            return false;
        }

        return @file_put_contents($file, $manipulator->getContents()) !== false;
    }
}
