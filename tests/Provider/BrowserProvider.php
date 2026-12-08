<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Provider;

/**
 * Data provider for {@see \yii2\framework\installer\tests\Process\BrowserTest} test cases.
 */
final class BrowserProvider
{
    /**
     * @return iterable<string, array{string, array<string, string>, list<string>|null}>
     */
    public static function sessions(): iterable
    {
        $delayed = static fn(string $opener): array => [
            'sh',
            '-c',
            '(sleep 1; "$0" "$1") > /dev/null 2>&1 &',
            $opener,
            'http://localhost:8080',
        ];

        yield 'Linux with X11' => ['Linux', ['DISPLAY' => ':0'], $delayed('xdg-open')];
        yield 'Linux with Wayland' => ['Linux', ['WAYLAND_DISPLAY' => 'wayland-1'], $delayed('xdg-open')];
        yield 'Linux without a graphical session' => ['Linux', ['TERM' => 'xterm'], null];
        yield 'Linux over SSH' => ['Linux', ['DISPLAY' => ':0', 'SSH_CONNECTION' => '10.0.0.2 22'], null];
        yield 'Linux on an SSH terminal' => ['Linux', ['DISPLAY' => ':0', 'SSH_TTY' => '/dev/pts/3'], null];
        yield 'another Unix with a display' => ['BSD', ['DISPLAY' => ':0'], $delayed('xdg-open')];
        yield 'macOS' => ['Darwin', [], $delayed('open')];
        yield 'macOS over SSH' => ['Darwin', ['SSH_CONNECTION' => '10.0.0.2 22'], null];
        yield 'Windows' => ['Windows', [], ['cmd', '/c', 'start', '""', 'http://localhost:8080']];
    }
}
