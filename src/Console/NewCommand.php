<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console;

use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputArgument, InputInterface, InputOption};
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use yii2\framework\installer\Process\{Launcher, ProcessRunner};
use yii2\framework\installer\Project\{Catalogue, Layer, RootManifest};
use yii2\framework\installer\Requirement\RequirementChecker;

use function array_map;
use function basename;
use function count;
use function file_put_contents;
use function implode;
use function is_dir;
use function is_string;
use function mkdir;
use function preg_match;
use function preg_replace;
use function scandir;
use function sprintf;
use function strtolower;
use function trim;

/**
 * Creates a project: writes its root `composer.json` and `.gitignore`, installs the base application and the chosen
 * layers with Composer, and applies the database migrations.
 */
#[AsCommand(name: 'new', description: 'Creates a Yii 22 application in a new directory.')]
final class NewCommand extends Command
{
    /**
     * Content of the `.gitignore` of a new project.
     */
    private const string GITIGNORE = "# composer\n/vendor/\n\n# runtime\n/runtime/*\n!/runtime/.gitignore\n\n"
        . "# published assets\n/public/assets/*\n!/public/assets/.gitignore\n";

    /**
     * Creates the command.
     *
     * @param ProcessRunner $runner Runs Composer and the console of the new project.
     * @param Launcher|null $launcher Starts the bundled Composer and the installer as a PHP interpreter; `null` to
     * run the `composer` and `php` executables of the machine.
     * @param RequirementChecker|null $checker Checks the machine before anything is written; `null` to check nothing.
     */
    public function __construct(
        private readonly ProcessRunner $runner,
        private readonly Launcher|null $launcher = null,
        private readonly RequirementChecker|null $checker = null,
    ) {
        parent::__construct();
    }

    /**
     * Declares the `directory` argument and the options of the command.
     */
    protected function configure(): void
    {
        $layers = implode(', ', array_map(static fn(Layer $layer): string => $layer->id, Catalogue::layers()));

        $this
            ->addArgument(
                'directory',
                InputArgument::REQUIRED,
                'Directory to create the project in.',
            )
            ->addOption(
                'layer',
                'l',
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                "Layer to add on top of the base application; repeat it for several. Available: {$layers}.",
            )
            ->addOption(
                'name',
                null,
                InputOption::VALUE_REQUIRED,
                'Composer package name of the project.',
            )
            ->addOption(
                'composer',
                null,
                InputOption::VALUE_REQUIRED,
                'Composer executable to run instead of the bundled Composer.',
            )
            ->addOption(
                'php',
                null,
                InputOption::VALUE_REQUIRED,
                'PHP executable that runs the migrations instead of the installer itself.',
            )
            ->addOption(
                'ignore-platform-req',
                null,
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'Platform requirement Composer ignores, for example "php"; passed to Composer as it is.',
            )
            ->addOption(
                'no-check',
                null,
                InputOption::VALUE_NONE,
                'Do not check the requirements of the machine.',
            )
            ->addOption(
                'no-install',
                null,
                InputOption::VALUE_NONE,
                'Write the project files and stop.',
            )
            ->addOption(
                'no-migrate',
                null,
                InputOption::VALUE_NONE,
                'Do not apply the database migrations.',
            );
    }

    /**
     * Creates the project, stopping at the first step that fails.
     *
     * @param InputInterface $input Command input.
     * @param OutputInterface $output Command output.
     *
     * @return int `0` when every requested step succeeded; `1` for an invalid directory, layer or name, a requirement
     * that is not met, or a write that failed; otherwise the exit code of the step that failed.
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $directory = $input->getArgument('directory');
        $name = $input->getOption('name');

        if (!is_string($directory) || trim($directory) === '') {
            $output->writeln(
                '<error>The directory must not be empty.</error>',
            );

            return Command::FAILURE;
        }

        if (is_dir($directory) && count((array) scandir($directory)) > 2) {
            $output->writeln(
                sprintf('<error>The directory "%s" exists and is not empty.</error>', $directory),
            );

            return Command::FAILURE;
        }

        $name = is_string($name) && $name !== '' ? $name : self::defaultName($directory);

        if (preg_match('~^[a-z0-9]([_.-]?[a-z0-9]+)*/[a-z0-9](([_.]|-{1,2})?[a-z0-9]+)*$~', $name) !== 1) {
            $output->writeln(
                sprintf('<error>"%s" is not a valid Composer package name; use "vendor/name".</error>', $name),
            );

            return Command::FAILURE;
        }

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

        $composer = $input->getOption('composer');
        $php = $input->getOption('php');
        /** @var list<string> $ignored */
        $ignored = $input->getOption('ignore-platform-req');
        $install = $input->getOption('no-install') !== true;

        if ($install && $input->getOption('no-check') !== true && $this->checker !== null) {
            $requirements = $this->checker->check($layers, $directory, !is_string($composer), $ignored);

            if (!RequirementReport::write($output, $requirements, false)) {
                $output->writeln(
                    '<error>This machine cannot install the application yet; nothing was written.</error>',
                );

                return Command::FAILURE;
            }
        }

        $written = (is_dir($directory) || @mkdir($directory, 0o775, true))
            && @file_put_contents("{$directory}/composer.json", RootManifest::encode($name, $layers)) !== false
            && @file_put_contents("{$directory}/.gitignore", self::GITIGNORE) !== false;

        if (!$written) {
            $output->writeln(
                sprintf('<error>Could not write the project files in "%s".</error>', $directory),
            );

            return Command::FAILURE;
        }

        $output->writeln(
            sprintf('<info>Created %s in "%s".</info>', $name, $directory),
        );

        foreach ($layers as $layer) {
            $output->writeln(
                sprintf('  + %s: %s', $layer->package, $layer->summary),
            );
        }

        if (!$install) {
            $output->writeln(
                'Run "composer install" in the project to install it.',
            );

            return Command::SUCCESS;
        }

        $composer = is_string($composer) ? [$composer] : $this->launcher?->composer() ?? ['composer'];
        $interpreter = is_string($php) ? [$php] : $this->launcher?->php() ?? ['php'];
        $platform = array_map(
            static fn(string $requirement): string => "--ignore-platform-req={$requirement}",
            $ignored,
        );

        $steps = [
            'Installing the application with Composer' => [...$composer, 'install', '--no-interaction', ...$platform],
            'Setting permissions and the cookie validation key' => [
                ...$composer,
                'run-script',
                '--no-interaction',
                'post-create-project-cmd',
            ],
        ];

        if ($input->getOption('no-migrate') !== true) {
            $steps['Applying the database migrations'] = [
                ...$interpreter,
                'yii',
                'migrate',
                '--interactive=0',
            ];
        }

        foreach ($steps as $title => $command) {
            $output->writeln(
                sprintf('<comment>%s</comment>', $title),
            );

            $exitCode = $this->runner->run($command, $directory);

            if ($exitCode !== 0) {
                $output->writeln(
                    sprintf('<error>"%s" failed with exit code %d.</error>', implode(' ', $command), $exitCode),
                );

                return $exitCode;
            }
        }

        $output->writeln(
            [
                '<info>The application is ready.</info>',
                sprintf('  cd %s', $directory),
                sprintf('  %s -S localhost:8080 -t public public/router.php', is_string($php) ? $php : 'php'),
            ],
        );

        if ($this->launcher?->bundlesPhp() === true) {
            $output->writeln(
                sprintf('The installer does not serve it: PHP %s or higher does.', Catalogue::PHP_MINIMUM),
            );
        }

        return Command::SUCCESS;
    }

    /**
     * Asks, in a terminal, for what the command line does not give: the directory, the layers and the package name.
     *
     * Symfony Console calls it only when the input is interactive, so `--no-interaction` and a run without a terminal
     * ask nothing.
     *
     * @param InputInterface $input Command input, completed with the answers.
     * @param OutputInterface $output Command output, where the questions are printed.
     */
    protected function interact(InputInterface $input, OutputInterface $output): void
    {
        $io = new SymfonyStyle($input, $output);

        $directory = $input->getArgument('directory');

        if (!is_string($directory) || trim($directory) === '') {
            /** @var string $directory the validator accepts nothing else, and the question is asked again. */
            $directory = $io->ask(
                'Directory to create the project in',
                null,
                // an answer that is empty or blank reaches the validator as `null`.
                static fn(mixed $answer): string => is_string($answer)
                    ? $answer
                    : throw new InvalidArgumentException('The directory must not be empty.'),
            );

            $input->setArgument('directory', $directory);
        }

        if ($input->getOption('layer') === []) {
            $chosen = [];

            foreach (Catalogue::layers() as $layer) {
                if ($io->confirm(sprintf('Add the layer "%s"? %s', $layer->id, $layer->summary), false)) {
                    $chosen[] = $layer->id;
                }
            }

            $input->setOption('layer', $chosen);
        }

        if ($input->getOption('name') === null) {
            $input->setOption(
                'name',
                $io->ask('Composer package name of the project', self::defaultName($directory)),
            );
        }
    }

    /**
     * Returns the package name used when none is given: `app/<directory>`, with the directory name reduced to the
     * characters a package name allows.
     *
     * @param string $directory Directory of the project.
     *
     * @return string Composer package name.
     */
    private static function defaultName(string $directory): string
    {
        $slug = trim((string) preg_replace('~[^a-z0-9]+~', '-', strtolower(basename($directory))), '-');

        return 'app/' . ($slug === ''
            ? 'app'
            : $slug);
    }
}
