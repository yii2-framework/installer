<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Console;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use yii2\framework\installer\Console\{Banner, CheckCommand, RequirementReport};
use yii2\framework\installer\Requirement\RequirementChecker;
use yii2\framework\installer\tests\Support\FakePlatform;

/**
 * Unit tests for {@see CheckCommand} and {@see RequirementReport}: the report of what the machine has and lacks.
 */
#[CoversClass(Banner::class)]
#[CoversClass(CheckCommand::class)]
#[CoversClass(RequirementReport::class)]
final class CheckCommandTest extends TestCase
{
    public function testDecoratedOutputOpensWithTheBanner(): void
    {
        $tester = new CommandTester(new CheckCommand(new RequirementChecker(new FakePlatform())));

        $tester->execute([], ['decorated' => true]);

        self::assertStringStartsWith(
            "\n  \e[34;1mYii 22.0\e[39;22m\n\n",
            $tester->getDisplay(true),
            'The banner should come before the requirements.',
        );
    }

    public function testListsEveryRequirementWhenTheMachineHasThemAll(): void
    {
        $platform = new FakePlatform();

        [$exitCode, $display] = self::execute(
            $platform,
            ['directory' => '/srv/app'],
        );

        self::assertSame(
            [
                0,
                "\n  Tools\n"
                . "    ✔ archive extraction\n"
                . "\n  Project\n"
                . "    ✔ writable directory\n"
                . "\n  2 met · 0 missing\n"
                . "This machine can install the application.\n"
                . "Composer checks PHP and its extensions against what each package requires,\n"
                . "and the tools of a layer are checked when the layer is chosen.\n",
                ['/srv/app'],
            ],
            [
                $exitCode,
                $display,
                $platform->directories,
            ],
            'Every requirement should be listed as met, the directory included.',
        );
    }

    public function testMissingRequirementFailsWithItsHint(): void
    {
        [$exitCode, $display] = self::execute(
            new FakePlatform([], ['npm']),
            [],
        );

        self::assertSame(
            [
                1,
                "\n  Tools\n"
                . "    ✘ archive extraction: Install the PHP extension \"zip\", or \"unzip\" or \"7z\" on the PATH.\n"
                . "\n  0 met · 1 missing\n"
                . "This machine cannot install the application yet.\n",
            ],
            [
                $exitCode,
                $display,
            ],
            'The missing requirement should carry its hint, no directory should be checked, and the failure be stated.',
        );
    }

    /**
     * Runs the command and returns its exit code and output.
     *
     * @param array<string, mixed> $input Command input.
     *
     * @return array{int, string}
     */
    private static function execute(FakePlatform $platform, array $input): array
    {
        $tester = new CommandTester(new CheckCommand(new RequirementChecker($platform)));

        return [
            $tester->execute($input),
            $tester->getDisplay(true),
        ];
    }
}
