<?php

declare(strict_types=1);

namespace yii2\framework\installer\Console;

use Symfony\Component\Console\Output\OutputInterface;
use yii2\framework\installer\Requirement\Requirement;

use function sprintf;

/**
 * Writes the results of a requirements check and tells whether the installation can go on.
 */
final class RequirementReport
{
    /**
     * Writes the requirements and tells whether the installation can go on.
     *
     * The full list is grouped under headings, with a count at the end; the short one names only what is missing.
     *
     * @param OutputInterface $output Command output.
     * @param list<Requirement> $requirements Results of the check.
     * @param bool $all Whether to write the full list instead of the short one.
     *
     * @return bool `true` when every requirement is met.
     */
    public static function write(OutputInterface $output, array $requirements, bool $all): bool
    {
        $group = null;
        $met = 0;
        $missing = 0;

        foreach ($requirements as $requirement) {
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
                $met++;

                if ($all) {
                    $output->writeln(
                        "    <info>✔</info> {$requirement->name}",
                    );
                }
            } else {
                $missing++;

                $output->writeln(
                    sprintf(
                        '%s<fg=red>✘</> %s: %s',
                        $all ? '    ' : '  ',
                        $requirement->name,
                        $requirement->hint,
                    ),
                );
            }
        }

        if ($all) {
            $output->writeln(
                [
                    '',
                    sprintf(
                        '  %d met · %d missing',
                        $met,
                        $missing,
                    ),
                ],
            );
        }

        return $missing === 0;
    }
}
