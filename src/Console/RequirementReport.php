<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console;

use Symfony\Component\Console\Output\OutputInterface;
use yii2\framework\installer\Requirement\Requirement;

use function implode;
use function sprintf;
use function substr;

/**
 * Writes the results of a requirements check and tells whether the installation can go on.
 */
final class RequirementReport
{
    /**
     * Writes the requirements and tells whether the installation can go on.
     *
     * The full list is grouped under headings, with the extensions that are present on one line and a count at the
     * end; the short one names only what is missing or needs a look.
     *
     * @param OutputInterface $output Command output.
     * @param list<Requirement> $requirements Results of the check.
     * @param bool $all Whether to write the full list instead of the short one.
     *
     * @return bool `true` when every required item is met; a warning does not change the result.
     */
    public static function write(OutputInterface $output, array $requirements, bool $all): bool
    {
        $group = null;
        $present = [];
        $counts = [
            'met' => 0,
            'review' => 0,
            'missing' => 0,
        ];

        foreach ($requirements as $index => $requirement) {
            if ($all && $requirement->group !== $group) {
                $group = $requirement->group;

                $output->writeln(
                    [
                        '',
                        "  <options=bold>{$group}</>",
                    ],
                );
            }

            if ($requirement->met) {
                $counts['met']++;

                // the extensions that are present share one line, written when the last of them is reached.
                if ($requirement->group === Requirement::EXTENSIONS) {
                    $present[] = '<info>✔</info> ' . substr($requirement->name, 4);
                } elseif ($all) {
                    $output->writeln(
                        "    <info>✔</info> {$requirement->name}",
                    );
                }
            } else {
                $counts[$requirement->required ? 'missing' : 'review']++;

                $output->writeln(
                    sprintf(
                        '%s%s %s: %s',
                        $all ? '    ' : '  ',
                        $requirement->required ? '<fg=red>✘</>' : '<comment>!</comment>',
                        $requirement->name,
                        $requirement->hint,
                    ),
                );
            }

            if ($all && $present !== [] && ($requirements[$index + 1] ?? null)?->group !== Requirement::EXTENSIONS) {
                $output->writeln(
                    '    ' . implode(
                        '  ',
                        $present
                    ),
                );

                $present = [];
            }
        }

        if ($all) {
            $output->writeln(
                [
                    '',
                    sprintf(
                        '  %d met · %d to review · %d missing',
                        $counts['met'],
                        $counts['review'],
                        $counts['missing'],
                    ),
                ],
            );
        }

        return $counts['missing'] === 0;
    }
}
