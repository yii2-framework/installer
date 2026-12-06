<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console;

use Symfony\Component\Console\Application as SymfonyApplication;
use yii2\framework\installer\Process\{ProcessRunner, SystemProcessRunner};

/**
 * Console application of the installer.
 */
final class Application extends SymfonyApplication
{
    /**
     * Version printed by `--version`; the PHAR build replaces it with the tag or commit it is built from.
     */
    public const string VERSION = 'dev';

    /**
     * Creates the application with its commands.
     *
     * @param ProcessRunner $runner Runs the external commands of an installation.
     */
    public function __construct(ProcessRunner $runner = new SystemProcessRunner())
    {
        parent::__construct('Yii Installer', self::VERSION);

        $this->addCommands([new NewCommand($runner)]);
    }
}
