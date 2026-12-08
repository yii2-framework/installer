<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Console\Prompt;

use Laravel\Prompts\{Key, Prompt};
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use yii2\framework\installer\Console\Prompt\LaravelPrompter;
use yii2\framework\installer\Project\Catalogue;

/**
 * Unit tests for {@see LaravelPrompter} asking with prompts that are driven with the keyboard.
 */
#[CoversClass(LaravelPrompter::class)]
final class LaravelPrompterTest extends TestCase
{
    public function testDirectoryIsAskedAgainUntilSomethingIsTyped(): void
    {
        Prompt::fake(
            [
                Key::ENTER,
                's',
                'h',
                'o',
                'p',
                Key::ENTER,
            ],
        );

        self::assertSame(
            'shop',
            (new LaravelPrompter())->directory(),
            'The typed directory should be returned.',
        );

        Prompt::assertStrippedOutputContains('Where should the project be created?');
        Prompt::assertStrippedOutputContains('The directory must not be empty.');
        Prompt::assertStrippedOutputContains('A new directory, or an empty one.');
    }

    public function testLayersAreChosenWithTheSpaceBarAndNoneIsAValidAnswer(): void
    {
        Prompt::fake(
            [
                Key::SPACE,
                Key::ENTER,
                Key::ENTER,
            ],
        );

        $prompter = new LaravelPrompter();

        self::assertSame(
            [
                ['bootstrap'],
                [],
            ],
            [
                $prompter->layers(Catalogue::layers()),
                $prompter->layers(Catalogue::layers()),
            ],
            'The marked layer should be returned by name, and an empty selection accepted.',
        );

        Prompt::assertStrippedOutputContains('Which layers do you want to add?');
        Prompt::assertStrippedOutputContains('bootstrap: Bootstrap 6 views, styles and scripts.');
        Prompt::assertStrippedOutputContains('Space selects, Enter confirms. Selecting none is fine.');
    }

    public function testNameOffersTheDefaultAndTakesWhatIsTyped(): void
    {
        Prompt::fake(
            [
                Key::ENTER,
                Key::BACKSPACE,
                Key::BACKSPACE,
                Key::BACKSPACE,
                Key::BACKSPACE,
                's',
                'i',
                't',
                'e',
                Key::ENTER,
            ],
        );

        $prompter = new LaravelPrompter();

        self::assertSame(
            [
                'app/shop',
                'app/site',
            ],
            [
                $prompter->name('app/shop'),
                $prompter->name('app/shop'),
            ],
            'Enter should keep the default, and typing should replace it.',
        );

        Prompt::assertStrippedOutputContains('What is the Composer package name of the project?');
        Prompt::assertStrippedOutputContains('In the form vendor/name.');
    }

    protected function tearDown(): void
    {
        Mockery::close();
    }
}
