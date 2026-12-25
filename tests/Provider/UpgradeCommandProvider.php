<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Provider;

use yii2\framework\installer\Process\Launcher;
use yii2\framework\installer\tests\Support\Leap;

use function implode;
use function sprintf;
use function substr;

/**
 * Data provider for {@see \yii2\framework\installer\tests\Console\UpgradeCommandTest} test cases.
 */
final class UpgradeCommandProvider
{
    /**
     * Dry run of Rector.
     */
    public const string ANALYZE = 'php vendor/bin/rector process --dry-run --output-format=json --no-progress-bar';
    /**
     * Question to Composer for the directory of the tools.
     */
    public const string BIN = 'composer config --no-interaction bin-dir';
    /**
     * Check of the environment.
     */
    public const string CHECK = 'php vendor/bin/leap check 22.0 --format=json';
    /**
     * Manifest of an application that can be upgraded.
     */
    public const string MANIFEST = "{\n    \"require\": {\n        \"yiisoft/yii2\": \"~2.0.54\"\n    }\n}\n";
    /**
     * Analysis of the sources with the rules of leap.
     */
    public const string PHPSTAN = 'php vendor/bin/phpstan analyse --configuration=phpstan-leap.neon --memory-limit=1G '
        . '--error-format=json --no-progress';
    /**
     * Commands that come before the first check.
     */
    public const array PREPARED = [
        'composer require --dev yii2-extensions/leap --no-interaction',
        'php vendor/bin/leap init 22.0',
    ];
    /**
     * Rector writing its changes.
     */
    public const string REWRITE = 'php vendor/bin/rector process --output-format=json --no-progress-bar';
    /**
     * End of the output of a run that is not confirmed.
     */
    public const string UNAPPLIED = "\nNothing was applied. To apply the upgrade, commit the changes so far and run the "
        . "same command with \"--yes\".\n";

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function binaries(): iterable
    {
        yield 'default' => [
            "vendor/bin\n",
            'vendor/bin',
        ];
        yield 'bin-dir' => [
            "bin\n",
            'bin',
        ];
        yield 'vendor-dir' => [
            "lib/vendor/bin\n",
            'lib/vendor/bin',
        ];
        yield 'directory outside the application' => [
            "/opt/tools\n",
            '/opt/tools',
        ];
    }

    /**
     * @return iterable<string, array{string, bool, bool, string}>
     */
    public static function configurations(): iterable
    {
        $kept = "Kept rector.php, which exists; pass --overwrite to replace it.\r\n"
            . "Created phpstan-leap.neon\nSources: controllers\n";
        $told = '    Kept rector.php, which exists; pass --overwrite-config to replace it.' . "\n";

        yield 'one file kept' => [
            $kept,
            false,
            false,
            $told,
        ];
        yield 'one file kept, everything shown' => [
            $kept,
            false,
            true,
            "{$told}    Created phpstan-leap.neon\n    Sources: controllers\n",
        ];
        yield 'files replaced' => [
            "Replaced rector.php\nReplaced phpstan-leap.neon\n",
            true,
            false,
            '',
        ];
        yield 'nothing printed, everything shown' => [
            '',
            false,
            true,
            '',
        ];
    }

    /**
     * @return iterable<string, array{Launcher|null, list<string>, string, string}>
     */
    public static function conflicts(): iterable
    {
        $launcher = new Launcher('/opt/Yii Tools/yii-installer', '');

        yield 'every requirement checked' => [
            null,
            [],
            'Linux',
            'composer update --with-all-dependencies',
        ];
        yield 'one requirement ignored' => [
            null,
            ['php+'],
            'Linux',
            'composer update --with-all-dependencies --ignore-platform-req=php+',
        ];
        yield 'several ignored, with the static binary' => [
            $launcher,
            [
                'php',
                'ext-*',
            ],
            'Linux',
            "'/opt/Yii Tools/yii-installer' __composer update --with-all-dependencies --ignore-platform-req=php "
            . "'--ignore-platform-req=ext-*'",
        ];
        yield 'the same on Windows' => [
            $launcher,
            [
                'php',
                'ext-*',
            ],
            'Windows',
            '/opt/Yii Tools/yii-installer __composer update --with-all-dependencies --ignore-platform-req=php '
            . '--ignore-platform-req=ext-*',
        ];
    }

    /**
     * @return iterable<string, array{string, bool, bool, string}>
     */
    public static function explanations(): iterable
    {
        $results = [
            Leap::result('composer-yii', 'yiisoft/yii2-gii', 'fail'),
            Leap::result('database', 'db', 'warning'),
            Leap::result('mssql-rbac', 'authManager', 'skipped'),
            Leap::companion('yiisoft/yii2-gii', '22.x-dev', development: true),
            Leap::alias('@npm', 'node_modules'),
        ];
        $left = "    - database db: act on db.\n    - alias-npm @npm: act on @npm.\n";
        $gii = "    - composer-yii yiisoft/yii2-gii: act on yiisoft/yii2-gii.\n"
            . "    - composer-companion yiisoft/yii2-gii: act on yiisoft/yii2-gii.\n";

        yield 'findings by what happens to them' => [
            Leap::report(...$results),
            false,
            false,
            "    Fixed by the upgrade: 2 (\"-v\" lists them)\n    Left for you: 2\n{$left}",
        ];
        yield 'verbose' => [
            Leap::report(...$results),
            false,
            true,
            "    Fixed by the upgrade: 2\n{$gii}    Left for you: 2\n{$left}",
        ];
        yield 'packages not raised' => [
            Leap::report(...$results),
            true,
            false,
            "    Left for you: 4\n{$gii}{$left}",
        ];
        yield 'no console configuration' => [
            Leap::unconfigured(Leap::result('database', 'components', 'skipped')),
            false,
            false,
            "    No finding\n"
            . '    The checks that need the console configuration of the application, such as the one of its database, '
            . 'did not run, because it was not found. To run them: vendor/bin/leap check 22.0 --config=<file>' . "\n",
        ];
        yield 'no finding' => [
            Leap::report(),
            false,
            false,
            "    No finding\n",
        ];
    }

    /**
     * @return iterable<string, array{array<string, non-empty-list<array{int, string}>>, int, int, non-empty-string}>
     */
    public static function failures(): iterable
    {
        $unread = "The tool printed no report that the installer can read.\n";
        $broken = Leap::rectorErrors(
            [
                'message' => 'Syntax error, unexpected <info>',
                'file' => 'models/A.php',
                'line' => 9,
            ],
            [
                'message' => 'Crash.',
                'file' => 'models/B.php',
            ],
        );
        $unprocessed = "    Rector could not process: 2\n"
            . "    - models/A.php:9 Syntax error, unexpected <info>\n    - models/B.php Crash.\n"
            . "\"%s\" failed with exit code 1.\n%s"
            . 'No package was raised. Fix each file, or skip it in rector.php, commit the changes and run the same command '
            . "again.\n";

        yield 'leap cannot be installed' => [
            [
                self::PREPARED[0] => [
                    [
                        2,
                        "conflict\n",
                    ],
                ],
            ],
            2,
            1,
            "conflict\n\"" . self::PREPARED[0] . "\" failed with exit code 2.\n",
        ];
        yield 'Composer that cannot tell the directory of the tools' => [
            [
                self::BIN => [
                    [
                        1,
                        "invalid\n",
                    ],
                ],
            ],
            1,
            1,
            "invalid\n\"" . self::BIN . "\" failed with exit code 1.\n",
        ];
        yield 'Composer that tells no directory of the tools' => [
            [
                self::BIN => [
                    [
                        0,
                        "\n",
                    ],
                ],
            ],
            1,
            1,
            "\n\n{$unread}",
        ];
        yield 'leap does not know the target' => [
            [
                self::PREPARED[1] => [
                    [
                        64,
                        "unknown\n",
                    ],
                ],
            ],
            64,
            2,
            "unknown\n\"" . self::PREPARED[1] . "\" failed with exit code 64.\n",
        ];
        yield 'check that leap refuses' => [
            [
                self::CHECK => [
                    [
                        64,
                        "no file\n",
                    ],
                ],
            ],
            64,
            3,
            "no file\n\"" . self::CHECK . "\" failed with exit code 64.\n",
        ];
        yield 'check that ends without a report' => [
            [
                self::CHECK => [
                    [
                        1,
                        'broken',
                    ],
                ],
            ],
            1,
            3,
            "broken\n{$unread}",
        ];
        yield 'environment that cannot run the target' => [
            [
                self::CHECK => [
                    [
                        1,
                        Leap::report(
                            Leap::result('database', 'db', 'fail', blocking: true),
                            ...Leap::changes()
                        ),
                    ],
                ],
            ],
            1,
            3,
            "    To fix before the upgrade: 1\n    - database db: act on db.\n"
            . "    Fixed by the upgrade: 3 (\"-v\" lists them)\n"
            . "    Left for you: 1\n    - npm-packages jquery: act on jquery.\n"
            . "The application cannot be upgraded yet; none of its sources was changed.\n",
        ];
        yield 'environment with nothing else to change' => [
            [
                self::CHECK => [
                    [
                        1,
                        Leap::report(Leap::result('php', 'PHP', 'fail', blocking: true)),
                    ],
                ],
            ],
            1,
            3,
            "  ✔ Environment checked\n    To fix before the upgrade: 1\n    - php PHP: act on PHP.\n"
            . "The application cannot be upgraded yet; none of its sources was changed.\n",
        ];
        yield 'Rector that cannot analyze' => [
            [
                self::ANALYZE => [
                    [
                        1,
                        "error\n",
                    ],
                ],
            ],
            1,
            4,
            "error\n\"" . self::ANALYZE . "\" failed with exit code 1.\n",
        ];
        yield 'Rector that analyzes without a report' => [
            [
                self::ANALYZE => [
                    [
                        0,
                        'odd',
                    ],
                ],
            ],
            1,
            4,
            "odd\n{$unread}",
        ];
        yield 'Rector that cannot process a file in the analysis' => [
            [
                self::ANALYZE => [
                    [
                        1,
                        $broken,
                    ],
                ],
            ],
            1,
            4,
            "  ✔ Environment checked\n    Fixed by the upgrade: 3 (\"-v\" lists them)\n"
            . "    Left for you: 1\n    - npm-packages jquery: act on jquery.\n  ✘ Looking for code to rewrite\n"
            . sprintf($unprocessed, self::ANALYZE, ''),
        ];
        yield 'Rector that cannot process a file in the rewrite' => [
            [
                self::REWRITE => [
                    [
                        1,
                        $broken,
                    ],
                ],
            ],
            1,
            5,
            "  ✘ Rewriting the sources\n" . sprintf(
                $unprocessed,
                self::REWRITE,
                "Other files may be rewritten already; review them with \"git diff\".\n",
            ),
        ];
        yield 'Rector that fails with a report without errors' => [
            [
                self::ANALYZE => [
                    [
                        1,
                        Leap::rector(),
                    ],
                ],
            ],
            1,
            4,
            Leap::rector() . '"' . self::ANALYZE . "\" failed with exit code 1.\n",
        ];
        yield 'Rector that cannot write' => [
            [
                self::REWRITE => [
                    [
                        2,
                        "error\n",
                    ],
                ],
            ],
            2,
            5,
            "error\n\"" . self::REWRITE . "\" failed with exit code 2.\n",
        ];
        yield 'packages that conflict' => [
            [
                'composer update --with-all-dependencies --no-interaction' => [
                    [
                        2,
                        "conflict\n",
                    ],
                ],
            ],
            2,
            8,
            "conflict\n\"composer update --with-all-dependencies --no-interaction\" failed with exit code 2.\n"
            . 'The constraints of the application conflict as Composer tells above. Its composer.json keeps the new '
            . "constraints:\nresolve the conflict there and run \"composer update --with-all-dependencies\".\n",
        ];
    }

    /**
     * @return array<string, non-empty-list<array{int, string}>>
     */
    public static function finished(): array
    {
        return [
            self::CHECK => [
                [
                    1,
                    Leap::report(...Leap::changes()),
                ],
                [
                    0,
                    Leap::report(),
                ],
            ],
            self::PHPSTAN => [
                [
                    0,
                    Leap::phpstan(),
                ],
            ],
        ];
    }

    /**
     * @return iterable<string, array{Launcher|null, list<string>}>
     */
    public static function launchers(): iterable
    {
        $arguments = [
            'vendor/bin/phpstan',
            'analyse',
            '--configuration=phpstan-leap.neon',
            '--memory-limit=1G',
            '--error-format=json',
            '--no-progress',
        ];

        yield 'PHP of the machine' => [
            null,
            [
                'php',
                ...$arguments,
            ],
        ];
        yield 'archive' => [
            new Launcher('/opt/yii-installer.phar', '/usr/bin/php'),
            [
                '/usr/bin/php',
                ...$arguments,
            ],
        ];
        yield 'static binary' => [
            new Launcher('/opt/yii-installer', ''),
            [
                '/opt/yii-installer',
                '__php',
                ...$arguments,
                '--debug',
            ],
        ];
    }

    /**
     * @return iterable<string, array{array<string, string>, array<string, non-empty-list<array{int, string}>>, string, string}>
     */
    public static function preconditions(): iterable
    {
        $application = ['composer.json' => self::MANIFEST];
        $tracked = 'git ls-files --error-unmatch composer.json';
        $status = 'git status --porcelain -- .';
        $foreign = '"{directory}" has no composer.json that requires yiisoft/yii2; run the command in the root of a Yii '
            . "application.\n";
        $dirty = "The application has uncommitted changes; commit them, or pass \"--allow-dirty\" to upgrade it anyway.\n";

        yield 'no manifest' => [
            [],
            [],
            '8.3.0',
            $foreign,
        ];
        yield 'manifest of another project' => [
            ['composer.json' => '{"require": {"php": "*"}}'],
            [],
            '8.3.0',
            $foreign,
        ];
        yield 'manifest without requirements' => [
            ['composer.json' => '{"require": 1}'],
            [],
            '8.3.0',
            $foreign,
        ];
        yield 'manifest that is no object' => [
            ['composer.json' => '1'],
            [],
            '8.3.0',
            "\"{directory}/composer.json\" is not a JSON object.\n",
        ];
        yield 'older PHP' => [
            $application,
            [],
            '8.2.30',
            "The upgrade tools need PHP 8.3.0 or higher and this is PHP 8.2.30; run the installer with a newer PHP.\n",
        ];
        yield 'no git' => [
            $application,
            [
                $tracked => [
                    [
                        127,
                        '',
                    ],
                ],
            ],
            '8.3.0',
            "\"git\" could not be run; install it, because it is the way to undo the upgrade.\n",
        ];
        yield 'no repository' => [
            $application,
            [
                $tracked => [
                    [
                        128,
                        'fatal: not a git repository',
                    ],
                ],
            ],
            '8.3.0',
            '"{directory}" is not under version control; commit the application to a git repository, which can undo the '
            . "upgrade.\n",
        ];
        yield 'uncommitted changes' => [
            $application,
            [
                $status => [
                    [
                        0,
                        " M composer.json\n",
                    ],
                ],
            ],
            '8.3.0',
            $dirty,
        ];
        yield 'state that git cannot tell' => [
            $application,
            [
                $status => [
                    [
                        128,
                        '',
                    ],
                ],
            ],
            '8.3.0',
            $dirty,
        ];
    }

    /**
     * @return iterable<string, array{array<string, non-empty-list<array{int, string}>>, int, string}>
     */
    public static function remains(): iterable
    {
        $before = [1, Leap::report(...Leap::changes())];
        $clean = [self::PHPSTAN => [[0, Leap::phpstan()]]];

        yield 'nothing' => [
            [
                self::CHECK => [
                    $before,
                    [
                        0,
                        Leap::report(),
                    ],
                ],
                ...$clean,
            ],
            0,
            "    No finding is left\n\n  Upgraded in 0 s\n",
        ];
        yield 'aliases, which are only advised' => [
            [
                self::CHECK => [
                    $before,
                    [
                        0,
                        Leap::report(
                            Leap::alias('@npm', 'node_modules'),
                            Leap::alias('@bower', 'b')
                        ),
                    ],
                ],
                ...$clean,
            ],
            0,
            "    No finding is left\n\n  Upgraded in 0 s\n\n    Files  1 rewritten\n"
            . "    Raised yiisoft/yii2:22.0.x-dev, yiisoft/yii2-bootstrap5:22.x-dev, yiisoft/yii2-gii:22.x-dev\n"
            . "    Rules  app\\\n"
            . '    Alias  point @npm to node_modules and @bower to b of the application, in every configuration file '
            . 'that defines the alias (web, console and tests in the basic template); the check reads only the console '
            . "one\n    Next ",
        ];
        yield 'NPM package' => [
            [
                self::CHECK => [
                    $before,
                    [
                        0,
                        Leap::report(Leap::npm('jquery', '~3.6.4')),
                    ],
                ],
                ...$clean,
            ],
            78,
            "  Review needed: 1 NPM package left; upgraded in 0 s\n\n    Files  1 rewritten\n"
            . "    Raised yiisoft/yii2:22.0.x-dev, yiisoft/yii2-bootstrap5:22.x-dev, yiisoft/yii2-gii:22.x-dev\n"
            . "    Rules  app\\\n"
            . "    NPM    npm install \"jquery@~3.6.4\"\n    Check  vendor/bin/leap check 22.0\n",
        ];
        yield 'NPM constraint that looks like a tag' => [
            [
                self::CHECK => [
                    $before, [
                        0,
                        Leap::report(Leap::npm('jquery', '<info>')),
                    ],
                ],
                ...$clean,
            ],
            78,
            "    NPM    npm install \"jquery@<info>\"\n",
        ];
        yield 'finding' => [
            [
                self::CHECK => [
                    $before,
                    [
                        0,
                        Leap::report(),
                    ],
                ],
                self::PHPSTAN => [
                    [
                        1,
                        Leap::phpstan(['a.php' => [['Found.', 1]]]),
                    ],
                ],
            ],
            78,
            "    Left to review: 1\n    - a.php:1 Found.\n\n  Review needed: 1 finding left; upgraded in 0 s\n",
        ];
    }

    /**
     * @return array<string, non-empty-list<array{int, string}>>
     */
    public static function replies(Launcher|null $launcher = null): array
    {
        $php = $launcher === null ? 'php' : implode(' ', $launcher->php());
        $composer = $launcher === null ? 'composer' : implode(' ', $launcher->composer());
        $replies = [
            $composer . substr(self::BIN, 8) => [
                [
                    0,
                    "vendor/bin\n",
                ],
            ],
        ];

        $answers = [
            self::CHECK => [
                [
                    1,
                    Leap::report(...Leap::changes()),
                ],
                [
                    1,
                    Leap::report(
                        Leap::result('mssql-session', 'data', 'fail'),
                        Leap::result('alias-npm', '@npm', 'warning'),
                        Leap::alias('@npm', 'node_modules'),
                        Leap::companion('yiisoft/yii2-jquery', '^1.0@dev', 'info', optional: true),
                        Leap::npm('jquery', '~3.6.4'),
                        Leap::npm('bootstrap', '^5.3.2'),
                    ),
                ],
            ],
            self::ANALYZE => [
                [
                    2,
                    Leap::rector('controllers/<info>.php'),
                ],
            ],
            self::REWRITE => [
                [
                    0,
                    Leap::rector('controllers/<info>.php'),
                ],
            ],
            self::PHPSTAN => [
                [
                    1,
                    Leap::phpstan(['controllers/<info>.php' => [['Reference to <info>.', 6]]]),
                ],
            ],
        ];

        foreach ($answers as $command => $runs) {
            $replies[$php . substr($command, 3)] = $runs;
        }

        return $replies;
    }

    /**
     * @return iterable<string, array{array<string, mixed>, list<string>}>
     */
    public static function skippedStages(): iterable
    {
        $raise = [
            'composer require --no-update --no-interaction yiisoft/yii2:22.0.x-dev yiisoft/yii2-bootstrap5:22.x-dev',
            'composer require --dev --no-update --no-interaction yiisoft/yii2-gii:22.x-dev',
            'composer update --with-all-dependencies --no-interaction',
        ];

        yield 'no Rector' => [
            [
                '--yes' => true,
                '--no-rector' => true,
            ],
            [
                ...$raise,
                self::CHECK,
                self::PHPSTAN,
            ],
        ];
        yield 'no Rector and no confirmation' => [
            ['--no-rector' => true],
            [],
        ];
        yield 'no Composer' => [
            [
                '--yes' => true,
                '--no-composer' => true,
            ],
            [
                self::ANALYZE,
                self::REWRITE,
                self::CHECK,
                self::PHPSTAN,
            ],
        ];
        yield 'no Composer and no confirmation' => [
            ['--no-composer' => true],
            [self::ANALYZE],
        ];
        yield 'neither, which changes nothing' => [
            [
                '--no-rector' => true,
                '--no-composer' => true,
            ],
            [
                self::CHECK,
                self::PHPSTAN,
            ],
        ];
    }

    /**
     * @return iterable<string, array{Launcher|null, string, string, string, string}>
     */
    public static function typed(): iterable
    {
        yield 'PHP of the machine' => [
            null,
            '',
            'composer',
            '',
            'Linux',
        ];
        yield 'clone' => [
            new Launcher('/srv/installer/bin/yii-installer', '/usr/bin/php'),
            '',
            'composer',
            '',
            'Linux',
        ];
        yield 'archive' => [
            new Launcher('/opt/yii-installer.phar', '/usr/bin/php'),
            '',
            'composer',
            '',
            'Linux',
        ];
        yield 'static binary' => [
            new Launcher('/opt/yii-installer', ''),
            '/opt/yii-installer __php ',
            '/opt/yii-installer __composer',
            ' --debug',
            'Linux',
        ];
        yield 'static binary in a directory with a space' => [
            new Launcher('/opt/Yii Tools/yii-installer', ''),
            "'/opt/Yii Tools/yii-installer' __php ",
            "'/opt/Yii Tools/yii-installer' __composer",
            ' --debug',
            'Linux',
        ];
        yield 'the same directory on Windows' => [
            new Launcher('C:\\Yii Tools\\yii-installer.exe', ''),
            'C:\\Yii Tools\\yii-installer.exe __php ',
            'C:\\Yii Tools\\yii-installer.exe __composer',
            ' --debug',
            'Windows',
        ];
    }

    /**
     * @return iterable<string, array{array<string, non-empty-list<array{int, string}>>, int, non-empty-string}>
     */
    public static function unchecked(): iterable
    {
        $before = [
            1,
            Leap::report(...Leap::changes()),
        ];
        $clean = [
            self::PHPSTAN => [
                [
                    0,
                    Leap::phpstan(),
                ],
            ],
        ];

        $rows = "\n  The upgrade was applied, but its last checks did not complete; ended in 0 s\n\n    Files  1 rewritten\n"
            . "    Raised yiisoft/yii2:22.0.x-dev, yiisoft/yii2-bootstrap5:22.x-dev, yiisoft/yii2-gii:22.x-dev\n"
            . "    Rules  app\\\n%s    Check  vendor/bin/leap check 22.0; vendor/bin/phpstan analyse "
            . "--configuration=phpstan-leap.neon --memory-limit=1G\n    Next   fix what the tool that failed tells, run the "
            . "commands above, then run the tests of the application and review \"git diff\"\n";

        $unchecked = sprintf($rows, '');
        // without a last check, the packages of the first one stay.
        $unknown = sprintf($rows, "    NPM    npm install \"jquery@~3.6.4\"\n    Option yiisoft/yii2-jquery:^1.0@dev\n");

        yield 'check that cannot run any more' => [
            [
                self::CHECK => [
                    $before,
                    [
                        255,
                        "crashed\n",
                    ],
                ],
                ...$clean,
            ],
            255,
            "crashed\n\"" . self::CHECK . "\" failed with exit code 255.\n  ✔ Sources checked with PHPStan\n{$unknown}",
        ];
        yield 'check that cannot run any more and a finding of PHPStan' => [
            [
                self::CHECK => [
                    $before,
                    [
                        255,
                        "crashed\n",
                    ],
                ],
                self::PHPSTAN => [
                    [
                        1,
                        Leap::phpstan(['a.php' => [['Found.', 1]]]),
                    ],
                ],
            ],
            255,
            "  ✔ Sources checked with PHPStan\n    Left to review: 1\n    - a.php:1 Found.\n{$unknown}",
        ];
        yield 'neither the check nor PHPStan can run' => [
            [
                self::CHECK => [
                    $before,
                    [
                        64,
                        "crashed\n",
                    ],
                ],
                self::PHPSTAN => [
                    [
                        255,
                        "crashed\n",
                    ],
                ],
            ],
            64,
            "crashed\n\"" . self::PHPSTAN . "\" failed with exit code 255.\n{$unknown}",
        ];
        yield 'PHPStan that ends without a report' => [
            [
                self::CHECK => [
                    $before,
                    [
                        0,
                        Leap::report(),
                    ],
                ],
                self::PHPSTAN => [
                    [
                        1,
                        'invalid',
                    ],
                ],
            ],
            1,
            "invalid\nThe tool printed no report that the installer can read.\n{$unchecked}",
        ];
        yield 'PHPStan that cannot run' => [
            [
                self::CHECK => [
                    $before,
                    [
                        0,
                        Leap::report(),
                    ],
                ],
                self::PHPSTAN => [
                    [
                        255,
                        "crashed\n",
                    ],
                ],
            ],
            255,
            "crashed\n\"" . self::PHPSTAN . "\" failed with exit code 255.\n{$unchecked}",
        ];
    }
}
