<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Support;

use Closure;

use function file_put_contents;
use function in_array;
use function is_dir;
use function mkdir;

/**
 * Writes packages of layers into the `vendor/` directory of a project, as Composer would install them, so the
 * questions of `new` can be tested without Composer.
 */
final class Vendor
{
    /**
     * Scaffold manifest of the frontend package: one layer that needs `npm`.
     */
    public const string FRONTEND = <<<JSON
    {
        "layers": {
            "bootstrap": {
                "summary": "Bootstrap 6 views, styles and scripts.",
                "requires-tools": ["npm"]
            }
        }
    }
    JSON;

    /**
     * Scaffold manifest of the runtime package: three layers that need `docker`.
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
     * Returns an effect for {@see RecordingRunner} that installs both packages of layers when Composer installs the
     * project, and writes a Docker Compose file when a layer of the runtime package is added.
     *
     * @param string $compose Name of the Docker Compose file a runtime layer writes.
     * @param string $frontend Scaffold manifest of the frontend package.
     *
     * @return Closure(list<string>, string): void
     */
    public static function effect(string $compose = 'compose.yaml', string $frontend = self::FRONTEND): Closure
    {
        return static function (array $command, string $directory) use ($compose, $frontend): void {
            if (in_array('install', $command, true)) {
                self::package($directory, 'yii2-framework/starter-frontend', $frontend);
                self::package($directory, 'yii2-framework/starter-runtime', self::RUNTIME);
            }

            if (in_array('yii2-framework/starter-runtime', $command, true)) {
                file_put_contents("{$directory}/{$compose}", "services: {}\n");
            }
        };
    }

    /**
     * Writes a package whose `composer.json` names `scaffold.json` as its scaffold manifest.
     *
     * @param string $project Directory of the project.
     * @param string $package Composer package name.
     * @param string $manifest Content of `scaffold.json`.
     */
    public static function package(string $project, string $package, string $manifest): void
    {
        $root = "{$project}/vendor/{$package}";

        if (!is_dir($root)) {
            mkdir($root, 0o777, true);
        }

        file_put_contents(
            "{$root}/composer.json",
            <<<JSON
            {
                "name": "{$package}",
                "extra": {
                    "scaffold": {
                        "manifest": "scaffold.json"
                    }
                }
            }
            JSON,
        );
        file_put_contents("{$root}/scaffold.json", $manifest);
    }
}
