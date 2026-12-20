<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Console;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;
use yii2\framework\installer\Console\{Banner, BannerAnimation, BannerFrames};

use function count;
use function getenv;
use function putenv;

/**
 * Unit tests for {@see Banner} printing the name and version of the framework in one line.
 */
#[CoversClass(Banner::class)]
#[CoversClass(BannerAnimation::class)]
final class BannerTest extends TestCase
{
    public function testDecoratedOutputGetsTheBannerInBoldBlueBetweenEmptyLines(): void
    {
        $output = new BufferedOutput(decorated: true);

        Banner::write($output);

        self::assertSame(
            "\n  \e[34;1mYii 22.0\e[39;22m\n\n",
            $output->fetch(),
            'The name and version should be one indented line in bold blue, with one empty line above and below.',
        );
    }

    public function testDecoratedTerminalSeesTheOpeningBeforeTheBanner(): void
    {
        $columns = getenv('COLUMNS');
        $lines = getenv('LINES');

        putenv('COLUMNS=120');
        putenv('LINES=50');

        $pauses = 0;
        $output = new BufferedOutput(decorated: true);
        $animation = new BannerAnimation(
            static function () use (&$pauses): void {
                $pauses++;
            },
            static fn(): bool => true,
        );

        try {
            Banner::open($output, $animation);
        } finally {
            putenv($columns === false ? 'COLUMNS' : "COLUMNS={$columns}");
            putenv($lines === false ? 'LINES' : "LINES={$lines}");
        }

        $written = $output->fetch();

        self::assertSame(
            count(BannerFrames::FRAMES),
            $pauses,
            'Every frame of the opening should be shown.',
        );
        self::assertStringEndsWith(
            "\e[0J\n  \e[34;1mYii 22.0\e[39;22m\n\n",
            $written,
            'The banner should be written where the opening was cleared.',
        );
    }

    public function testPlainOutputGetsNeitherTheOpeningNorTheBanner(): void
    {
        $pauses = 0;
        $output = new BufferedOutput();

        Banner::open(
            $output,
            new BannerAnimation(
                static function () use (&$pauses): void {
                    $pauses++;
                },
                static fn(): bool => true,
            ),
        );

        self::assertSame(
            '',
            $output->fetch(),
            'A file or a pipe should get nothing.',
        );
        self::assertSame(
            0,
            $pauses,
            'The opening should not be played.',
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
