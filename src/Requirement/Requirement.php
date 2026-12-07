<?php

declare(strict_types=1);

namespace yii2\framework\installer\Requirement;

/**
 * Represents one thing an installation needs from the machine and whether the machine has it.
 */
final readonly class Requirement
{
    /**
     * Creates the result of one check.
     *
     * @param string $name What was checked, for example `PHP 8.4.1` or `ext-intl`.
     * @param bool $met Whether the machine has it.
     * @param string $hint What to do when it is not met.
     * @param bool $required Whether the installation cannot go on without it; `false` for a warning.
     */
    public function __construct(
        public string $name,
        public bool $met,
        public string $hint = '',
        public bool $required = true,
    ) {}
}
