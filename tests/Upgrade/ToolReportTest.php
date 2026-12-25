<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Upgrade;

use PHPUnit\Framework\Attributes\{CoversClass, DataProviderExternal};
use PHPUnit\Framework\TestCase;
use yii2\framework\installer\tests\Provider\UpgradeReportProvider;
use yii2\framework\installer\Upgrade\ToolReport;

/**
 * Unit tests for {@see ToolReport} reading the JSON output of Rector and PHPStan.
 *
 * {@see UpgradeReportProvider} for test case data providers.
 */
#[CoversClass(ToolReport::class)]
final class ToolReportTest extends TestCase
{
    /**
     * @param string $printed Output of PHPStan.
     * @param list<string>|null $findings Expected lines.
     */
    #[DataProviderExternal(UpgradeReportProvider::class, 'findings')]
    public function testFindingsNameTheFileInTheApplicationAndTheLine(string $printed, array|null $findings): void
    {
        self::assertSame(
            $findings,
            ToolReport::phpstan($printed, '/app'),
            "Every message should be one line, and an output without a report should give 'null'.",
        );
    }

    /**
     * @param string $printed Output of Rector.
     * @param array{files: list<string>, diffs: list<string>, errors: list<string>}|null $changes Expected files, diffs
     * and errors.
     */
    #[DataProviderExternal(UpgradeReportProvider::class, 'rewrites')]
    public function testRewritesNameTheFilesAndTheirDiffs(string $printed, array|null $changes): void
    {
        self::assertSame(
            $changes,
            ToolReport::rector($printed),
            "A report without changes should give none, and an output without a report 'null'.",
        );
    }
}
