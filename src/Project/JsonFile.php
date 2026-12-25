<?php

declare(strict_types=1);

namespace yii2\framework\installer\Project;

use JsonException;
use UnexpectedValueException;

use function array_slice;
use function explode;
use function file_get_contents;
use function implode;
use function is_array;
use function is_file;
use function json_decode;
use function sprintf;
use function str_starts_with;

/**
 * Reads the JSON files that installed packages ship, such as their `composer.json` and scaffold manifest, and the JSON
 * documents that their tools print.
 */
final class JsonFile
{
    /**
     * Returns the JSON object a file holds.
     *
     * @param string $file Path of the file.
     *
     * @throws UnexpectedValueException when the file is not a JSON object.
     *
     * @return array<mixed>|null Decoded object, or `null` when the file does not exist.
     */
    public static function decode(string $file): array|null
    {
        if (!is_file($file)) {
            return null;
        }

        try {
            $data = json_decode(
                (string) file_get_contents($file),
                true,
                flags: JSON_THROW_ON_ERROR,
            );
        } catch (JsonException $e) {
            throw new UnexpectedValueException(
                sprintf(
                    '"%s" is not valid JSON: %s.',
                    $file,
                    $e->getMessage(),
                ),
                previous: $e,
            );
        }

        return is_array($data)
            ? $data
            : throw new UnexpectedValueException(
                sprintf(
                    '"%s" is not a JSON object.',
                    $file,
                ),
            );
    }

    /**
     * Returns the JSON object that a command printed last, after lines of any other kind.
     *
     * @param string $printed What the command printed; the object starts at the beginning of a line.
     *
     * @return array<mixed>|null Decoded object, or `null` when there is none.
     */
    public static function document(string $printed): array|null
    {
        $lines = explode("\n", $printed);

        foreach ($lines as $index => $line) {
            if (str_starts_with($line, '{')) {
                $data = json_decode(implode("\n", array_slice($lines, $index)), true);

                if (is_array($data)) {
                    return $data;
                }
            }
        }

        return null;
    }
}
