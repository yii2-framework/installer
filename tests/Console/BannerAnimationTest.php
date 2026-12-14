<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Console;

use PHPUnit\Framework\Attributes\{CoversClass, RequiresOperatingSystemFamily};
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\{BufferedOutput, OutputInterface, StreamOutput};
use yii2\framework\installer\Console\{BannerAnimation, BannerFrames};

use function array_fill;
use function count;
use function fopen;
use function getenv;
use function hrtime;
use function putenv;
use function rewind;
use function stream_get_contents;

/**
 * Unit tests for {@see BannerAnimation} playing the opening of the banner in a terminal.
 */
#[CoversClass(BannerAnimation::class)]
final class BannerAnimationTest extends TestCase
{
    private string|false $columns = false;

    private string|false $lines = false;

    public function testDefaultPauseKeepsEveryFrameOnTheScreen(): void
    {
        putenv('COLUMNS=120');

        $started = hrtime(true);
        $played = (new BannerAnimation(terminal: static fn(): bool => true))->play(new BufferedOutput());
        $elapsed = hrtime(true) - $started;

        self::assertTrue(
            $played,
            'A terminal should see the opening.',
        );
        self::assertGreaterThan(
            count(BannerFrames::FRAMES) * BannerAnimation::INTERVAL * 900,
            $elapsed,
            'The opening should last about as long as its frames stay on the screen.',
        );
    }

    #[RequiresOperatingSystemFamily('Linux')]
    public function testPseudoTerminalIsATerminalAndABufferOrAFileIsNot(): void
    {
        $terminal = fopen('/dev/ptmx', 'w+');
        $file = fopen('php://memory', 'w+');

        self::assertIsResource(
            $terminal,
            'The system should hand out a pseudo terminal.',
        );
        self::assertIsResource(
            $file,
            'Memory stream should open.',
        );
        self::assertTrue(
            BannerAnimation::isTerminal(new StreamOutput($terminal)),
            'A stream a terminal shows should be a terminal.',
        );
        self::assertFalse(
            BannerAnimation::isTerminal(new StreamOutput($file)),
            'A stream that is a file should not be a terminal.',
        );
        self::assertFalse(
            BannerAnimation::isTerminal(new BufferedOutput()),
            'An output without a stream should not be a terminal.',
        );
    }

    public function testStreamThatIsNotATerminalGetsNothing(): void
    {
        putenv('COLUMNS=120');

        $stream = fopen('php://memory', 'w+');

        self::assertIsResource(
            $stream,
            'Memory stream should open.',
        );

        $pauses = [];
        $animation = new BannerAnimation(
            static function (int $microseconds) use (&$pauses): void {
                $pauses[] = $microseconds;
            },
        );

        self::assertFalse(
            $animation->play(new StreamOutput($stream, decorated: true)),
            'A file should not see the opening.',
        );

        rewind($stream);

        self::assertSame(
            '',
            stream_get_contents($stream),
            'Nothing should be written to a file.',
        );
        self::assertSame(
            [],
            $pauses,
            'Nothing should be waited for.',
        );
    }

    public function testTerminalGetsEveryFrameOverTheOneBeforeAndIsLeftClearAtTheStart(): void
    {
        putenv('COLUMNS=120');

        $pauses = [];
        $asked = [];
        $output = new BufferedOutput(decorated: true);
        $animation = new BannerAnimation(
            static function (int $microseconds) use (&$pauses): void {
                $pauses[] = $microseconds;
            },
            static function (OutputInterface $candidate) use (&$asked): bool {
                $asked[] = $candidate;

                return true;
            },
        );

        self::assertTrue(
            $animation->play($output),
            'A terminal should see the opening.',
        );

        $expected = '';

        foreach (BannerFrames::FRAMES as $frame) {
            $expected .= "\n";

            foreach ($frame as $row) {
                $expected .= "  \e[34m{$row}\e[39m\n";
            }

            // one empty line below, then eight lines up: back to where the frame started.
            $expected .= "\n\e[8A";
        }

        self::assertSame(
            "{$expected}\e[0J",
            $output->fetch(),
            'Every frame should be blue and indented, drawn from the same line, and cleared at the end.',
        );
        self::assertSame(
            array_fill(0, 20, 40_000),
            $pauses,
            'Every frame should stay 40 milliseconds.',
        );
        self::assertSame(
            [$output],
            $asked,
            'The output itself should be asked once whether it is a terminal.',
        );
    }

    public function testTerminalNarrowerThanTheIndentedBannerGetsNothing(): void
    {
        $terminal = static fn(): bool => true;
        $pause = static function (): void {};

        putenv('COLUMNS=48');

        $narrow = new BufferedOutput(decorated: true);

        self::assertFalse(
            (new BannerAnimation($pause, $terminal))->play($narrow),
            'Forty-eight columns should be one too few.',
        );
        self::assertSame(
            '',
            $narrow->fetch(),
            'Nothing should be written to a narrow terminal.',
        );

        putenv('COLUMNS=49');

        self::assertTrue(
            (new BannerAnimation($pause, $terminal))->play(new BufferedOutput(decorated: true)),
            'Forty-nine columns should hold the indent and the banner.',
        );
    }

    public function testTerminalShorterThanAFrameAndTheLineBelowItGetsNothing(): void
    {
        $terminal = static fn(): bool => true;
        $pause = static function (): void {};

        putenv('COLUMNS=120');
        putenv('LINES=8');

        $short = new BufferedOutput(decorated: true);

        self::assertFalse(
            (new BannerAnimation($pause, $terminal))->play($short),
            'Eight lines should be one too few.',
        );
        self::assertSame(
            '',
            $short->fetch(),
            'Nothing should be written to a short terminal.',
        );

        putenv('LINES=9');

        self::assertTrue(
            (new BannerAnimation($pause, $terminal))->play(new BufferedOutput(decorated: true)),
            'Nine lines should hold a frame, the empty lines around it and the cursor.',
        );
    }

    protected function setUp(): void
    {
        $this->columns = getenv('COLUMNS');
        $this->lines = getenv('LINES');

        // tall enough for the tests that are about something else.
        putenv('LINES=50');
    }

    protected function tearDown(): void
    {
        putenv($this->columns === false ? 'COLUMNS' : "COLUMNS={$this->columns}");
        putenv($this->lines === false ? 'LINES' : "LINES={$this->lines}");
    }
}
