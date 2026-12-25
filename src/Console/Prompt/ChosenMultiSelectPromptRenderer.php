<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console\Prompt;

use Laravel\Prompts\Themes\Default\MultiSelectPromptRenderer;

/**
 * Draws {@see ChosenMultiSelectPrompt}, the question for several layers, with its whole hint.
 */
final class ChosenMultiSelectPromptRenderer extends MultiSelectPromptRenderer
{
    use WrapsHint;
}
