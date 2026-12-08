<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console;

use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputArgument, InputInterface, InputOption};
use Symfony\Component\Console\Output\OutputInterface;
use yii2\framework\installer\Project\Catalogue;
use yii2\framework\installer\Requirement\RequirementChecker;

use function array_map;
use function is_string;
use function sprintf;

/**
 * Reports whether the machine can install a project, without creating anything.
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
                'layer',
                'l',
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'Layer the project would add; repeat it for several.',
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
     * @return int `0` when every required item is met; `1` when one is missing or a layer is unknown.
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $directory = $input->getArgument('directory');

        try {
            /** @var list<string> $ids */
            $ids = $input->getOption('layer');

            $layers = array_map(Catalogue::layer(...), $ids);
        } catch (InvalidArgumentException $e) {
            $output->writeln(
                sprintf('<error>%s</error>', $e->getMessage()),
            );

            return Command::FAILURE;
        }

        /** @var list<string> $ignored */
        $ignored = $input->getOption('ignore-platform-req');

        $requirements = $this->checker->check($layers, is_string($directory) ? $directory : null, true, $ignored);

        if (!RequirementReport::write($output, $requirements, true)) {
            $output->writeln(
                '<error>This machine cannot install the application yet.</error>',
            );

            return Command::FAILURE;
        }

        $output->writeln(
            '<info>This machine can install the application.</info>',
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
