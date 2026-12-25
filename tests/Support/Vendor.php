<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Support;

use Closure;
use Composer\Json\JsonManipulator;
use yii2\framework\installer\Project\Catalogue;

use function array_search;
use function array_slice;
use function file_get_contents;
use function file_put_contents;
use function in_array;
use function is_dir;
use function mkdir;

/**
 * Does in a project what Composer and scaffold would, so the steps and the questions of `new` can be tested without
 * them: installs packages into `vendor/`, writes their constraints into the root `composer.json`, and writes the Docker
 * Compose file of a runtime layer.
 */
final class Vendor
{
    /**
     * Constraint written into the root `composer.json` for each package that is required, as Composer would choose it.
     */
    public const string CONSTRAINT = '^0.1@dev';

    /**
     * Scaffold manifest of the frontend package: one recommended layer that needs `npm`.
     */
    public const string FRONTEND = <<<JSON
    {
        "layers": {
            "bootstrap": {
                "summary": "Bootstrap 6 views, styles and scripts.",
                "recommended": true,
                "requires-tools": ["npm"]
            }
        }
    }
    JSON;

    /**
     * `layers.json` of the base application: the frontend package, then the runtime package.
     */
    public const string LAYERS = <<<JSON
    {
        "packages": [
            "yii2-framework/starter-frontend",
            "yii2-framework/starter-runtime"
        ]
    }
    JSON;

    /**
     * Scaffold manifest of the runtime package: three layers that need `docker`, none of them recommended.
     */
    public const string RUNTIME = <<<JSON
    {
        "layers": {
            "apache": {
                "summary": "Apache with mod_php, run with Docker Compose.",
                "requires-tools": ["docker"]
            },
            "franken-php": {
                "summary": "FrankenPHP in classic mode, run with Docker Compose.",
                "requires-tools": ["docker"]
            },
            "nginx": {
                "summary": "nginx with PHP-FPM, run with Docker Compose.",
                "requires-tools": ["docker"]
            }
        }
    }
    JSON;

    /**
     * Scaffold manifest of the runtime package in groups: a runtime with a recommended layer, extensions that take
     * several layers, and an IDE without a summary; the layers of the last two require a runtime.
     */
    public const string RUNTIME_GROUPS = <<<JSON
    {
        "groups": {
            "runtime": {
                "summary": "The server that runs the application."
            },
            "extensions": {
                "multiple": true,
                "summary": "PHP extensions to build into the image."
            }
        },
        "layers": {
            "apache": {
                "summary": "Apache with PHP-FPM.",
                "group": "runtime",
                "requires-tools": ["docker"]
            },
            "nginx": {
                "summary": "nginx with PHP-FPM.",
                "group": "runtime",
                "recommended": true,
                "requires-tools": ["docker"]
            },
            "soap": {
                "summary": "The soap extension.",
                "group": "extensions",
                "requires-groups": ["runtime"]
            },
            "yaml": {
                "summary": "The yaml extension.",
                "group": "extensions",
                "recommended": true,
                "requires-groups": ["runtime"]
            },
            "vscode": {
                "summary": "Visual Studio Code.",
                "group": "ide",
                "requires-groups": ["runtime"]
            }
        }
    }
    JSON;

    /**
     * `composer.json` of the base application.
     */
    public const string STARTER = <<<JSON
    {
        "name": "yii2-framework/starter",
        "require": {
            "php": ">=8.3"
        }
    }
    JSON;

    /**
     * Returns an effect for {@see RecordingRunner} that installs every package a `composer require` names, the base
     * application with its `layers.json`, and writes a Docker Compose file when a layer of the runtime package is added.
     *
     * @param string $compose Name of the Docker Compose file a runtime layer writes.
     * @param string $frontend Scaffold manifest of the frontend package.
     * @param string $layers Content of `layers.json` of the base application.
     * @param string $runtime Scaffold manifest of the runtime package.
     *
     * @return Closure(list<string>, string): void
     */
    public static function effect(
        string $compose = 'compose.yaml',
        string $frontend = self::FRONTEND,
        string $layers = self::LAYERS,
        string $runtime = self::RUNTIME,
    ): Closure {
        $manifests = [
            'yii2-framework/starter-frontend' => $frontend,
            'yii2-framework/starter-runtime' => $runtime,
        ];

        return static function (array $command, string $directory) use ($compose, $layers, $manifests): void {
            $require = array_search('require', $command, true);

            foreach ($require === false ? [] : array_slice($command, $require + 1) as $argument) {
                if ($argument === Catalogue::BASE_PACKAGE) {
                    self::install($directory, $argument, ['composer.json' => self::STARTER, 'layers.json' => $layers]);
                } elseif (isset($manifests[$argument])) {
                    self::package($directory, $argument, $manifests[$argument]);
                }
            }

            if (in_array('add', $command, true) && in_array('yii2-framework/starter-runtime', $command, true)) {
                file_put_contents("{$directory}/{$compose}", "services: {}\n");
            }
        };
    }

    /**
     * Installs a package whose `composer.json` names `scaffold.json` as its scaffold manifest.
     *
     * @param string $project Directory of the project.
     * @param string $package Composer package name.
     * @param string $manifest Content of `scaffold.json`.
     */
    public static function package(string $project, string $package, string $manifest): void
    {
        self::install(
            $project,
            $package,
            [
                'composer.json' => <<<JSON
                {
                    "name": "{$package}",
                    "extra": {
                        "scaffold": {
                            "manifest": "scaffold.json"
                        }
                    }
                }
                JSON,
                'scaffold.json' => $manifest,
            ],
        );
    }

    /**
     * Returns an effect that does what {@see effect()} does and, when a layer is added, writes the `post-migrate-cmd`
     * script the layer contributes into the root `composer.json`.
     *
     * @param list<string> $commands Commands of the script; empty for a script that runs nothing.
     *
     * @return Closure(list<string>, string): void
     */
    public static function scriptEffect(array $commands): Closure
    {
        $effect = self::effect();

        return static function (array $command, string $directory) use ($commands, $effect): void {
            $effect($command, $directory);

            if (in_array('add', $command, true)) {
                $manipulator = new JsonManipulator((string) file_get_contents("{$directory}/composer.json"));

                $manipulator->addSubNode('scripts', 'post-migrate-cmd', $commands);

                file_put_contents("{$directory}/composer.json", $manipulator->getContents());
            }
        };
    }

    /**
     * Writes the files of a package into `vendor/` and requires it in the root `composer.json`, as `composer require`
     * would; the root is left as it is when it cannot be written.
     *
     * @param string $project Directory of the project.
     * @param string $package Composer package name.
     * @param array<string, string> $files Contents keyed by the path of each file inside the package.
     */
    private static function install(string $project, string $package, array $files): void
    {
        $root = "{$project}/vendor/{$package}";

        if (!is_dir($root)) {
            mkdir($root, 0o777, true);
        }

        foreach ($files as $file => $content) {
            file_put_contents("{$root}/{$file}", $content);
        }

        $manipulator = new JsonManipulator((string) file_get_contents("{$project}/composer.json"));

        $manipulator->addLink('require', $package, self::CONSTRAINT, true);

        @file_put_contents("{$project}/composer.json", $manipulator->getContents());
    }
}
