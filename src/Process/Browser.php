<?php

declare(strict_types=1);

namespace yii2\framework\installer\Process;

/**
 * Builds the command that opens an address in the default browser of the person at the terminal.
 */
final class Browser
{
    /**
     * Returns the command that opens an address, or `null` where there is no browser to open.
     *
     * On Linux and macOS the command returns at once and opens the address a second later, so a server started
     * right after it is already listening.
     *
     * @param string $url Address to open.
     * @param string $family Operating system family, as `PHP_OS_FAMILY` gives it.
     * @param array<array-key, mixed> $environment Environment variables of the installer.
     *
     * @return list<string>|null Command to run, or `null` in a remote session (SSH) and on a Linux machine without a
     * graphical session.
     */
    public static function command(string $url, string $family, array $environment): array|null
    {
        if (isset($environment['SSH_CONNECTION']) || isset($environment['SSH_TTY'])) {
            return null;
        }

        return match ($family) {
            'Windows' => ['cmd', '/c', 'start', '""', $url],
            'Darwin' => self::delayed('open', $url),
            default => isset($environment['DISPLAY']) || isset($environment['WAYLAND_DISPLAY'])
                ? self::delayed('xdg-open', $url)
                : null,
        };
    }

    /**
     * Returns a shell command that starts an opener in the background after a second and returns at once.
     *
     * @param string $opener Executable that opens an address.
     * @param string $url Address to open.
     *
     * @return list<string> Command to run.
     */
    private static function delayed(string $opener, string $url): array
    {
        return [
            'sh',
            '-c',
            '(sleep 1; "$0" "$1") > /dev/null 2>&1 &',
            $opener,
            $url,
        ];
    }
}
