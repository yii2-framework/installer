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
     * Asks which layer of a package to add; "none" is a valid answer.
     *
     * @param string $package Composer package that declares the layers.
     * @param array<string, Layer> $layers Layers of the package, keyed by name, in the order they are offered.
     * @param string|null $default Name of the layer offered already chosen, or `null` to offer "none".
     *
     * @return Layer|null Chosen layer, or `null` for "none".
     */
    public function layer(string $package, array $layers, string|null $default): Layer|null;

    /**
     * Asks for the Composer package name of the project.
     *
     * @param string $default Name used when the answer is empty.
     *
     * @return string Package name as typed, or the default; it is validated later.
     */
    public function name(string $default): string;
}
