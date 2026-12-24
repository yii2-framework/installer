<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console\Prompt;

use yii2\framework\installer\Project\Layer;

/**
 * Asks the person at the terminal for what the command line does not give.
 */
interface Prompter
{
    /**
     * Asks whether to go on; the answer offered is "no".
     *
     * @param string $question What would be done.
     * @param string $hint What the user should know before answering.
     *
     * @return bool `true` when the answer is "yes".
     */
    public function confirm(string $question, string $hint): bool;

    /**
     * Asks for the directory of the project until an answer is given.
     *
     * @return string Directory, never empty.
     */
    public function directory(): string;

    /**
     * Asks which layer of a group to add; "none" is a valid answer.
     *
     * @param string $package Composer package that declares the layers.
     * @param non-empty-array<string, Layer> $layers Layers of one group, keyed by name, in the order they are offered;
     * the group names the question.
     * @param string|null $default Name of the layer offered already chosen, or `null` to offer "none".
     * @param string $summary Summary of the group, shown as the hint; empty when the manifest gives none.
     *
     * @return Layer|null Chosen layer, or `null` for "none".
     */
    public function layer(string $package, array $layers, string|null $default, string $summary = ''): Layer|null;

    /**
     * Asks which layers of a group that takes several to add, with a checkbox each; choosing none is a valid answer.
     *
     * @param string $package Composer package that declares the layers.
     * @param non-empty-array<string, Layer> $layers Layers of the group, keyed by name, in the order they are offered;
     * the group names the question.
     * @param list<string> $defaults Names of the layers offered already chosen.
     * @param string $summary Summary of the group, shown as the hint; empty when the manifest gives none.
     *
     * @return list<Layer> Chosen layers, in the order they are offered.
     */
    public function layers(string $package, array $layers, array $defaults, string $summary): array;

    /**
     * Asks for the Composer package name of the project.
     *
     * @param string $default Name used when the answer is empty.
     *
     * @return string Package name as typed, or the default; it is validated later.
     */
    public function name(string $default): string;
}
