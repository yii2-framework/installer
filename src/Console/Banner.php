<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console;

use Symfony\Component\Console\Output\OutputInterface;

use function array_map;
use function explode;

/**
 * Prints the name of the framework in large letters at the top of a command.
 */
final class Banner
{
    /**
     * "Yii 22.0" drawn with box characters, one row per line.
     */
    private const string ART = <<<TEXT
        ██╗   ██╗██╗██╗    ██████╗ ██████╗     ██████╗
        ╚██╗ ██╔╝╚═╝╚═╝    ╚════██╗╚════██╗   ██╔═████╗
         ╚████╔╝ ██╗██╗     █████╔╝ █████╔╝   ██║██╔██║
          ╚██╔╝  ██║██║    ██╔═══╝ ██╔═══╝    ████╔╝██║
           ██║   ██║██║    ███████╗███████╗██╗╚██████╔╝
           ╚═╝   ╚═╝╚═╝    ╚══════╝╚══════╝╚═╝ ╚═════╝
        TEXT;

    /**
     * Writes the banner when the output shows colours, which a terminal does and a file or a pipe does not.
     *
     * @param OutputInterface $output Command output.
     */
    public static function write(OutputInterface $output): void
    {
        if (!$output->isDecorated()) {
            return;
        }

        $output->writeln(
            [
                '',
                ...array_map(
                    static fn(string $row): string => "  <fg=blue;options=bold>{$row}</>",
                    explode("\n", self::ART),
                ),
                '',
            ],
        );
    }
}
