<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console\Prompt;

use yii2\framework\installer\Project\Layer;

use function array_map;
use function count;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/**
 * Asks with boxed prompts that are driven with the keyboard: typing and the arrow keys.
 *
 * Needs a terminal that can be switched to raw input, so it is used on Linux and macOS only. A question about a layer
 * lists every layer of the package at once, as far as the height of the terminal allows.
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

    public function layer(string $package, array $layers, string|null $default): Layer|null
    {
        $options = array_map(
            static fn(Layer $layer): string => $layer->summary === ''
                ? $layer->name
                : "{$layer->name}: {$layer->summary}",
            $layers,
        );

        // an empty string names no layer: a project that selects it takes none.
        $options[''] = 'none';

        $chosen = select(
            label: "Which layer of {$package} do you want?",
            options: $options,
            default: $default ?? '',
            // every layer stays on the screen, so none is hidden behind a scroll.
            scroll: count($options),
            hint: '"none" leaves the package out of the project.',
        );

        return $layers[$chosen] ?? null;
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
}
