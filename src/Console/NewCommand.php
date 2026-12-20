<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console;

use Closure;
use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputArgument, InputInterface, InputOption};
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\{ConsoleOutputInterface, ConsoleSectionOutput, OutputInterface};
use Symfony\Component\Console\Style\SymfonyStyle;
use UnexpectedValueException;
use yii2\framework\installer\Console\Prompt\{LaravelPrompter, Prompter, SymfonyPrompter};
use yii2\framework\installer\Process\{Browser, DockerCompose, Launcher, ProcessRunner, SystemProcessRunner};
use yii2\framework\installer\Project\{Catalogue, Layer, ProviderManifest, RootManifest};
use yii2\framework\installer\Requirement\RequirementChecker;

use function array_column;
use function array_diff;
use function array_filter;
use function array_intersect;
use function array_key_first;
use function array_keys;
use function array_map;
use function array_merge;
use function array_unique;
use function array_unshift;
use function array_values;
use function basename;
use function count;
use function explode;
use function file_put_contents;
use function getcwd;
use function implode;
use function in_array;
use function is_dir;
use function is_string;
use function max;
use function mb_strimwidth;
use function mb_strwidth;
use function microtime;
use function mkdir;
use function preg_match;
use function preg_match_all;
use function preg_replace;
use function rtrim;
use function scandir;
use function sprintf;
use function str_contains;
use function str_pad;
use function str_repeat;
use function strtolower;
use function trim;

use const PHP_OS_FAMILY;

/**
 * Creates a project: writes its root `composer.json` and `.gitignore`, requires the base application with Composer,
 * requires the packages of layers it lists, adds the chosen layers with `php-forge/scaffold`, and applies the database
 * migrations.
 *
 * Every package is required without a version, so Composer picks the newest one compatible with what is installed.
 * The packages of layers come from `layers.json` of the installed base application, and the layers of a package from
 * its scaffold manifest once it is installed, so the questions about them come after two Composer runs.
 *
 * In a terminal the command ends by starting the application: with Docker Compose when a layer wrote a Compose file
 * into the project, otherwise with `yii serve`.
 */
#[AsCommand(name: 'new', description: 'Creates a Yii 22 application in a new directory.')]
final class NewCommand extends Command
{
    /**
     * Exit code when the project is installed but Docker Compose could not start it.
     *
     * `75` is `EX_TEMPFAIL` of `sysexits.h`, which `yii\console\ExitCode::TEMPFAIL` also defines: a failure the user
     * may retry, here with `docker compose up --detach`. No step of an installation is known to return it: Composer
     * exits with `1` to `6` or `100`, scaffold and Symfony Console with `1` or `2`, `yii migrate` with `1` or `74`, and
     * a command that cannot be started gives `127`.
     */
    public const int START_FAILED = 75;

    /**
     * Address `yii serve` listens on when it is given none.
     */
    private const string ADDRESS = 'http://localhost:8080';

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
     * Exit code of Composer when the requirements of the packages cannot be resolved, a missing PHP extension included.
     */
    private const int RESOLUTION_FAILED = 2;

    /**
     * Columns a step line takes up to the end of its duration.
     */
    private const int WIDTH = 52;
    /**
     * @var Closure(): float Returns the current time in seconds.
     */
    private readonly Closure $clock;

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
     * open when the application starts; without them none is opened.
     * @param string $family Operating system family, which decides how a browser is opened.
     * @param (Closure(): float)|null $clock Returns the current time in seconds, which times the steps; `null` reads
     * the clock of the machine.
     */
    public function __construct(
        private readonly ProcessRunner $runner,
        private readonly Launcher|null $launcher = null,
        private readonly RequirementChecker|null $checker = null,
        private readonly bool $keyboard = false,
        private readonly array $environment = [],
        private readonly string $family = PHP_OS_FAMILY,
        Closure|null $clock = null,
    ) {
        $this->clock = $clock ?? static fn(): float => microtime(true);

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
                InputArgument::REQUIRED,
                'Directory to create the project in.',
            )
            ->addOption(
                'layer',
                'l',
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'Layer to add, as <package>:<name>; repeat it for another layer. The packages are the ones '
                . Catalogue::BASE_PACKAGE . ' lists in its layers.json.',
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
                'Platform requirement Composer ignores, for example "php" or "ext-sockets"; passed to Composer as it is.',
            )
            ->addOption(
                'no-check',
                null,
                InputOption::VALUE_NONE,
                'Do not check what the installer needs from the machine, nor the tools a layer needs.',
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
                'Do not open the application in the browser when it starts.',
            )
            ->addOption(
                'no-serve',
                null,
                InputOption::VALUE_NONE,
                'Do not start the application when the installation ends, neither with the PHP built-in server nor, with '
                . 'a runtime layer, with Docker Compose.',
            )
            ->addOption(
                'start-timeout',
                null,
                InputOption::VALUE_REQUIRED,
                'Seconds Docker Compose waits for the containers of a runtime layer to run, or to be healthy where '
                . 'they declare a health check, before the start fails; the build is not counted.',
                '120',
            );
    }

    /**
     * Creates the project, stopping at the first step that fails.
     *
     * @param InputInterface $input Command input.
     * @param OutputInterface $output Command output.
     *
     * @return int `0` when every requested step succeeded, whatever the built-in server exits with; {@see START_FAILED}
     * when the project is installed but Docker Compose could not start it; `1` for an invalid directory, layer, name or
     * start timeout, a requirement or a tool of a given layer that is missing, a given package the base application
     * does not list, a given layer its package does not declare or two of a group that takes one, a `layers.json` or a
     * manifest that cannot be read, or a write that failed; otherwise the exit code of the step that failed.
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
            /** @var string $timeout */
            $timeout = $input->getOption('start-timeout');

            $given = self::given($layers);
            $timeout = self::timeout($timeout);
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
        $started = ($this->clock)();

        if ($install && $checker !== null) {
            $requirements = $checker->check($directory, !is_string($composer));

            if (!RequirementReport::write($output, $requirements, false)) {
                $output->writeln(
                    '<error>This machine cannot install the application yet; nothing was written.</error>',
                );

                return Command::FAILURE;
            }

            $output->writeln('  <info>✔</info> Requirements checked');
        }

        $written = (is_dir($directory) || @mkdir($directory, 0o775, true))
            && self::write("{$directory}/composer.json", RootManifest::encode($name, $repositories))
            && self::write("{$directory}/.gitignore", self::GITIGNORE);

        if (!$written) {
            $output->writeln(
                sprintf('<error>Could not write the project files in "%s".</error>', $directory),
            );

            return Command::FAILURE;
        }

        if (!$install) {
            $output->writeln(
                sprintf('<info>Created %s in "%s".</info>', $name, $directory),
            );
            $output->writeln(
                sprintf('Run "composer require %s" in the project to install it.', Catalogue::BASE_PACKAGE),
            );

            if ($given !== []) {
                $output->writeln(
                    [
                        'Then add the layers and install what they need:',
                        sprintf('  composer require %s', implode(' ', array_keys($given))),
                        ...array_map(
                            static fn(string $package, array $names): string => sprintf(
                                '  vendor/bin/scaffold add %s --layer=%s --yes',
                                $package,
                                implode(' --layer=', $names),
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
            [
                [
                    'Application installed',
                    '',
                    [
                        [
                            'Installing the application with Composer',
                            [...$composer, 'require', Catalogue::BASE_PACKAGE, '--no-interaction', ...$platform],
                        ],
                    ],
                    true,
                ],
            ],
            $directory,
        );

        if ($exitCode !== 0) {
            return $exitCode;
        }

        try {
            $listed = Catalogue::layerPackages($directory);
        } catch (UnexpectedValueException $e) {
            $output->writeln(
                sprintf('<error>%s</error>', $e->getMessage()),
            );

            return Command::FAILURE;
        }

        $unknown = array_values(array_diff(array_keys($given), $listed));

        if ($unknown !== []) {
            $output->writeln(
                sprintf(
                    '<error>"%s" is not a package of layers of %s. Packages: %s.</error>',
                    $unknown[0],
                    Catalogue::BASE_PACKAGE,
                    $listed === [] ? 'none' : implode(', ', $listed),
                ),
            );

            return Command::FAILURE;
        }

        // a person at a terminal is asked about every package the base application lists; a script gets the given ones.
        $packages = $input->isInteractive() ? $listed : array_intersect($listed, array_keys($given));

        if ($packages !== []) {
            // the layers of a package are read from its manifest, so every package is required before the questions.
            $exitCode = $this->steps(
                $output,
                $quiet,
                [
                    [
                        'Layer packages installed',
                        '',
                        [
                            [
                                'Installing the packages of layers with Composer',
                                [...$composer, 'require', ...$packages, '--no-interaction', ...$platform],
                            ],
                        ],
                        true,
                    ],
                ],
                $directory,
            );

            if ($exitCode !== 0) {
                return $exitCode;
            }
        }

        $prompter = $this->prompter($input, $output);

        $chosen = [];

        foreach ($packages as $package) {
            try {
                $declared = ProviderManifest::layers($directory, $package);
            } catch (UnexpectedValueException $e) {
                $output->writeln(
                    sprintf('<error>%s</error>', $e->getMessage()),
                );

                return Command::FAILURE;
            }

            $wanted = $given[$package] ?? null;
            $unknown = array_values(array_diff($wanted ?? [], array_keys($declared)));

            if ($unknown !== []) {
                $output->writeln(
                    sprintf(
                        '<error>"%s" has no layer "%s". Available layers: %s.</error>',
                        $package,
                        $unknown[0],
                        $declared === [] ? 'none' : implode(', ', array_keys($declared)),
                    ),
                );

                return Command::FAILURE;
            }

            $groups = [];

            foreach ($declared as $layer) {
                $groups[$layer->group][$layer->name] = $layer;
            }

            $taken = [];

            foreach ($groups as $members) {
                // a layer is offered once the project takes a layer of every group it requires.
                $offered = array_filter(
                    $members,
                    static fn(Layer $layer): bool => array_diff($layer->requiresGroups, $taken) === [],
                );

                if ($wanted === null) {
                    $answer = $offered === [] ? [] : $this->ask($prompter, $output, $checker, $package, $offered);
                } else {
                    // the command line answers every group of a package it names: a group it skips takes its default.
                    $answer = array_intersect_key($members, array_flip($wanted));
                    $answer = $answer === []
                        ? array_filter($offered, static fn(Layer $layer): bool => $layer->recommended)
                        : $answer;

                    foreach ($answer as $layer) {
                        if (!$layer->multiple && count($answer) > 1) {
                            $output->writeln(
                                sprintf(
                                    '<error>A project takes one layer of %s, and "--layer" names two.</error>',
                                    $layer->group === ''
                                        ? "\"{$package}\""
                                        : "the group \"{$layer->group}\" of \"{$package}\"",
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
                }

                foreach ($answer as $layer) {
                    $taken[] = $layer->group;
                    $chosen[$package][] = $layer;
                }
            }
        }

        // a package answered with "none" leaves the project: nothing lists an installed package that is not added.
        $left = array_values(array_diff($packages, array_keys($chosen)));

        if ($left !== [] && !RootManifest::remove("{$directory}/composer.json", $left)) {
            $output->writeln(
                sprintf('<error>Could not write the project files in "%s".</error>', $directory),
            );

            return Command::FAILURE;
        }

        $steps = [];

        // one `scaffold add` per package takes every chosen layer of it, and one line names them all.
        if ($chosen !== []) {
            $steps[] = [
                'Layers added',
                implode(', ', array_column(array_merge(...array_values($chosen)), 'name')),
                array_map(
                    static fn(string $package, array $layers): array => [
                        sprintf(
                            'Adding the %s %s',
                            count($layers) === 1 ? 'layer' : 'layers',
                            implode(', ', array_column($layers, 'name')),
                        ),
                        [
                            ...$interpreter,
                            'vendor/bin/scaffold',
                            'add',
                            $package,
                            ...array_map(static fn(Layer $layer): string => "--layer={$layer->name}", $layers),
                            '--yes',
                        ],
                    ],
                    array_keys($chosen),
                    $chosen,
                ),
                false,
            ];
        }

        // `scaffold add` writes what a layer requires without installing it, and a package left out must go.
        if ($packages !== []) {
            $steps[] = [
                'Dependencies updated',
                '',
                [
                    [
                        'Updating the dependencies with Composer',
                        [
                            ...$composer,
                            'update',
                            '--no-interaction',
                            ...$platform,
                        ],
                    ],
                ],
                true,
            ];
        }

        $steps[] = [
            'Permissions and cookie validation key set',
            '',
            [
                [
                    'Setting permissions and the cookie validation key',
                    [
                        ...$composer,
                        'run-script',
                        '--no-interaction',
                        'post-create-project-cmd',
                    ],
                ],
            ],
            false,
        ];

        $migrate = $input->getOption('no-migrate') !== true;

        if ($migrate) {
            $steps[] = [
                'Database migrations applied',
                '',
                [
                    [
                        'Applying the database migrations',
                        [
                            ...$interpreter,
                            'yii',
                            'migrate',
                            '--interactive=0',
                        ],
                    ],
                ],
                false,
            ];
        }

        $exitCode = $this->steps($output, $quiet, $steps, $directory);

        if ($exitCode !== 0) {
            return $exitCode;
        }

        // a person at a terminal gets the application running; a script must get its prompt back.
        $start = $input->isInteractive() && $migrate && $input->getOption('no-serve') !== true;
        $open = $input->getOption('no-open') !== true;
        $in = rtrim($directory, '/') . '/';

        // a layer that runs the application in containers ships their description, and Docker Compose starts them.
        if (DockerCompose::file($directory) !== null) {
            if ($start) {
                return $this->startContainers($output, $quiet, $directory, $open, $timeout, $started, $in);
            }

            $this->close($output, $started, ['Start' => 'docker compose up --detach', 'In' => $in]);

            return Command::SUCCESS;
        }

        $serve = sprintf('%s yii serve', is_string($php) ? $php : 'php');

        if (!is_string($php) && $this->launcher?->bundlesPhp() === true) {
            $constraint = Catalogue::phpConstraint($directory);

            // the installer does not serve it: a PHP of the machine does.
            $this->close(
                $output,
                $started,
                [
                    'Start' => $serve,
                    'In' => $in,
                    'Needs' => $constraint === null
                        ? 'PHP'
                        : sprintf('PHP %s, as %s requires', $constraint, Catalogue::BASE_PACKAGE),
                ],
            );

            return Command::SUCCESS;
        }

        if (!$start) {
            $this->close($output, $started, ['Start' => $serve, 'In' => $in]);

            return Command::SUCCESS;
        }

        // the address is a link, which a terminal that supports them opens in the browser on a click.
        $this->close(
            $output,
            $started,
            [
                'Open' => sprintf('<href=%1$s>%1$s</>', self::ADDRESS),
                'Stop' => 'Ctrl+C',
                'In' => $in,
            ],
        );

        $browser = $open ? Browser::command(self::ADDRESS, $this->family, $this->environment) : null;

        if ($browser !== null) {
            $this->runner->run($browser, $directory);
        }

        // the server keeps the terminal until it is stopped, and its exit code does not tell a server that did not
        // start from one stopped by a signal, so, unlike the start of containers, it is not the one of the command.
        $this->runner->run(
            [
                ...$interpreter,
                'yii',
                'serve',
            ],
            $directory,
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
     * Asks which layers of a group to add until the answer is "none" or layers whose executables the machine has.
     *
     * The layers the manifest marks `recommended` are offered already chosen; without one, "none" is offered, and so it
     * is after an answer the machine cannot add. A group that takes several layers is asked with checkboxes.
     *
     * @param Prompter $prompter Asks the question.
     * @param OutputInterface $output Command output, where a missing executable is reported.
     * @param RequirementChecker|null $checker Checks the executables of the chosen layers; `null` to check nothing.
     * @param string $package Composer package that declares the layers.
     * @param non-empty-array<string, Layer> $layers Layers of one group, keyed by name.
     *
     * @return list<Layer> Chosen layers; empty for "none".
     */
    private function ask(
        Prompter $prompter,
        OutputInterface $output,
        RequirementChecker|null $checker,
        string $package,
        array $layers,
    ): array {
        $group = $layers[array_key_first($layers)];
        $defaults = array_keys(array_filter($layers, static fn(Layer $layer): bool => $layer->recommended));

        do {
            if ($group->multiple) {
                $answer = $prompter->layers($package, $layers, $defaults, $group->groupSummary);
            } else {
                $layer = $prompter->layer($package, $layers, $defaults[0] ?? null, $group->groupSummary);
                $answer = $layer === null ? [] : [$layer];
            }

            $defaults = [];
        } while (array_filter($answer, static fn(Layer $layer): bool => !self::met($output, $checker, $layer)) !== []);

        return $answer;
    }

    /**
     * Closes the output: how long the installation took, then what to do with the application, one row each.
     *
     * @param OutputInterface $output Command output.
     * @param float $started Time the installation started at, in seconds.
     * @param array<string, string> $rows What each row tells, keyed by its label.
     */
    private function close(OutputInterface $output, float $started, array $rows): void
    {
        $output->writeln(
            [
                '',
                sprintf('  <info>Ready in %d s</info>', (int) (($this->clock)() - $started)),
                '',
                ...array_map(
                    static fn(string $label, string $value): string => '    ' . str_pad($label, 7) . $value,
                    array_keys($rows),
                    $rows,
                ),
            ],
        );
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
     * Only the form can be checked here: whether the base application lists the package is known once it is
     * installed, and whether the package declares the layer once the package is installed too.
     *
     * @param list<string> $values Values of the `--layer` option.
     *
     * @throws InvalidArgumentException when a value names no layer.
     *
     * @return array<string, list<string>> Layer names keyed by package, in the order they are given.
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

            $given[$package][] = $layer;
        }

        return $given;
    }

    /**
     * Runs a command of a step with everything it prints going to the terminal, under a line that tells what it does.
     *
     * @param OutputInterface $output Command output.
     * @param string $title What the command does.
     * @param list<string> $command Command to run.
     * @param string $directory Directory of the project.
     *
     * @return array{code: int, output: string} Exit code of the command, and nothing of what it printed, which went to
     * the terminal.
     */
    private function loudRun(OutputInterface $output, string $title, array $command, string $directory): array
    {
        $output->writeln("  <comment>{$title}</comment>");

        return [
            'code' => $this->runner->run(
                $command,
                $directory,
            ),
            'output' => '',
        ];
    }

    /**
     * Writes the line of a step, over its indicator when the output can rewrite it.
     *
     * @param OutputInterface $output Command output.
     * @param ConsoleSectionOutput|null $line Line of the indicator; `null` where no line can be rewritten.
     * @param string $text Line to write.
     */
    private static function mark(OutputInterface $output, ConsoleSectionOutput|null $line, string $text): void
    {
        if ($line !== null) {
            $line->overwrite($text);
        } else {
            $output->writeln($text);
        }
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
     * Returns what to do when Composer cannot install the packages on this PHP.
     *
     * Composer suggests `--ignore-platform-req` for each missing extension and says "your php version" when it refuses
     * the PHP version; those requirements are named when what Composer printed was captured, otherwise the advice is
     * general.
     *
     * @param string $printed What Composer printed; empty when it went to the terminal.
     *
     * @return list<string> Lines of advice that name the `--ignore-platform-req` option of the installer.
     */
    private static function platformHint(string $printed): array
    {
        preg_match_all('~--ignore-platform-req=([^\s`\'"]+)~', $printed, $matches);

        $requirements = array_unique($matches[1]);

        if (str_contains($printed, 'your php version') && !in_array('php', $requirements, true)) {
            array_unshift($requirements, 'php');
        }

        if ($requirements === []) {
            return [
                '<comment>If Composer names a PHP version or an extension this PHP lacks, install it, or, if the '
                . 'application runs elsewhere,</comment>',
                '<comment>such as in Docker, run the installer again in an empty directory with '
                . '--ignore-platform-req=\\<requirement>.</comment>',
            ];
        }

        return [
            sprintf(
                '<comment>This PHP does not meet what a package requires: %s.</comment>',
                implode(', ', $requirements),
            ),
            sprintf(
                '<comment>Install it, or, if the application runs elsewhere, such as in Docker, run the installer again '
                . 'in an empty directory with %s.</comment>',
                implode(
                    ' ',
                    array_map(
                        static fn(string $requirement): string => "--ignore-platform-req={$requirement}",
                        $requirements,
                    ),
                ),
            ),
        ];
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
     * Runs a command of a step behind one line: an indicator and the last line the command printed while it runs.
     * What the command printed is shown only when it fails.
     *
     * @param ConsoleSectionOutput|null $line Line of the indicator; `null` where no line can be rewritten.
     * @param string $title What the command does.
     * @param list<string> $command Command to run.
     * @param string $directory Directory of the project.
     *
     * @return array{code: int, output: string} Exit code of the command and everything it printed.
     */
    private function quietRun(ConsoleSectionOutput|null $line, string $title, array $command, string $directory): array
    {
        $ticks = 0;

        return $this->runner->capture(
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
    }

    /**
     * Starts the containers the Compose file of the project describes, as a step, closes the output with the address
     * they answer at, and opens it in the browser.
     *
     * A failure is reported with the way to start them by hand; the project stays installed, and nothing Docker created
     * is removed.
     *
     * @param OutputInterface $output Command output.
     * @param bool $quiet Whether the step is one line instead of everything Docker prints.
     * @param string $directory Directory of the project.
     * @param bool $open Whether to open the address in the browser.
     * @param string $timeout Seconds Docker Compose waits for the containers once they start, the build not counted.
     * @param float $started Time the installation started at, in seconds.
     * @param string $in Directory of the project as the closing lines name it.
     *
     * @return int `0` once the containers run, or are healthy; {@see START_FAILED} when Docker Compose could not start
     * them, could not be run, or the wait timed out.
     */
    private function startContainers(
        OutputInterface $output,
        bool $quiet,
        string $directory,
        bool $open,
        string $timeout,
        float $started,
        string $in,
    ): int {
        $result = $this->step(
            $output,
            $quiet,
            'Started with Docker Compose',
            '',
            [
                [
                    'Starting the application with Docker Compose',
                    [...DockerCompose::START, '--wait-timeout', $timeout],
                ],
            ],
            $directory,
        );

        if ($result['code'] !== 0) {
            $output->writeln(
                [
                    sprintf(
                        '<error>%s, but the project is installed.</error>',
                        $result['code'] === SystemProcessRunner::NOT_STARTED
                            ? '"docker" could not be run'
                            : "Docker Compose could not start it (exit code {$result['code']})",
                    ),
                    '<comment>Start it with "docker compose up --detach" once the cause is fixed.</comment>',
                ],
            );

            $this->close($output, $started, ['Start' => 'docker compose up --detach', 'In' => $in]);

            return self::START_FAILED;
        }

        // Docker tells which port it published; the project and its layer do not say.
        $address = DockerCompose::address(
            $this->runner->capture(DockerCompose::LIST, $directory, static function (): void {})['output'],
        );

        if ($address === null) {
            $this->close(
                $output,
                $started,
                ['Ports' => 'docker compose ps', 'Stop' => 'docker compose down', 'In' => $in],
            );

            return Command::SUCCESS;
        }

        $this->close(
            $output,
            $started,
            [
                'Open' => sprintf('<href=%1$s>%1$s</>', $address),
                'Stop' => 'docker compose down',
                'In' => $in,
            ],
        );

        $browser = $open ? Browser::command($address, $this->family, $this->environment) : null;

        if ($browser !== null) {
            $this->runner->run($browser, $directory);
        }

        return Command::SUCCESS;
    }

    /**
     * Runs the commands of a step in order and, once they all succeed, marks the step with one line in the past tense
     * and its duration.
     *
     * A command that fails stops the step: in a quiet run its line gets a cross, followed by what it printed.
     *
     * @param OutputInterface $output Command output.
     * @param bool $quiet Whether each command is one line instead of everything it prints.
     * @param string $done What the step did, in the past tense.
     * @param string $detail What the line names after that; empty for nothing.
     * @param list<array{string, list<string>}> $commands What each command does, as its line shows while it runs, and
     * the command.
     * @param string $directory Directory of the project, where the commands run.
     *
     * @return array{code: int, output: string, command: list<string>} Exit code of the command that failed, what it
     * printed when it was captured, and the command; `0` and an empty command when every one succeeded.
     */
    private function step(
        OutputInterface $output,
        bool $quiet,
        string $done,
        string $detail,
        array $commands,
        string $directory,
    ): array {
        $started = ($this->clock)();
        // only a console can rewrite a line it has printed; elsewhere the step shows its result alone.
        $line = $quiet && $output instanceof ConsoleOutputInterface ? $output->section() : null;

        foreach ($commands as [$title, $command]) {
            $result = $quiet
                ? $this->quietRun($line, $title, $command, $directory)
                : $this->loudRun($output, $title, $command, $directory);

            if ($result['code'] !== 0) {
                if ($quiet) {
                    self::mark($output, $line, "  <fg=red>✘</> {$title}");

                    $output->write($result['output'], false, OutputInterface::OUTPUT_RAW);
                }

                return [...$result, 'command' => $command];
            }
        }

        $text = $detail === '' ? $done : "{$done}   {$detail}";
        $seconds = (int) (($this->clock)() - $started);
        $time = "{$seconds} s";

        // a step shorter than a second shows no duration; a longer one shows it at the end of the line.
        self::mark(
            $output,
            $line,
            $seconds < 1
                ? "  <info>✔</info> {$text}"
                : "  <info>✔</info> {$text}"
                    . str_repeat(' ', max(2, self::WIDTH - 4 - mb_strwidth($text) - mb_strwidth($time)))
                    . $time,
        );

        return ['code' => 0, 'output' => '', 'command' => []];
    }

    /**
     * Runs steps in order and stops at the first one that fails, naming its command.
     *
     * @param OutputInterface $output Command output.
     * @param bool $quiet Whether each command is one line instead of everything it prints.
     * @param list<array{string, string, list<array{string, list<string>}>, bool}> $steps What each step did, what its
     * line names after that and its commands, as {@see step()} takes them, and whether Composer resolves requirements in
     * it.
     * @param string $directory Directory of the project, where the commands run.
     *
     * @return int `0` when every step succeeded; otherwise the exit code of the command that failed.
     */
    private function steps(OutputInterface $output, bool $quiet, array $steps, string $directory): int
    {
        foreach ($steps as [$done, $detail, $commands, $resolves]) {
            $result = $this->step($output, $quiet, $done, $detail, $commands, $directory);

            if ($result['code'] !== 0) {
                $output->writeln(
                    sprintf(
                        '<error>"%s" failed with exit code %d.</error>',
                        implode(' ', $result['command']),
                        $result['code'],
                    ),
                );

                if ($resolves && $result['code'] === self::RESOLUTION_FAILED) {
                    $output->writeln(self::platformHint($result['output']));
                }

                return $result['code'];
            }
        }

        return 0;
    }

    /**
     * Returns the seconds the `--start-timeout` option gives, checked before anything runs.
     *
     * @param string $value Value of the option, as typed.
     *
     * @throws InvalidArgumentException when the value is not a whole number greater than `0`.
     *
     * @return string Value of the option, which `docker compose up --wait-timeout` takes as it is.
     */
    private static function timeout(string $value): string
    {
        $seconds = (int) $value;

        // the number must read back as typed: no sign, space, leading zero, fraction, exponent or overflow.
        if ($seconds < 1 || (string) $seconds !== $value) {
            throw new InvalidArgumentException(
                sprintf(
                    '"%s" is not a valid start timeout; use "--start-timeout=<seconds>", a whole number greater '
                    . 'than 0.',
                    $value,
                ),
            );
        }

        return $value;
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
