<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Console;

use PHPUnit\Framework\Attributes\{CoversClass, RequiresOperatingSystemFamily};
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\{BufferedOutput, StreamOutput};
use yii2\framework\installer\Console\{Banner, BannerAnimation, BannerFrames};

use function count;
use function explode;
use function fopen;
use function getenv;
use function hrtime;
use function preg_replace;
use function putenv;
use function stream_set_blocking;

/**
 * Unit tests for {@see Banner} printing the name of the framework in large letters.
 */
#[CoversClass(Banner::class)]
#[CoversClass(BannerAnimation::class)]
final class BannerTest extends TestCase
{
    public function testDecoratedOutputGetsTheBannerInBoldBlueBetweenEmptyLines(): void
    {
        $output = new BufferedOutput(decorated: true);

        Banner::write($output);

        $rows = explode("\n", $output->fetch());

        self::assertSame(
            [
                '',
                "  \e[34;1m██╗   ██╗██╗██╗    ██████╗ ██████╗     ██████╗\e[39;22m",
                "  \e[34;1m╚██╗ ██╔╝╚═╝╚═╝    ╚════██╗╚════██╗   ██╔═████╗\e[39;22m",
                "  \e[34;1m ╚████╔╝ ██╗██╗     █████╔╝ █████╔╝   ██║██╔██║\e[39;22m",
                "  \e[34;1m  ╚██╔╝  ██║██║    ██╔═══╝ ██╔═══╝    ████╔╝██║\e[39;22m",
                "  \e[34;1m   ██║   ██║██║    ███████╗███████╗██╗╚██████╔╝\e[39;22m",
                "  \e[34;1m   ╚═╝   ╚═╝╚═╝    ╚══════╝╚══════╝╚═╝ ╚═════╝\e[39;22m",
                '',
                '',
            ],
            $rows,
            'Every row should be indented and coloured, with one empty line above and below.',
        );
        self::assertSame(
            '',
            preg_replace('~[█╗╔╝╚═║ \e\[\]0-9;m]~u', '', $rows[1]),
            'A row should hold box characters only.',
        );
    }

    #[RequiresOperatingSystemFamily('Linux')]
    public function testDecoratedTerminalSeesTheOpeningBeforeTheBanner(): void
    {
        $columns = getenv('COLUMNS');
        $terminal = fopen('/dev/ptmx', 'w+');

        self::assertIsResource(
            $terminal,
            'The system should hand out a pseudo terminal.',
        );

        // nothing reads the other end, so a write must not wait for room.
        stream_set_blocking($terminal, false);
        $lines = getenv('LINES');

        putenv('COLUMNS=120');
        putenv('LINES=50');

        try {
            $started = hrtime(true);

            Banner::write(new StreamOutput($terminal, decorated: true));

            $elapsed = hrtime(true) - $started;
        } finally {
            putenv($columns === false ? 'COLUMNS' : "COLUMNS={$columns}");
            putenv($lines === false ? 'LINES' : "LINES={$lines}");
        }

        self::assertGreaterThan(
            count(BannerFrames::FRAMES) * BannerAnimation::INTERVAL * 900,
            $elapsed,
            'The banner should be written after the frames of the opening were shown.',
        );
    }

    public function testPlainOutputGetsNothing(): void
    {
        $output = new BufferedOutput();

        Banner::write($output);

        self::assertSame(
            '',
            $output->fetch(),
            'A file or a pipe should not get the banner.',
        );
    }
}
