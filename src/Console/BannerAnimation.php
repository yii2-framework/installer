<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console;

use Closure;
use Symfony\Component\Console\Cursor;
use Symfony\Component\Console\Output\{OutputInterface, StreamOutput};
use Symfony\Component\Console\Terminal;

use function array_map;
use function count;
use function str_repeat;
use function stream_isatty;
use function usleep;

/**
 * Plays the opening of the banner in a terminal: a coin with "Yii" on one face and "22" on the other, which turns
 * twice and leaves the whole "Yii 22.0".
 *
 * The frames are drawn one over the other and leave the cursor where the first one started, with nothing below it,
 * so that the banner itself is written over the last frame. An output that is not a terminal, such as a file, a pipe
 * or the buffer of a test, and a terminal narrower or shorter than a frame get nothing.
 */
final readonly class BannerAnimation
{
    /**
     * Columns the frames are indented by, as the rows of the banner are.
     */
    public const int INDENT = 2;

    /**
     * Microseconds each frame stays on the screen.
     */
    public const int INTERVAL = 40_000;

    /**
     * @var Closure(int): void Waits the given microseconds between two frames.
     */
    private Closure $pause;

    /**
     * @var Closure(OutputInterface): bool Tells whether the output is a terminal.
     */
    private Closure $terminal;

    /**
     * @param (Closure(int): void)|null $pause Waits the given microseconds; `null` sleeps.
     * @param (Closure(OutputInterface): bool)|null $terminal Tells whether the output is a terminal; `null` asks the
     * stream of the output.
     */
    public function __construct(Closure|null $pause = null, Closure|null $terminal = null)
    {
        $this->pause = $pause ?? static function (int $microseconds): void {
            usleep($microseconds);
        };
        $this->terminal = $terminal ?? self::isTerminal(...);
    }

    /**
     * Tells whether the output writes to a terminal.
     *
     * @param OutputInterface $output Command output.
     *
     * @return bool `true` when the output is a stream that a terminal shows.
     */
    public static function isTerminal(OutputInterface $output): bool
    {
        return $output instanceof StreamOutput && stream_isatty($output->getStream());
    }

    /**
     * Draws the frames one over the other, then clears them and leaves the cursor where the first one started.
     *
     * @param OutputInterface $output Command output.
     *
     * @return bool `true` when the frames were drawn, `false` when the output is not a terminal or is too small.
     */
    public function play(OutputInterface $output): bool
    {
        $terminal = new Terminal();

        // a frame takes an empty line above and below its rows, and the cursor rests on the line after them: in a
        // shorter terminal the first lines would scroll away, out of the reach of the cursor.
        if (
            !($this->terminal)($output)
            || $terminal->getWidth() < self::INDENT + BannerFrames::WIDTH
            || $terminal->getHeight() < BannerFrames::HEIGHT + 3
        ) {
            return false;
        }

        $cursor = new Cursor($output);
        $indent = str_repeat(' ', self::INDENT);

        foreach (BannerFrames::FRAMES as $frame) {
            $output->writeln(
                [
                    '',
                    ...array_map(static fn(string $row): string => "{$indent}<fg=blue>{$row}</>", $frame),
                    '',
                ],
            );
            ($this->pause)(self::INTERVAL);
            $cursor->moveUp(count($frame) + 2);
        }

        $cursor->clearOutput();

        return true;
    }
}
