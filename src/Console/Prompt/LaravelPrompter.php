<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console\Prompt;

use yii2\framework\installer\Project\Layer;

use function array_flip;
use function array_intersect_key;
use function array_map;
use function array_values;
use function count;
use function Laravel\Prompts\multiselect;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/**
 * Asks with boxed prompts that are driven with the keyboard: typing and the arrow keys.
 *
 * Needs a terminal that can be switched to raw input, so it is used on Linux and macOS only. A question about a layer
 * lists every layer it offers at once, as far as the height of the terminal allows.
 */
final class LaravelPrompter implements Prompter
{
    public function directory(): string
    {
        return text(
            label: 'Where should the project be created?',
            placeholder: 'E.g. shop',
            required: 'The directory must not be empty.',
            hint: 'A new directory, or an empty one.',
        );
    }

    public function layer(string $package, array $layers, string|null $default, string $summary = ''): Layer|null
    {
        $options = self::options($layers);

        // an empty string names no layer: a project that selects it takes none.
        $options[''] = 'none';

        $chosen = select(
            label: $summary === '' ? "Which layer of {$package} do you want?" : $summary,
            options: $options,
            default: $default ?? '',
            // every layer stays on the screen, so none is hidden behind a scroll.
            scroll: count($options),
            hint: $summary === ''
                ? '"none" leaves the package out of the project.'
                : "Layers of {$package}; \"none\" adds none of them.",
        );

        return $layers[$chosen] ?? null;
    }

    public function layers(string $package, array $layers, array $defaults, string $summary): array
    {
        $chosen = multiselect(
            label: $summary === '' ? "Which layers of {$package} do you want?" : $summary,
            options: self::options($layers),
            default: $defaults,
            scroll: count($layers),
            hint: "Layers of {$package}; the space bar selects one, and none selected adds none.",
        );

        return array_values(array_intersect_key($layers, array_flip($chosen)));
    }

    public function name(string $default): string
    {
        return text(
            label: 'What is the Composer package name of the project?',
            default: $default,
            required: true,
            hint: 'In the form vendor/name.',
        );
    }

    /**
     * Returns the options of a question about layers: each name with its summary, or the name alone.
     *
     * @param array<string, Layer> $layers Layers keyed by name.
     *
     * @return array<string, string> Labels keyed by layer name.
     */
    private static function options(array $layers): array
    {
        return array_map(
            static fn(Layer $layer): string => $layer->summary === ''
                ? $layer->name
                : "{$layer->name}: {$layer->summary}",
            $layers,
        );
    }
}
