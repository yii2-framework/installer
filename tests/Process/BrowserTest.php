<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Process;

use PHPUnit\Framework\Attributes\{CoversClass, DataProviderExternal};
use PHPUnit\Framework\TestCase;
use yii2\framework\installer\Process\Browser;
use yii2\framework\installer\tests\Provider\BrowserProvider;

/**
 * Unit tests for {@see Browser} building the command that opens an address in the default browser.
 *
 * {@see BrowserProvider} for test case data providers.
 */
#[CoversClass(Browser::class)]
final class BrowserTest extends TestCase
{
    /**
     * @param array<string, string> $environment Environment variables of the session.
     * @param list<string>|null $command Expected command, or `null` when no browser is opened.
     */
    #[DataProviderExternal(BrowserProvider::class, 'sessions')]
    public function testCommandDependsOnTheSystemAndOnWhetherABrowserIsAtHand(
        string $family,
        array $environment,
        array|null $command,
    ): void {
        self::assertSame(
            $command,
            Browser::command('http://localhost:8080', $family, $environment),
            'The opener should fit the system, and a remote or headless session should get none.',
        );
    }
}
