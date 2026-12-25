<?php

declare(strict_types=1);

namespace yii2\framework\installer\Upgrade;

use yii2\framework\installer\Project\JsonFile;

use function array_column;
use function array_filter;
use function array_map;
use function array_merge;
use function array_values;
use function in_array;
use function is_array;
use function is_string;

/**
 * Reads the report of `vendor/bin/leap check --format=json`: what the application needs for the target Yii version, and
 * the values of the changes that a tool can apply.
 *
 * Packages, constraints, autoload rules and what blocks the upgrade come from the report alone; the keys of a `fix` tell
 * what it changes.
 *
 * @phpstan-type LeapResult array{check: string, subject: string, status: string, blocking: bool, action: string, fix: array<mixed>}
 */
final readonly class LeapReport
{
    /**
     * Fix that sets a path alias in the configuration.
     */
    private const string ALIAS = 'alias';

    /**
     * Fix that adds an autoload rule.
     */
    private const string AUTOLOAD = 'autoload';

    /**
     * Fix that raises a Composer package.
     */
    private const string COMPOSER = 'composer';

    /**
     * Fix that installs an NPM package.
     */
    private const string NPM = 'npm';

    /**
     * @param list<LeapResult> $results Results in the order leap reports them.
     * @param bool $application Whether the checks that need the console configuration of the application ran.
     */
    private function __construct(private array $results, public bool $application) {}

    /**
     * Returns the warnings that neither {@see aliases()} nor {@see npm()} give, so they have to be listed.
     *
     * @return list<string> One line per warning.
     */
    public function advice(): array
    {
        return $this->lines(
            static fn(array $result): bool => $result['status'] === 'warning'
                && !in_array(self::kind($result['fix']), [self::ALIAS, self::NPM], true),
        );
    }

    /**
     * Returns the packages that only some applications need, as `<package>:<constraint>`.
     *
     * @return list<string>
     */
    public function advised(): array
    {
        return array_values(
            array_map(
                self::package(...),
                array_filter(
                    $this->fixes(self::COMPOSER),
                    static fn(array $fix): bool => ($fix['optional'] ?? false) === true,
                ),
            ),
        );
    }

    /**
     * Returns the path aliases to set in the configuration.
     *
     * @return array<string, string> Paths, relative to the root of the application, keyed by alias.
     */
    public function aliases(): array
    {
        return $this->paths(self::ALIAS, 'alias');
    }

    /**
     * Returns the findings that must stop the upgrade before it changes the application.
     *
     * @return list<string> One line per finding.
     */
    public function blocking(): array
    {
        return $this->lines(static fn(array $result): bool => $result['blocking']);
    }

    /**
     * Returns every failure.
     *
     * @return list<string> One line per failure.
     */
    public function failures(): array
    {
        return $this->lines(static fn(array $result): bool => $result['status'] === 'fail');
    }

    /**
     * Returns the failures and warnings that the upgrade fixes: the changes of packages and autoload rules, and every
     * other finding about a package that one of those changes raises.
     *
     * @return list<string> One line per finding.
     */
    public function fixed(): array
    {
        return $this->findings($this->changed(), true);
    }

    /**
     * Returns the failures and warnings that stay for a person, without those of {@see blocking()}.
     *
     * @param bool $raise Whether the upgrade applies the changes of packages and autoload rules.
     *
     * @return list<string> One line per finding, failures first.
     */
    public function left(bool $raise): array
    {
        return $this->findings($raise ? $this->changed() : [], false);
    }

    /**
     * Returns the NPM packages that are missing, as `<package>@<constraint>`.
     *
     * @return list<string>
     */
    public function npm(): array
    {
        return array_map(
            static fn(array $fix): string => self::text($fix, 'package') . '@' . self::text($fix, 'constraint'),
            $this->fixes(self::NPM),
        );
    }

    /**
     * Returns the packages to raise in one section of `composer.json`, as `<package>:<constraint>`.
     *
     * @param bool $development Whether to return the packages of `require-dev` instead of those of `require`.
     *
     * @return list<string>
     */
    public function packages(bool $development): array
    {
        return array_values(
            array_map(
                self::package(...),
                array_filter(
                    $this->fixes(self::COMPOSER),
                    static fn(array $fix): bool => ($fix['optional'] ?? false) !== true
                        && ($fix['development'] ?? null) === $development,
                ),
            ),
        );
    }

    /**
     * Reads the report from what the command printed on its standard output.
     *
     * @param string $printed Standard output of the command.
     *
     * @return self|null Report, or `null` when the output holds none.
     */
    public static function parse(string $printed): self|null
    {
        $document = JsonFile::document($printed);
        $entries = $document['results'] ?? null;

        if (!is_array($entries)) {
            return null;
        }

        $results = [];

        foreach ($entries as $entry) {
            if (is_array($entry)) {
                $fix = $entry['fix'] ?? null;

                $results[] = [
                    'check' => self::text($entry, 'check'),
                    'subject' => self::text($entry, 'subject'),
                    'status' => self::text($entry, 'status'),
                    'blocking' => ($entry['blocking'] ?? null) === true,
                    'action' => self::text($entry, 'action'),
                    'fix' => is_array($fix) ? $fix : [],
                ];
            }
        }

        return new self($results, ($document['application'] ?? null) !== false);
    }

    /**
     * Returns the missing PSR-4 autoload rules.
     *
     * @return array<string, string> Paths keyed by namespace.
     */
    public function rules(): array
    {
        return $this->paths(self::AUTOLOAD, 'namespace');
    }

    /**
     * Returns the subjects that the upgrade changes: the packages it raises and the namespaces it adds a rule for.
     *
     * @return list<string>
     */
    private function changed(): array
    {
        $subjects = [];

        foreach ($this->results as $result) {
            if (
                in_array(self::kind($result['fix']), [self::AUTOLOAD, self::COMPOSER], true)
                && ($result['fix']['optional'] ?? false) !== true
            ) {
                $subjects[] = $result['subject'];
            }
        }

        return $subjects;
    }

    /**
     * Returns the failures, then the warnings, that do not block the upgrade.
     *
     * @param list<string> $subjects Subjects that the upgrade changes.
     * @param bool $changed Whether to return the findings about those subjects instead of the other ones.
     *
     * @return list<string> One line per finding.
     */
    private function findings(array $subjects, bool $changed): array
    {
        $findings = [];

        foreach (['fail', 'warning'] as $status) {
            $findings[] = $this->lines(
                static fn(array $result): bool => $result['status'] === $status
                    && !$result['blocking']
                    && in_array($result['subject'], $subjects, true) === $changed,
            );
        }

        return array_merge(...$findings);
    }

    /**
     * Returns the values of the changes of one kind.
     *
     * @return list<array<mixed>>
     */
    private function fixes(string $kind): array
    {
        return array_values(
            array_filter(
                array_column($this->results, 'fix'),
                static fn(array $fix): bool => self::kind($fix) === $kind,
            ),
        );
    }

    /**
     * Tells what a fix changes by its keys.
     *
     * @param array<mixed> $fix Values of the change; empty when leap gives none.
     *
     * @return string|null One of the constants of the class, or `null` for a change the installer does not know.
     */
    private static function kind(array $fix): string|null
    {
        return match (true) {
            isset($fix['alias']) => self::ALIAS,
            isset($fix['namespace']) => self::AUTOLOAD,
            // only a Composer package belongs to one of two sections.
            isset($fix['development']) => self::COMPOSER,
            isset($fix['package']) => self::NPM,
            default => null,
        };
    }

    /**
     * Returns the results a filter keeps, one line each: the check, its subject and what to do.
     *
     * @param callable(LeapResult): bool $filter
     *
     * @return list<string>
     */
    private function lines(callable $filter): array
    {
        return array_values(
            array_map(
                static fn(array $result): string => "{$result['check']} {$result['subject']}: {$result['action']}",
                array_filter($this->results, $filter),
            ),
        );
    }

    /**
     * @param array<mixed> $fix Values of a change to `composer.json`.
     */
    private static function package(array $fix): string
    {
        return self::text($fix, 'package') . ':' . self::text($fix, 'constraint');
    }

    /**
     * Returns the paths of the changes of one kind.
     *
     * @param string $key Name of the value that identifies each change.
     *
     * @return array<string, string> Paths keyed by that value.
     */
    private function paths(string $kind, string $key): array
    {
        $paths = [];

        foreach ($this->fixes($kind) as $fix) {
            $paths[self::text($fix, $key)] = self::text($fix, 'path');
        }

        return $paths;
    }

    /**
     * Returns a value of the report that must be a string; empty when it is not.
     *
     * @param array<mixed> $values
     */
    private static function text(array $values, string $key): string
    {
        $value = $values[$key] ?? null;

        return is_string($value) ? $value : '';
    }
}
