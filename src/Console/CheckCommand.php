<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputArgument, InputInterface, InputOption};
use Symfony\Component\Console\Output\OutputInterface;
use yii2\framework\installer\Requirement\RequirementChecker;

use function is_string;

/**
 * Reports whether the machine can install a project, without creating anything.
 *
 * The executables a layer needs are not known before its package is installed, so `new` checks them when the layer is
 * chosen.
 */
#[AsCommand(name: 'check', description: 'Checks that this machine can install a Yii 22 application.')]
final class CheckCommand extends Command
{
    /**
     * Creates the command.
     *
     * @param RequirementChecker $checker Checks the requirements of an installation.
     */
    public function __construct(private readonly RequirementChecker $checker)
    {
        parent::__construct();
    }

    /**
     * Declares the `directory` argument and the options of the command.
     */
    protected function configure(): void
    {
        $this
            ->addArgument(
                'directory',
                InputArgument::OPTIONAL,
                'Directory the project would be created in.',
            )
            ->addOption(
                'ignore-platform-req',
                null,
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'Platform requirement to leave out, for example "php" or "ext-intl".',
            );
    }

    /**
     * Lists every requirement with its result.
     *
     * @param InputInterface $input Command input.
     * @param OutputInterface $output Command output.
     *
     * @return int `0` when every required item is met; `1` when one is missing.
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $directory = $input->getArgument('directory');
        /** @var list<string> $ignored */
        $ignored = $input->getOption('ignore-platform-req');

        $requirements = $this->checker->check(is_string($directory) ? $directory : null, true, $ignored);

        if (!RequirementReport::write($output, $requirements, true)) {
            $output->writeln(
                '<error>This machine cannot install the application yet.</error>',
            );

            return Command::FAILURE;
        }

        $output->writeln(
            [
                '<info>This machine can install the application.</info>',
                'The tools a layer needs are checked when the layer is chosen.',
            ],
        );

        return Command::SUCCESS;
    }

    /**
     * Prints the banner before anything else.
     *
     * @param InputInterface $input Command input.
     * @param OutputInterface $output Command output.
     */
    protected function initialize(InputInterface $input, OutputInterface $output): void
    {
        Banner::write($output);
    }
}
