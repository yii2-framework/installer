<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Console\Prompt;

use Laravel\Prompts\{Key, Prompt};
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use yii2\framework\installer\Console\Prompt\LaravelPrompter;
use yii2\framework\installer\Project\Layer;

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

    public function testLayerIsChosenWithTheArrowKeysAndNoneLeavesThePackageOut(): void
    {
        Prompt::fake([Key::ENTER, Key::UP, Key::ENTER, Key::ENTER, Key::DOWN, Key::ENTER]);

        $layers = [
            'apache' => new Layer('acme/runtime', 'apache', 'Apache with mod_php.'),
            'plain' => new Layer('acme/runtime', 'plain'),
        ];

        $prompter = new LaravelPrompter();

        self::assertSame(
            [
                null,
                $layers['plain'],
                $layers['apache'],
                null,
            ],
            [
                $prompter->layer('acme/runtime', $layers, null),
                $prompter->layer('acme/runtime', $layers, null),
                $prompter->layer('acme/runtime', $layers, 'apache'),
                $prompter->layer('acme/runtime', $layers, 'plain'),
            ],
            'Enter should keep the offered answer, "none" when there is no default, and the arrows move to another.',
        );

        Prompt::assertStrippedOutputContains('Which layer of acme/runtime do you want?');
        Prompt::assertStrippedOutputContains('apache: Apache with mod_php.');
        Prompt::assertStrippedOutputContains('"none" leaves the package out of the project.');
    }

    public function testLayerOfAGroupWithASummaryIsAskedWithIt(): void
    {
        Prompt::fake([Key::ENTER]);

        $layers = ['nginx' => new Layer('acme/runtime', 'nginx', 'nginx with PHP-FPM.')];

        self::assertSame(
            $layers['nginx'],
            (new LaravelPrompter())->layer('acme/runtime', $layers, 'nginx', 'The server that runs the application.'),
            'Enter should keep the offered layer.',
        );

        Prompt::assertStrippedOutputContains('The server that runs the application.');
        Prompt::assertStrippedOutputContains('Layers of acme/runtime; "none" adds none of them.');
        Prompt::assertStrippedOutputDoesntContain('Which layer of');
    }

    public function testLayersAreAllOnTheScreenWithoutScrolling(): void
    {
        Prompt::fake([Key::ENTER]);

        $layers = [];

        foreach (['apache', 'franken-php', 'franken-php-worker', 'nginx', 'road-runner', 'swoole'] as $name) {
            $layers[$name] = new Layer('acme/runtime', $name);
        }

        self::assertNull(
            (new LaravelPrompter())->layer('acme/runtime', $layers, null),
            'Enter should keep "none", the last answer.',
        );

        Prompt::assertStrippedOutputContains('apache');
        Prompt::assertStrippedOutputContains('swoole');
        Prompt::assertStrippedOutputContains('none');
    }

    public function testLayersAreChosenWithCheckboxesAndNoneIsAllowed(): void
    {
        Prompt::fake([Key::ENTER, Key::ENTER, Key::SPACE, Key::DOWN, Key::SPACE, Key::ENTER]);

        $layers = [
            'soap' => new Layer('acme/runtime', 'soap', 'The soap extension.'),
            'yaml' => new Layer('acme/runtime', 'yaml'),
        ];

        $prompter = new LaravelPrompter();

        self::assertSame(
            [
                [],
                [$layers['yaml']],
                [$layers['soap'], $layers['yaml']],
            ],
            [
                $prompter->layers('acme/runtime', $layers, [], ''),
                $prompter->layers('acme/runtime', $layers, ['yaml'], 'PHP extensions to build into the image.'),
                $prompter->layers('acme/runtime', $layers, [], ''),
            ],
            'Enter should keep the offered layers, none without a default, and the space bar should check each one.',
        );

        Prompt::assertStrippedOutputContains('Which layers of acme/runtime do you want?');
        Prompt::assertStrippedOutputContains('PHP extensions to build into the image.');
        Prompt::assertStrippedOutputContains('soap: The soap extension.');
        Prompt::assertStrippedOutputContains('Layers of acme/runtime; the space bar selects one, and none selected adds');
    }

    public function testLayerWithoutASummaryIsOfferedByItsName(): void
    {
        Prompt::fake([Key::ENTER]);

        (new LaravelPrompter())->layer('acme/runtime', ['plain' => new Layer('acme/runtime', 'plain')], 'plain');

        Prompt::assertStrippedOutputDoesntContain('plain:');
        Prompt::assertStrippedOutputContains('plain');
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
