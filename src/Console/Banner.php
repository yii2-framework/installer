<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console;

use Symfony\Component\Console\Output\OutputInterface;

/**
 * Prints the name and version of the framework at the top of a command, in one line.
 */
final class Banner
{
    /**
     * Name and version of the framework, as the banner shows them.
     */
    private const string TEXT = 'Yii 22.0';

    /**
     * Writes the banner after the given opening, when the output shows colours.
     *
     * @param OutputInterface $output Command output.
     * @param BannerAnimation $animation Opening played before the line of the banner is written.
     */
    public static function open(OutputInterface $output, BannerAnimation $animation): void
    {
        if (!$output->isDecorated()) {
            return;
        }

        $animation->play($output);

        $output->writeln(
            [
                '',
                '  <fg=blue;options=bold>' . self::TEXT . '</>',
                '',
            ],
        );
    }

    /**
     * Writes the banner when the output shows colours, which a terminal does and a file or a pipe does not.
     *
     * A terminal large enough first sees the opening ({@see BannerAnimation}); the line written here is the same with
     * or without it.
     *
     * @param OutputInterface $output Command output.
     */
    public static function write(OutputInterface $output): void
    {
        self::open($output, new BannerAnimation());
    }
}
