<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console;

use Closure;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\{InputArgument, InputInterface, InputOption};
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use UnexpectedValueException;
use yii2\framework\installer\Console\Prompt\{LaravelPrompter, SymfonyPrompter};
use yii2\framework\installer\Process\{Executables, Launcher, ProcessRunner, SystemProcessRunner};
use yii2\framework\installer\Project\{JsonFile, RootManifest};
use yii2\framework\installer\Upgrade\{LeapReport, ToolReport};

use function array_filter;
use function array_keys;
use function array_map;
use function array_values;
use function count;
use function explode;
use function implode;
use function is_array;
use function is_int;
use function microtime;
use function realpath;
use function sprintf;
use function str_replace;
use function str_starts_with;
use function trim;
use function version_compare;

use const PHP_OS_FAMILY;

/**
 * Upgrades an application from Yii 2.0 to Yii 22 with `yii2-extensions/leap`: checks the environment, rewrites the
 * sources with Rector, raises the Composer packages, and reports what is left to do by hand.
 *
 * The command holds the order of the steps. The packages, their constraints, the autoload rules and the rewrites come
 * from leap, which is installed as a development dependency of the application.
 */
#[AsCommand(name: 'upgrade', description: 'Upgrades a Yii 2.0 application to Yii 22.')]
final class UpgradeCommand extends Command
{
    /**
     * Exit code when the upgrade was applied but something is left that needs a person.
     *
     * `78` is `EX_CONFIG` of `sysexits.h`: something is not configured yet. No step is known to return it: Composer exits
     * with `1` to `6` or `100`, leap with `1` or `64`, Rector and PHPStan with `1` or `2`, and a command that cannot be
     * started gives `127`.
     */
    public const int REVIEW_NEEDED = 78;

    /**
     * Package that knows how to upgrade an application.
     */
    private const string LEAP = 'yii2-extensions/leap';
    /**
     * PHP version that {@see LEAP} needs.
     */
    private const string PHP = '8.3.0';
    /**
     * PHPStan configuration that leap writes.
     */
    private const string PHPSTAN = 'phpstan-leap.neon';

    /**
     * @var Closure(): float Returns the current time in seconds.
     */
    private readonly Closure $clock;

    /**
     * Creates the command.
     *
     * @param ProcessRunner $runner Runs git, Composer, leap, Rector and PHPStan.
     * @param Launcher|null $launcher Starts the bundled Composer and the installer as a PHP interpreter; `null` to
     * run the `composer` and `php` executables of the machine.
     * @param bool $keyboard Whether the question is a boxed prompt driven with the keyboard, which needs a terminal on
     * Linux or macOS; `false` asks a plain question answered by typing a line.
     * @param string $php Version of the PHP that runs the tools.
     * @param (Closure(): float)|null $clock Returns the current time in seconds, which times the steps; `null` reads
     * the clock of the machine.
     * @param string $family Operating system family, which decides how the commands to type are quoted.
     */
    public function __construct(
        private readonly ProcessRunner $runner,
        private readonly Launcher|null $launcher = null,
        private readonly bool $keyboard = false,
        private readonly string $php = PHP_VERSION,
        Closure|null $clock = null,
        private readonly string $family = PHP_OS_FAMILY,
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
                InputArgument::OPTIONAL,
                'Directory of the application.',
                '.',
            )
            ->addOption(
                'target',
                null,
                InputOption::VALUE_REQUIRED,
                'Yii version to upgrade to.',
                '22.0',
            )
            ->addOption(
                'yes',
                null,
                InputOption::VALUE_NONE,
                'Apply the upgrade without asking; needed to apply it without a terminal.',
            )
            ->addOption(
                'allow-dirty',
                null,
                InputOption::VALUE_NONE,
                'Upgrade an application that has uncommitted changes.',
            )
            ->addOption(
                'overwrite-config',
                null,
                InputOption::VALUE_NONE,
                'Replace rector.php and phpstan-leap.neon when they exist.',
            )
            ->addOption(
                'no-rector',
                null,
                InputOption::VALUE_NONE,
                'Do not rewrite the sources.',
            )
            ->addOption(
                'no-composer',
                null,
                InputOption::VALUE_NONE,
                'Do not raise the Composer packages nor add autoload rules.',
            )
            ->addOption(
                'path-repository',
                null,
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'Directory of a local package, added as a Composer path repository; repeat it for several.',
            )
            ->addOption(
                'ignore-platform-req',
                null,
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'Platform requirement Composer ignores, for example "php" or "ext-sockets"; passed to Composer as it is.',
            );
    }

    /**
     * Upgrades the application, stopping at the first step that fails.
     *
     * @param InputInterface $input Command input.
     * @param OutputInterface $output Command output.
     *
     * @return int `0` when nothing is left to do, or when the command stopped before applying the upgrade because it was
     * not confirmed; {@see REVIEW_NEEDED} when the upgrade was applied and something is left; `1` when the application
     * cannot be upgraded or a tool printed no report; otherwise the exit code of the step that failed.
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        /** @var string $directory */
        $directory = $input->getArgument('directory');
        /** @var string $target */
        $target = $input->getOption('target');
        /** @var list<string> $ignored */
        $ignored = $input->getOption('ignore-platform-req');
        /** @var list<string> $paths */
        $paths = $input->getOption('path-repository');
        $rewrite = $input->getOption('no-rector') !== true;
        $raise = $input->getOption('no-composer') !== true;

        $problem = $this->problem($directory, $input->getOption('allow-dirty') === true);

        if ($problem !== null) {
            return self::stop($output, $problem);
        }

        $started = ($this->clock)();

        $executables = new Executables($this->launcher);

        $platform = Executables::ignoring($ignored);

        $quiet = $this->keyboard && !$output->isVerbose();

        $steps = new StepRunner($this->runner, $this->clock, $output, $quiet, $directory, $this->family);

        $exitCode = $steps->run(
            new Step(
                'Upgrade tools installed',
                [
                    ...array_map(
                        // the path is the name too, as Composer replaces a repository of the same name.
                        static fn(string $path): array => [
                            'Adding a local package',
                            [
                                ...$executables->composer,
                                'config',
                                '--no-interaction',
                                "repositories.{$path}",
                                'path',
                                $path,
                            ],
                        ],
                        array_map(RootManifest::absolute(...), $paths),
                    ),
                    [
                        'Installing the upgrade tools with Composer',
                        [
                            ...$executables->composer,
                            'require',
                            '--dev',
                            self::LEAP,
                            '--no-interaction',
                            ...$platform,
                        ],
                    ],
                ],
            ),
        );

        if ($exitCode !== 0) {
            return $exitCode;
        }

        // the application may configure where Composer installs the tools, so Composer tells it.
        $command = [
            ...$executables->composer,
            'config',
            '--no-interaction',
            'bin-dir',
        ];

        $result = $this->runner->capture($command, $directory, static function (): void {});

        $bin = trim($result['stdout']);

        if ($result['code'] !== 0 || $bin === '') {
            return self::unread($output, $steps, [...$result, 'command' => $command]);
        }

        $exitCode = $this->configureTools(
            $output,
            $steps,
            $executables,
            $bin,
            $target,
            $input->getOption('overwrite-config') === true,
            $quiet,
        );

        if ($exitCode !== 0) {
            return $exitCode;
        }

        $leap = [
            "{$bin}/leap",
            'check',
            $target,
        ];

        $check = new Step(
            'Environment checked',
            [
                [
                    "Checking the environment for Yii {$target}",
                    [
                        ...$executables->php,
                        ...$leap,
                        '--format=json',
                    ],
                ],
            ],
            read: true,
            accepts: [0, 1],
        );

        $result = $steps->attempt($check);

        $before = LeapReport::parse($result['stdout']);

        if ($before === null) {
            return self::unread($output, $steps, $result);
        }

        self::explain($output, $before, $raise, $this->typed($leap));

        if ($before->blocking() !== []) {
            return self::stop($output, 'The application cannot be upgraded yet; none of its sources was changed.');
        }

        $files = [];

        if ($rewrite) {
            $analysis = self::rector($output, $steps, $executables, $bin, true);

            if (is_int($analysis)) {
                return $analysis;
            }

            $files = $analysis['files'];

            self::list($output, $files === [] ? 'No file needs a rewrite' : 'Files to rewrite: ' . count($files), $files);

            if ($output->isVerbose()) {
                $output->write($analysis['diffs'], false, OutputInterface::OUTPUT_RAW);
            }
        }

        if (!$this->confirmed($input, $output, count($files), $raise)) {
            $output->writeln(
                [
                    '',
                    Paragraph::hang(
                        $output,
                        '',
                        'Nothing was applied. To apply the upgrade, commit the changes so far and run the same command '
                        . 'with "--yes".',
                    ),
                ],
            );

            return Command::SUCCESS;
        }

        if ($files !== []) {
            $rewritten = self::rector($output, $steps, $executables, $bin, false);

            if (is_int($rewritten)) {
                return $rewritten;
            }

            $files = $rewritten['files'];
        }

        $rows = ['Files' => count($files) . ' rewritten'];

        if ($raise) {
            $exitCode = $this->raise($output, $steps, $executables, $before, $directory, $platform);

            if ($exitCode !== 0) {
                return $exitCode;
            }

            $rows['Raised'] = implode(', ', [...$before->packages(false), ...$before->packages(true)]);
            $rows['Rules'] = implode(', ', array_keys($before->rules()));
        }

        $result = $steps->attempt($check);

        $after = LeapReport::parse($result['stdout']);

        $failure = $after === null ? self::unread($output, $steps, $result) : 0;
        $findings = $this->findings($output, $steps, $executables, $bin, $directory);

        // the findings of the tool that completed often tell why the other one failed.
        if (is_int($findings)) {
            $failure = $failure === 0 ? $findings : $failure;
            $findings = [];
        }

        $left = [
            ...($after?->failures() ?? []),
            ...$findings,
        ];
        $last = $after ?? $before;

        $npm = $last->npm();

        if ($failure === 0 || $left !== []) {
            self::list($output, $left === [] ? 'No finding is left' : 'Left to review: ' . count($left), $left);
        }

        $advice = $last->advice();

        if ($advice !== []) {
            self::list($output, 'Warnings', $advice);
        }

        $pending = [
            ...($left === [] ? [] : [self::counted($left, 'finding')]),
            ...($npm === [] ? [] : [self::counted($npm, 'NPM package')]),
        ];

        $rows['NPM'] = $npm === [] ? '' : 'npm install "' . implode('" "', $npm) . '"';
        $rows['Alias'] = self::aliases($last->aliases());
        $rows['Option'] = implode(', ', $last->advised());
        $rows['Check'] = $pending === [] ? '' : $this->typed($leap);
        $rows['Next'] = 'run the tests of the application and review "git diff"';
        $state = $pending === [] ? 'Upgraded' : sprintf('Review needed: %s left; upgraded', implode(' and ', $pending));

        if ($failure !== 0) {
            $rows['Check'] = $this->typed($leap) . '; ' . $this->typed($this->phpstan($bin));
            $rows['Next'] = 'fix what the tool that failed tells, run the commands above, then ' . $rows['Next'];
            $state = 'The upgrade was applied, but its last checks did not complete; ended';
        }

        $steps->close(
            $started,
            array_map(OutputFormatter::escape(...), array_filter($rows, static fn(string $row): bool => $row !== '')),
            $state,
            $failure !== 0 || $pending !== [],
        );

        return match (true) {
            $failure !== 0 => $failure,
            $pending !== [] => self::REVIEW_NEEDED,
            default => Command::SUCCESS,
        };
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
     * Returns what to do with the path aliases of the application.
     *
     * @param array<string, string> $aliases Paths, relative to the root of the application, keyed by alias.
     *
     * @return string One instruction, or an empty string without aliases.
     */
    private static function aliases(array $aliases): string
    {
        if ($aliases === []) {
            return '';
        }

        return sprintf(
            'point %s of the application, in every configuration file that defines the alias (web, console and tests in the '
            . 'basic template); the check reads only the console one',
            implode(
                ' and ',
                array_map(
                    static fn(string $alias, string $path): string => "{$alias} to {$path}",
                    array_keys($aliases),
                    $aliases,
                ),
            ),
        );
    }

    /**
     * Writes the configuration of Rector and PHPStan that the application does not have, and tells which file is kept.
     *
     * @param string $bin Directory of the tools, as Composer tells it.
     * @param bool $overwrite Whether to replace the files that exist.
     * @param bool $quiet Whether to show only the files that are kept, instead of everything leap prints.
     *
     * @return int `0` when both files exist; otherwise the exit code of leap.
     */
    private function configureTools(
        OutputInterface $output,
        StepRunner $steps,
        Executables $executables,
        string $bin,
        string $target,
        bool $overwrite,
        bool $quiet,
    ): int {
        $result = $steps->attempt(
            new Step(
                'Rector and PHPStan configured',
                [
                    [
                        'Writing the configuration of Rector and PHPStan',
                        [
                            ...$executables->php,
                            "{$bin}/leap",
                            'init',
                            $target,
                            ...($overwrite ? ['--overwrite'] : []),
                        ],
                    ],
                ],
                read: true,
            ),
        );

        if ($result['code'] !== 0) {
            return self::unread($output, $steps, $result);
        }

        foreach (explode("\n", $result['stdout']) as $line) {
            $line = trim($line);

            if ($line !== '' && (!$quiet || str_starts_with($line, 'Kept '))) {
                // leap names its own option, which the installer passes for "--overwrite-config".
                self::list($output, str_replace('--overwrite', '--overwrite-config', $line), []);
            }
        }

        return 0;
    }

    /**
     * Tells whether the upgrade may change the application.
     *
     * @param int $files Number of files Rector would rewrite.
     * @param bool $raise Whether the Composer packages are raised too.
     */
    private function confirmed(InputInterface $input, OutputInterface $output, int $files, bool $raise): bool
    {
        if ($input->getOption('yes') === true) {
            return true;
        }

        // without a terminal there is nobody to ask, so only a run that would change nothing goes on.
        if (!$input->isInteractive()) {
            return $files === 0 && !$raise;
        }

        if ($files === 0) {
            return true;
        }

        $prompter = $this->keyboard ? new LaravelPrompter() : new SymfonyPrompter(new SymfonyStyle($input, $output));

        return $prompter->confirm(
            $raise ? 'Rewrite the files and raise the Composer packages?' : 'Rewrite the files?',
            '"git diff" shows the changes afterwards, and git can undo them.',
        );
    }

    /**
     * Counts items in words, such as `2 findings`.
     *
     * @param non-empty-list<string> $items
     * @param string $noun Singular name of an item.
     */
    private static function counted(array $items, string $noun): string
    {
        return sprintf('%d %s%s', count($items), $noun, count($items) === 1 ? '' : 's');
    }

    /**
     * Prints the findings of the first check by what happens to them: those that block the upgrade, those that it fixes,
     * which are only counted unless the output is verbose, and those that stay for a person.
     *
     * @param bool $raise Whether the run raises the packages and adds the autoload rules.
     * @param string $check Command that runs the check.
     */
    private static function explain(OutputInterface $output, LeapReport $report, bool $raise, string $check): void
    {
        $blocking = $report->blocking();
        $fixed = $raise ? $report->fixed() : [];
        $left = $report->left($raise);

        if ($blocking !== []) {
            self::list($output, 'To fix before the upgrade: ' . count($blocking), $blocking);
        }

        if ($fixed !== []) {
            $verbose = $output->isVerbose();

            self::list(
                $output,
                'Fixed by the upgrade: ' . count($fixed) . ($verbose ? '' : ' ("-v" lists them)'),
                $verbose ? $fixed : [],
            );
        }

        if ($left !== []) {
            self::list($output, 'Left for you: ' . count($left), $left);
        }

        if ([...$blocking, ...$fixed, ...$left] === []) {
            self::list($output, 'No finding', []);
        }

        if (!$report->application) {
            self::list(
                $output,
                'The checks that need the console configuration of the application, such as the one of its database, did '
                . "not run, because it was not found. To run them: {$check} --config=<file>",
                [],
            );
        }
    }

    /**
     * Returns what PHPStan still finds in the sources with the rules of leap.
     *
     * @param string $bin Directory of the tools, as Composer tells it.
     *
     * @return int|list<string> One line per finding; when PHPStan printed no report, its exit code, or `1` when it did
     * not fail.
     */
    private function findings(
        OutputInterface $output,
        StepRunner $steps,
        Executables $executables,
        string $bin,
        string $directory,
    ): array|int {
        $result = $steps->attempt(
            new Step(
                'Sources checked with PHPStan',
                [
                    [
                        'Checking the sources with PHPStan',
                        [
                            ...$executables->php,
                            ...$this->phpstan($bin, '--error-format=json', '--no-progress'),
                        ],
                    ],
                ],
                read: true,
                accepts: [0, 1],
            ),
        );
        $findings = ToolReport::phpstan($result['stdout'], (string) realpath($directory));

        return $findings ?? self::unread($output, $steps, $result);
    }

    /**
     * Prints a title and, under it, one paragraph per item.
     *
     * @param list<string> $items
     */
    private static function list(OutputInterface $output, string $title, array $items): void
    {
        $output->writeln(
            [
                Paragraph::hang($output, '    ', OutputFormatter::escape($title)),
                ...array_map(
                    static fn(string $item): string => Paragraph::hang($output, '    - ', OutputFormatter::escape($item)),
                    $items,
                ),
            ],
        );
    }

    /**
     * Returns the command of PHPStan, without the PHP that runs it.
     *
     * @param string $bin Directory of the tools, as Composer tells it.
     * @param string ...$options Further options.
     *
     * @return list<string>
     */
    private function phpstan(string $bin, string ...$options): array
    {
        return [
            "{$bin}/phpstan",
            'analyse',
            '--configuration=' . self::PHPSTAN,
            '--memory-limit=1G',
            ...array_values($options),
            // PHPStan starts its workers with a PHP executable, which a static binary does not have.
            ...($this->launcher?->bundlesPhp() === true ? ['--debug'] : []),
        ];
    }

    /**
     * Returns why the application cannot be upgraded, which is checked before anything is written.
     *
     * @param string $directory Directory of the application.
     * @param bool $dirty Whether uncommitted changes are allowed.
     *
     * @return string|null What to do, or `null` when nothing prevents the upgrade.
     */
    private function problem(string $directory, bool $dirty): string|null
    {
        try {
            $require = JsonFile::decode("{$directory}/composer.json")['require'] ?? null;
        } catch (UnexpectedValueException $e) {
            return $e->getMessage();
        }

        if (!is_array($require) || !isset($require['yiisoft/yii2'])) {
            return sprintf(
                '"%s" has no composer.json that requires yiisoft/yii2; run the command in the root of a Yii application.',
                $directory,
            );
        }

        if (version_compare($this->php, self::PHP, '<')) {
            return sprintf(
                'The upgrade tools need PHP %s or higher and this is PHP %s; run the installer with a newer PHP.',
                self::PHP,
                $this->php,
            );
        }

        // a file that git ignores, or does not know yet, could not be restored.
        $tracked = $this->runner->capture(
            ['git', 'ls-files', '--error-unmatch', 'composer.json'],
            $directory,
            static function (): void {},
        );

        if ($tracked['code'] === SystemProcessRunner::NOT_STARTED) {
            return '"git" could not be run; install it, because it is the way to undo the upgrade.';
        }

        if ($tracked['code'] !== 0) {
            return sprintf(
                '"%s" is not under version control; commit the application to a git repository, which can undo the upgrade.',
                $directory,
            );
        }

        $changes = $this->runner->capture(
            ['git', 'status', '--porcelain', '--', '.'],
            $directory,
            static function (): void {},
        );

        return $dirty || ($changes['code'] === 0 && $changes['output'] === '')
            ? null
            : 'The application has uncommitted changes; commit them, or pass "--allow-dirty" to upgrade it anyway.';
    }

    /**
     * Raises the packages leap names, in one Composer update, and adds the autoload rules it names.
     *
     * @param list<string> $platform Composer options that ignore platform requirements.
     *
     * @return int `0` when the packages are installed, or leap names none; otherwise the exit code of the failed step.
     */
    private function raise(
        OutputInterface $output,
        StepRunner $steps,
        Executables $executables,
        LeapReport $report,
        string $directory,
        array $platform,
    ): int {
        $rules = $report->rules();

        if ($rules !== [] && !RootManifest::autoload("{$directory}/composer.json", $rules)) {
            return self::stop($output, sprintf('Could not write the autoload rules in "%s/composer.json".', $directory));
        }

        $commands = [];

        foreach ([[], ['--dev']] as $section) {
            $packages = $report->packages($section !== []);

            if ($packages !== []) {
                $commands[] = [
                    'Raising the constraints of the packages',
                    [
                        ...$executables->composer,
                        'require',
                        ...$section,
                        '--no-update',
                        '--no-interaction',
                        ...$packages,
                        ...$platform,
                    ],
                ];
            }
        }

        if ($commands === []) {
            // the update that would write the autoloader does not run.
            return $rules === []
                ? 0
                : $steps->run(
                    new Step(
                        'Autoloader written',
                        [
                            [
                                'Writing the autoloader with Composer',
                                [...$executables->composer, 'dump-autoload', '--no-interaction'],
                            ],
                        ],
                    ),
                );
        }

        $exitCode = $steps->run(
            new Step(
                'Packages raised',
                [
                    ...$commands,
                    [
                        'Updating the dependencies with Composer',
                        [
                            ...$executables->composer,
                            'update',
                            '--with-all-dependencies',
                            '--no-interaction',
                            ...$platform,
                        ],
                    ],
                ],
            ),
        );

        if ($exitCode !== 0) {
            $composer = $this->launcher?->bundlesPhp() === true ? $executables->composer : ['composer'];
            $update = Executables::typed(
                [
                    ...$composer,
                    'update',
                    '--with-all-dependencies',
                    ...$platform,
                ],
                $this->family,
            );

            $output->writeln(
                [
                    '<comment>The constraints of the application conflict as Composer tells above. Its composer.json keeps '
                    . 'the new constraints:</comment>',
                    "<comment>resolve the conflict there and run \"{$update}\".</comment>",
                ],
            );
        }

        return $exitCode;
    }

    /**
     * Runs Rector over the sources and returns its report, or reports the files it could not process.
     *
     * @param string $bin Directory of the tools, as Composer tells it.
     * @param bool $dry Whether Rector only tells what it would rewrite.
     *
     * @return array{files: list<string>, diffs: list<string>, errors: list<string>}|int Report of a run that succeeded;
     * otherwise the exit code of Rector, or `1` when it printed no report and did not fail.
     */
    private static function rector(
        OutputInterface $output,
        StepRunner $steps,
        Executables $executables,
        string $bin,
        bool $dry,
    ): array|int {
        $result = $steps->attempt(
            new Step(
                $dry ? 'Sources analyzed' : 'Sources rewritten',
                [
                    [
                        $dry ? 'Looking for code to rewrite' : 'Rewriting the sources',
                        [
                            ...$executables->php,
                            "{$bin}/rector",
                            'process',
                            ...($dry ? ['--dry-run'] : []),
                            '--output-format=json',
                            '--no-progress-bar',
                        ],
                    ],
                ],
                read: true,
                // a dry run that finds something to change ends with `2`.
                accepts: $dry ? [0, 2] : [0],
            ),
        );
        $report = ToolReport::rector($result['stdout']);

        if ($report !== null && $result['code'] === 0) {
            return $report;
        }

        $errors = $report['errors'] ?? [];

        if ($errors === []) {
            return self::unread($output, $steps, $result);
        }

        self::list($output, 'Rector could not process: ' . count($errors), $errors);
        $steps->report($result);

        // Rector writes each file as it goes, so a failed rewrite is not undone.
        foreach (
            [
                ...($dry ? [] : ['Other files may be rewritten already; review them with "git diff".']),
                'No package was raised. Fix each file, or skip it in rector.php, commit the changes and run the same '
                . 'command again.',
            ] as $advice
        ) {
            $output->writeln(Paragraph::hang($output, '', "<comment>{$advice}</comment>"));
        }

        return $result['code'];
    }

    /**
     * Prints why the command stops.
     */
    private static function stop(OutputInterface $output, string $message): int
    {
        $output->writeln(Paragraph::hang($output, '', sprintf('<error>%s</error>', OutputFormatter::escape($message))));

        return Command::FAILURE;
    }

    /**
     * Returns the command of a tool as a person types it: a machine without PHP runs it with the static binary.
     *
     * @param list<string> $tool Tool and its arguments.
     */
    private function typed(array $tool): string
    {
        return Executables::typed(
            $this->launcher?->bundlesPhp() === true ? [...$this->launcher->php(), ...$tool] : $tool,
            $this->family,
        );
    }

    /**
     * Reports a tool that failed, or that ended without the report the command reads.
     *
     * @param array{code: int, output: string, stdout: string, command: list<string>} $result Result of the step.
     *
     * @return int Exit code of the tool, or `1` when it did not fail.
     */
    private static function unread(OutputInterface $output, StepRunner $steps, array $result): int
    {
        $output->write($result['output'], $result['code'] === 0, OutputInterface::OUTPUT_RAW);

        if ($result['code'] !== 0) {
            $steps->report($result);

            return $result['code'];
        }

        return self::stop($output, 'The tool printed no report that the installer can read.');
    }
}
