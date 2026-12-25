<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Provider;

use yii2\framework\installer\tests\Support\Vendor;

/**
 * Data provider for {@see \yii2\framework\installer\tests\Console\NewCommandTest} test cases.
 */
final class NewCommandProvider
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function composeFiles(): iterable
    {
        yield 'compose.yaml' => ['compose.yaml'];
        yield 'compose.yml' => ['compose.yml'];
        yield 'docker-compose.yaml' => ['docker-compose.yaml'];
        yield 'docker-compose.yml' => ['docker-compose.yml'];
    }

    /**
     * @return iterable<string, array{string, list<string>, string}>
     */
    public static function declinedAndNamedGroups(): iterable
    {
        yield 'package without groups' => [
            Vendor::FRONTEND,
            [
                'bootstrap',
                'none',
            ],
            '"--layer" names "bootstrap" and "none" for "yii2-framework/starter-frontend", which has one group of layers.',
        ];
        yield 'only group, which takes several layers' => [
            <<<JSON
            {
                "groups": {
                    "features": {
                        "multiple": true
                    }
                },
                "layers": {
                    "debug": {
                        "group": "features",
                        "recommended": true
                    },
                    "user": {
                        "group": "features"
                    }
                }
            }
            JSON,
            [
                'none',
                'user',
                'debug',
            ],
            '"--layer" names "user", "debug" and "none" for "yii2-framework/starter-frontend", which has one group of '
            . 'layers.',
        ];
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, list<string>}>
     */
    public static function failedStartOutputs(): iterable
    {
        yield 'port already in use' => [
            [],
            'docker compose up --detach --wait --wait-timeout 120',
            [
                " Container shop-app-1 Starting\n",
                "Error response from daemon: failed to bind host port 0.0.0.0:8080/tcp: address already in use\n",
            ],
        ];
        yield 'containers not healthy before the given timeout' => [
            ['--start-timeout' => '5'],
            'docker compose up --detach --wait --wait-timeout 5',
            [
                "application not healthy after 5s\n",
            ],
        ];
    }

    /**
     * @return iterable<string, array{array<string, mixed>, int, list<string>, string}>
     */
    public static function failedStarts(): iterable
    {
        yield 'Docker Compose fails' => [
            [],
            1,
            ['docker', 'compose', 'up', '--detach', '--wait', '--wait-timeout', '120'],
            "Docker Compose could not start it (exit code 1), but the project is installed.\n",
        ];
        yield 'containers not running before the given timeout' => [
            ['--start-timeout' => '5'],
            1,
            ['docker', 'compose', 'up', '--detach', '--wait', '--wait-timeout', '5'],
            "Docker Compose could not start it (exit code 1), but the project is installed.\n",
        ];
        yield 'docker cannot be run' => [
            [],
            127,
            ['docker', 'compose', 'up', '--detach', '--wait', '--wait-timeout', '120'],
            "\"docker\" could not be run, but the project is installed.\n",
        ];
    }

    /**
     * @return iterable<string, array{bool, int, non-empty-string}>
     */
    public static function postMigrateScripts(): iterable
    {
        $closing = "  Ready in 0 s\n\n    Start  php yii serve\n    In     {directory}/\n";

        yield 'one line per step' => [
            true,
            0,
            "  ✔ Database migrations applied\n"
            . "  Running the post-migration script\n\n    printed\n\n"
            . "  ✔ Post-migration script run\n\n{$closing}",
        ];
        yield 'everything the steps print' => [
            false,
            0,
            "  Applying the database migrations\n"
            . "  ✔ Database migrations applied\n"
            . "  Running the post-migration script\n\n    printed\n\n"
            . "  ✔ Post-migration script run\n\n{$closing}",
        ];
        yield 'script that fails' => [
            true,
            9,
            "  ✔ Database migrations applied\n"
            . "  Running the post-migration script\n\n    printed\n\n"
            . "\"composer run-script --no-interaction post-migrate-cmd\" failed with exit code 9.\n",
        ];
    }

    /**
     * @return iterable<string, array{string, string, list<string>, array<string, list<string>>}>
     */
    public static function recommendedLayers(): iterable
    {
        $frontend = 'yii2-framework/starter-frontend';
        $runtime = 'yii2-framework/starter-runtime';
        $themes = '{"layers": {"bootstrap": {"recommended": true}, "plain": {}}}';

        yield 'no layer named' => [
            Vendor::FRONTEND,
            Vendor::RUNTIME_GROUPS,
            [],
            [$frontend => ['bootstrap'], $runtime => ['nginx', 'yaml']],
        ];
        yield 'package that recommends none' => [
            Vendor::FRONTEND,
            Vendor::RUNTIME,
            [],
            [$frontend => ['bootstrap']],
        ];
        yield 'layer named in a group that takes one' => [
            $themes,
            Vendor::RUNTIME_GROUPS,
            ['starter-frontend:plain', 'starter-runtime:apache'],
            [$frontend => ['plain'], $runtime => ['apache', 'yaml']],
        ];
        yield 'layer named in a group that takes several' => [
            Vendor::FRONTEND,
            Vendor::RUNTIME_GROUPS,
            ['starter-runtime:soap'],
            [$frontend => ['bootstrap'], $runtime => ['nginx', 'soap', 'yaml']],
        ];
        yield 'package without groups declined' => [
            Vendor::FRONTEND,
            Vendor::RUNTIME_GROUPS,
            ['starter-frontend:none'],
            [$runtime => ['nginx', 'yaml']],
        ];
        yield 'package of groups declined, twice' => [
            Vendor::FRONTEND,
            Vendor::RUNTIME_GROUPS,
            ['starter-runtime:none', 'starter-runtime:none'],
            [$frontend => ['bootstrap']],
        ];
        yield 'layer named and the other groups declined' => [
            Vendor::FRONTEND,
            Vendor::RUNTIME_GROUPS,
            ['starter-runtime:apache', 'starter-runtime:none'],
            [$frontend => ['bootstrap'], $runtime => ['apache']],
        ];
        yield 'recommended layer whose required group has no layer' => [
            Vendor::FRONTEND,
            <<<JSON
            {
                "layers": {
                    "nginx": {
                        "group": "runtime"
                    },
                    "yaml": {
                        "group": "extensions",
                        "recommended": true,
                        "requires-groups": ["runtime"]
                    }
                }
            }
            JSON,
            [],
            [$frontend => ['bootstrap']],
        ];
        yield 'layer called none, which cannot be named' => [
            '{"layers": {"bootstrap": {}, "none": {"recommended": true}}}',
            Vendor::RUNTIME,
            ['starter-frontend:none'],
            [],
        ];
    }

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function refusedPlatforms(): iterable
    {
        $retry = 'Install it, or, if the application runs elsewhere, such as in Docker, run the installer again in an '
            . 'empty directory with';

        yield 'missing extension' => [
            [
                "  Problem 1\n",
                '    - spiral/roadrunner-worker v3.6.2 requires ext-sockets * -> it is missing from your system. '
                . "Install or enable PHP's sockets extension.\n",
                'Alternatively, you can run Composer with `--ignore-platform-req=ext-sockets` to temporarily ignore '
                . "these required extensions.\n",
            ],
            "This PHP does not meet what a package requires: ext-sockets.\n"
            . "{$retry} --ignore-platform-req=ext-sockets.\n",
        ];
        yield 'PHP version' => [
            [
                '    - ezyang/htmlpurifier v4.19.0 requires php ~7.4.0 || ~8.0.0 -> your php version (8.6.0) does not '
                . "satisfy that requirement.\n",
            ],
            "This PHP does not meet what a package requires: php.\n"
            . "{$retry} --ignore-platform-req=php.\n",
        ];
        yield 'PHP version and extensions, each named once' => [
            [
                "    - acme/worker requires php ^9.0 -> your php version (8.4.1) does not satisfy that requirement.\n",
                'Alternatively, you can run Composer with `--ignore-platform-req=ext-sockets '
                . "--ignore-platform-req=ext-intl` to temporarily ignore these required extensions.\n",
                'Alternatively, you can run Composer with `--ignore-platform-req=ext-sockets` to temporarily ignore '
                . "these required extensions.\n",
            ],
            "This PHP does not meet what a package requires: php, ext-sockets, ext-intl.\n"
            . "{$retry} --ignore-platform-req=php --ignore-platform-req=ext-sockets --ignore-platform-req=ext-intl.\n",
        ];
        yield 'PHP version that Composer also suggests ignoring' => [
            [
                "    - acme/worker requires php ^9.0 -> your php version (8.4.1) does not satisfy that requirement.\n",
                "Alternatively, you can run Composer with `--ignore-platform-req=php`.\n",
            ],
            "This PHP does not meet what a package requires: php.\n"
            . "{$retry} --ignore-platform-req=php.\n",
        ];
        yield 'nothing about the platform' => [
            [
                "Your requirements could not be resolved to an installable set of packages.\n",
            ],
            'If Composer names a PHP version or an extension this PHP lacks, install it, or, if the application runs '
            . "elsewhere,\nsuch as in Docker, run the installer again in an empty directory with "
            . "--ignore-platform-req=<requirement>.\n",
        ];
    }

    /**
     * @return iterable<string, array{array<string, mixed>, bool, string}>
     */
    public static function rejectedInputs(): iterable
    {
        yield 'directory that is not empty' => [
            [],
            true,
            'exists and is not empty.',
        ];
        yield 'layer without a package' => [
            ['--layer' => ['bootstrap']],
            false,
            '"bootstrap" names no layer; use "--layer=<package>:<name>".',
        ];
        yield 'layer without a name' => [
            ['--layer' => ['yii2-framework/starter-frontend:']],
            false,
            '"yii2-framework/starter-frontend:" names no layer;',
        ];
        yield 'package name without vendor' => [
            ['--name' => 'site'],
            false,
            '"site" is not a valid Composer package name; use "vendor/name".',
        ];
        yield 'package name with uppercase' => [
            ['--name' => 'Acme/Site'],
            false,
            '"Acme/Site" is not a valid Composer package name',
        ];
        yield 'package name with a leading invalid character' => [
            ['--name' => '!acme/site'],
            false,
            '"!acme/site" is not a valid Composer package name',
        ];
        yield 'package name with a trailing invalid character' => [
            ['--name' => 'acme/site!'],
            false,
            '"acme/site!" is not a valid Composer package name',
        ];
        yield 'start timeout of zero seconds' => [
            ['--start-timeout' => '0'],
            false,
            '"0" is not a valid start timeout; use "--start-timeout=<seconds>", a whole number greater than 0.',
        ];
        yield 'negative start timeout' => [
            ['--start-timeout' => '-30'],
            false,
            '"-30" is not a valid start timeout;',
        ];
        yield 'start timeout with a fraction' => [
            ['--start-timeout' => '1.5'],
            false,
            '"1.5" is not a valid start timeout;',
        ];
        yield 'start timeout with an exponent' => [
            ['--start-timeout' => '1e3'],
            false,
            '"1e3" is not a valid start timeout;',
        ];
        yield 'start timeout that is a word' => [
            ['--start-timeout' => 'two'],
            false,
            '"two" is not a valid start timeout;',
        ];
        yield 'empty start timeout' => [
            ['--start-timeout' => ''],
            false,
            '"" is not a valid start timeout;',
        ];
        yield 'start timeout with a leading zero' => [
            ['--start-timeout' => '090'],
            false,
            '"090" is not a valid start timeout;',
        ];
        yield 'start timeout with a sign' => [
            ['--start-timeout' => '+90'],
            false,
            '"+90" is not a valid start timeout;',
        ];
        yield 'start timeout with a space' => [
            ['--start-timeout' => ' 90'],
            false,
            '" 90" is not a valid start timeout;',
        ];
        yield 'start timeout beyond the integer range' => [
            ['--start-timeout' => '99999999999999999999'],
            false,
            '"99999999999999999999" is not a valid start timeout;',
        ];
    }

    /**
     * @return iterable<string, array{array<string, mixed>, list<string>}>
     */
    public static function skippedPostMigrateScripts(): iterable
    {
        yield 'migrations skipped' => [
            ['--no-migrate' => true],
            ['@php yii seed'],
        ];
        yield 'script without commands' => [
            [],
            [],
        ];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function startTimeouts(): iterable
    {
        yield 'one second' => ['1'];
        yield 'five minutes' => ['300'];
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function twoLayersOfAGroup(): iterable
    {
        yield 'package without groups' => [
            <<<JSON
            {
                "layers": {
                    "bootstrap": {},
                    "plain": {}
                }
            }
            JSON,
            'A project takes one layer of "yii2-framework/starter-frontend", and "--layer" names two.',
        ];
        yield 'group that takes one layer' => [
            <<<JSON
            {
                "groups": {
                    "theme": {
                        "multiple": false
                    }
                },
                "layers": {
                    "bootstrap": {
                        "group": "theme"
                    },
                    "plain": {
                        "group": "theme"
                    }
                }
            }
            JSON,
            'A project takes one layer of the group "theme" of "yii2-framework/starter-frontend", and "--layer" names two.',
        ];
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function typed(): iterable
    {
        yield 'Linux' => [
            'Linux',
            '/opt/My Tools/composer',
            "'/opt/My Tools/composer'",
        ];
        yield 'macOS' => [
            'Darwin',
            '/opt/My Tools/composer',
            "'/opt/My Tools/composer'",
        ];
        yield 'nothing to quote' => [
            'Linux',
            '/opt/composer',
            '/opt/composer',
        ];
        yield 'Windows' => [
            'Windows',
            'C:\\My Tools\\composer.bat',
            'C:\\My Tools\\composer.bat',
        ];
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function undeclaredLayers(): iterable
    {
        yield 'layer the package does not declare' => [
            <<<JSON
            {
                "layers": {
                    "bootstrap": {},
                    "plain": {}
                }
            }
            JSON,
            'tailwind',
            '"yii2-framework/starter-frontend" has no layer "tailwind". Available layers: bootstrap, plain.',
        ];
        yield 'package that declares no layer' => [
            '{"copy": ["src"]}',
            'bootstrap',
            '"yii2-framework/starter-frontend" has no layer "bootstrap". Available layers: none.',
        ];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unknownAddresses(): iterable
    {
        yield 'no container listed' => [''];
        yield 'two ports published' => [
            <<<JSON
            {
                "Service": "app",
                "Publishers": [
                    {
                        "URL": "0.0.0.0",
                        "TargetPort": 8080,
                        "PublishedPort": 8080,
                        "Protocol": "tcp"
                    },
                    {
                        "URL": "0.0.0.0",
                        "TargetPort": 8025,
                        "PublishedPort": 8025,
                        "Protocol": "tcp"
                    }
                ]
            }
            JSON,
        ];
    }

    /**
     * @return iterable<string, array{string|null, string}>
     */
    public static function unlistedPackages(): iterable
    {
        yield 'package the layers file does not list' => [
            Vendor::LAYERS,
            '"acme/theme" is not a package of layers of yii2-framework/starter. Packages: '
            . 'yii2-framework/starter-frontend, yii2-framework/starter-runtime.',
        ];
        yield 'base application without a layers file' => [
            null,
            '"yii2-framework/starter-frontend" is not a package of layers of yii2-framework/starter. Packages: none.',
        ];
    }

    /**
     * @return iterable<string, array{list<int>, string, bool}>
     */
    public static function unresolvedSteps(): iterable
    {
        yield 'base application' => [
            [2],
            'composer require yii2-framework/starter --no-interaction',
            true,
        ];
        yield 'packages of layers' => [
            [
                0,
                2,
            ],
            'composer require yii2-framework/starter-frontend yii2-framework/starter-runtime --no-interaction',
            true,
        ];
        yield 'layer' => [
            [
                0,
                0,
                2,
            ],
            'php vendor/bin/scaffold add yii2-framework/starter-frontend --layer=bootstrap --yes',
            false,
        ];
        yield 'update' => [
            [
                0,
                0,
                0,
                2,
            ],
            'composer update --no-interaction',
            true,
        ];
        yield 'permissions' => [
            [
                0,
                0,
                0,
                0,
                2,
            ],
            'composer run-script --no-interaction post-create-project-cmd',
            false,
        ];
        yield 'migrations' => [
            [
                0,
                0,
                0,
                0,
                0,
                2,
            ],
            'php yii migrate --interactive=0',
            false,
        ];
    }

    /**
     * @return iterable<string, array{array<string, mixed>, bool, int}>
     */
    public static function unstartedContainers(): iterable
    {
        yield 'told not to start' => [
            ['--no-serve' => true],
            true,
            7,
        ];
        yield 'migrations skipped' => [
            ['--no-migrate' => true],
            true,
            6,
        ];
        yield 'run without a terminal' => [
            [],
            false,
            7,
        ];
    }
}
