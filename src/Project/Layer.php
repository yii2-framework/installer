<?php

declare(strict_types=1);

namespace yii2\framework\installer\Project;

/**
 * Represents a layer that a package declares in its scaffold manifest: a variant of the base application, of which a
 * project takes at most one per group of the package, or several of a group that takes several.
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
     * @param bool $recommended Whether the manifest marks it as a layer to offer already chosen; a group that takes one
     * layer marks at most one.
     * @param string $group Group of the layer (`group`); empty for the unnamed group of the layers without one.
     * @param list<string> $requiresGroups Groups of which the project must take a layer first (`requires-groups`).
     * @param bool $multiple Whether its group takes several layers (`multiple` of the group).
     * @param string $groupSummary Summary of its group, asked as the question; empty when the manifest gives none.
     */
    public function __construct(
        public string $package,
        public string $name,
        public string $summary = '',
        public array $tools = [],
        public bool $recommended = false,
        public string $group = '',
        public array $requiresGroups = [],
        public bool $multiple = false,
        public string $groupSummary = '',
    ) {}
}
