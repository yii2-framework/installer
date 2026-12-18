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
            'Layer of acme/runtime [Leave the package out of the project.]',
            $display,
            'Without a default the question should offer "none".',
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
        $layers = ['nginx' => new Layer('acme/runtime', 'nginx', 'nginx with PHP-FPM.')];

        self::assertSame(
            $layers['nginx'],
            self::prompter("\n", $output)->layer('acme/runtime', $layers, 'nginx', 'The server that runs the application.'),
            'An empty answer should keep the default.',
        );

        $display = $output->fetch();

        self::assertStringContainsString(
            'The server that runs the application. [nginx with PHP-FPM.]',
            $display,
            'The summary of the group should be the question.',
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
            'soap' => new Layer('acme/runtime', 'soap', 'The soap extension.'),
            'yaml' => new Layer('acme/runtime', 'yaml'),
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
            'Layers of acme/runtime [Add none of these layers.]',
            $display,
            'Without a default the question should offer "none".',
        );
        self::assertStringContainsString(
            'PHP extensions to build into the image. [yaml]',
            $display,
            'The summary of the group should be the question, with the recommended layers offered.',
        );
        self::assertStringContainsString(
            'Layers of acme/runtime [The soap extension., yaml]',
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
