<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console\Prompt;

use InvalidArgumentException;
use Symfony\Component\Console\Style\SymfonyStyle;
use yii2\framework\installer\Project\Layer;

use function array_map;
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

    public function directory(): string
    {
        /** @var string $directory the validator accepts nothing else, and the question is asked again. */
        $directory = $this->io->ask(
            'Directory to create the project in',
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
    public function layer(string $package, array $layers, string|null $default): Layer|null
    {
        $choices = array_map(
            static fn(Layer $layer): string => $layer->summary === '' ? $layer->name : $layer->summary,
            $layers,
        );

        $choices['none'] = 'Leave the package out of the project.';

        /** @var int|string $chosen the question accepts only one of the choices, and returns its name. */
        $chosen = $this->io->choice(
            "Layer of {$package}",
            $choices,
            $default ?? 'none',
        );

        // `none` names no layer of the package.
        return $layers[$chosen] ?? null;
    }

    public function name(string $default): string
    {
        /** @var string $name an empty answer gives the default. */
        $name = $this->io->ask(
            'Composer package name of the project',
            $default,
        );

        return $name;
    }
}
