<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Process;

use PHPUnit\Framework\Attributes\{CoversClass, DataProviderExternal};
use PHPUnit\Framework\TestCase;
use yii2\framework\installer\Process\DockerCompose;
use yii2\framework\installer\tests\Provider\DockerComposeProvider;

use function bin2hex;
use function file_put_contents;
use function mkdir;
use function random_bytes;
use function rmdir;
use function sys_get_temp_dir;
use function unlink;

/**
 * Unit tests for {@see DockerCompose} finding the Compose file of a project and the address its containers publish.
 *
 * {@see DockerComposeProvider} for test case data providers.
 */
#[CoversClass(DockerCompose::class)]
final class DockerComposeTest extends TestCase
{
    /**
     * @param string $printed What `docker compose ps --format json` printed.
     * @param string|null $address Expected address.
     */
    #[DataProviderExternal(DockerComposeProvider::class, 'addresses')]
    public function testAddressIsTheOnlyTcpPortTheContainersPublish(string $printed, string|null $address): void
    {
        self::assertSame(
            $address,
            DockerCompose::address($printed),
            'One published TCP port should give its address; none or several should give none.',
        );
    }

    /**
     * @param list<string> $present Files in the project root.
     * @param string|null $file Expected Compose file.
     */
    #[DataProviderExternal(DockerComposeProvider::class, 'files')]
    public function testFileIsTheFirstNameComposeReadsFromTheProjectRoot(array $present, string|null $file): void
    {
        $directory = sys_get_temp_dir() . '/yii-installer-' . bin2hex(random_bytes(6));

        mkdir($directory);

        foreach ($present as $name) {
            file_put_contents("{$directory}/{$name}", "services: {}\n");
        }

        try {
            $found = DockerCompose::file($directory);
        } finally {
            foreach ($present as $name) {
                unlink("{$directory}/{$name}");
            }

            rmdir($directory);
        }

        self::assertSame($file, $found, 'The Compose file should be the first name Compose looks for that exists.');
    }
}
