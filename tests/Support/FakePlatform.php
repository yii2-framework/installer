<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Support;

use yii2\framework\installer\Project\Catalogue;
use yii2\framework\installer\Requirement\Platform;

use function in_array;

/**
 * Describes a machine by lists, so a requirements check gives the same result wherever the tests run.
 */
final class FakePlatform implements Platform
{
    /**
     * @var list<string> Directories that were asked about, in order.
     */
    public array $directories = [];

    /**
     * @param string $version PHP version of the machine.
     * @param list<string> $extensions Loaded PHP extensions.
     * @param list<string> $executables Executables found on the `PATH`.
     * @param bool $writable Whether any directory can be written.
     */
    public function __construct(
        private readonly string $version = '8.4.1',
        private readonly array $extensions = [...Catalogue::EXTENSIONS, 'zip'],
        private readonly array $executables = ['npm'],
        private readonly bool $writable = true,
    ) {}

    public function hasExecutable(string $name): bool
    {
        return in_array($name, $this->executables, true);
    }

    public function hasExtension(string $name): bool
    {
        return in_array($name, $this->extensions, true);
    }

    public function isWritable(string $directory): bool
    {
        $this->directories[] = $directory;

        return $this->writable;
    }

    public function phpVersion(): string
    {
        return $this->version;
    }
}
