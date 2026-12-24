<?php

declare(strict_types=1);

namespace yii2\framework\installer\Process;

use function array_intersect;
use function array_is_list;
use function array_unique;
use function explode;
use function is_array;
use function is_file;
use function is_int;
use function is_string;
use function json_decode;
use function preg_replace;
use function str_contains;

/**
 * Starts a project that a layer runs with Docker Compose, and finds the address it answers at once it runs.
 *
 * Nothing here names a service, a port or a layer: a Compose file in the project root tells that Docker Compose runs
 * the project, and the port Docker published for its containers gives the address.
 */
final class DockerCompose
{
    /**
     * Command that lists the containers of the project as JSON: one object per line, or one array before Compose 2.21.
     */
    public const array LIST = [
        'docker',
        'compose',
        'ps',
        '--format',
        'json',
    ];

    /**
     * Command that builds the images that are missing, starts the containers in the background and returns once they
     * run, or are healthy where a health check is declared.
     *
     * Append `--wait-timeout <seconds>` to make it fail when the wait after the start takes longer, the build not
     * included.
     */
    public const array START = [
        'docker',
        'compose',
        'up',
        '--detach',
        '--wait',
    ];

    /**
     * @var list<string> Files Docker Compose reads from the project root, in the order it looks for them.
     */
    private const array FILES = [
        'compose.yaml',
        'compose.yml',
        'docker-compose.yaml',
        'docker-compose.yml',
    ];

    /**
     * Returns the address of the only TCP port the containers publish.
     *
     * @param string $printed What {@see LIST} printed, warnings included; lines that are not JSON are skipped.
     *
     * @return string|null `http://<host>:<port>`, with `localhost` for a port published on every address of the
     * machine or only on its loopback addresses; `null` when no port is published, or several are and which one serves the application is not known.
     */
    public static function address(string $printed): string|null
    {
        $addresses = [];

        // the whole output is one document before Compose 2.21; later releases print a document per line.
        foreach ([$printed, ...explode("\n", $printed)] as $document) {
            $decoded = json_decode($document, true);

            $containers = is_array($decoded) ? (array_is_list($decoded) ? $decoded : [$decoded]) : [];

            foreach ($containers as $container) {
                $publishers = is_array($container) ? $container['Publishers'] ?? null : null;

                foreach (is_array($publishers) ? $publishers : [] as $publisher) {
                    $address = self::published($publisher);

                    if ($address !== null) {
                        $addresses[] = $address;
                    }
                }
            }
        }

        $named = preg_replace('~^http://(127\.0\.0\.1|\[::1]):~', 'http://localhost:', $addresses);

        // `localhost` reaches both loopback addresses, and is the name the links of an application use.
        if (array_intersect($addresses, $named) === []) {
            $addresses = $named;
        }

        $address = $addresses[0] ?? null;

        // a port published on IPv4 and IPv6, or seen in the whole output and in its line, is one address.
        return array_unique($addresses) === [$address] ? $address : null;
    }

    /**
     * Returns the Docker Compose file a layer wrote into the project root.
     *
     * @param string $directory Directory of the project.
     *
     * @return string|null Name of the file, or `null` when the project has none.
     */
    public static function file(string $directory): string|null
    {
        foreach (self::FILES as $file) {
            if (is_file("{$directory}/{$file}")) {
                return $file;
            }
        }

        return null;
    }

    /**
     * Returns the address of a port Docker published for a container.
     *
     * @param mixed $publisher Entry of `Publishers`: `URL`, `PublishedPort` and `Protocol` are read.
     *
     * @return string|null Address of a TCP port published on the machine; `null` for a port that is only exposed
     * (Docker reports `0` as its `PublishedPort`), a UDP port, or an entry that is not one.
     */
    private static function published(mixed $publisher): string|null
    {
        if (!is_array($publisher) || ($publisher['Protocol'] ?? null) !== 'tcp') {
            return null;
        }

        $port = $publisher['PublishedPort'] ?? null;
        $host = $publisher['URL'] ?? null;

        if (!is_int($port) || $port === 0 || !is_string($host)) {
            return null;
        }

        // a port published on every address is reached at `localhost`; an IPv6 address needs brackets in a URL.
        $host = match ($host) {
            '', '0.0.0.0', '::' => 'localhost',
            default => str_contains($host, ':') ? "[{$host}]" : $host,
        };

        return "http://{$host}:{$port}";
    }
}
