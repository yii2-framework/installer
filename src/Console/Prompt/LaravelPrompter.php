<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console\Prompt;

use Laravel\Prompts\Prompt;
use Laravel\Prompts\Themes\Default\{MultiSelectPromptRenderer, SelectPromptRenderer};
use yii2\framework\installer\Project\Layer;

use function array_flip;
use function array_intersect_key;
use function array_key_first;
use function array_map;
use function array_values;
use function count;
use function Laravel\Prompts\{confirm, text};

/**
 * Asks with boxed prompts that are driven with the keyboard: typing and the arrow keys.
 *
 * Needs a terminal that can be switched to raw input, so it is used on Linux and macOS only. A question about a layer
 * lists every layer it offers at once, as far as the height of the terminal allows, and once answered shows only the
 * chosen names.
 */
final class LaravelPrompter implements Prompter
{
    /**
     * Name of the theme that draws the questions about layers with the renderers of the default theme.
     */
    private const string THEME = 'yii-installer';

    /**
     * Creates the prompter and makes the prompts of the layers drawable.
     */
    public function __construct()
    {
        // a prompt is drawn by the renderer its theme maps to its exact class; the other prompts keep the default one.
        Prompt::addTheme(
            self::THEME,
            [
                ChosenSelectPrompt::class => SelectPromptRenderer::class,
                ChosenMultiSelectPrompt::class => MultiSelectPromptRenderer::class,
            ],
        );
        Prompt::theme(self::THEME);
    }

    public function confirm(string $question, string $hint): bool
    {
        return confirm(label: $question, default: false, hint: $hint);
    }

    public function directory(): string
    {
        return text(
            label: 'Project directory',
            placeholder: 'E.g. shop',
            required: 'The directory must not be empty.',
            hint: 'A new directory, or an empty one.',
        );
    }

    public function layer(string $package, array $layers, string|null $default, string $summary = ''): Layer|null
    {
        $first = $layers[array_key_first($layers)];
        $options = self::options($layers);

        // an empty string names no layer: a project that selects it takes none.
        $options[''] = 'none';

        /** @var int|string $chosen the options are keyed by layer name, and an empty string for "none". */
        $chosen = (new ChosenSelectPrompt(
            label: LayerQuestion::title($package, $first),
            options: $options,
            default: $default ?? '',
            // every layer stays on the screen, so none is hidden behind a scroll.
            scroll: count($options),
            hint: LayerQuestion::hint($package, $first, $summary, ''),
        ))->prompt();

        return $layers[$chosen] ?? null;
    }

    public function layers(string $package, array $layers, array $defaults, string $summary): array
    {
        $first = $layers[array_key_first($layers)];

        /** @var list<string> $chosen the options are keyed by layer name. */
        $chosen = (new ChosenMultiSelectPrompt(
            label: LayerQuestion::title($package, $first),
            options: self::options($layers),
            default: $defaults,
            scroll: count($layers),
            hint: LayerQuestion::hint($package, $first, $summary, 'The space bar selects; none adds none.'),
        ))->prompt();

        return array_values(array_intersect_key($layers, array_flip($chosen)));
    }

    public function name(string $default): string
    {
        return text(
            label: 'Composer package name',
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
