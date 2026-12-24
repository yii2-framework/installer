<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console\Prompt;

use InvalidArgumentException;
use Symfony\Component\Console\Question\ChoiceQuestion;
use Symfony\Component\Console\Style\SymfonyStyle;
use yii2\framework\installer\Project\Layer;

use function array_flip;
use function array_intersect_key;
use function array_key_first;
use function array_map;
use function array_values;
use function implode;
use function is_string;

/**
 * Asks with plain questions that are answered by typing a line, which every terminal supports.
 */
final readonly class SymfonyPrompter implements Prompter
{
    /**
     * Creates the prompter.
     *
     * @param SymfonyStyle $io Reads the answers and prints the questions.
     */
    public function __construct(private SymfonyStyle $io) {}

    public function confirm(string $question, string $hint): bool
    {
        return $this->io->confirm(self::question($question, $hint), false);
    }

    public function directory(): string
    {
        /** @var string $directory the validator accepts nothing else, and the question is asked again. */
        $directory = $this->io->ask(
            self::question('Project directory', 'A new directory, or an empty one.'),
            null,
            // an answer that is empty or blank reaches the validator as `null`.
            static fn(mixed $answer): string => is_string($answer)
                ? $answer
                : throw new InvalidArgumentException('The directory must not be empty.'),
        );

        return $directory;
    }

    /**
     * The answer is the name of a layer, or `none` for no layer; a package should not name a layer `none`.
     */
    public function layer(string $package, array $layers, string|null $default, string $summary = ''): Layer|null
    {
        $first = $layers[array_key_first($layers)];
        $choices = self::choices($layers);

        $choices['none'] = $first->group === '' ? 'Leave the package out of the project.' : 'Add none of these layers.';

        /** @var int|string $chosen the question accepts only one of the choices, and returns its name. */
        $chosen = $this->io->choice(
            self::question(
                LayerQuestion::title($package, $first),
                LayerQuestion::hint($package, $first, $summary, ''),
            ),
            $choices,
            $default ?? 'none',
        );

        // `none` names no layer of the package.
        return $layers[$chosen] ?? null;
    }

    /**
     * The answer is a list of layer names separated by commas, or `none` for no layer.
     */
    public function layers(string $package, array $layers, array $defaults, string $summary): array
    {
        $first = $layers[array_key_first($layers)];
        $choices = self::choices($layers);

        $choices['none'] = 'Add none of these layers.';

        $question = new ChoiceQuestion(
            self::question(
                LayerQuestion::title($package, $first),
                LayerQuestion::hint($package, $first, $summary, 'Separate names with commas; "none" adds none.'),
            ),
            $choices,
            implode(',', $defaults === [] ? ['none'] : $defaults),
        );

        $question->setMultiselect(true);

        /** @var list<int|string> $chosen the question accepts only choices, and returns their names. */
        $chosen = $this->io->askQuestion($question);

        return array_values(array_intersect_key($layers, array_flip($chosen)));
    }

    public function name(string $default): string
    {
        /** @var string $name an empty answer gives the default. */
        $name = $this->io->ask(
            self::question('Composer package name', 'In the form vendor/name.'),
            $default,
        );

        return $name;
    }

    /**
     * Returns the choices of a question about layers: each summary, or the name of a layer without one.
     *
     * @param array<string, Layer> $layers Layers keyed by name.
     *
     * @return array<string, string> Choices keyed by layer name.
     */
    private static function choices(array $layers): array
    {
        return array_map(
            static fn(Layer $layer): string => $layer->summary === '' ? $layer->name : $layer->summary,
            $layers,
        );
    }

    /**
     * Returns the text of a question: its hint, and its title on the next line, where the answer is typed.
     *
     * @param string $title Title of the question.
     * @param string $hint What the answer is.
     *
     * @return string Question with its hint, which keeps the colour of a hint.
     */
    private static function question(string $title, string $hint): string
    {
        return "<comment>{$hint}</comment>\n {$title}";
    }
}
