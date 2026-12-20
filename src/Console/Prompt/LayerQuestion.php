<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console\Prompt;

use yii2\framework\installer\Project\Layer;

use function basename;
use function end;
use function explode;
use function strlen;
use function strtoupper;
use function ucfirst;

/**
 * Words the question about a group of layers: a short title and a hint, the same for every prompter.
 */
final class LayerQuestion
{
    /**
     * Returns the hint shown under the question: the summary of the group and what choosing none does.
     *
     * @param string $package Composer package that declares the layers.
     * @param Layer $layer A layer of the group.
     * @param string $summary Summary of the group; empty when the manifest gives none.
     * @param string $several How several layers are chosen, for a group that takes several.
     *
     * @return string Hint, two sentences.
     */
    public static function hint(string $package, Layer $layer, string $summary, string $several): string
    {
        $hint = $summary === '' ? "Layers of {$package}." : $summary;

        if ($layer->multiple) {
            return "{$hint} {$several}";
        }

        // the layers without a group are the whole package: none of them leaves the package out.
        return $layer->group === ''
            ? "{$hint} \"none\" leaves the package out."
            : "{$hint} \"none\" adds none.";
    }

    /**
     * Returns the title of the question: the name of the group as a label, `runtime` as `Runtime` and `ide` as `IDE`.
     *
     * The layers without a group are the one group of their package, named after the last word of the package name.
     *
     * @param string $package Composer package that declares the layers.
     * @param Layer $layer A layer of the group.
     *
     * @return string Title, upper case when it has three letters or fewer.
     */
    public static function title(string $package, Layer $layer): string
    {
        $words = explode('-', basename($package));
        $name = $layer->group === '' ? end($words) : $layer->group;

        return strlen($name) <= 3 ? strtoupper($name) : ucfirst($name);
    }
}
