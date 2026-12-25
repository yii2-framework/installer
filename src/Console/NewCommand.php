<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console;

use Closure;
use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputArgument, InputInterface, InputOption};
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use UnexpectedValueException;
use yii2\framework\installer\Console\Prompt\{LaravelPrompter, Prompter, SymfonyPrompter};
use yii2\framework\installer\Process\{Browser, DockerCompose, Executables, Launcher, ProcessRunner, SystemProcessRunner};
use yii2\framework\installer\Project\{Catalogue, Layer, ProviderManifest, RootManifest};
use yii2\framework\installer\Requirement\RequirementChecker;

use function array_column;
use function array_diff;
use function array_filter;
use function array_flip;
use function array_intersect_key;
use function array_key_first;
use function array_keys;
use function array_map;
use function array_merge;
use function array_values;
use function basename;
use function count;
use function explode;
use function file_put_contents;
use function implode;
use function in_array;
use function is_dir;
use function is_string;
use function microtime;
use function mkdir;
use function preg_match;
use function preg_replace;
use function rtrim;
use function scandir;
use function sprintf;
use function strtolower;
use function trim;

use const PHP_OS_FAMILY;

/**
 * Creates a project: writes its root `composer.json` and `.gitignore`, requires the base application with Composer,
 * requires the packages of layers it lists, adds the chosen layers with `php-forge/scaffold`, applies the database
 * migrations, and runs the `post-migrate-cmd` Composer script when the project defines it.
 *
 * Every package is required without a version, so Composer picks the newest one compatible with what is installed.
 * The packages of layers come from `layers.json` of the installed base application, and the layers of a package from
 * its scaffold manifest once it is installed, so the questions about them come after two Composer runs. A run without
 * questions takes the layers the manifests recommend, as a person who accepts every choice offered does.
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
     * Content of the `.gitignore` of a new project.
     */
    private const string GITIGNORE = "# composer\n/vendor/\n\n# runtime\n/runtime/*\n!/runtime/.gitignore\n\n"
        . "# published assets\n/public/assets/*\n!/public/assets/.gitignore\n";
    /**
     * Name that `--layer` takes instead of a layer to decline the recommended layers of a package.
     */
    private const string NONE = 'none';
    /**
     * Composer script of the project that runs once the migrations are applied, when the project defines it.
     */
    private const string POST_MIGRATE = 'post-migrate-cmd';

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
     * @param string $family Operating system family, which decides how a browser is opened and how a failed
     * command is quoted.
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
                . Catalogue::BASE_PACKAGE . ' lists in its layers.json. Without questions the recommended layers are '
                . 'added too; <package>:none declines those of a package.',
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
                'Do not apply the database migrations, nor run the post-migrate-cmd script of the project.',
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
     * does not list, a given layer its package does not declare, two of a group that takes one or `none` with a layer
     * of the only group, a `layers.json` or a manifest that cannot be read, or a write that failed; otherwise the exit
     * code of the step that failed.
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
        $repositories = array_map(RootManifest::absolute(...), $paths);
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

            // `none` is no layer to add, and a package it declines alone is not required.
            $named = array_filter(
                array_map(static fn(array $names): array => array_diff($names, [self::NONE]), $given),
            );

            if ($named !== []) {
                $output->writeln(
                    [
                        'Then add the layers and install what they need:',
                        sprintf('  composer require %s', implode(' ', array_keys($named))),
                        ...array_map(
                            static fn(string $package, array $names): string => sprintf(
                                '  vendor/bin/scaffold add %s --layer=%s --yes',
                                $package,
                                implode(' --layer=', $names),
                            ),
                            array_keys($named),
                            $named,
                        ),
                        '  composer update',
                    ],
                );
            }

            return Command::SUCCESS;
        }

        $executables = new Executables($this->launcher, $composer, $php);

        $platform = Executables::ignoring($ignored);

        // a person at a terminal gets one line per step; `-v`, a script or a pipe get everything the steps print.
        $quiet = $this->keyboard && !$output->isVerbose();

        $steps = new StepRunner($this->runner, $this->clock, $output, $quiet, $directory, $this->family);

        $exitCode = $steps->run(
            new Step(
                'Application installed',
                [
                    [
                        'Installing the application with Composer',
                        [
                            ...$executables->composer,
                            'require',
                            Catalogue::BASE_PACKAGE,
                            '--no-interaction',
                            ...$platform,
                        ],
                    ],
                ],
                resolves: true,
            ),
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

        if ($listed !== []) {
            // what a package offers and recommends is read from its manifest, so every package is required first.
            $exitCode = $steps->run(
                new Step(
                    'Layer packages installed',
                    [
                        [
                            'Installing the packages of layers with Composer',
                            [
                                ...$executables->composer,
                                'require',
                                ...$listed,
                                '--no-interaction',
                                ...$platform,
                            ],
                        ],
                    ],
                    resolves: true,
                ),
            );

            if ($exitCode !== 0) {
                return $exitCode;
            }
        }

        $prompter = $this->prompter($input, $output);

        $chosen = [];

        foreach ($listed as $package) {
            try {
                $declared = ProviderManifest::layers($directory, $package);
            } catch (UnexpectedValueException $e) {
                $output->writeln(
                    sprintf('<error>%s</error>', $e->getMessage()),
                );

                return Command::FAILURE;
            }

            $wanted = $given[$package] ?? null;

            $unknown = array_values(array_diff($wanted ?? [], array_keys($declared), [self::NONE]));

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

            // `none` answers the groups that no other value names; the only group cannot be both named and declined.
            if ($wanted !== null && count($groups) === 1 && in_array(self::NONE, $wanted, true)
                && array_diff($wanted, [self::NONE]) !== []) {
                $output->writeln(
                    sprintf(
                        '<error>"--layer" names "%s" and "none" for "%s", which has one group of layers.</error>',
                        implode('", "', array_diff($wanted, [self::NONE])),
                        $package,
                    ),
                );

                return Command::FAILURE;
            }

            $taken = [];

            foreach ($groups as $members) {
                // a layer is offered once the project takes a layer of every group it requires.
                $offered = array_filter(
                    $members,
                    static fn(Layer $layer): bool => array_diff($layer->requiresGroups, $taken) === [],
                );

                if ($wanted === null && $input->isInteractive()) {
                    $answer = $offered === [] ? [] : $this->ask($prompter, $output, $checker, $package, $offered);
                } else {
                    $answer = self::unasked($members, $offered, $wanted ?? []);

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

                            if ($wanted === null) {
                                $output->writeln(
                                    sprintf(
                                        '<comment>It is recommended, so it is added by default; '
                                        . '"--layer=%s:none" declines it.</comment>',
                                        $package,
                                    ),
                                );
                            }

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
        $left = array_values(array_diff($listed, array_keys($chosen)));

        if ($left !== [] && !RootManifest::remove("{$directory}/composer.json", $left)) {
            $output->writeln(
                sprintf('<error>Could not write the project files in "%s".</error>', $directory),
            );

            return Command::FAILURE;
        }

        $remaining = [];

        // one `scaffold add` per package takes every chosen layer of it, and one line names them all.
        if ($chosen !== []) {
            $remaining[] = new Step(
                'Layers added',
                array_map(
                    static fn(string $package, array $layers): array => [
                        sprintf(
                            'Adding the %s %s',
                            count($layers) === 1 ? 'layer' : 'layers',
                            implode(', ', array_column($layers, 'name')),
                        ),
                        [
                            ...$executables->php,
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
                implode(', ', array_column(array_merge(...array_values($chosen)), 'name')),
            );
        }

        // `scaffold add` writes what a layer requires without installing it, and a package left out must go.
        if ($listed !== []) {
            $remaining[] = new Step(
                'Dependencies updated',
                [
                    [
                        'Updating the dependencies with Composer',
                        [
                            ...$executables->composer,
                            'update',
                            '--no-interaction',
                            ...$platform,
                        ],
                    ],
                ],
                resolves: true,
            );
        }

        $remaining[] = new Step(
            'Permissions and cookie validation key set',
            [
                [
                    'Setting permissions and the cookie validation key',
                    [
                        ...$executables->composer,
                        'run-script',
                        '--no-interaction',
                        'post-create-project-cmd',
                    ],
                ],
            ],
        );

        $migrate = $input->getOption('no-migrate') !== true;

        if ($migrate) {
            $remaining[] = new Step(
                'Database migrations applied',
                [
                    [
                        'Applying the database migrations',
                        [
                            ...$executables->php,
                            'yii',
                            'migrate',
                            '--interactive=0',
                        ],
                    ],
                ],
            );
        }

        $exitCode = $steps->run(...$remaining);

        if ($exitCode !== 0) {
            return $exitCode;
        }

        try {
            $scripted = $migrate && RootManifest::hasScript("{$directory}/composer.json", self::POST_MIGRATE);
        } catch (UnexpectedValueException $e) {
            $output->writeln(
                sprintf('<error>%s</error>', $e->getMessage()),
            );

            return Command::FAILURE;
        }

        // a layer may add this script to print what is told only once, so its output is always shown.
        if ($scripted) {
            $exitCode = $steps->run(
                new Step(
                    'Post-migration script run',
                    [
                        [
                            'Running the post-migration script',
                            [
                                ...$executables->composer,
                                'run-script',
                                '--no-interaction',
                                self::POST_MIGRATE,
                            ],
                        ],
                    ],
                    shown: true,
                ),
            );

            if ($exitCode !== 0) {
                return $exitCode;
            }
        }

        // a person at a terminal gets the application running; a script must get its prompt back.
        $start = $input->isInteractive() && $migrate && $input->getOption('no-serve') !== true;
        $open = $input->getOption('no-open') !== true;

        $in = rtrim($directory, '/') . '/';

        // a layer that runs the application in containers ships their description, and Docker Compose starts them.
        if (DockerCompose::file($directory) !== null) {
            if ($start) {
                return $this->startContainers($output, $steps, $directory, $open, $timeout, $started, $in);
            }

            $steps->close($started, ['Start' => 'docker compose up --detach', 'In' => $in]);

            return Command::SUCCESS;
        }

        $serve = sprintf('%s yii serve', is_string($php) ? $php : 'php');

        if (!is_string($php) && $this->launcher?->bundlesPhp() === true) {
            $constraint = Catalogue::phpConstraint($directory);

            // the installer does not serve it: a PHP of the machine does.
            $steps->close(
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
            $steps->close($started, ['Start' => $serve, 'In' => $in]);

            return Command::SUCCESS;
        }

        // the address is a link, which a terminal that supports them opens in the browser on a click.
        $steps->close(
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
                ...$executables->php,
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
     * Starts the containers the Compose file of the project describes, as a step, closes the output with the address
     * they answer at, and opens it in the browser.
     *
     * A failure is reported with the way to start them by hand; the project stays installed, and nothing Docker created
     * is removed.
     *
     * @param OutputInterface $output Command output.
     * @param StepRunner $steps Runs the start as a step and closes the output.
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
        StepRunner $steps,
        string $directory,
        bool $open,
        string $timeout,
        float $started,
        string $in,
    ): int {
        $result = $steps->attempt(
            new Step(
                'Started with Docker Compose',
                [
                    [
                        'Starting the application with Docker Compose',
                        [
                            ...DockerCompose::START,
                            '--wait-timeout',
                            $timeout,
                        ],
                    ],
                ],
            ),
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

            $steps->close($started, ['Start' => 'docker compose up --detach', 'In' => $in]);

            return self::START_FAILED;
        }

        // Docker tells which port it published; the project and its layer do not say.
        $address = DockerCompose::address(
            $this->runner->capture(DockerCompose::LIST, $directory, static function (): void {})['output'],
        );

        if ($address === null) {
            $steps->close(
                $started,
                ['Ports' => 'docker compose ps', 'Stop' => 'docker compose down', 'In' => $in],
            );

            return Command::SUCCESS;
        }

        $steps->close(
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
     * Returns the layers a group gets when no question is asked: the ones the command line names and, unless it
     * declines them, the recommended ones, which a named layer replaces in a group that takes one.
     *
     * @param array<string, Layer> $members Layers of one group, keyed by name.
     * @param array<string, Layer> $offered Those whose required groups have a layer.
     * @param list<string> $names Names the command line gives for the package.
     *
     * @return array<string, Layer> Layers of the group to add, in the order the manifest declares them.
     */
    private static function unasked(array $members, array $offered, array $names): array
    {
        $declined = in_array(self::NONE, $names, true);
        // `none` always declines, so a layer with that name cannot be named.
        $named = array_flip(array_diff($names, [self::NONE]));
        $replaced = array_intersect_key($members, $named) !== [];

        return array_filter(
            $members,
            static fn(Layer $layer): bool => isset($named[$layer->name])
                || (!$declined && $layer->recommended && isset($offered[$layer->name])
                    && ($layer->multiple || !$replaced)),
        );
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
