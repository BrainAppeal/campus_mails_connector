<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Tests\Unit\Import;

use BrainAppeal\CampusMailsConnector\Import\ImportOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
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
            'user name and password in the base URL' => ['https://user:password@mails.example.org', 'key', 1, ImportOptions::DEFAULT_FOLDER, 0, 0],
            'empty API key' => ['https://mails.example.org', '', 1, ImportOptions::DEFAULT_FOLDER, 0, 0],
            'pid 0' => ['https://mails.example.org', 'key', 0, ImportOptions::DEFAULT_FOLDER, 0, 0],
            'folder without storage' => ['https://mails.example.org', 'key', 1, '/campus_mails/', 0, 0],
            'language below -1' => ['https://mails.example.org', 'key', 1, ImportOptions::DEFAULT_FOLDER, -2, 0],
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

    #[Test]
    public function theStateKeyContainsTheSortedMandators(): void
    {
        self::assertSame('mails.example.org', (new ImportOptions('mails.example.org', 'key', 1))->getStateKey());
        self::assertSame('mails.example.org:mandator=1,3', (new ImportOptions('mails.example.org', 'key', 1, mandators: [3, 1, 3]))->getStateKey());
    }

    /**
     * @return array<string, array{\DateTimeImmutable|null, \DateTimeImmutable|null, list<int>, float}>
     */
    public static function invalidFiltersDataProvider(): array
    {
        return [
            'start date after end date' => [new \DateTimeImmutable('2026-02-01'), new \DateTimeImmutable('2026-01-01'), [], 1.0],
            'mandator 0' => [null, null, [0], 1.0],
            'negative download delay' => [null, null, [], -1.0],
        ];
    }

    /**
     * @param list<int> $mandators
     */
    #[Test]
    #[DataProvider('invalidFiltersDataProvider')]
    public function invalidFiltersAreRejected(?\DateTimeImmutable $since, ?\DateTimeImmutable $before, array $mandators, float $downloadDelay): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ImportOptions('https://mails.example.org', 'key', 1, since: $since, before: $before, mandators: $mandators, downloadDelay: $downloadDelay);
    }

    /**
     * @return array<string, array{string, list<string>, string, bool}>
     */
    public static function fileUrlDataProvider(): array
    {
        return [
            'host of the base URL' => ['https://mails.example.org', [], 'https://Mails.example.org/mail/d/a/logo.png', true],
            'default port' => ['https://mails.example.org', [], 'https://mails.example.org:443/logo.png', true],
            'other default scheme' => ['https://mails.example.org', [], 'http://mails.example.org/logo.png', true],
            'port of the base URL' => ['http://mails.example.org:8080', [], 'http://mails.example.org:8080/logo.png', true],
            'other port' => ['https://mails.example.org', [], 'https://mails.example.org:8080/logo.png', false],
            'other host' => ['https://mails.example.org', [], 'https://files.example.org/logo.png', false],
            'host as user name' => ['https://mails.example.org', [], 'https://mails.example.org@files.example.org/logo.png', false],
            'host as subdomain' => ['https://mails.example.org', [], 'https://mails.example.org.evil.example/logo.png', false],
            'additional host' => ['https://mails.example.org', ['Files.example.org'], 'https://files.example.org/logo.png', true],
            'additional host with port' => ['https://mails.example.org', ['files.example.org:8443'], 'https://files.example.org:8443/logo.png', true],
            'other port of the additional host' => ['https://mails.example.org', ['files.example.org'], 'https://files.example.org:8443/logo.png', false],
            'other scheme' => ['https://mails.example.org', [], 'ftp://mails.example.org/logo.png', false],
            'invalid URL' => ['https://mails.example.org', [], 'https://', false],
        ];
    }

    /**
     * @param list<string> $fileHosts
     */
    #[Test]
    #[DataProvider('fileUrlDataProvider')]
    public function filesAreOnlyAllowedFromTheConfiguredHosts(string $baseUrl, array $fileHosts, string $url, bool $expected): void
    {
        self::assertSame($expected, (new ImportOptions($baseUrl, 'key', 1, fileHosts: $fileHosts))->isAllowedFileUrl($url));
    }

    #[Test]
    #[TestWith(['https://files.example.org'])]
    #[TestWith(['files.example.org/path'])]
    #[TestWith(['user@files.example.org'])]
    public function invalidFileHostsAreRejected(string $fileHost): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1798370402);

        new ImportOptions('https://mails.example.org', 'key', 1, fileHosts: [$fileHost]);
    }
}
