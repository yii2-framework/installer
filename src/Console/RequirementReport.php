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
     * Writes one line per requirement.
     *
     * @param OutputInterface $output Command output.
     * @param list<Requirement> $requirements Results of the check.
     * @param bool $all Whether to list the requirements that are met too.
     *
     * @return bool `true` when every required item is met; a warning does not change the result.
     */
    public static function write(OutputInterface $output, array $requirements, bool $all): bool
    {
        $passed = true;

        foreach ($requirements as $requirement) {
            if ($requirement->met) {
                if ($all) {
                    $output->writeln(
                        sprintf('  <info>ok</info>       %s', $requirement->name),
                    );
                }

                continue;
            }

            if ($requirement->required) {
                $passed = false;
            }

            $output->writeln(
                sprintf(
                    '  %s  %s: %s',
                    $requirement->required ? '<error>missing</error>' : '<comment>warning</comment>',
                    $requirement->name,
                    $requirement->hint,
                ),
            );
        }

        return $passed;
    }
}
