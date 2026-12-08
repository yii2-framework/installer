<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console\Prompt;

use function array_filter;
use function array_keys;
use function array_map;
use function array_values;
use function Laravel\Prompts\multiselect;
use function Laravel\Prompts\text;

/**
 * Asks with boxed prompts that are driven with the keyboard: typing, the arrow keys and the space bar.
 *
 * Needs a terminal that can be switched to raw input, so it is used on Linux and macOS only.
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

    public function layers(array $layers): array
    {
        $chosen = multiselect(
            label: 'Which layers do you want to add?',
            options: array_map(static fn($layer): string => "{$layer->id}: {$layer->summary}", $layers),
            default: array_keys(array_filter($layers, static fn($layer): bool => $layer->recommended)),
            hint: 'Space toggles, Enter confirms. No layer means no styles.',
        );

        return array_values(array_map(static fn(int|string $id): string => (string) $id, $chosen));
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
