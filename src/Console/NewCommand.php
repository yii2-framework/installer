<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console;

use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputArgument, InputInterface, InputOption};
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\{ConsoleOutputInterface, OutputInterface};
use Symfony\Component\Console\Style\SymfonyStyle;
use UnexpectedValueException;
use yii2\framework\installer\Console\Prompt\{LaravelPrompter, Prompter, SymfonyPrompter};
use yii2\framework\installer\Process\{Browser, Launcher, ProcessRunner};
use yii2\framework\installer\Project\{Catalogue, Layer, ProviderManifest, RootManifest};
use yii2\framework\installer\Requirement\RequirementChecker;

use function array_column;
use function array_flip;
use function array_intersect_key;
use function array_key_first;
use function array_keys;
use function array_map;
use function basename;
use function count;
use function explode;
use function file_put_contents;
use function getcwd;
use function implode;
use function is_dir;
use function is_file;
use function is_string;
use function mb_strimwidth;
use function mb_strwidth;
use function mkdir;
use function preg_match;
use function preg_replace;
use function scandir;
use function sprintf;
use function strtolower;
use function trim;

use const PHP_OS_FAMILY;

/**
 * Creates a project: writes its root `composer.json` and `.gitignore`, installs the base application with Composer,
 * adds the chosen layers with `php-forge/scaffold`, and applies the database migrations.
 *
 * The layers of a package are read from its scaffold manifest once it is installed, so the questions about them come
 * after the first Composer run.
 */
#[AsCommand(name: 'new', description: 'Creates a Yii 22 application in a new directory.')]
final class NewCommand extends Command
{
    /**
     * Address `yii serve` listens on when it is given none.
     */
    private const string ADDRESS = 'http://localhost:8080';

    /**
     * @var list<string> Files Docker Compose reads from the project root, in the order it looks for them.
     */
    private const array COMPOSE_FILES = [
        'compose.yaml',
        'compose.yml',
        'docker-compose.yaml',
        'docker-compose.yml',
    ];

    /**
     * @var list<string> Frames of the indicator a step shows while it runs.
     */
    private const array FRAMES = [
        '⠋',
        '⠙',
        '⠹',
        '⠸',
        '⠼',
        '⠴',
        '⠦',
        '⠧',
        '⠇',
        '⠏',
    ];

    /**
     * Content of the `.gitignore` of a new project.
     */
    private const string GITIGNORE = "# composer\n/vendor/\n\n# runtime\n/runtime/*\n!/runtime/.gitignore\n\n"
        . "# published assets\n/public/assets/*\n!/public/assets/.gitignore\n";

    /**
     * Creates the command.
     *
     * @param ProcessRunner $runner Runs Composer, scaffold and the console of the new project.
     * @param Launcher|null $launcher Starts the bundled Composer and the installer as a PHP interpreter; `null` to
     * run the `composer` and `php` executables of the machine.
     * @param RequirementChecker|null $checker Checks the machine before anything is written, and the executables of a
     * chosen layer; `null` to check nothing.
     * @param bool $keyboard Whether the questions are boxed prompts driven with the keyboard, which need a terminal on
     * Linux or macOS; `false` asks plain questions answered by typing a line.
     * @param array<array-key, mixed> $environment Environment variables, which tell whether there is a browser to
     * open when the server starts; without them none is opened.
     * @param string $family Operating system family, which decides how a browser is opened.
     */
    public function __construct(
        private readonly ProcessRunner $runner,
        private readonly Launcher|null $launcher = null,
        private readonly RequirementChecker|null $checker = null,
        private readonly bool $keyboard = false,
        private readonly array $environment = [],
        private readonly string $family = PHP_OS_FAMILY,
    ) {
        parent::__construct();
    }

    /**
     * Declares the `directory` argument and the options of the command.
     */
    protected function configure(): void
    {
        $packages = implode(', ', array_keys(Catalogue::LAYER_PACKAGES));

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
                "Layer to add, as <package>:<name>; repeat it for another package. Packages: {$packages}.",
            )
            ->addOption(
                'name',
                null,
                InputOption::VALUE_REQUIRED,
                'Composer package name of the project.',
            )
            ->addOption(
                'path-repository',
                null,
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'Directory of a local package, such as a checkout of a template, added to the project as a Composer '
                . 'path repository; repeat it for several.',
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
                'PHP executable that runs scaffold and the migrations instead of the installer itself.',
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
                'Do not check the requirements of the machine, nor the tools a layer needs.',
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
            )
            ->addOption(
                'no-open',
                null,
                InputOption::VALUE_NONE,
                'Do not open the application in the browser when the server starts.',
            )
            ->addOption(
                'no-serve',
                null,
                InputOption::VALUE_NONE,
                'Do not start the development server when the installation ends.',
            );
    }

    /**
     * Creates the project, stopping at the first step that fails.
     *
     * @param InputInterface $input Command input.
     * @param OutputInterface $output Command output.
     *
     * @return int `0` when every requested step succeeded; `1` for an invalid directory, layer or name, a requirement
     * or a tool of a given layer that is missing, a given layer its package does not declare, a manifest that cannot
     * be read, or a write that failed; otherwise the exit code of the step that failed.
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
            /** @var list<string> $layers */
            $layers = $input->getOption('layer');

            $given = self::given($layers);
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
        /** @var list<string> $paths */
        $paths = $input->getOption('path-repository');
        $repositories = array_map(self::absolute(...), $paths);
        $install = $input->getOption('no-install') !== true;
        $checker = $input->getOption('no-check') === true ? null : $this->checker;

        if ($install && $checker !== null) {
            $requirements = $checker->check($directory, !is_string($composer), $ignored);

            if (!RequirementReport::write($output, $requirements, false)) {
                $output->writeln(
                    '<error>This machine cannot install the application yet; nothing was written.</error>',
                );

                return Command::FAILURE;
            }

            if ($this->keyboard) {
                $output->writeln('  <info>✔</info> Checking the requirements');
            }
        }

        // a person at a terminal is asked about every package the command line leaves out, once it is installed.
        $packages = $install && $input->isInteractive()
            ? Catalogue::LAYER_PACKAGES
            : array_intersect_key(Catalogue::LAYER_PACKAGES, $given);

        $written = (is_dir($directory) || @mkdir($directory, 0o775, true))
            && self::write("{$directory}/composer.json", RootManifest::encode($name, $packages, $repositories))
            && self::write("{$directory}/.gitignore", self::GITIGNORE);

        if (!$written) {
            $output->writeln(
                sprintf('<error>Could not write the project files in "%s".</error>', $directory),
            );

            return Command::FAILURE;
        }

        $output->writeln(
            sprintf('<info>Created %s in "%s".</info>', $name, $directory),
        );

        if (!$install) {
            $output->writeln(
                'Run "composer install" in the project to install it.',
            );

            if ($given !== []) {
                $output->writeln(
                    [
                        'Then add the layers and install what they need:',
                        ...array_map(
                            static fn(string $package, string $layer): string => sprintf(
                                '  vendor/bin/scaffold add %s --layer=%s --yes',
                                $package,
                                $layer,
                            ),
                            array_keys($given),
                            $given,
                        ),
                        '  composer update',
                    ],
                );
            }

            return Command::SUCCESS;
        }

        $composer = is_string($composer) ? [$composer] : $this->launcher?->composer() ?? ['composer'];
        $interpreter = is_string($php) ? [$php] : $this->launcher?->php() ?? ['php'];
        $platform = array_map(
            static fn(string $requirement): string => "--ignore-platform-req={$requirement}",
            $ignored,
        );

        // a person at a terminal gets one line per step; `-v`, a script or a pipe get everything the steps print.
        $quiet = $this->keyboard && !$output->isVerbose();

        $exitCode = $this->steps(
            $output,
            $quiet,
            [['Installing the application with Composer', [...$composer, 'install', '--no-interaction', ...$platform]]],
            $directory,
        );

        if ($exitCode !== 0) {
            return $exitCode;
        }

        $prompter = $this->prompter($input, $output);
        $chosen = [];

        foreach (array_keys($packages) as $package) {
            try {
                $declared = ProviderManifest::layers($directory, $package);
            } catch (UnexpectedValueException $e) {
                $output->writeln(
                    sprintf('<error>%s</error>', $e->getMessage()),
                );

                return Command::FAILURE;
            }

            $wanted = $given[$package] ?? null;

            if ($wanted === null) {
                $layer = $declared === [] ? null : $this->ask($prompter, $output, $checker, $package, $declared);
            } else {
                $layer = $declared[$wanted] ?? null;

                if ($layer === null) {
                    $output->writeln(
                        sprintf(
                            '<error>"%s" has no layer "%s". Available layers: %s.</error>',
                            $package,
                            $wanted,
                            $declared === [] ? 'none' : implode(', ', array_keys($declared)),
                        ),
                    );

                    return Command::FAILURE;
                }

                if (!self::met($output, $checker, $layer)) {
                    $output->writeln(
                        sprintf(
                            '<error>This machine cannot add the layer "%s" of "%s".</error>',
                            $layer->name,
                            $package,
                        ),
                    );

                    return Command::FAILURE;
                }
            }

            if ($layer !== null) {
                $chosen[] = $layer;
            }
        }

        // a package answered with "none" leaves the project: nothing lists an installed package that is not added.
        $kept = array_intersect_key($packages, array_flip(array_column($chosen, 'package')));

        if ($kept !== $packages
            && !self::write("{$directory}/composer.json", RootManifest::encode($name, $kept, $repositories))
        ) {
            $output->writeln(
                sprintf('<error>Could not write the project files in "%s".</error>', $directory),
            );

            return Command::FAILURE;
        }

        $steps = array_map(
            static fn(Layer $layer): array => [
                "Adding the layer {$layer->name}",
                [
                    ...$interpreter,
                    'vendor/bin/scaffold',
                    'add',
                    $layer->package,
                    "--layer={$layer->name}",
                    '--yes',
                ],
            ],
            $chosen,
        );

        // `scaffold add` writes what a layer requires without installing it, and a package left out must go.
        if ($packages !== []) {
            $steps[] = [
                'Updating the dependencies with Composer',
                [
                    ...$composer,
                    'update',
                    '--no-interaction',
                    ...$platform,
                ],
            ];
        }

        $steps[] = [
            'Setting permissions and the cookie validation key',
            [
                ...$composer,
                'run-script',
                '--no-interaction',
                'post-create-project-cmd',
            ],
        ];

        $migrate = $input->getOption('no-migrate') !== true;

        if ($migrate) {
            $steps[] = [
                'Applying the database migrations',
                [
                    ...$interpreter,
                    'yii',
                    'migrate',
                    '--interactive=0',
                ],
            ];
        }

        $exitCode = $this->steps($output, $quiet, $steps, $directory);

        if ($exitCode !== 0) {
            return $exitCode;
        }

        $output->writeln(
            [
                '<info>The application is ready.</info>',
                sprintf('  cd %s', $directory),
            ],
        );

        $compose = self::composeFile($directory);

        // a layer that runs the application in containers ships their description; the installer starts none.
        if ($compose !== null) {
            $output->writeln(
                [
                    '  docker compose up --detach',
                    sprintf(
                        'Docker Compose runs it as %s describes; the installer does not start it.',
                        $compose,
                    ),
                ],
            );

            return Command::SUCCESS;
        }

        $output->writeln(
            sprintf('  %s yii serve', is_string($php) ? $php : 'php'),
        );

        if (!is_string($php) && $this->launcher?->bundlesPhp() === true) {
            $output->writeln(
                sprintf(
                    'The installer does not serve it: PHP %s or higher does.',
                    Catalogue::PHP_MINIMUM,
                ),
            );

            return Command::SUCCESS;
        }

        // a person at a terminal gets the application running; a script must get its prompt back.
        if ($input->isInteractive() && $migrate && $input->getOption('no-serve') !== true) {
            // the address is a link, which a terminal that supports them opens in the browser on a click.
            $output->writeln(
                sprintf(
                    '<comment>Starting it now at <href=%1$s>%1$s</>; press Ctrl+C to stop the server.</comment>',
                    self::ADDRESS,
                ),
            );

            $browser = $input->getOption('no-open') === true
                ? null
                : Browser::command(self::ADDRESS, $this->family, $this->environment);

            if ($browser !== null) {
                $this->runner->run($browser, $directory);
            }

            // the application exists whatever happens to the server, so its exit code is not the one of the command.
            $this->runner->run(
                [
                    ...$interpreter,
                    'yii',
                    'serve',
                ],
                $directory,
            );
        }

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

    /**
     * Asks, in a terminal, for the directory and the package name when the command line does not give them.
     *
     * Symfony Console calls it only when the input is interactive, so `--no-interaction` and a run without a terminal
     * ask nothing. The layers are asked later, once their packages are installed.
     *
     * @param InputInterface $input Command input, completed with the answers.
     * @param OutputInterface $output Command output, where the questions are printed.
     */
    protected function interact(InputInterface $input, OutputInterface $output): void
    {
        $prompter = $this->prompter($input, $output);

        $directory = $input->getArgument('directory');

        if (!is_string($directory) || trim($directory) === '') {
            $directory = $prompter->directory();

            $input->setArgument('directory', $directory);
        }

        if ($input->getOption('name') === null) {
            $input->setOption('name', $prompter->name(self::defaultName($directory)));
        }
    }

    /**
     * Returns a path that Composer reads as the installer does: a relative path is taken from the working directory
     * of the installer, not from the project.
     *
     * @param string $path Path as given on the command line.
     *
     * @return string Absolute path.
     */
    private static function absolute(string $path): string
    {
        return preg_match('~^([/\\\\]|[A-Za-z]:)~', $path) === 1 ? $path : getcwd() . "/{$path}";
    }

    /**
     * Asks which layer of a package to add until the answer is "none" or a layer whose executables the machine has.
     *
     * A package with a single layer offers it already chosen; with several, "none" is offered, and so it is after an
     * answer the machine cannot add.
     *
     * @param Prompter $prompter Asks the question.
     * @param OutputInterface $output Command output, where a missing executable is reported.
     * @param RequirementChecker|null $checker Checks the executables of the chosen layer; `null` to check nothing.
     * @param string $package Composer package that declares the layers.
     * @param array<string, Layer> $layers Layers of the package, keyed by name; never empty.
     *
     * @return Layer|null Chosen layer, or `null` for "none".
     */
    private function ask(
        Prompter $prompter,
        OutputInterface $output,
        RequirementChecker|null $checker,
        string $package,
        array $layers,
    ): Layer|null {
        $default = count($layers) === 1 ? array_key_first($layers) : null;

        do {
            $layer = $prompter->layer($package, $layers, $default);

            $default = null;
        } while ($layer !== null && !self::met($output, $checker, $layer));

        return $layer;
    }

    /**
     * Returns the Docker Compose file a layer wrote into the project root.
     *
     * @param string $directory Directory of the project.
     *
     * @return string|null Name of the file, or `null` when the project has none.
     */
    private static function composeFile(string $directory): string|null
    {
        foreach (self::COMPOSE_FILES as $file) {
            if (is_file("{$directory}/{$file}")) {
                return $file;
            }
        }

        return null;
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
        $slug = trim(
            (string) preg_replace('~[^a-z0-9]+~', '-', strtolower(basename($directory))),
            '-',
        );

        return 'app/' . ($slug === ''
            ? 'app'
            : $slug);
    }

    /**
     * Returns the layers the command line names, as `<package>:<name>`.
     *
     * Only the package can be checked here; whether it declares the layer is known once it is installed.
     *
     * @param list<string> $values Values of the `--layer` option.
     *
     * @throws InvalidArgumentException when a value names no layer, a package the installer takes no layers from, or a
     * package that another value already names.
     *
     * @return array<string, string> Layer names keyed by package.
     */
    private static function given(array $values): array
    {
        $given = [];

        foreach ($values as $value) {
            [$package, $layer] = explode(':', $value, 2) + ['', ''];

            if ($layer === '') {
                throw new InvalidArgumentException(
                    sprintf(
                        '"%s" names no layer; use "--layer=<package>:<name>".',
                        $value,
                    ),
                );
            }

            if (!isset(Catalogue::LAYER_PACKAGES[$package])) {
                throw new InvalidArgumentException(
                    sprintf(
                        '"%s" is not a package of layers. Packages: %s.',
                        $package,
                        implode(', ', array_keys(Catalogue::LAYER_PACKAGES)),
                    ),
                );
            }

            if (isset($given[$package])) {
                throw new InvalidArgumentException(
                    sprintf(
                        'A project takes one layer of "%s", and "--layer" names two.',
                        $package,
                    ),
                );
            }

            $given[$package] = $layer;
        }

        return $given;
    }

    /**
     * Runs a step with everything it prints going to the terminal, under a title line.
     *
     * @param OutputInterface $output Command output.
     * @param string $title What the step does.
     * @param list<string> $command Command of the step.
     * @param string $directory Directory of the project.
     *
     * @return int Exit code of the command.
     */
    private function loudStep(OutputInterface $output, string $title, array $command, string $directory): int
    {
        $output->writeln(
            sprintf(
                '<comment>%s</comment>',
                $title,
            ),
        );

        return $this->runner->run(
            $command,
            $directory,
        );
    }

    /**
     * Tells whether the machine has the executables a layer needs, and reports the ones it lacks.
     *
     * @param OutputInterface $output Command output.
     * @param RequirementChecker|null $checker Checks the executables; `null` to check nothing.
     * @param Layer $layer Layer to add.
     *
     * @return bool `true` when every executable is found, or nothing is checked.
     */
    private static function met(OutputInterface $output, RequirementChecker|null $checker, Layer $layer): bool
    {
        return $checker === null || RequirementReport::write($output, $checker->tools($layer), false);
    }

    /**
     * Returns the prompter that suits the terminal.
     *
     * @param InputInterface $input Command input.
     * @param OutputInterface $output Command output.
     *
     * @return Prompter Boxed prompts driven with the keyboard, or plain questions.
     */
    private function prompter(InputInterface $input, OutputInterface $output): Prompter
    {
        return $this->keyboard ? new LaravelPrompter() : new SymfonyPrompter(new SymfonyStyle($input, $output));
    }

    /**
     * Runs a step behind one line: an indicator and the last line the command printed while it runs, then a mark.
     * What the command printed is shown only when it fails.
     *
     * @param OutputInterface $output Command output.
     * @param string $title What the step does.
     * @param list<string> $command Command of the step.
     * @param string $directory Directory of the project.
     *
     * @return int Exit code of the command.
     */
    private function quietStep(OutputInterface $output, string $title, array $command, string $directory): int
    {
        // only a console can rewrite a line it has printed; elsewhere the step shows its result alone.
        $line = $output instanceof ConsoleOutputInterface ? $output->section() : null;
        $ticks = 0;

        $result = $this->runner->capture(
            $command,
            $directory,
            static function (string $printed) use ($line, $title, &$ticks): void {
                $line?->overwrite(
                    sprintf(
                        '  <comment>%s</comment> %s <fg=gray>%s</>',
                        self::FRAMES[$ticks++ % count(self::FRAMES)],
                        $title,
                        // what the command printed takes what the title leaves of a line of 80 columns, so it never wraps.
                        OutputFormatter::escape(mb_strimwidth(trim($printed), 0, 74 - mb_strwidth($title), '…')),
                    ),
                );
            },
        );

        $mark = $result['code'] === 0 ? '<info>✔</info>' : '<fg=red>✘</>';

        // the mark takes the place of the indicator; where no line can be rewritten it is the only line of the step.
        if ($line !== null) {
            $line->overwrite("  {$mark} {$title}");
        } else {
            $output->writeln("  {$mark} {$title}");
        }

        if ($result['code'] !== 0) {
            $output->write($result['output'], false, OutputInterface::OUTPUT_RAW);
        }

        return $result['code'];
    }

    /**
     * Runs steps in order and stops at the first one that fails, naming its command.
     *
     * @param OutputInterface $output Command output.
     * @param bool $quiet Whether each step is one line instead of everything it prints.
     * @param list<array{string, list<string>}> $steps Title and command of each step.
     * @param string $directory Directory of the project, where the commands run.
     *
     * @return int `0` when every step succeeded; otherwise the exit code of the step that failed.
     */
    private function steps(OutputInterface $output, bool $quiet, array $steps, string $directory): int
    {
        foreach ($steps as [$title, $command]) {
            $exitCode = $quiet
                ? $this->quietStep($output, $title, $command, $directory)
                : $this->loudStep($output, $title, $command, $directory);

            if ($exitCode !== 0) {
                $output->writeln(
                    sprintf(
                        '<error>"%s" failed with exit code %d.</error>',
                        implode(' ', $command),
                        $exitCode,
                    ),
                );

                return $exitCode;
            }
        }

        return 0;
    }

    /**
     * Writes a file of the project.
     *
     * @param string $file Path of the file.
     * @param string $content Content of the file.
     *
     * @return bool `true` when the whole content was written.
     */
    private static function write(string $file, string $content): bool
    {
        return @file_put_contents($file, $content) !== false;
    }
}
