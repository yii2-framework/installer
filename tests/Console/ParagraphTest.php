<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Console;

use PHPUnit\Framework\Attributes\{CoversClass, DataProviderExternal, RequiresOperatingSystemFamily};
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\{BufferedOutput, StreamOutput};
use yii2\framework\installer\Console\Paragraph;
use yii2\framework\installer\tests\Provider\ParagraphProvider;

use function fopen;
use function getenv;
use function putenv;

/**
 * Unit tests for {@see Paragraph} wrapping a text to the width of the terminal.
 *
 * {@see ParagraphProvider} for test case data providers.
 */
#[CoversClass(Paragraph::class)]
final class ParagraphTest extends TestCase
{
    private string|false $columns = false;

    public function testOutputThatIsNotATerminalGetsOneLine(): void
    {
        putenv('COLUMNS=24');

        self::assertSame(
            '  - one two three four five six',
            Paragraph::hang(new BufferedOutput(), '  - ', 'one two three four five six'),
            'A log should keep each text in one line.',
        );
    }

    /**
     * @param int $columns Width of the terminal.
     * @param string $lead Start of the first line.
     * @param string $text Text to wrap.
     * @param string $expected Expected lines.
     */
    #[DataProviderExternal(ParagraphProvider::class, 'terminals')]
    #[RequiresOperatingSystemFamily('Linux')]
    public function testTerminalGetsWholeWordsUnderTheFirstOne(
        int $columns,
        string $lead,
        string $text,
        string $expected,
    ): void {
        $terminal = fopen('/dev/ptmx', 'w+');

        self::assertIsResource($terminal, 'The system should hand out a pseudo terminal.');

        putenv("COLUMNS={$columns}");

        self::assertSame(
            $expected,
            Paragraph::hang(new StreamOutput($terminal), $lead, $text),
            'No line should pass the width, and the indent should be the one of the text.',
        );
    }

    protected function setUp(): void
    {
        $this->columns = getenv('COLUMNS');
    }

    protected function tearDown(): void
    {
        putenv($this->columns === false ? 'COLUMNS' : "COLUMNS={$this->columns}");
    }
}
