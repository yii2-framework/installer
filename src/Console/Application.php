<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console;

use Symfony\Component\Console\Application as SymfonyApplication;
use yii2\framework\installer\Process\{Launcher, ProcessRunner, SystemProcessRunner};
use yii2\framework\installer\Requirement\{Platform, RequirementChecker, SystemPlatform};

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
     * @param Launcher|null $launcher Starts the bundled Composer and the installer as a PHP interpreter; `null` to
     * run the `composer` and `php` executables of the machine.
     * @param Platform $platform Answers what the machine offers when the requirements are checked.
     * @param bool $keyboard Whether the commands ask with boxed prompts driven with the keyboard, which need a terminal on
     * Linux or macOS.
     * @param array<array-key, mixed> $environment Environment variables, which tell `new` whether there is a browser to
     * open when the application starts.
     */
    public function __construct(
        ProcessRunner $runner = new SystemProcessRunner(),
        Launcher|null $launcher = null,
        Platform $platform = new SystemPlatform(),
        bool $keyboard = false,
        array $environment = [],
    ) {
        parent::__construct('Yii Installer', self::VERSION);

        $checker = new RequirementChecker($platform);

        $this->addCommands(
            [
                new CheckCommand($checker),
                new NewCommand($runner, $launcher, $checker, $keyboard, $environment),
                new UpgradeCommand($runner, $launcher, $keyboard),
            ],
        );
    }
}
