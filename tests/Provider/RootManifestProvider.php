<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Provider;

use function getcwd;

/**
 * Data provider for {@see \yii2\framework\installer\tests\Project\RootManifestTest} test cases.
 *
 * Provides `composer.json` files whose `require` cannot be edited, and files with and without a Composer script
 * or autoload rules, and paths of local packages.
 */
final class RootManifestProvider
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function autoloads(): iterable
    {
        yield 'no autoload section' => [
            "{\n    \"name\": \"acme/app\"\n}\n",
            "{\n    \"name\": \"acme/app\",\n    \"autoload\": {\n        \"psr-4\": {\n"
            . "            \"app\\\\\": \"\"\n        }\n    }\n}\n",
        ];
        yield 'other rules' => [
            "{\n    \"autoload\": {\n        \"files\": [\"a.php\"],\n        \"psr-4\": {\n"
            . "            \"acme\\\\\": \"src\"\n        }\n    }\n}\n",
            "{\n    \"autoload\": {\n        \"files\": [\"a.php\"],\n        \"psr-4\": {\n"
            . "            \"acme\\\\\": \"src\",\n            \"app\\\\\": \"\"\n        }\n    }\n}\n",
        ];
        yield 'namespace with one path, before another rule' => [
            "{\n    \"autoload\": {\n        \"psr-4\": {\n            \"app\\\\\": \"src/\",\n"
            . "            \"acme\\\\\": \"lib\"\n        }\n    }\n}\n",
            "{\n    \"autoload\": {\n        \"psr-4\": {\n            \"app\\\\\": [\"src/\", \"\"],\n"
            . "            \"acme\\\\\": \"lib\"\n        }\n    }\n}\n",
        ];
        yield 'namespace with several paths' => [
            "{\n    \"autoload\": {\n        \"psr-4\": {\n            \"app\\\\\": [\"src/\", \"lib/\"]\n"
            . "        }\n    }\n}\n",
            "{\n    \"autoload\": {\n        \"psr-4\": {\n            \"app\\\\\": [\"src/\", \"lib/\", \"\"]\n"
            . "        }\n    }\n}\n",
        ];
        yield 'rule that a run before added' => [
            "{\n    \"autoload\": {\n        \"psr-4\": {\n            \"app\\\\\": \"\"\n        }\n    }\n}\n",
            "{\n    \"autoload\": {\n        \"psr-4\": {\n            \"app\\\\\": \"\"\n        }\n    }\n}\n",
        ];
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function paths(): iterable
    {
        yield 'relative' => ['../leap', getcwd() . '/../leap'];
        yield 'relative with a drive letter inside' => ['a/C:/leap', getcwd() . '/a/C:/leap'];
        yield 'absolute' => ['/srv/leap', '/srv/leap'];
        yield 'Windows drive' => ['C:\\leap', 'C:\\leap'];
        yield 'Windows share' => ['\\\\host\\leap', '\\\\host\\leap'];
    }

    /**
     * @return iterable<string, array{string|null, bool}>
     */
    public static function scripts(): iterable
    {
        yield 'list of commands' => ['{"scripts": {"post-migrate-cmd": ["@php yii seed"]}}', true];
        yield 'one command' => ['{"scripts": {"post-migrate-cmd": "@php yii seed"}}', true];
        yield 'list without commands' => ['{"scripts": {"post-migrate-cmd": []}}', false];
        yield 'another script' => ['{"scripts": {"post-install-cmd": ["@php yii seed"]}}', false];
        yield 'scripts that are not an object' => ['{"scripts": "post-migrate-cmd"}', false];
        yield 'no scripts' => ['{"require": {}}', false];
        yield 'file that does not exist' => [null, false];
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function uneditable(): iterable
    {
        yield 'file that does not exist' => [
            null,
        ];
        yield 'file that is not an object' => [
            "[]\n",
        ];
        yield 'object that is not valid JSON' => [
            "{\n    \"require\": {\n        \"acme/theme\": \"^1.0\",\n    }\n}\n",
        ];
        yield 'require that is not an object' => [
            "{\n    \"require\": \"acme/theme\"\n}\n",
        ];
    }
}
