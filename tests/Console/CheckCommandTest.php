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
            "\n  \e[34;1m██╗   ██╗██╗██╗",
            $tester->getDisplay(true),
            'The banner should come before the requirements.',
        );
    }
    public function testListsEveryRequirementWhenTheMachineHasThemAll(): void
    {
        $platform = new FakePlatform();

        [$exitCode, $display] = self::execute(
            $platform,
            [
                'directory' => '/srv/app',
                '--layer' => ['bootstrap'],
            ],
        );

        self::assertSame(
            [
                0,
                "\n  PHP\n"
                . "    ✔ PHP 8.4.1\n"
                . "    ✔ PHP version allowed by every dependency\n"
                . "\n  Extensions\n"
                . "    ✔ ctype  ✔ dom  ✔ filter  ✔ iconv  ✔ intl\n"
                . "    ✔ mbstring  ✔ openssl  ✔ pdo  ✔ pdo_sqlite  ✔ tokenizer\n"
                . "\n  Tools\n"
                . "    ✔ archive extraction\n"
                . "    ✔ npm\n"
                . "\n  Project\n"
                . "    ✔ writable directory\n"
                . "\n  15 met · 0 to review · 0 missing\n"
                . "This machine can install the application.\n",
                ['/srv/app'],
            ],
            [$exitCode, $display, $platform->directories],
            'Every requirement should be listed as met, the layer and the directory included.',
        );
    }

    public function testMissingRequirementFailsAndAWarningDoesNot(): void
    {
        [$warningCode, $warningDisplay] = self::execute(
            new FakePlatform('8.6.0'),
            ['--ignore-platform-req' => ['ext-intl']],
        );
        [$missingCode, $missingDisplay] = self::execute(
            new FakePlatform('8.6.0', ['zip'], []),
            ['--layer' => ['bootstrap']],
        );

        self::assertSame(
            [0, 1],
            [$warningCode, $missingCode],
            'A warning alone should pass, and a missing requirement should fail.',
        );
        self::assertSame(
            "\n  PHP\n"
            . "    ✔ PHP 8.6.0\n"
            . '    ! PHP version allowed by every dependency: Some dependencies do not allow PHP 8.6.0 yet; pass '
            . "\"--ignore-platform-req=php\" if Composer refuses it.\n"
            . "\n  Extensions\n"
            . "    ✔ ctype  ✔ dom  ✔ filter  ✔ iconv  ✔ mbstring\n"
            . "    ✔ openssl  ✔ pdo  ✔ pdo_sqlite  ✔ tokenizer\n"
            . "\n  Tools\n"
            . "    ✔ archive extraction\n"
            . "\n  11 met · 1 to review · 0 missing\n"
            . "This machine can install the application.\n",
            $warningDisplay,
            'The warning should carry its hint under its heading and be counted apart.',
        );
        self::assertStringNotContainsString(
            'ext-intl',
            $warningDisplay,
            'An ignored requirement should not be listed.',
        );
        self::assertStringEndsWith(
            "    ✘ ext-tokenizer: Install or enable the PHP extension \"tokenizer\".\n"
            . "\n  Tools\n"
            . "    ✔ archive extraction\n"
            . "    ✘ npm: The layer \"bootstrap\" needs \"npm\" on the PATH.\n"
            . "\n  2 met · 1 to review · 11 missing\n"
            . "This machine cannot install the application yet.\n",
            $missingDisplay,
            'The missing tool should carry its hint, no directory should be checked, and the failure should be stated.',
        );
    }

    public function testUnknownLayerIsRejected(): void
    {
        [$exitCode, $display] = self::execute(
            new FakePlatform(),
            ['--layer' => ['tailwind']],
        );

        self::assertSame(
            [1, "Unknown layer \"tailwind\". Available layers: bootstrap.\n"],
            [$exitCode, $display],
            'An unknown layer should be reported without a check.',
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
