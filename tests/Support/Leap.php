<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Support;

use function count;
use function json_encode;

/**
 * Builds what the tools of an upgrade print, in the shape of `yii2-extensions/leap`, Rector and PHPStan.
 */
final class Leap
{
    /**
     * @return array<string, mixed>
     */
    public static function alias(string $alias, string $path): array
    {
        return self::result('alias-npm', $alias, 'warning', ['alias' => $alias, 'path' => $path]);
    }

    /**
     * Returns the changes a check of the basic template asks for: packages, an autoload rule and an NPM package.
     *
     * @return list<array<string, mixed>>
     */
    public static function changes(): array
    {
        return [
            self::companion('yiisoft/yii2', '22.0.x-dev', 'info'),
            self::companion('yiisoft/yii2-bootstrap5', '22.x-dev'),
            self::companion('yiisoft/yii2-gii', '22.x-dev', development: true),
            self::companion('yiisoft/yii2-jquery', '^1.0@dev', 'info', optional: true),
            self::rule('app\\', ''),
            self::npm('jquery', '~3.6.4'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function companion(
        string $package,
        string $constraint,
        string $status = 'fail',
        bool $development = false,
        bool $optional = false,
    ): array {
        return self::result(
            'composer-companion',
            $package,
            $status,
            [
                'package' => $package,
                'constraint' => $constraint,
                'development' => $development,
                'optional' => $optional,
            ],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function npm(string $package, string $constraint): array
    {
        return self::result('npm-packages', $package, 'warning', ['package' => $package, 'constraint' => $constraint]);
    }

    /**
     * Returns the output of `phpstan analyse --error-format=json`.
     *
     * @param array<string, list<array{string, int|null}>> $findings Message and line of the findings, keyed by file.
     * @param list<string> $errors Errors of the analysis itself.
     */
    public static function phpstan(array $findings = [], array $errors = []): string
    {
        $files = [];

        foreach ($findings as $file => $messages) {
            foreach ($messages as [$message, $line]) {
                $files[$file]['messages'][] = ['message' => $message, 'line' => $line];
            }
        }

        return json_encode(['totals' => [], 'files' => $files, 'errors' => $errors], JSON_THROW_ON_ERROR);
    }

    /**
     * Returns the output of `rector process --output-format=json`.
     */
    public static function rector(string ...$files): string
    {
        $diffs = [];

        foreach ($files as $file) {
            $diffs[] = ['file' => $file, 'diff' => "--- {$file}\n+<info>\n"];
        }

        return json_encode(
            [
                'totals' => ['changed_files' => 0, 'errors' => 0],
                ...($files === [] ? [] : ['file_diffs' => $diffs, 'changed_files' => $files]),
            ],
            JSON_THROW_ON_ERROR,
        );
    }

    /**
     * Returns the output of `rector process --output-format=json` for sources with files that Rector cannot process.
     *
     * @param array<string, int|string> ...$errors
     */
    public static function rectorErrors(array ...$errors): string
    {
        return json_encode(
            ['totals' => ['changed_files' => 1, 'errors' => count($errors)], 'changed_files' => ['a.php'], 'errors' => $errors],
            JSON_THROW_ON_ERROR,
        );
    }

    /**
     * Returns the output of `leap check --format=json`.
     *
     * @param array<string, mixed> ...$results
     */
    public static function report(array ...$results): string
    {
        return json_encode(
            [
                'target' => '22.0',
                'yii' => '2.0.56',
                'application' => true,
                'results' => $results,
            ],
            JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR,
        );
    }

    /**
     * @param array<string, bool|string> $fix
     *
     * @return array<string, mixed>
     */
    public static function result(
        string $check,
        string $subject,
        string $status,
        array $fix = [],
        bool $blocking = false,
    ): array {
        return [
            'check' => $check,
            'subject' => $subject,
            'status' => $status,
            'blocking' => $blocking,
            'observed' => 'seen',
            'required' => 'wanted',
            'action' => "act on {$subject}.",
            ...($fix === [] ? [] : ['fix' => $fix]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function rule(string $namespace, string $path): array
    {
        return self::result('composer-autoload', $namespace, 'fail', ['namespace' => $namespace, 'path' => $path]);
    }

    /**
     * Returns the output of `leap check --format=json` for an application without a console configuration.
     *
     * @param array<string, mixed> ...$results
     */
    public static function unconfigured(array ...$results): string
    {
        return json_encode(['application' => false, 'results' => $results], JSON_THROW_ON_ERROR);
    }
}
