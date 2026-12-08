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
    public function testEveryLayerIsAskedAboutAndEveryAcceptedOneIsReturned(): void
    {
        $output = new BufferedOutput();

        $prompter = self::prompter("yes\n\nyes\n\nno\n", $output);

        self::assertSame(
            [
                'first',
                'third',
                'fourth',
            ],
            $prompter->layers(
                [
                    'first' => new Layer('first', 'acme/first', '^1.0', 'First layer.'),
                    'second' => new Layer('second', 'acme/second', '^1.0', 'Second layer.'),
                    'third' => new Layer('third', 'acme/third', '^1.0', 'Third layer.'),
                    'fourth' => new Layer('fourth', 'acme/fourth', '^1.0', 'Fourth layer.', recommended: true),
                    'fifth' => new Layer('fifth', 'acme/fifth', '^1.0', 'Fifth layer.', recommended: true),
                ],
            ),
            'Each accepted layer should be returned; an empty answer should mean yes only for a recommended layer.',
        );
        self::assertStringContainsString(
            'Add the layer "second"? Second layer.',
            $output->fetch(),
            'Every layer should be asked about.',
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
