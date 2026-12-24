<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Console\Prompt;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;
use yii2\framework\installer\Console\Prompt\SymfonyPrompter;
use yii2\framework\installer\Project\Layer;

use function fopen;
use function fwrite;
use function rewind;

/**
 * Unit tests for {@see SymfonyPrompter} asking with plain questions that are answered by typing a line.
 */
#[CoversClass(SymfonyPrompter::class)]
final class SymfonyPrompterTest extends TestCase
{
    public function testConfirmationIsNoUnlessTheAnswerIsYes(): void
    {
        $output = new BufferedOutput();
        $prompter = self::prompter("\nyes\n", $output);

        self::assertSame(
            [
                false,
                true,
            ],
            [
                $prompter->confirm('Rewrite the files?', 'git can undo them.'),
                $prompter->confirm('Rewrite the files?', 'git can undo them.'),
            ],
            'An empty answer should not confirm.',
        );
        self::assertStringContainsString(
            " git can undo them.\n Rewrite the files? (yes/no) [no]:\n",
            $output->fetch(),
            'The question should be asked under its hint.',
        );
    }

    public function testDirectoryAndNameAreAskedUnderTheirHints(): void
    {
        $output = new BufferedOutput();
        $prompter = self::prompter("shop\n\n", $output);

        self::assertSame(
            ['shop', 'app/shop'],
            [$prompter->directory(), $prompter->name('app/shop')],
            'The typed directory and the default name should be returned.',
        );
        $display = $output->fetch();

        self::assertStringContainsString(
            " A new directory, or an empty one.\n Project directory:\n",
            $display,
            'The directory should be asked by its title, under its hint.',
        );
        self::assertStringContainsString(
            " In the form vendor/name.\n Composer package name [app/shop]:\n",
            $display,
            'The name should be asked by its title, under its hint, with its default.',
        );
    }

    public function testLayerIsChosenByNameAndNoneLeavesThePackageOut(): void
    {
        $output = new BufferedOutput();
        $layers = [
            'apache' => new Layer('acme/runtime', 'apache', 'Apache with mod_php.'),
            'plain' => new Layer('acme/runtime', 'plain'),
        ];

        $prompter = self::prompter("\nplain\n\nnone\n", $output);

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
                $prompter->layer('acme/runtime', $layers, 'apache'),
            ],
            'An empty answer should keep the default, "none" without one, and a name should choose its layer.',
        );

        $display = $output->fetch();

        self::assertStringContainsString(
            " Layers of acme/runtime. \"none\" leaves the package out.\n"
            . " Runtime [Leave the package out of the project.]:\n",
            $display,
            'Without a default the question should offer "none", titled after the package under its hint.',
        );
        self::assertStringContainsString(
            '[apache] Apache with mod_php.',
            $display,
            'A layer should be listed with its summary.',
        );
        self::assertStringContainsString(
            '[plain ] plain',
            $display,
            'A layer without a summary should be listed with its name.',
        );
        self::assertStringContainsString(
            '[none  ] Leave the package out of the project.',
            $display,
            'The answer "none" should be explained.',
        );
    }

    public function testLayerOfAGroupWithASummaryIsAskedWithIt(): void
    {
        $output = new BufferedOutput();
        $layers = ['nginx' => new Layer('acme/runtime', 'nginx', 'nginx with PHP-FPM.', group: 'server')];

        self::assertSame(
            $layers['nginx'],
            self::prompter("\n", $output)->layer('acme/runtime', $layers, 'nginx', 'The server that runs the application.'),
            'An empty answer should keep the default.',
        );

        $display = $output->fetch();

        self::assertStringContainsString(
            " The server that runs the application. \"none\" adds none.\n Server [nginx with PHP-FPM.]:\n",
            $display,
            'The group should title the question, under its summary.',
        );
        self::assertStringContainsString(
            '[none ] Add none of these layers.',
            $display,
            'The answer "none" should add no layer of the group.',
        );
    }

    public function testLayersAreChosenByNamesSeparatedByCommasAndNoneIsAllowed(): void
    {
        $output = new BufferedOutput();
        $layers = [
            'soap' => new Layer('acme/runtime', 'soap', 'The soap extension.', group: 'ext', multiple: true),
            'yaml' => new Layer('acme/runtime', 'yaml', group: 'ext', multiple: true),
        ];

        $prompter = self::prompter("\n\nyaml,soap\nnone\n", $output);

        self::assertSame(
            [
                [],
                [$layers['yaml']],
                [$layers['soap'], $layers['yaml']],
                [],
            ],
            [
                $prompter->layers('acme/runtime', $layers, [], ''),
                $prompter->layers('acme/runtime', $layers, ['yaml'], 'PHP extensions to build into the image.'),
                $prompter->layers('acme/runtime', $layers, ['yaml'], ''),
                $prompter->layers('acme/runtime', $layers, ['soap', 'yaml'], ''),
            ],
            'An empty answer should keep the defaults, "none" without one, and names should choose their layers.',
        );

        $display = $output->fetch();

        self::assertStringContainsString(
            " Layers of acme/runtime. Separate names with commas; \"none\" adds none.\n"
            . " EXT [Add none of these layers.]:\n",
            $display,
            'Without a default the question should offer "none", under a hint that tells how to choose several.',
        );
        self::assertStringContainsString(
            " PHP extensions to build into the image. Separate names with commas; \"none\" adds none.\n"
            . " EXT [yaml]:\n",
            $display,
            'The summary of the group should be the hint, with the recommended layers offered.',
        );
        self::assertStringContainsString(
            'EXT [The soap extension., yaml]',
            $display,
            'Several defaults should all be offered.',
        );
    }

    /**
     * Returns a prompter that reads the given lines as the answers.
     */
    private static function prompter(string $answers, BufferedOutput $output): SymfonyPrompter
    {
        $stream = fopen('php://memory', 'r+');

        self::assertIsResource(
            $stream,
            'The stream of answers should open.',
        );

        fwrite($stream, $answers);
        rewind($stream);

        $input = new ArrayInput([]);

        $input->setStream($stream);

        return new SymfonyPrompter(new SymfonyStyle($input, $output));
    }
}
