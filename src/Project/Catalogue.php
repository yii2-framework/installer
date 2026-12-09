<?php

declare(strict_types=1);

namespace yii2\framework\installer\Project;

/**
 * Lists what every project is built from: the base application, the packages whose layers it may take, the scaffold
 * plugin and what PHP needs to install them.
 *
 * What the layers are is not listed here: it comes from the scaffold manifest of each package once it is installed.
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
     * Packages that ship layers for the base application, with the version constraint a project requires each one
     * with.
     *
     * A project takes at most one layer of each package, and `new` asks one question per package, in this order.
     */
    public const array LAYER_PACKAGES = [
        'yii2-framework/starter-frontend' => '^0.1@dev',
        'yii2-framework/starter-runtime' => '^0.1@dev',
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
     * Version constraint of the scaffold plugin that writes the files of every provider and adds the layers.
     */
    public const string SCAFFOLD_CONSTRAINT = '^0.5';
}
