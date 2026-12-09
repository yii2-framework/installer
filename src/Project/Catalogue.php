<?php

declare(strict_types=1);

namespace yii2\framework\installer\Project;

use UnexpectedValueException;

use function array_filter;
use function array_values;
use function is_array;
use function is_string;

/**
 * Names the base application every project is built from, and reads from it, once Composer has installed it, what the
 * installer needs to know about the rest.
 *
 * Nothing else is fixed here: Composer picks the version of every package, each package declares its own PHP and
 * extension requirements, and the layers of a package come from its scaffold manifest.
 */
final class Catalogue
{
    /**
     * Composer package of the base application.
     */
    public const string BASE_PACKAGE = 'yii2-framework/starter';

    /**
     * File in the root of the base application that lists, under `packages`, the packages that offer layers for it.
     */
    private const string LAYERS_FILE = 'layers.json';

    /**
     * Returns the packages of layers that the base application installed in a project lists, in the order a project
     * is asked about them.
     *
     * Entries of `packages` that are not strings are left out.
     *
     * @param string $project Directory of the project, which holds `vendor/`.
     *
     * @throws UnexpectedValueException when `layers.json` is not a JSON object.
     *
     * @return list<string> Composer package names; empty when the base application is not installed, ships no
     * `layers.json`, or lists no package.
     */
    public static function layerPackages(string $project): array
    {
        $packages = JsonFile::decode(self::path($project, self::LAYERS_FILE))['packages'] ?? null;

        return is_array($packages) ? array_values(array_filter($packages, is_string(...))) : [];
    }

    /**
     * Returns the PHP versions that the base application installed in a project requires.
     *
     * @param string $project Directory of the project, which holds `vendor/`.
     *
     * @return string|null Constraint of `php` in the `require` of its `composer.json`, for example `>=8.3`; `null` when
     * the file is missing or cannot be read, or names no PHP constraint.
     */
    public static function phpConstraint(string $project): string|null
    {
        try {
            $require = JsonFile::decode(self::path($project, 'composer.json'))['require'] ?? null;
        } catch (UnexpectedValueException) {
            return null;
        }

        $php = is_array($require) ? $require['php'] ?? null : null;

        return is_string($php) ? $php : null;
    }

    /**
     * Returns the path of a file of the base application installed in a project.
     *
     * @param string $project Directory of the project.
     * @param string $file Path of the file inside the package.
     *
     * @return string Path of the file.
     */
    private static function path(string $project, string $file): string
    {
        return "{$project}/vendor/" . self::BASE_PACKAGE . "/{$file}";
    }
}
