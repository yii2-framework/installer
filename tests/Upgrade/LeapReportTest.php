<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Upgrade;

use PHPUnit\Framework\Attributes\{CoversClass, DataProviderExternal};
use PHPUnit\Framework\TestCase;
use yii2\framework\installer\tests\Provider\UpgradeReportProvider;
use yii2\framework\installer\tests\Support\Leap;
use yii2\framework\installer\Upgrade\LeapReport;

/**
 * Unit tests for {@see LeapReport} reading what an application needs from the JSON report of leap.
 *
 * {@see UpgradeReportProvider} for test case data providers.
 */
#[CoversClass(LeapReport::class)]
final class LeapReportTest extends TestCase
{
    public function testApplicationIsConfiguredUnlessTheReportDeniesIt(): void
    {
        self::assertSame(
            [
                true,
                true,
                false,
            ],
            [
                LeapReport::parse('{"results": []}')?->application,
                LeapReport::parse(Leap::report())?->application,
                LeapReport::parse(Leap::unconfigured())?->application,
            ],
            "Only 'false' should mean that checks did not run.",
        );
    }

    public function testBlockingFindingsAreTheOnesTheReportMarks(): void
    {
        $report = LeapReport::parse(
            Leap::report(
                Leap::result('php', 'a', 'fail'),
                Leap::result('any', 'b', 'fail', blocking: true),
                Leap::result('any', 'c', 'warning'),
            ),
        );

        self::assertSame(
            [
                ['any b: act on b.'],
                ['php a: act on a.', 'any b: act on b.'],
                ['php a: act on a.', 'any c: act on c.'],
                [],
            ],
            [
                $report?->blocking(),
                $report?->failures(),
                $report?->left(true),
                $report?->fixed(),
            ],
            'The name of a check should not matter, and a blocking finding should be told once.',
        );
    }

    public function testChangesAreReadFromTheFixOfEachResult(): void
    {
        $report = LeapReport::parse(
            Leap::report(
                ...[...Leap::changes(), Leap::rule('acme\\', 'src'), Leap::alias('@npm', 'node_modules')],
            ),
        );

        self::assertSame(
            [
                ['yiisoft/yii2:22.0.x-dev', 'yiisoft/yii2-bootstrap5:22.x-dev'],
                ['yiisoft/yii2-gii:22.x-dev'],
                ['yiisoft/yii2-jquery:^1.0@dev'],
                ['app\\' => '', 'acme\\' => 'src'],
                ['jquery@~3.6.4'],
                ['@npm' => 'node_modules'],
                [],
            ],
            [
                $report?->packages(false),
                $report?->packages(true),
                $report?->advised(),
                $report?->rules(),
                $report?->npm(),
                $report?->aliases(),
                $report?->advice(),
            ],
            'Each change should keep its values, and an optional package should only be advised.',
        );
    }

    public function testFindingsAboutAChangedPackageAreFixedWithIt(): void
    {
        $report = LeapReport::parse(
            Leap::report(
                Leap::companion('a/raised', '2', 'warning'),
                Leap::result('other', 'a/raised', 'fail'),
                Leap::result('other', 'a/raised', 'info'),
                Leap::result('other', 'a/raised', 'skipped'),
                Leap::companion('a/optional', '1', 'info', optional: true),
                Leap::result('other', 'a/optional', 'warning'),
                Leap::rule('app\\', ''),
                Leap::npm('jquery', '3'),
                Leap::result('other', 'a/alone', 'fail'),
                Leap::result('unknown', 'x', 'warning', ['new' => 'y']),
            ),
        );

        $changes = [
            'other a/raised: act on a/raised.',
            'composer-autoload app\\: act on app\\.',
            'composer-companion a/raised: act on a/raised.',
        ];

        self::assertSame(
            [
                $changes,
                [
                    'other a/alone: act on a/alone.',
                    'other a/optional: act on a/optional.',
                    'npm-packages jquery: act on jquery.',
                    'unknown x: act on x.',
                ],
                [
                    'other a/raised: act on a/raised.',
                    'composer-autoload app\\: act on app\\.',
                    'other a/alone: act on a/alone.',
                    'composer-companion a/raised: act on a/raised.',
                    'other a/optional: act on a/optional.',
                    'npm-packages jquery: act on jquery.',
                    'unknown x: act on x.',
                ],
                [
                    'composer-companion a/raised: act on a/raised.',
                    'other a/optional: act on a/optional.',
                    'unknown x: act on x.',
                ],
            ],
            [
                $report?->fixed(),
                $report?->left(true),
                $report?->left(false),
                $report?->advice(),
            ],
            'A finding should be told once, failures first, and stay for a person when nothing is raised.',
        );
    }

    /**
     * @param string $printed Output without a report.
     */
    #[DataProviderExternal(UpgradeReportProvider::class, 'unreadable')]
    public function testOutputWithoutResultsIsNoReport(string $printed): void
    {
        self::assertNull(LeapReport::parse($printed), "No results should give 'null'.");
    }

    public function testValuesOfAnotherTypeAreLeftOut(): void
    {
        $report = LeapReport::parse(
            '{"results": [1, {"check": 2, "status": "fail", "fix": "x"}, '
            . '{"check": "x", "blocking": 1, "fix": {"package": "a/b", "constraint": 1, "development": false}}]}',
        );

        self::assertSame(
            [
                [' : '],
                [],
                ['a/b:'],
                [],
                [],
            ],
            [
                $report?->failures(),
                $report?->blocking(),
                $report?->packages(false),
                $report?->packages(true),
                $report?->advised(),
            ],
            'A value that is not a string should read as empty.',
        );
    }
}
