<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Provider;

/**
 * Data provider for {@see \yii2\framework\installer\tests\Project\ProviderManifestTest} test cases.
 *
 * Provides the `composer.json` and the scaffold manifest of an installed package, and the layers or the error they
 * give.
 */
final class ProviderManifestProvider
{
    /**
     * @return iterable<string, array{string, list<array{string, string, list<string>, bool, string}>}>
     */
    public static function groups(): iterable
    {
        yield 'layers in groups and without one' => [
            <<<JSON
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
                    "nginx": {
                        "group": "runtime"
                    },
                    "yaml": {
                        "group": "extensions",
                        "requires-groups": ["runtime"]
                    },
                    "plain": {}
                }
            }
            JSON,
            [
                ['nginx', 'runtime', [], false, 'The server that runs the application.'],
                ['yaml', 'extensions', ['runtime'], true, 'PHP extensions to build into the image.'],
                ['plain', '', [], false, ''],
            ],
        ];
        yield 'groups that are not an object' => [
            <<<JSON
            {
                "groups": "runtime",
                "layers": {
                    "nginx": {
                        "group": "runtime"
                    }
                }
            }
            JSON,
            [
                ['nginx', 'runtime', [], false, ''],
            ],
        ];
        yield 'groups and layers with entries of the wrong type' => [
            <<<JSON
            {
                "groups": {
                    "runtime": true,
                    "extensions": {
                        "multiple": 1,
                        "summary": 5
                    }
                },
                "layers": {
                    "nginx": {
                        "group": "runtime"
                    },
                    "yaml": {
                        "group": "extensions",
                        "requires-groups": "runtime"
                    },
                    "soap": {
                        "group": 5,
                        "requires-groups": ["runtime", 5, "debug"]
                    }
                }
            }
            JSON,
            [
                ['nginx', 'runtime', [], false, ''],
                ['yaml', 'extensions', [], false, ''],
                ['soap', '', ['runtime', 'debug'], false, ''],
            ],
        ];
    }

    /**
     * @return iterable<string, array{string|null, string|null, list<array{string, string, list<string>, bool}>}>
     */
    public static function layers(): iterable
    {
        $external = <<<JSON
        {
            "name": "acme/layers",
            "extra": {
                "scaffold": {
                    "manifest": "scaffold.json"
                }
            }
        }
        JSON;

        yield 'package that is not installed' => [
            null,
            null,
            [],
        ];
        yield 'package without extra' => [
            '{"name": "acme/layers"}',
            null,
            [],
        ];
        yield 'extra that is not an object' => [
            '{"extra": "scaffold"}',
            null,
            [],
        ];
        yield 'scaffold that is not an object' => [
            '{"extra": {"scaffold": true}}',
            null,
            [],
        ];
        yield 'external manifest' => [
            $external,
            <<<JSON
            {
                "copy": ["shared"],
                "layers": {
                    "bootstrap": {
                        "summary": "Bootstrap 6 views, styles and scripts.",
                        "recommended": true,
                        "requires-tools": ["npm"],
                        "copy": ["layers/bootstrap"]
                    },
                    "plain": {
                        "copy": ["layers/plain"]
                    }
                }
            }
            JSON,
            [
                ['bootstrap', 'Bootstrap 6 views, styles and scripts.', ['npm'], true],
                ['plain', '', [], false],
            ],
        ];
        yield 'inline manifest' => [
            <<<JSON
            {
                "name": "acme/layers",
                "extra": {
                    "scaffold": {
                        "layers": {
                            "nginx": {
                                "summary": "nginx with PHP-FPM.",
                                "requires-tools": ["docker"]
                            }
                        }
                    }
                }
            }
            JSON,
            null,
            [
                ['nginx', 'nginx with PHP-FPM.', ['docker'], false],
            ],
        ];
        yield 'manifest without layers' => [
            $external,
            '{"copy": ["src"]}',
            [],
        ];
        yield 'layers that are not an object' => [
            $external,
            '{"layers": "bootstrap"}',
            [],
        ];
        yield 'layers with entries of the wrong type' => [
            $external,
            <<<JSON
            {
                "layers": {
                    "1": "numeric",
                    "typed": {
                        "summary": 5,
                        "recommended": "yes",
                        "requires-tools": "npm"
                    },
                    "mixed": {
                        "recommended": 1,
                        "requires-tools": ["npm", 5, "docker"]
                    }
                }
            }
            JSON,
            [
                ['1', '', [], false],
                ['typed', '', [], false],
                ['mixed', '', ['npm', 'docker'], false],
            ],
        ];
    }

    /**
     * @return iterable<string, array{string, string|null, string}>
     */
    public static function unreadable(): iterable
    {
        $external = <<<JSON
        {
            "name": "acme/layers",
            "extra": {
                "scaffold": {
                    "manifest": "scaffold.json"
                }
            }
        }
        JSON;

        yield 'composer.json that is not JSON' => [
            '{"extra": ',
            null,
            '/vendor/acme/layers/composer.json" is not valid JSON: Syntax error',
        ];
        yield 'composer.json that is not an object' => [
            '"text"',
            null,
            '/vendor/acme/layers/composer.json" is not a JSON object.',
        ];
        yield 'manifest that does not exist' => [
            '{"extra": {"scaffold": {"manifest": "missing.json"}}}',
            null,
            'The scaffold manifest "missing.json" of "acme/layers" does not exist.',
        ];
        yield 'manifest that is not JSON' => [
            $external,
            '{"layers": ',
            '/vendor/acme/layers/scaffold.json" is not valid JSON: Syntax error',
        ];
    }
}
