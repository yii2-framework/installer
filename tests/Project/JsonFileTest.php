<?php

declare(strict_types=1);

namespace yii2\framework\installer\tests\Project;

use PHPUnit\Framework\Attributes\{CoversClass, DataProviderExternal};
use PHPUnit\Framework\TestCase;
use yii2\framework\installer\Project\JsonFile;
use yii2\framework\installer\tests\Provider\JsonFileProvider;

/**
 * Unit tests for {@see JsonFile} finding the document a tool prints.
 *
 * {@see JsonFileProvider} for test case data providers.
 */
#[CoversClass(JsonFile::class)]
final class JsonFileTest extends TestCase
{
    /**
     * @param string $printed What the tool printed.
     * @param array<mixed>|null $document Expected document.
     */
    #[DataProviderExternal(JsonFileProvider::class, 'documents')]
    public function testDocumentIsFoundAfterOtherLines(string $printed, array|null $document): void
    {
        self::assertSame($document, JsonFile::document($printed), 'Only a whole JSON object should be read.');
    }
}
