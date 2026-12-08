<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console\Prompt;

use yii2\framework\installer\Project\Layer;

/**
 * Asks the person at the terminal for what the command line of `new` does not give.
 */
interface Prompter
{
    /**
     * Asks for the directory of the project until an answer is given.
     *
     * @return string Directory, never empty.
     */
    public function directory(): string;

    /**
     * Asks which layers to add; choosing none is a valid answer.
     *
     * @param array<string, Layer> $layers Layers that can be chosen, keyed by name.
     *
     * @return list<string> Names of the chosen layers.
     */
    public function layers(array $layers): array;

    /**
     * Asks for the Composer package name of the project.
     *
     * @param string $default Name used when the answer is empty.
     *
     * @return string Package name as typed, or the default; it is validated later.
     */
    public function name(string $default): string;
}
