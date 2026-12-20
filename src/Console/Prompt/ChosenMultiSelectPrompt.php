<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console\Prompt;

use Laravel\Prompts\MultiSelectPrompt;

use function implode;

/**
 * Asks for several layers like {@see MultiSelectPrompt}, and once answered shows the names of the chosen layers on
 * one line instead of their whole labels, one per line.
 *
 * The options are keyed by layer name.
 */
final class ChosenMultiSelectPrompt extends MultiSelectPrompt
{
    /**
     * Returns what the answered prompt shows: the chosen names separated by commas, or `none`.
     *
     * @return list<string>
     */
    public function labels(): array
    {
        $names = $this->value();

        return [$names === [] ? 'none' : implode(', ', $names)];
    }
}
