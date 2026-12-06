<?php

declare(strict_types=1);

/**
 * Builds the installer as one executable PHAR.
 *
 * Usage: php -d phar.readonly=0 build/package-phar.php <output.phar>
 *
 * The sources are staged in a temporary directory with the production dependencies only, so no development package
 * reaches the archive. `YII_INSTALLER_VERSION` (a tag or a commit) replaces the version the tool prints.
 */

$root = dirname(__DIR__);
$output = $argv[1] ?? "{$root}/dist/yii-installer.phar";
$stage = sys_get_temp_dir() . '/yii-installer-phar-' . bin2hex(random_bytes(6));

$fail = static function (string $message): never {
    fwrite(STDERR, "{$message}\n");

    exit(1);
};

if (ini_get('phar.readonly') === '1') {
    $fail('Run this script with "-d phar.readonly=0".');
}

/**
 * Copies a file or a directory tree into the staging directory.
 */
$copy = static function (string $from, string $to) use (&$copy): void {
    if (is_file($from)) {
        @mkdir(dirname($to), 0o775, true);
        copy($from, $to);

        return;
    }

    foreach (array_diff((array) scandir($from), ['.', '..']) as $entry) {
        $copy("{$from}/{$entry}", "{$to}/{$entry}");
    }
};

foreach (['bin', 'src', 'composer.json'] as $path) {
    $copy("{$root}/{$path}", "{$stage}/{$path}");
}

$version = getenv('YII_INSTALLER_VERSION');

if (is_string($version) && $version !== '') {
    if (preg_match('~^[0-9A-Za-z][0-9A-Za-z._-]*$~', $version) !== 1) {
        $fail('YII_INSTALLER_VERSION must be a tag or a commit.');
    }

    $file = "{$stage}/src/Console/Application.php";
    $source = (string) file_get_contents($file);
    $stamped = str_replace("VERSION = 'dev';", "VERSION = '{$version}';", $source);

    if ($stamped === $source) {
        $fail('The version constant was not found in src/Console/Application.php.');
    }

    file_put_contents($file, $stamped);
}

$composer = getenv('COMPOSER_BINARY') ?: 'composer';
$install = proc_open(
    [$composer, 'install', '--no-dev', '--no-interaction', '--no-progress', '--classmap-authoritative'],
    [STDIN, STDERR, STDERR],
    $pipes,
    $stage,
);

if (!is_resource($install) || proc_close($install) !== 0) {
    $fail('Could not install the production dependencies.');
}

@mkdir(dirname($output), 0o775, true);

if (is_file($output)) {
    unlink($output);
}

$name = basename($output);
$phar = new Phar($output, 0, $name);

$phar->startBuffering();

/** @var SplFileInfo $file */
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($stage, FilesystemIterator::SKIP_DOTS)) as $file) {
    $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($stage) + 1));

    // tests, documentation and tooling of the dependencies are of no use inside the tool.
    if (preg_match('~(^|/)(tests?|docs?|\.github)/|\.(md|dist|neon|xml|lock)$|^composer\.json$~i', $relative) === 1) {
        continue;
    }

    $content = (string) file_get_contents($file->getPathname());

    // the entry script keeps no shebang inside the archive; the stub carries it.
    if ($relative === 'bin/yii-installer') {
        $content = (string) preg_replace('~^#!.*\n~', '', $content);
    }

    $phar->addFromString($relative, $content);
}

$phar->setStub("#!/usr/bin/env php\n<?php\n\nPhar::mapPhar('{$name}');\nrequire 'phar://{$name}/bin/yii-installer';\n__HALT_COMPILER();\n");
$phar->compressFiles(Phar::GZ);
$phar->stopBuffering();

unset($phar);

chmod($output, 0o755);

foreach (['bin/yii-installer', 'src/Console/Application.php', 'vendor/autoload.php'] as $required) {
    if (!file_exists("phar://{$output}/{$required}")) {
        $fail("The archive lacks \"{$required}\".");
    }
}

/**
 * Removes the staging directory.
 */
$remove = static function (string $path) use (&$remove): void {
    foreach (array_diff((array) scandir($path), ['.', '..']) as $entry) {
        is_dir("{$path}/{$entry}") && !is_link("{$path}/{$entry}") ? $remove("{$path}/{$entry}") : unlink("{$path}/{$entry}");
    }

    rmdir($path);
};

$remove($stage);

echo sprintf("Built %s (%d bytes).\n", $output, filesize($output));
