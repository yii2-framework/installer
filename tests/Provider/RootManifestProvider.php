<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Provider;

/**
 * Data provider for {@see \yii2\framework\installer\tests\Project\RootManifestTest} test cases.
 *
 * Provides `composer.json` files whose `require` cannot be edited.
 */
final class RootManifestProvider
{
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
