<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Process;

use PHPUnit\Framework\Attributes\{CoversClass, DataProviderExternal};
use PHPUnit\Framework\TestCase;
use yii2\framework\installer\Process\{Executables, Launcher};
use yii2\framework\installer\tests\Provider\ExecutablesProvider;

/**
 * Unit tests for {@see Executables} choosing between the options, the bundled executables and the ones of the machine.
 *
 * {@see ExecutablesProvider} for test case data providers.
 */
#[CoversClass(Executables::class)]
final class ExecutablesTest extends TestCase
{
    public function testIgnoredRequirementsBecomeOneOptionEach(): void
    {
        self::assertSame(
            [
                '--ignore-platform-req=php',
                '--ignore-platform-req=ext-intl',
            ],
            Executables::ignoring(['php', 'ext-intl']),
            'Every requirement should reach Composer as it was given.',
        );
    }

    /**
     * @param Launcher|null $launcher Launcher of the bundled executables.
     * @param mixed $composer Value of the `--composer` option.
     * @param mixed $php Value of the `--php` option.
     * @param array{list<string>, list<string>} $expected Commands that run Composer and PHP.
     */
    #[DataProviderExternal(ExecutablesProvider::class, 'sources')]
    public function testOptionsComeBeforeTheBundledExecutablesAndThoseBeforeTheMachine(
        Launcher|null $launcher,
        mixed $composer,
        mixed $php,
        array $expected,
    ): void {
        $executables = new Executables($launcher, $composer, $php);

        self::assertSame(
            $expected,
            [
                $executables->composer,
                $executables->php,
            ],
            'Each executable should come from the first source that names it.',
        );
    }

    /**
     * @param list<string> $command Executable followed by its arguments.
     * @param string $family Operating system family.
     * @param string $expected Expected text.
     */
    #[DataProviderExternal(ExecutablesProvider::class, 'typed')]
    public function testTypedCommandQuotesOnlyWhatAPosixShellWouldChange(
        array $command,
        string $family,
        string $expected,
    ): void {
        self::assertSame(
            $expected,
            Executables::typed($command, $family),
            'Text to paste.',
        );
    }
}
