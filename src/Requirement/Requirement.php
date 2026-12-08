<?php

declare(strict_types=1);

namespace yii2\framework\installer\Requirement;

/**
 * Represents one thing an installation needs from the machine and whether the machine has it.
 */
final readonly class Requirement
{
    /**
     * Group of the PHP extensions.
     */
    public const string EXTENSIONS = 'Extensions';

    /**
     * Group of the PHP version.
     */
    public const string PHP = 'PHP';

    /**
     * Group of what the project directory needs.
     */
    public const string PROJECT = 'Project';

    /**
     * Group of the executables and of the way to unpack archives.
     */
    public const string TOOLS = 'Tools';

    /**
     * Creates the result of one check.
     *
     * @param string $name What was checked, for example `PHP 8.4.1` or `ext-intl`.
     * @param bool $met Whether the machine has it.
     * @param string $hint What to do when it is not met.
     * @param bool $required Whether the installation cannot go on without it; `false` for a warning.
     * @param string $group Heading the requirement is listed under: one of the constants of this class.
     */
    public function __construct(
        public string $name,
        public bool $met,
        public string $hint = '',
        public bool $required = true,
        public string $group = self::TOOLS,
    ) {}
}
