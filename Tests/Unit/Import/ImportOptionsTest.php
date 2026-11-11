<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Tests\Unit\Import;

use BrainAppeal\CampusMailsConnector\Import\ImportOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ImportOptionsTest extends UnitTestCase
{
    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function baseUrlDataProvider(): array
    {
        return [
            'host only' => ['mails.example.org', 'https://mails.example.org', 'mails.example.org', 'https://mails.example.org'],
            'trailing slash' => ['https://mails.example.org/', 'https://mails.example.org', 'mails.example.org', 'https://mails.example.org'],
            'api base' => ['https://mails.example.org/api/', 'https://mails.example.org', 'mails.example.org', 'https://mails.example.org'],
            'upper case host and port' => ['http://Mails.Example.org:8080', 'http://Mails.Example.org:8080', 'mails.example.org:8080', 'http://mails.example.org:8080'],
        ];
    }

    #[Test]
    #[DataProvider('baseUrlDataProvider')]
    public function baseUrlIsNormalized(string $input, string $expectedBaseUrl, string $expectedImportSource, string $expectedOrigin): void
    {
        $options = new ImportOptions($input, 'key', 1);

        self::assertSame($expectedBaseUrl, $options->baseUrl);
        self::assertSame($expectedImportSource, $options->importSource);
        self::assertSame($expectedOrigin, $options->getOrigin());
    }

    /**
     * @return array<string, array{string, string, int, string, int, int}>
     */
    public static function invalidOptionsDataProvider(): array
    {
        return [
            'invalid base URL' => ['https://', 'key', 1, ImportOptions::DEFAULT_FOLDER, 0, 0],
            'empty API key' => ['https://mails.example.org', '', 1, ImportOptions::DEFAULT_FOLDER, 0, 0],
            'pid 0' => ['https://mails.example.org', 'key', 0, ImportOptions::DEFAULT_FOLDER, 0, 0],
            'folder without storage' => ['https://mails.example.org', 'key', 1, '/campus_mails/', 0, 0],
            'negative language' => ['https://mails.example.org', 'key', 1, ImportOptions::DEFAULT_FOLDER, -1, 0],
            'negative limit' => ['https://mails.example.org', 'key', 1, ImportOptions::DEFAULT_FOLDER, 0, -1],
        ];
    }

    #[Test]
    #[DataProvider('invalidOptionsDataProvider')]
    public function invalidOptionsAreRejected(string $baseUrl, string $apiKey, int $pid, string $folder, int $language, int $limit): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ImportOptions($baseUrl, $apiKey, $pid, $folder, $language, null, false, $limit);
    }
}
