<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Console;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;
use yii2\framework\installer\Console\Banner;

use function explode;
use function preg_replace;

/**
 * Unit tests for {@see Banner} printing the name of the framework in large letters.
 */
#[CoversClass(Banner::class)]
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
