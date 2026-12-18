<?php

declare(strict_types=1);

namespace yii2\framework\installer\Project;

use UnexpectedValueException;

use function array_filter;
use function array_values;
use function is_array;
use function is_string;
use function sprintf;

/**
 * Reads the layers that a package installed in a project declares in its scaffold manifest.
 *
 * The manifest is found as `php-forge/scaffold` finds it: the file that `extra.scaffold.manifest` of the package's
 * `composer.json` names, or `extra.scaffold` itself. Only what a person needs to choose a layer is read (its name,
 * `summary`, `requires-tools` and `recommended`); `php-forge/scaffold` validates the rest when the layer is added.
 */
final class ProviderManifest
{
    /**
     * Returns the layers of a package installed in a project.
     *
     * A layer whose `summary` or `group` is not a string gets an empty one, the entries of `requires-tools` and
     * `requires-groups` that are not strings are left out, and only a `recommended` or a `multiple` that is `true`
     * counts; a summary of a group that is not a string is empty too.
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

        $extra = JsonFile::decode("{$root}/composer.json")['extra'] ?? null;

        $scaffold = is_array($extra) ? $extra['scaffold'] ?? null : null;

        if (!is_array($scaffold)) {
            return [];
        }

        $file = $scaffold['manifest'] ?? null;

        $manifest = is_string($file)
            ? JsonFile::decode("{$root}/{$file}") ?? throw new UnexpectedValueException(
                sprintf(
                    'The scaffold manifest "%s" of "%s" does not exist.',
                    $file,
                    $package,
                ),
            )
            : $scaffold;

        $declared = $manifest['layers'] ?? null;
        $groups = $manifest['groups'] ?? null;
        $layers = [];

        foreach (is_array($declared) ? $declared : [] as $name => $body) {
            $body = is_array($body) ? $body : [];

            $summary = $body['summary'] ?? '';
            $tools = $body['requires-tools'] ?? [];
            $group = $body['group'] ?? '';
            $group = is_string($group) ? $group : '';
            $requires = $body['requires-groups'] ?? [];
            $options = is_array($groups) ? $groups[$group] ?? null : null;
            $options = is_array($options) ? $options : [];
            $question = $options['summary'] ?? '';

            $layers[(string) $name] = new Layer(
                $package,
                (string) $name,
                is_string($summary) ? $summary : '',
                is_array($tools) ? array_values(array_filter($tools, is_string(...))) : [],
                ($body['recommended'] ?? false) === true,
                $group,
                is_array($requires) ? array_values(array_filter($requires, is_string(...))) : [],
                ($options['multiple'] ?? false) === true,
                is_string($question) ? $question : '',
            );
        }

        return $layers;
    }
}
