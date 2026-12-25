<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Console\Prompt;

use Laravel\Prompts\{Key, Prompt};
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\{CoversClass, CoversTrait, DataProviderExternal};
use PHPUnit\Framework\TestCase;
use yii2\framework\installer\Console\Prompt\{
    ChosenMultiSelectPrompt,
    ChosenMultiSelectPromptRenderer,
    ChosenSelectPrompt,
    ChosenSelectPromptRenderer,
    LaravelPrompter,
    LayerQuestion,
    WrapsHint,
};
use yii2\framework\installer\Project\Layer;
use yii2\framework\installer\tests\Provider\LaravelPrompterProvider;

use function substr_count;

/**
 * Unit tests for {@see LaravelPrompter} asking with prompts that are driven with the keyboard.
 *
 * {@see LaravelPrompterProvider} for test case data providers.
 */
#[CoversClass(ChosenMultiSelectPrompt::class)]
#[CoversClass(ChosenMultiSelectPromptRenderer::class)]
#[CoversClass(ChosenSelectPrompt::class)]
#[CoversClass(ChosenSelectPromptRenderer::class)]
#[CoversClass(LaravelPrompter::class)]
#[CoversClass(LayerQuestion::class)]
#[CoversTrait(WrapsHint::class)]
final class LaravelPrompterTest extends TestCase
{
    public function testConfirmationIsNoUnlessTheAnswerIsYes(): void
    {
        Prompt::fake([Key::ENTER, 'y', Key::ENTER]);

        $prompter = new LaravelPrompter();

        self::assertSame(
            [
                false,
                true,
            ],
            [
                $prompter->confirm('Rewrite the files?', 'git can undo them.'),
                $prompter->confirm('Rewrite the files?', 'git can undo them.'),
            ],
            'Enter alone should not confirm.',
        );

        Prompt::assertStrippedOutputContains('Rewrite the files?');
        Prompt::assertStrippedOutputContains('git can undo them.');
    }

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

        Prompt::assertStrippedOutputContains('┌ Project directory ─');
        Prompt::assertStrippedOutputContains('The directory must not be empty.');
        Prompt::assertStrippedOutputContains('A new directory, or an empty one.');
    }

    /**
     * @param int $columns Width of the terminal.
     * @param bool $multiple Whether the group takes several layers.
     * @param string $summary Summary of the group.
     * @param string $expected Lines of the hint.
     */
    #[DataProviderExternal(LaravelPrompterProvider::class, 'hints')]
    public function testHintIsWrappedToTheWidthOfTheTerminal(
        int $columns,
        bool $multiple,
        string $summary,
        string $expected,
    ): void {
        Prompt::fake([Key::ENTER]);
        self::resizeTerminal(['cols' => $columns]);

        $layers = ['debug' => new Layer('acme/layers', 'debug', group: 'features', multiple: $multiple)];

        $prompter = new LaravelPrompter();

        $multiple
            ? $prompter->layers('acme/layers', $layers, [], $summary)
            : $prompter->layer('acme/layers', $layers, null, $summary);

        self::assertStringContainsString($expected, Prompt::strippedContent(), 'No word should be cut.');
    }

    public function testLayerIsChosenWithTheArrowKeysShownByNameAndNoneLeavesThePackageOut(): void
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

        Prompt::assertStrippedOutputContains('┌ Runtime ─');
        Prompt::assertStrippedOutputContains('apache: Apache with mod_php.');
        Prompt::assertStrippedOutputContains('Layers of acme/runtime. "none" leaves the package out.');
        Prompt::assertStrippedOutputContains('│ apache ');
        Prompt::assertStrippedOutputContains('│ plain ');
        Prompt::assertStrippedOutputContains('│ none ');
    }

    public function testLayerOfAGroupWithASummaryIsAskedWithIt(): void
    {
        Prompt::fake([Key::ENTER]);

        $layers = ['nginx' => new Layer('acme/runtime', 'nginx', 'nginx with PHP-FPM.', group: 'server')];

        self::assertSame(
            $layers['nginx'],
            (new LaravelPrompter())->layer('acme/runtime', $layers, 'nginx', 'The server that runs the application.'),
            'Enter should keep the offered layer.',
        );

        Prompt::assertStrippedOutputContains('┌ Server ─');
        Prompt::assertStrippedOutputContains('The server that runs the application. "none" adds none.');
        Prompt::assertStrippedOutputContains('│ nginx ');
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

    public function testLayersAreChosenWithCheckboxesShownByNameOnOneLineAndNoneIsAllowed(): void
    {
        Prompt::fake([Key::ENTER, Key::ENTER, Key::SPACE, Key::DOWN, Key::SPACE, Key::ENTER]);

        $layers = [
            'soap' => new Layer('acme/runtime', 'soap', 'The soap extension.', group: 'ext', multiple: true),
            'yaml' => new Layer('acme/runtime', 'yaml', group: 'ext', multiple: true),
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

        Prompt::assertStrippedOutputContains('┌ EXT ─');
        Prompt::assertStrippedOutputContains('PHP extensions to build into the image. The space bar selects; none');
        Prompt::assertStrippedOutputContains('Layers of acme/runtime. The space bar selects; none adds none.');
        Prompt::assertStrippedOutputContains('soap: The soap extension.');
        Prompt::assertStrippedOutputContains('│ none ');
        Prompt::assertStrippedOutputContains('│ yaml ');
        Prompt::assertStrippedOutputContains('│ soap, yaml ');
    }

    /**
     * @param int $lines Height of the terminal.
     * @param int $visible Layers that fit in it.
     */
    #[DataProviderExternal(LaravelPrompterProvider::class, 'heights')]
    public function testLayersLeaveRoomForAHintOfTwoLines(int $lines, int $visible): void
    {
        Prompt::fake([Key::ENTER]);
        self::resizeTerminal(['lines' => $lines]);

        $layers = [];

        foreach (['intl', 'memcached', 'mongodb', 'redis', 'soap', 'yaml'] as $name) {
            $layers[$name] = new Layer('acme/runtime', $name, group: 'ext', multiple: true);
        }

        (new LaravelPrompter())->layers('acme/runtime', $layers, [], '');

        self::assertSame($visible, substr_count(Prompt::strippedContent(), '◻'), 'The rest should scroll.');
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

        Prompt::assertStrippedOutputContains('┌ Composer package name ─');
        Prompt::assertStrippedOutputContains('In the form vendor/name.');
    }

    protected function tearDown(): void
    {
        Mockery::close();
    }

    /**
     * @param array<string, int> $size Columns (`cols`) or lines (`lines`) of the faked terminal.
     */
    private static function resizeTerminal(array $size): void
    {
        $terminal = Prompt::terminal();

        self::assertInstanceOf(MockInterface::class, $terminal, 'The terminal should be faked first.');

        $terminal->allows($size);
    }
}
