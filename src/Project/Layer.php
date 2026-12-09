<?php

declare(strict_types=1);

namespace yii2\framework\installer\Project;

/**
 * Represents a layer that a package declares in its scaffold manifest: a variant of the base application, of which a
 * project takes at most one per package.
 */
final readonly class Layer
{
    /**
     * Creates a layer description.
     *
     * @param string $package Composer package whose scaffold manifest declares the layer.
     * @param string $name Name of the layer in the manifest, for example `bootstrap`.
     * @param string $summary One line that tells what the layer adds; empty when the manifest gives none.
     * @param list<string> $tools Executables the layer needs on the machine (`requires-tools`), for example `npm`.
     * @param bool $recommended Whether the manifest marks it as the layer to offer already chosen; a package marks at
     * most one.
     */
    public function __construct(
        public string $package,
        public string $name,
        public string $summary = '',
        public array $tools = [],
        public bool $recommended = false,
    ) {}
}
