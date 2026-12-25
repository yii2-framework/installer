<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console;

use Symfony\Component\Console\Helper\OutputWrapper;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Terminal;

use function max;
use function mb_strwidth;
use function str_repeat;

/**
 * Wraps a text at word boundaries to the width of the terminal, with its continuation lines under the first one.
 */
final class Paragraph
{
    /**
     * Columns a text gets in a terminal too narrow for its indent.
     */
    private const int MINIMUM = 20;

    /**
     * Returns the text after its lead; an output that is not a terminal has no width, so it gets one line.
     *
     * @param OutputInterface $output Output the text is for.
     * @param string $lead Indent, mark or label of the first line, without console tags.
     * @param string $text Text, which may hold console tags.
     *
     * @return string Lines separated by a line feed.
     */
    public static function hang(OutputInterface $output, string $lead, string $text): string
    {
        if (!BannerAnimation::isTerminal($output)) {
            return $lead . $text;
        }

        $indent = mb_strwidth($lead);
        $width = max(self::MINIMUM, (new Terminal())->getWidth() - $indent);

        return $lead . (new OutputWrapper())->wrap($text, $width, "\n" . str_repeat(' ', $indent));
    }
}
