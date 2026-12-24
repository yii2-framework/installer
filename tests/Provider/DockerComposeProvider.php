<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Provider;

use function dirname;
use function file_get_contents;

/**
 * Data provider for {@see \yii2\framework\installer\tests\Process\DockerComposeTest} test cases.
 *
 * Provides what `docker compose ps --format json` prints for the runtime layers, recorded from real projects in
 * `tests/Fixture/docker-compose`, and outputs with one property changed, with the address each one gives.
 */
final class DockerComposeProvider
{
    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function addresses(): iterable
    {
        yield 'apache' => [self::fixture('ps-apache.jsonl'), 'http://localhost:8080'];
        yield 'franken-php' => [self::fixture('ps-franken-php.jsonl'), 'http://localhost:8080'];
        yield 'franken-php-worker' => [self::fixture('ps-franken-php-worker.jsonl'), 'http://localhost:8080'];
        yield 'nginx, whose port is published by the second container' => [
            self::fixture('ps-nginx.jsonl'),
            'http://localhost:8080',
        ];
        yield 'road-runner' => [self::fixture('ps-road-runner.jsonl'), 'http://localhost:8080'];
        yield 'warnings printed around the containers' => [
            "time=\"2026-12-08T23:22:24-03:00\" level=warning msg=\"Found orphan containers\"\n"
            . self::fixture('ps-road-runner.jsonl')
            . "WARN[0000] /home/user/shop/compose.yaml: the attribute `version` is obsolete\n",
            'http://localhost:8080',
        ];
        yield 'one array, as Compose before 2.21 prints it' => [
            <<<JSON
            [
                {
                    "Service": "app",
                    "Publishers": [
                        {
                            "URL": "",
                            "TargetPort": 9000,
                            "PublishedPort": 0,
                            "Protocol": "tcp"
                        }
                    ]
                },
                {
                    "Service": "web",
                    "Publishers": [
                        {
                            "URL": "0.0.0.0",
                            "TargetPort": 80,
                            "PublishedPort": 8081,
                            "Protocol": "tcp"
                        }
                    ]
                }
            ]
            JSON,
            'http://localhost:8081',
        ];
        yield 'port published without an address' => [
            self::publisher('', 8080, 'tcp'),
            'http://localhost:8080',
        ];
        yield 'port published on the IPv4 loopback address' => [
            self::publisher('127.0.0.1', 8080, 'tcp'),
            'http://localhost:8080',
        ];
        yield 'port published on the IPv6 loopback address' => [
            self::publisher('::1', 8080, 'tcp'),
            'http://localhost:8080',
        ];
        yield 'port published on the loopback addresses by two containers' => [
            '{"Publishers": [{"URL": "127.0.0.1", "PublishedPort": 8080, "Protocol": "tcp"}]}' . "\n"
            . '{"Publishers": [{"URL": "::1", "PublishedPort": 8080, "Protocol": "tcp"}]}' . "\n",
            'http://localhost:8080',
        ];
        yield 'port published on both loopback addresses by one container' => [
            '{"Publishers": [{"URL": "127.0.0.1", "PublishedPort": 8081, "Protocol": "tcp"}, '
            . '{"URL": "::1", "PublishedPort": 8081, "Protocol": "tcp"}]}',
            'http://localhost:8081',
        ];
        yield 'different ports on the loopback addresses' => [
            '{"Publishers": [{"URL": "127.0.0.1", "PublishedPort": 8080, "Protocol": "tcp"}, '
            . '{"URL": "::1", "PublishedPort": 8081, "Protocol": "tcp"}]}',
            null,
        ];
        yield 'port published on an address of the network' => [
            self::publisher('192.168.1.5', 8080, 'tcp'),
            'http://192.168.1.5:8080',
        ];
        yield 'port published on an IPv6 address of the network' => [
            self::publisher('fd00::5', 8080, 'tcp'),
            'http://[fd00::5]:8080',
        ];
        yield 'port published on a loopback address and one of the network' => [
            '{"Publishers": [{"URL": "127.0.0.1", "PublishedPort": 8080, "Protocol": "tcp"}, '
            . '{"URL": "192.168.1.5", "PublishedPort": 8080, "Protocol": "tcp"}]}',
            null,
        ];
        yield 'port published on every IPv4 address and the IPv6 loopback address' => [
            '{"Publishers": [{"URL": "0.0.0.0", "PublishedPort": 8080, "Protocol": "tcp"}, '
            . '{"URL": "::1", "PublishedPort": 8080, "Protocol": "tcp"}]}',
            null,
        ];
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
            null,
        ];
        yield 'port only exposed' => [self::publisher('', 0, 'tcp'), null];
        yield 'UDP port' => [self::publisher('0.0.0.0', 8443, 'udp'), null];
        yield 'port given as a string' => [
            <<<JSON
            {
                "Publishers": [
                    {
                        "URL": "0.0.0.0",
                        "PublishedPort": "8080",
                        "Protocol": "tcp"
                    }
                ]
            }
            JSON,
            null,
        ];
        yield 'address that is not a string' => [
            <<<JSON
            {
                "Publishers": [
                    {
                        "URL": null,
                        "PublishedPort": 8080,
                        "Protocol": "tcp"
                    }
                ]
            }
            JSON,
            null,
        ];
        yield 'entries that are not publishers' => [
            <<<JSON
            {
                "Publishers": [
                    "0.0.0.0:8080->8080/tcp"
                ],
                "Ports": "0.0.0.0:8080->8080/tcp"
            }
            JSON,
            null,
        ];
        yield 'container without publishers' => [
            <<<JSON
            {
                "Service": "app",
                "Publishers": null
            }
            JSON,
            null,
        ];
        yield 'no container' => ['', null];
        yield 'error of the Docker client' => [
            "Cannot connect to the Docker daemon at unix:///var/run/docker.sock. Is the docker daemon running?\n",
            null,
        ];
    }

    /**
     * @return iterable<string, array{list<string>, string|null}>
     */
    public static function files(): iterable
    {
        yield 'compose.yaml' => [['compose.yaml'], 'compose.yaml'];
        yield 'compose.yml' => [['compose.yml'], 'compose.yml'];
        yield 'docker-compose.yaml' => [['docker-compose.yaml'], 'docker-compose.yaml'];
        yield 'docker-compose.yml' => [['docker-compose.yml'], 'docker-compose.yml'];
        yield 'the name Compose reads first' => [['docker-compose.yml', 'compose.yaml'], 'compose.yaml'];
        yield 'none' => [['Dockerfile', 'compose.override.yaml'], null];
    }

    /**
     * Returns a recorded output of `docker compose ps --format json`.
     *
     * @param string $name File name under `tests/Fixture/docker-compose`.
     */
    private static function fixture(string $name): string
    {
        return (string) file_get_contents(dirname(__DIR__) . "/Fixture/docker-compose/{$name}");
    }

    /**
     * Returns the output for one container with one entry in `Publishers`.
     */
    private static function publisher(string $url, int $port, string $protocol): string
    {
        return <<<JSON
        {
            "Service": "app",
            "Publishers": [
                {
                    "URL": "{$url}",
                    "TargetPort": 8080,
                    "PublishedPort": {$port},
                    "Protocol": "{$protocol}"
                }
            ]
        }
        JSON;
    }
}
