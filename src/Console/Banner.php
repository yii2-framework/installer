<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console;

use Symfony\Component\Console\Output\OutputInterface;

use function array_map;

/**
 * Prints the name of the framework in large letters at the top of a command.
 */
final class Banner
{
    /**
     * @var list<string> "Yii 22.0" drawn with box characters, one row per entry.
     */
    private const array ROWS = [
        '██╗   ██╗██╗██╗    ██████╗ ██████╗     ██████╗',
        '╚██╗ ██╔╝╚═╝╚═╝    ╚════██╗╚════██╗   ██╔═████╗',
        ' ╚████╔╝ ██╗██╗     █████╔╝ █████╔╝   ██║██╔██║',
        '  ╚██╔╝  ██║██║    ██╔═══╝ ██╔═══╝    ████╔╝██║',
        '   ██║   ██║██║    ███████╗███████╗██╗╚██████╔╝',
        '   ╚═╝   ╚═╝╚═╝    ╚══════╝╚══════╝╚═╝ ╚═════╝',
    ];

    /**
     * Writes the banner after the given opening, when the output shows colours.
     *
     * @param OutputInterface $output Command output.
     * @param BannerAnimation $animation Opening played before the rows of the banner are written.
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
                ...array_map(
                    static fn(string $row): string => "  <fg=blue;options=bold>{$row}</>",
                    self::ROWS,
                ),
                '',
            ],
        );
    }

    /**
     * Writes the banner when the output shows colours, which a terminal does and a file or a pipe does not.
     *
     * A terminal large enough first sees the banner turn into place ({@see BannerAnimation}); the rows written here
     * are the same with or without it.
     *
     * @param OutputInterface $output Command output.
     */
    public static function write(OutputInterface $output): void
    {
        self::open($output, new BannerAnimation());
    }
}
