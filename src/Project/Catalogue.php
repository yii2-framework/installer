<?php

declare(strict_types=1);

namespace yii2\framework\installer\Project;

use InvalidArgumentException;

use function array_keys;
use function implode;
use function sprintf;

/**
 * Lists what a project can be built from: the base application every project gets and the layers it may add.
 */
final class Catalogue
{
    /**
     * Version constraint of the base application.
     */
    public const string BASE_CONSTRAINT = '^0.1@dev';
    /**
     * Composer package of the base application.
     */
    public const string BASE_PACKAGE = 'yii2-framework/starter';

    /**
     * PHP extensions the base application and its dependencies need, the SQLite driver of the default database
     * included.
     */
    public const array EXTENSIONS = [
        'ctype',
        'dom',
        'filter',
        'iconv',
        'intl',
        'mbstring',
        'openssl',
        'pdo',
        'pdo_sqlite',
        'tokenizer',
    ];

    /**
     * Oldest PHP version the base application runs on.
     */
    public const string PHP_MINIMUM = '8.3.0';

    /**
     * First PHP version that some dependency of the base application does not allow yet.
     */
    public const string PHP_UNTESTED = '8.6.0';

    /**
     * Version constraint of the scaffold plugin that writes the files of every provider.
     */
    public const string SCAFFOLD_CONSTRAINT = '^0.4';

    /**
     * Returns the layer with the given name.
     *
     * @param string $id Name of the layer, for example `bootstrap`.
     *
     * @throws InvalidArgumentException when no layer has that name; the message lists the available ones.
     *
     * @return Layer Description of the layer.
     */
    public static function layer(string $id): Layer
    {
        $layers = self::layers();

        return $layers[$id] ?? throw new InvalidArgumentException(
            sprintf('Unknown layer "%s". Available layers: %s.', $id, implode(', ', array_keys($layers))),
        );
    }

    /**
     * Returns every layer a project may add, keyed by name.
     *
     * @return array<string, Layer> Layers in the order they are offered.
     */
    public static function layers(): array
    {
        return [
            'bootstrap' => new Layer(
                'bootstrap',
                'yii2-framework/starter-bootstrap',
                '^0.1@dev',
                'Bootstrap 6 views, styles and scripts.',
                ['php-forge/foxy'],
                ['npm'],
                true,
            ),
        ];
    }
}
