<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console\Prompt;

use InvalidArgumentException;
use Symfony\Component\Console\Style\SymfonyStyle;

use function is_string;
use function sprintf;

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

    public function layers(array $layers): array
    {
        $chosen = [];

        foreach ($layers as $layer) {
            if ($this->io->confirm(sprintf('Add the layer "%s"? %s', $layer->id, $layer->summary), $layer->recommended)) {
                $chosen[] = $layer->id;
            }
        }

        return $chosen;
    }

    public function name(string $default): string
    {
        /** @var string $name an empty answer gives the default. */
        $name = $this->io->ask('Composer package name of the project', $default);

        return $name;
    }
}
