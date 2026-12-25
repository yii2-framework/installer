<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console\Prompt;

use Laravel\Prompts\Prompt;
use Symfony\Component\Console\Helper\OutputWrapper;

use function explode;

/**
 * Wraps the hint of a prompt to the width of the terminal, where the default renderers cut it.
 */
trait WrapsHint
{
    /**
     * Returns the lines kept free outside the options: those of the default renderer and the second line of a hint.
     */
    public function reservedLines(): int
    {
        return parent::reservedLines() + 1;
    }

    /**
     * Draws the hint on as many lines as it needs.
     *
     * @param string $message Hint.
     */
    protected function hint(string $message): self
    {
        // the default renderer cuts a line at this width.
        $width = Prompt::terminal()->cols() - 6;

        foreach (explode("\n", (new OutputWrapper())->wrap($message, $width)) as $line) {
            parent::hint($line);
        }

        return $this;
    }
}
