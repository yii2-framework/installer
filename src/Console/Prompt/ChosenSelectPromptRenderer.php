<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console\Prompt;

use Laravel\Prompts\Themes\Default\SelectPromptRenderer;

/**
 * Draws {@see ChosenSelectPrompt}, the question for one layer, with its whole hint.
 */
final class ChosenSelectPromptRenderer extends SelectPromptRenderer
{
    use WrapsHint;
}
