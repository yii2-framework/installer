<?php

declare(strict_types=1);

namespace yii2\framework\installer\Upgrade;

use yii2\framework\installer\Project\JsonFile;

use function array_column;
use function array_filter;
use function array_values;
use function is_array;
use function is_int;
use function is_string;
use function str_starts_with;
use function strlen;
use function substr;

/**
 * Reads the JSON output of the tools that work on the sources: the files Rector changes and the findings of PHPStan.
 */
final class ToolReport
{
    /**
     * Returns the findings of PHPStan.
     *
     * @param string $printed Standard output of `phpstan analyse --error-format=json`.
     * @param string $directory Absolute path of the application, left out of the lines.
     *
     * @return list<string>|null One line per finding, or `null` when the output holds no report.
     */
    public static function phpstan(string $printed, string $directory): array|null
    {
        $report = JsonFile::document($printed);
        $files = $report['files'] ?? null;

        if (!is_array($files)) {
            return null;
        }

        $findings = [];
        $prefix = "{$directory}/";

        foreach ($files as $file => $entry) {
            $messages = is_array($entry) ? $entry['messages'] ?? null : null;
            $name = (string) $file;
            $name = str_starts_with($name, $prefix) ? substr($name, strlen($prefix)) : $name;

            foreach (is_array($messages) ? $messages : [] as $message) {
                $findings[] = self::finding($name, $message);
            }
        }

        // errors of the analysis itself name no file.
        return self::strings([...$findings, ...self::strings($report['errors'] ?? null)]);
    }

    /**
     * Returns the files Rector changes, or would change in a dry run.
     *
     * @param string $printed Standard output of `rector process --output-format=json`.
     *
     * @return array{files: list<string>, diffs: list<string>, errors: list<string>}|null Paths, diffs and one line per
     * file that could not be processed, or `null` when the output holds no report.
     */
    public static function rector(string $printed): array|null
    {
        $report = JsonFile::document($printed);

        if (!is_array($report['totals'] ?? null)) {
            return null;
        }

        $diffs = $report['file_diffs'] ?? null;
        $errors = [];

        foreach (is_array($report['errors'] ?? null) ? $report['errors'] : [] as $error) {
            $file = is_array($error) ? $error['file'] ?? null : null;
            $errors[] = self::finding(is_string($file) ? $file : '', $error);
        }

        return [
            'files' => self::strings($report['changed_files'] ?? null),
            'diffs' => self::strings(is_array($diffs) ? array_column($diffs, 'diff') : null),
            'errors' => self::strings($errors),
        ];
    }

    /**
     * Returns the line of one message: the file, its line and the text.
     *
     * @param string $file Path of the file, or an empty string for a message about no file.
     * @param mixed $entry Entry of a report: `message` and `line` are read.
     *
     * @return string|null Line, or `null` when the entry holds no message.
     */
    private static function finding(string $file, mixed $entry): string|null
    {
        if (!is_array($entry) || !is_string($entry['message'] ?? null)) {
            return null;
        }

        $line = is_int($entry['line'] ?? null) ? ":{$entry['line']}" : '';

        return $file === '' ? $entry['message'] : "{$file}{$line} {$entry['message']}";
    }

    /**
     * @return list<string> The strings of a list; empty when the value is no list.
     */
    private static function strings(mixed $values): array
    {
        return is_array($values) ? array_values(array_filter($values, is_string(...))) : [];
    }
}
