<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Tests\Functional\Import;

use BrainAppeal\CampusMailsConnector\Import\ApiConnector;
use BrainAppeal\CampusMailsConnector\Import\AssetDownloader;
use BrainAppeal\CampusMailsConnector\Import\Exception\PermanentDownloadException;
use BrainAppeal\CampusMailsConnector\Import\ImportOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\MimeTypeDetector;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class AssetDownloaderTest extends FunctionalTestCase
{
    private const HTML = '<!doctype html><html><head><title>Test</title></head><body><script>document.title = "x"</script></body></html>';

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    protected array $testExtensionsToLoad = ['brainappeal/campus_mails_connector'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBackendUserWithAdminRights();
    }

    private function setUpBackendUserWithAdminRights(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('be_users')->insert('be_users', ['uid' => 1, 'pid' => 0, 'username' => 'admin', 'admin' => 1]);
        $this->setUpBackendUser(1);
    }

    private function createSubject(string $content): AssetDownloader
    {
        $apiConnector = self::createStub(ApiConnector::class);
        $apiConnector->method('downloadFile')->willReturnCallback(
            static function (string $url, string $targetPath) use ($content): void {
                file_put_contents($targetPath, $content);
            }
        );
        return new AssetDownloader(
            $apiConnector,
            $this->get(ResourceFactory::class),
            $this->get(StorageRepository::class),
            $this->get(ConnectionPool::class),
            $this->get(MimeTypeDetector::class),
        );
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function activeFilesDataProvider(): array
    {
        return [
            'HTML' => ['page.html', self::HTML],
            'HTML named as image' => ['image.png', self::HTML],
            'HTML without extension' => ['page', self::HTML],
            'HTML with unknown extension' => ['page.cmtest', self::HTML],
            'XHTML' => ['page.xhtml', '<?xml version="1.0"?><html xmlns="http://www.w3.org/1999/xhtml"><body/></html>'],
            'XML' => ['data.xml', '<?xml version="1.0"?><data/>'],
            'JavaScript' => ['script.js', 'document.title = "x";'],
            'PHP' => ['script.php', '<?php echo 1;'],
        ];
    }

    #[Test]
    #[DataProvider('activeFilesDataProvider')]
    public function filesWithActiveContentAreRejected(string $fileName, string $content): void
    {
        // Default of updated installations
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['features']['security.system.enforceAllowedFileExtensions'] = false;
        $subject = $this->createSubject($content);
        $folder = $subject->getFolder('1:/campus_mails/');

        try {
            $subject->importFile('https://mails.example.org/mail/d/a/' . $fileName, $fileName, null, $folder, 'key', new ImportOptions('mails.example.org', 'key', 1));
            self::fail('No exception thrown');
        } catch (PermanentDownloadException $e) {
            self::assertSame(1798370405, $e->getCode());
        }
        self::assertDirectoryDoesNotExist(Environment::getPublicPath() . '/fileadmin/campus_mails/key');
    }

    #[Test]
    public function imagesAreStoredAndReused(): void
    {
        $content = (string)base64_decode(self::PNG, true);
        $subject = $this->createSubject($content);
        $folder = $subject->getFolder('1:/campus_mails/');
        $options = new ImportOptions('mails.example.org', 'key', 1);

        $file = $subject->importFile('https://mails.example.org/mail/d/a/LOGO.PNG', null, null, $folder, 'key', $options);
        $sameFile = $subject->importFile('https://mails.example.org/mail/d/b/other.png', null, sha1($content), $folder, 'key-2', $options);

        self::assertSame('/campus_mails/key/LOGO.PNG', $file->getIdentifier());
        self::assertSame($file->getUid(), $sameFile->getUid());
    }

    #[Test]
    public function filesWithActiveContentOfPreviousVersionsAreNotReused(): void
    {
        $path = Environment::getPublicPath() . '/fileadmin/campus_mails/old';
        GeneralUtility::mkdir_deep($path);
        file_put_contents($path . '/page.html', self::HTML);
        // Creates the index record
        $this->get(StorageRepository::class)->getDefaultStorage()->getFile('/campus_mails/old/page.html');
        $subject = $this->createSubject(self::HTML);

        $this->expectException(PermanentDownloadException::class);
        $this->expectExceptionCode(1798370405);

        $subject->importFile('https://mails.example.org/mail/d/a/page.html', null, sha1(self::HTML), $subject->getFolder('1:/campus_mails/'), 'key', new ImportOptions('mails.example.org', 'key', 1));
    }
}
