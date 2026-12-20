<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console\Prompt;

use Laravel\Prompts\SelectPrompt;

/**
 * Asks for one layer like {@see SelectPrompt}, and once answered shows the name of the chosen layer instead of its
 * whole label.
 *
 * The options are keyed by layer name, with an empty key for "none".
 */
final class ChosenSelectPrompt extends SelectPrompt
{
    /**
     * Returns what the answered prompt shows: the chosen name, or `none`.
     */
    public function label(): string
    {
        $name = (string) $this->highlightedValue();

        return $name === '' ? 'none' : $name;
    }
}
