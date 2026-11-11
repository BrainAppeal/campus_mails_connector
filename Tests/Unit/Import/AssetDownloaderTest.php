<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Tests\Unit\Import;

use BrainAppeal\CampusMailsConnector\Import\ApiConnector;
use BrainAppeal\CampusMailsConnector\Import\AssetDownloader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\MimeTypeDetector;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class AssetDownloaderTest extends UnitTestCase
{
    /**
     * @return array<string, array{string, string, string}>
     */
    public static function fileExtensionDataProvider(): array
    {
        return [
            'matching extension' => ['logo.png', 'image/png', 'logo.png'],
            'upper case extension' => ['LOGO.PNG', 'image/png', 'LOGO.PNG'],
            'wrong extension' => ['photo.png', 'image/jpeg', 'photo.jpg'],
            'missing extension' => ['document', 'application/pdf', 'document.pdf'],
            'unknown MIME type' => ['data.png', 'application/octet-stream', 'data.png'],
            'no MIME type' => ['data.png', '', 'data.png'],
            'extension without known MIME type' => ['invite.cmtest', 'text/calendar', 'invite.cmtest'],
        ];
    }

    #[Test]
    #[DataProvider('fileExtensionDataProvider')]
    public function adjustFileExtensionToMimeTypeMatchesTheContent(string $fileName, string $mimeType, string $expected): void
    {
        $subject = new AssetDownloader(
            self::createStub(ApiConnector::class),
            self::createStub(ResourceFactory::class),
            self::createStub(StorageRepository::class),
            self::createStub(ConnectionPool::class),
            new MimeTypeDetector(),
        );

        self::assertSame($expected, $subject->adjustFileExtensionToMimeType($fileName, $mimeType));
    }
}
