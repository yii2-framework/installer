<?php

declare(strict_types=1);

namespace yii2\framework\installer\Project;

use JsonException;
use UnexpectedValueException;

use function array_filter;
use function array_values;
use function file_get_contents;
use function is_array;
use function is_file;
use function is_string;
use function json_decode;
use function sprintf;

/**
 * Reads the layers that a package installed in a project declares in its scaffold manifest.
 *
 * The manifest is found as `php-forge/scaffold` finds it: the file that `extra.scaffold.manifest` of the package's
 * `composer.json` names, or `extra.scaffold` itself. Only what a person needs to choose a layer is read (its name,
 * `summary` and `requires-tools`); `php-forge/scaffold` validates the rest when the layer is added.
 */
final class ProviderManifest
{
    /**
     * Returns the layers of a package installed in a project.
     *
     * A layer whose `summary` is not a string gets an empty one, and the entries of `requires-tools` that are not
     * strings are left out.
     *
     * @param string $project Directory of the project, which holds `vendor/`.
     * @param string $package Composer package name, for example `yii2-framework/starter-frontend`.
     *
     * @throws UnexpectedValueException when the `composer.json` of the package or its manifest is not a JSON object,
     * or the manifest it names does not exist.
     *
     * @return array<string, Layer> Layers keyed by name, in the order the manifest declares them; empty when the
     * package is not installed or declares no layers.
     */
    public static function layers(string $project, string $package): array
    {
        $root = "{$project}/vendor/{$package}";

        $extra = self::decode("{$root}/composer.json")['extra'] ?? null;

        $scaffold = is_array($extra) ? $extra['scaffold'] ?? null : null;

        if (!is_array($scaffold)) {
            return [];
        }

        $file = $scaffold['manifest'] ?? null;

        $manifest = is_string($file)
            ? self::decode("{$root}/{$file}") ?? throw new UnexpectedValueException(
                sprintf(
                    'The scaffold manifest "%s" of "%s" does not exist.',
                    $file,
                    $package,
                ),
            )
            : $scaffold;

        $declared = $manifest['layers'] ?? null;
        $layers = [];

        foreach (is_array($declared) ? $declared : [] as $name => $body) {
            $body = is_array($body) ? $body : [];

            $summary = $body['summary'] ?? '';
            $tools = $body['requires-tools'] ?? [];

            $layers[(string) $name] = new Layer(
                $package,
                (string) $name,
                is_string($summary) ? $summary : '',
                is_array($tools) ? array_values(array_filter($tools, is_string(...))) : [],
            );
        }

        return $layers;
    }

    /**
     * Returns the JSON object a file holds.
     *
     * @param string $file Path of the file.
     *
     * @throws UnexpectedValueException when the file is not a JSON object.
     *
     * @return array<mixed>|null Decoded object, or `null` when the file does not exist.
     */
    private static function decode(string $file): array|null
    {
        if (!is_file($file)) {
            return null;
        }

        try {
            $data = json_decode(
                (string) file_get_contents($file),
                true,
                flags: JSON_THROW_ON_ERROR,
            );
        } catch (JsonException $e) {
            throw new UnexpectedValueException(
                sprintf(
                    '"%s" is not valid JSON: %s.',
                    $file,
                    $e->getMessage(),
                ),
                previous: $e,
            );
        }

        return is_array($data)
            ? $data
            : throw new UnexpectedValueException(
                sprintf(
                    '"%s" is not a JSON object.',
                    $file,
                ),
            );
    }
}
