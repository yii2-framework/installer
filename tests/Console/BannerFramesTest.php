<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Console;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

use function dirname;
use function file_get_contents;

use const PHP_BINARY;

/**
 * Tests that the committed frames of the opening of the banner are the ones `build/banner-frames.php` draws.
 */
#[CoversNothing]
final class BannerFramesTest extends TestCase
{
    public function testCommittedFramesAreTheOnesTheGeneratorDraws(): void
    {
        $root = dirname(__DIR__, 2);

        $generator = new Process([PHP_BINARY, 'build/banner-frames.php'], $root);

        $generator->mustRun();

        self::assertSame(
            file_get_contents("{$root}/src/Console/BannerFrames.php"),
            $generator->getOutput(),
            'Run build/banner-frames.php again and commit its output after a change to the banner or the motion.',
        );
    }

    public function testPreviewPrintsEveryFrameUnderItsNumber(): void
    {
        $generator = new Process([PHP_BINARY, 'build/banner-frames.php', '--preview'], dirname(__DIR__, 2));

        $generator->mustRun();

        $preview = $generator->getOutput();

        self::assertStringStartsWith(
            "frame 0\n",
            $preview,
            'The preview should open with the first frame.',
        );
        self::assertStringContainsString(
            "\nframe 19\n",
            $preview,
            'The preview should reach the twentieth frame.',
        );
        self::assertStringNotContainsString(
            'frame 20',
            $preview,
            'The preview should hold twenty frames.',
        );
    }
}
