<?php

declare(strict_types=1);

namespace yii2\framework\installer\Project;

/**
 * Represents a scaffold provider that a project can add on top of the base application.
 */
final readonly class Layer
{
    /**
     * Creates a layer description.
     *
     * @param string $id Name the user chooses the layer by, for example `bootstrap`.
     * @param string $package Composer package name of the provider.
     * @param string $constraint Version constraint the project requires the provider with.
     * @param string $summary One line that tells what the layer adds.
     * @param list<string> $plugins Composer plugins the provider needs the project to allow.
     * @param list<string> $tools Executables the provider needs on the machine, for example `npm`.
     * @param bool $recommended Whether the questions of `new` offer the layer already chosen.
     */
    public function __construct(
        public string $id,
        public string $package,
        public string $constraint,
        public string $summary,
        public array $plugins = [],
        public array $tools = [],
        public bool $recommended = false,
    ) {}
}
