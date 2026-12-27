<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Tests\Unit\Import;

use BrainAppeal\CampusMailsConnector\Import\ApiConnector;
use BrainAppeal\CampusMailsConnector\Import\AssetDownloader;
use BrainAppeal\CampusMailsConnector\Import\Exception\ApiAuthenticationException;
use BrainAppeal\CampusMailsConnector\Import\Exception\ApiException;
use BrainAppeal\CampusMailsConnector\Import\Exception\DownloadException;
use BrainAppeal\CampusMailsConnector\Import\Exception\PermanentDownloadException;
use BrainAppeal\CampusMailsConnector\Import\ImportCursor;
use BrainAppeal\CampusMailsConnector\Import\ImportOptions;
use BrainAppeal\CampusMailsConnector\Import\NewsletterFileRemover;
use BrainAppeal\CampusMailsConnector\Import\NewsletterHtmlProcessor;
use BrainAppeal\CampusMailsConnector\Import\NewsletterImporter;
use BrainAppeal\CampusMailsConnector\Import\NewsletterWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use Psr\Log\AbstractLogger;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\Folder;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class NewsletterImporterTest extends UnitTestCase
{
    private ApiConnector&MockObject $apiConnector;

    private AssetDownloader&Stub $assetDownloader;

    private NewsletterWriter&Stub $newsletterWriter;

    private NewsletterFileRemover&Stub $newsletterFileRemover;

    private ImportCursor&MockObject $importCursor;

    private NewsletterImporter $subject;

    /**
     * @var array<string, array<string, mixed>|ApiException> newsletter details or the error of the API by "@id"
     */
    private array $details = [];

    /**
     * @var list<array{fields: array<string, mixed>, files: array<string, list<File>>}>
     */
    private array $createdRecords = [];

    /**
     * @var list<int>|null uids passed to NewsletterWriter::remove()
     */
    private ?array $removedUids = null;

    /**
     * @var list<string> messages logged with the level "warning" or "error"
     */
    private array $loggedMessages = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->apiConnector = $this->createMock(ApiConnector::class);
        $this->apiConnector->method('fetchNewsletter')->willReturnCallback(
            function (ImportOptions $options, string $iri): ?array {
                $detail = $this->details[$iri] ?? null;
                return $detail instanceof ApiException ? throw $detail : $detail;
            }
        );
        $this->assetDownloader = self::createStub(AssetDownloader::class);
        $this->assetDownloader->method('getFolder')->willReturn(self::createStub(Folder::class));
        $this->newsletterWriter = self::createStub(NewsletterWriter::class);
        $this->newsletterWriter->method('create')->willReturnCallback(
            function (ImportOptions $options, array $fields, array $files): int {
                $this->createdRecords[] = ['fields' => $fields, 'files' => $files];
                return count($this->createdRecords);
            }
        );
        $this->newsletterWriter->method('remove')->willReturnCallback(
            function (array $uids): void {
                $this->removedUids = $uids;
            }
        );
        $this->newsletterFileRemover = self::createStub(NewsletterFileRemover::class);
        $this->importCursor = $this->createMock(ImportCursor::class);
        $logger = new class (function (string $message): void {
            $this->loggedMessages[] = $message;
        }) extends AbstractLogger {
            public function __construct(private readonly \Closure $callback) {}

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                if (in_array($level, ['warning', 'error'], true)) {
                    ($this->callback)((string)$message);
                }
            }
        };
        $this->subject = new NewsletterImporter(
            $this->apiConnector,
            $this->assetDownloader,
            new NewsletterHtmlProcessor(),
            $this->newsletterWriter,
            $this->newsletterFileRemover,
            $this->importCursor,
            $logger
        );
    }

    private static function createOptions(bool $partial = false, int $limit = 0, ?\DateTimeImmutable $since = null): ImportOptions
    {
        return new ImportOptions('https://mails.example.org', 'secret', 5, '1:/campus_mails/', 0, $since, $partial, $limit);
    }

    /**
     * Registers a newsletter for the list and the detail view
     *
     * @param array<string, mixed> $detail
     * @return array<string, mixed> list entry
     */
    private function addNewsletter(int $id, string $createdAt, array $detail = []): array
    {
        $item = [
            '@id' => '/api/newsletters/' . $id,
            'id' => $id,
            'key' => 'key-' . $id,
            'subject' => 'Newsletter ' . $id,
            'createdAt' => $createdAt,
            'dispatchedAt' => $createdAt,
        ];
        $this->details[$item['@id']] = array_merge($item, ['html' => '<p>Newsletter</p>', 'images' => [], 'attachments' => []], $detail);
        return $item;
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    private function setList(array $items, ?string $expectedCreatedAfter = null): void
    {
        $this->apiConnector->expects(self::once())->method('fetchNewsletterList')
            ->with(self::isInstanceOf(ImportOptions::class), $expectedCreatedAfter)
            ->willReturnCallback(static fn(): \Generator => yield from $items);
    }

    private function createFile(int $uid, string $publicUrl): File&Stub
    {
        $file = self::createStub(File::class);
        $file->method('getUid')->willReturn($uid);
        $file->method('getPublicUrl')->willReturn($publicUrl);
        return $file;
    }

    #[Test]
    public function newNewslettersAreCreatedAndTheCursorMovesToTheLastOne(): void
    {
        $this->importCursor->method('get')->willReturn('2026-11-01T00:00:00+01:00');
        $this->newsletterWriter->method('findImportedKeys')->willReturn(['key-1' => true]);
        $this->setList([
            $this->addNewsletter(1, '2026-11-01T00:00:00+01:00'),
            $this->addNewsletter(2, '2026-11-02T00:00:00+01:00'),
            $this->addNewsletter(3, '2026-11-03T00:00:00+01:00'),
        ], '2026-11-01T00:00:00+01:00');
        $this->importCursor->expects(self::once())->method('set')->with('mails.example.org', '2026-11-03T00:00:00+01:00');

        $result = $this->subject->run(self::createOptions(partial: true));

        self::assertSame(2, $result->created);
        self::assertSame(1, $result->skipped);
        self::assertSame(['key-2', 'key-3'], array_column(array_column($this->createdRecords, 'fields'), 'cm_import_key'));
        self::assertSame('mails.example.org', $this->createdRecords[0]['fields']['cm_import_source']);
    }

    #[Test]
    public function theCursorStopsBeforeTheFirstFailedNewsletter(): void
    {
        $this->importCursor->method('get')->willReturn(null);
        $this->newsletterWriter->method('findImportedKeys')->willReturn([]);
        $this->setList([
            $this->addNewsletter(1, '2026-11-01T00:00:00+01:00'),
            $this->addNewsletter(2, '2026-11-02T00:00:00+01:00', [
                'images' => [['key' => 'a', 'url' => 'https://mails.example.org/mail/d/a/logo.png', 'hash' => 'abc']],
            ]),
            $this->addNewsletter(3, '2026-11-03T00:00:00+01:00'),
        ]);
        $this->assetDownloader->method('importFile')->willThrowException(new DownloadException('Download failed with HTTP 404.'));
        $this->importCursor->expects(self::once())->method('set')->with('mails.example.org', '2026-11-01T00:00:00+01:00');

        $result = $this->subject->run(self::createOptions());

        self::assertSame(2, $result->created);
        self::assertSame(1, $result->failed);
        self::assertCount(1, $result->errors);
    }

    #[Test]
    public function newslettersAreImportedWithoutPermanentlyMissingFiles(): void
    {
        $this->importCursor->method('get')->willReturn(null);
        $this->newsletterWriter->method('findImportedKeys')->willReturn([]);
        $logo = $this->createFile(11, '/fileadmin/campus_mails/key-1/logo.png');
        $this->setList([
            $this->addNewsletter(1, '2026-11-01T00:00:00+01:00', [
                'html' => '<img src="https://mails.example.org/mail/d/a1/logo.png"><a href="https://mails.example.org/mail/d/a2/old.pdf">PDF</a>',
                'images' => [['key' => 'a1', 'url' => 'https://mails.example.org/mail/d/a1/logo.png', 'hash' => 'h1']],
                'attachments' => [['key' => 'a2', 'url' => 'https://mails.example.org/mail/d/a2/old.pdf', 'expiresAt' => '2026-10-01T00:00:00+02:00']],
            ]),
        ]);
        $this->assetDownloader->method('importFile')->willReturnCallback(
            static fn(string $url): File => $url === 'https://mails.example.org/mail/d/a1/logo.png'
                ? $logo
                : throw new PermanentDownloadException('Download failed with HTTP 404.')
        );
        $this->importCursor->expects(self::once())->method('set')->with('mails.example.org', '2026-11-01T00:00:00+01:00');

        $result = $this->subject->run(self::createOptions());

        self::assertSame(1, $result->created);
        self::assertSame(0, $result->failed);
        self::assertSame([], $this->createdRecords[0]['files']['attachments']);
        self::assertSame([$logo], $this->createdRecords[0]['files']['images']);
        self::assertStringContainsString('2026-10-01T00:00:00+02:00', $result->warnings[0]);
    }

    #[Test]
    public function unavailableNewslettersAreSkippedWithoutBlockingTheCursor(): void
    {
        $this->importCursor->method('get')->willReturn(null);
        $this->newsletterWriter->method('findImportedKeys')->willReturn([]);
        $item = $this->addNewsletter(1, '2026-11-01T00:00:00+01:00');
        unset($this->details[$item['@id']]);
        $this->setList([$item]);
        $this->importCursor->expects(self::once())->method('set')->with('mails.example.org', '2026-11-01T00:00:00+01:00');

        $result = $this->subject->run(self::createOptions());

        self::assertSame(0, $result->created);
        self::assertSame(1, $result->unavailable);
        self::assertSame($result->warnings, $this->loggedMessages);
    }

    #[Test]
    public function fullImportIgnoresTheCursorAndUsesTheStartDate(): void
    {
        $this->importCursor->method('get')->willReturn('2026-11-05T00:00:00+01:00');
        $this->newsletterWriter->method('findImportedKeys')->willReturn([]);
        $this->setList([], '2026-01-01T00:00:00+01:00');
        $this->importCursor->expects(self::never())->method('set');

        $result = $this->subject->run(self::createOptions(since: new \DateTimeImmutable('2026-01-01T00:00:00+01:00')));

        self::assertSame('2026-01-01T00:00:00+01:00', $result->createdAfter);
    }

    #[Test]
    public function partialImportUsesTheCursor(): void
    {
        $this->importCursor->method('get')->willReturn('2026-11-05T00:00:00+01:00');
        $this->newsletterWriter->method('findImportedKeys')->willReturn([]);
        $this->setList([], '2026-11-05T00:00:00+01:00');
        $this->importCursor->expects(self::never())->method('set');

        $result = $this->subject->run(self::createOptions(partial: true));

        self::assertSame('2026-11-05T00:00:00+01:00', $result->createdAfter);
    }

    #[Test]
    public function fullImportRemovesNewslettersNoLongerListed(): void
    {
        $this->importCursor->method('get')->willReturn(null);
        $this->newsletterWriter->method('findImportedKeys')->willReturn(['key-1' => true, 'key-9' => true]);
        $listedKeys = null;
        $createdSince = null;
        $this->newsletterWriter->method('findObsoleteNewsletters')->willReturnCallback(
            static function (ImportOptions $options, array $keys, ?int $oldestListed) use (&$listedKeys, &$createdSince): array {
                $listedKeys = $keys;
                $createdSince = $oldestListed;
                return [7 => ['id' => 9, 'key' => 'key-9']];
            }
        );
        $this->setList([
            $this->addNewsletter(1, '2026-11-01T00:00:00+01:00'),
            $this->addNewsletter(2, '2026-11-02T00:00:00+01:00'),
        ]);
        $this->importCursor->expects(self::once())->method('set')->with('mails.example.org', '2026-11-02T00:00:00+01:00');

        $result = $this->subject->run(self::createOptions());

        self::assertSame(['key-1' => true, 'key-2' => true], $listedKeys);
        // Older newsletters may have been deleted by Campus Mails after its storage time
        self::assertSame(strtotime('2026-11-01T00:00:00+01:00'), $createdSince);
        self::assertSame([7], $this->removedUids);
        self::assertSame(1, $result->removed);
        self::assertSame(1, $result->created);
        self::assertSame(1, $result->skipped);
        self::assertSame(['Removed 1 newsletters no longer listed by Campus Mails: key-9'], $this->loggedMessages);
    }

    /**
     * @return array<string, array{int, int, bool}>
     */
    public static function storageDaysDataProvider(): array
    {
        return [
            'unknown storage time' => [0, 10, false],
            'oldest listed newsletter within the storage time' => [100, 99, true],
            'oldest listed newsletter older than the storage time' => [5, 10, false],
        ];
    }

    /**
     * @param int $expectedDays age of the oldest newsletters compared with the list
     */
    #[Test]
    #[DataProvider('storageDaysDataProvider')]
    public function newslettersWithinTheStorageTimeAreComparedWithTheList(int $storageDays, int $expectedDays, bool $isStorageTimeUsed): void
    {
        $createdSince = null;
        $this->newsletterWriter->method('findImportedKeys')->willReturn(['key-1' => true]);
        $this->newsletterWriter->method('findObsoleteNewsletters')->willReturnCallback(
            static function (ImportOptions $options, array $keys, ?int $timestamp) use (&$createdSince): array {
                $createdSince = $timestamp;
                return [];
            }
        );
        $this->setList([$this->addNewsletter(1, (new \DateTimeImmutable('-10 days'))->format(\DateTimeInterface::ATOM))]);
        $this->importCursor->expects(self::once())->method('set');

        $this->subject->run(new ImportOptions('https://mails.example.org', 'secret', 5, storageDays: $storageDays));

        self::assertEqualsWithDelta(time() - $expectedDays * 86400, $createdSince, 5);
        self::assertSame($isStorageTimeUsed, $createdSince < time() - 11 * 86400);
    }

    #[Test]
    #[TestWith([false])]
    #[TestWith([true])]
    public function filesOfRemovedNewslettersAreOnlyDeletedIfRequested(bool $deleteFiles): void
    {
        $deletedFor = [];
        $this->newsletterFileRemover->method('removeFiles')->willReturnCallback(
            static function (array $uids) use (&$deletedFor): int {
                $deletedFor[] = $uids;
                return 3;
            }
        );
        $this->newsletterWriter->method('findImportedKeys')->willReturn(['key-1' => true, 'key-9' => true]);
        $this->newsletterWriter->method('findObsoleteNewsletters')->willReturn([7 => ['id' => 9, 'key' => 'key-9']]);
        $this->setList([$this->addNewsletter(1, '2026-11-01T00:00:00+01:00')]);
        $this->importCursor->expects(self::once())->method('set');

        $result = $this->subject->run(new ImportOptions('https://mails.example.org', 'secret', 5, deleteFiles: $deleteFiles));

        self::assertSame($deleteFiles ? [[7]] : [], $deletedFor);
        self::assertSame($deleteFiles ? 3 : 0, $result->removedFiles);
        self::assertSame(1, $result->removed);
        self::assertSame(0, $result->failed);
    }

    #[Test]
    public function failedDeletionOfFilesIsReported(): void
    {
        $this->newsletterFileRemover->method('removeFiles')->willThrowException(new \RuntimeException('No permission'));
        $this->newsletterWriter->method('findImportedKeys')->willReturn(['key-1' => true, 'key-9' => true]);
        $this->newsletterWriter->method('findObsoleteNewsletters')->willReturn([7 => ['id' => 9, 'key' => 'key-9']]);
        $this->setList([$this->addNewsletter(1, '2026-11-01T00:00:00+01:00')]);
        $this->importCursor->expects(self::once())->method('set');

        $result = $this->subject->run(new ImportOptions('https://mails.example.org', 'secret', 5, deleteFiles: true));

        self::assertSame(1, $result->removed);
        self::assertSame(1, $result->failed);
        self::assertStringContainsString('key-9 could not be deleted, delete them manually: No permission', $result->errors[0]);
    }

    #[Test]
    public function newslettersMissingInTheListButStillAvailableAreNotRemoved(): void
    {
        $this->importCursor->method('get')->willReturn(null);
        $this->newsletterWriter->method('findImportedKeys')->willReturn(['key-1' => true, 'key-8' => true, 'key-9' => true]);
        $this->newsletterWriter->method('findObsoleteNewsletters')->willReturn([
            6 => ['id' => 8, 'key' => 'key-8'],
            7 => ['id' => 9, 'key' => 'key-9'],
        ]);
        $this->setList([$this->addNewsletter(1, '2026-11-01T00:00:00+01:00')]);
        $this->details['https://mails.example.org/api/newsletters/8'] = ['id' => 8, 'key' => 'key-8'];
        $this->importCursor->expects(self::once())->method('set');

        $result = $this->subject->run(self::createOptions());

        self::assertSame([7], $this->removedUids);
        self::assertSame(1, $result->removed);
    }

    #[Test]
    public function nothingIsRemovedIfTheAvailabilityCannotBeChecked(): void
    {
        $this->importCursor->method('get')->willReturn(null);
        $this->newsletterWriter->method('findImportedKeys')->willReturn(['key-1' => true, 'key-9' => true]);
        $this->newsletterWriter->method('findObsoleteNewsletters')->willReturn([7 => ['id' => 9, 'key' => 'key-9']]);
        $this->details['https://mails.example.org/api/newsletters/9'] = new ApiException('HTTP 500');
        $this->setList([$this->addNewsletter(1, '2026-11-01T00:00:00+01:00')]);
        $this->importCursor->expects(self::once())->method('set');

        $result = $this->subject->run(self::createOptions());

        self::assertNull($this->removedUids);
        self::assertSame(1, $result->failed);
        self::assertCount(1, $this->loggedMessages);
    }

    #[Test]
    public function partialImportDoesNotRemoveNewsletters(): void
    {
        $this->importCursor->method('get')->willReturn(null);
        $this->newsletterWriter->method('findImportedKeys')->willReturn(['key-9' => true]);
        $this->newsletterWriter->method('findObsoleteNewsletters')->willReturn([7 => ['id' => 9, 'key' => 'key-9']]);
        $this->setList([$this->addNewsletter(1, '2026-11-01T00:00:00+01:00')]);
        $this->importCursor->expects(self::once())->method('set')->with('mails.example.org', '2026-11-01T00:00:00+01:00');

        $result = $this->subject->run(self::createOptions(partial: true));

        self::assertNull($this->removedUids);
        self::assertSame(0, $result->removed);
    }

    #[Test]
    public function newslettersAreNotRemovedIfTheListContainsInvalidEntries(): void
    {
        $this->importCursor->method('get')->willReturn(null);
        $this->newsletterWriter->method('findImportedKeys')->willReturn(['key-1' => true, 'key-9' => true]);
        $this->newsletterWriter->method('findObsoleteNewsletters')->willReturn([7 => ['id' => 9, 'key' => 'key-9']]);
        $this->setList([
            $this->addNewsletter(1, '2026-11-01T00:00:00+01:00'),
            ['id' => 9, 'createdAt' => '2026-11-02T00:00:00+01:00'],
        ]);
        $this->importCursor->expects(self::once())->method('set')->with('mails.example.org', '2026-11-01T00:00:00+01:00');

        $result = $this->subject->run(self::createOptions());

        self::assertNull($this->removedUids);
        self::assertSame(0, $result->removed);
        self::assertCount(1, $result->warnings);
        self::assertSame([...$result->errors, ...$result->warnings], $this->loggedMessages);
    }

    #[Test]
    public function newslettersAreNotRemovedIfTheListIsEmpty(): void
    {
        $this->importCursor->method('get')->willReturn(null);
        $this->newsletterWriter->method('findImportedKeys')->willReturn(['key-9' => true]);
        $this->newsletterWriter->method('findObsoleteNewsletters')->willReturn([7 => ['id' => 9, 'key' => 'key-9']]);
        $this->setList([]);
        $this->importCursor->expects(self::never())->method('set');

        $result = $this->subject->run(self::createOptions());

        self::assertNull($this->removedUids);
        self::assertSame(0, $result->removed);
        self::assertCount(1, $result->warnings);
        self::assertSame($result->warnings, $this->loggedMessages);
    }

    #[Test]
    public function fullImportReadsTheWholeListIfTheLimitIsReached(): void
    {
        $this->importCursor->method('get')->willReturn(null);
        $this->newsletterWriter->method('findImportedKeys')->willReturn(['key-3' => true]);
        $listedKeys = null;
        $this->newsletterWriter->method('findObsoleteNewsletters')->willReturnCallback(
            static function (ImportOptions $options, array $keys) use (&$listedKeys): array {
                $listedKeys = $keys;
                return [];
            }
        );
        $this->setList([
            $this->addNewsletter(1, '2026-11-01T00:00:00+01:00'),
            $this->addNewsletter(2, '2026-11-02T00:00:00+01:00'),
            $this->addNewsletter(3, '2026-11-03T00:00:00+01:00'),
        ]);
        $this->importCursor->expects(self::once())->method('set')->with('mails.example.org', '2026-11-01T00:00:00+01:00');

        $result = $this->subject->run(self::createOptions(limit: 1));

        self::assertSame(1, $result->created);
        self::assertSame(1, $result->skipped);
        self::assertTrue($result->limitReached);
        self::assertSame(['key-1' => true, 'key-2' => true, 'key-3' => true], $listedKeys);
    }

    #[Test]
    public function theLimitStopsTheImportBeforeTheNextNewNewsletter(): void
    {
        $this->importCursor->method('get')->willReturn(null);
        $this->newsletterWriter->method('findImportedKeys')->willReturn([]);
        $this->setList([
            $this->addNewsletter(1, '2026-11-01T00:00:00+01:00'),
            $this->addNewsletter(2, '2026-11-02T00:00:00+01:00'),
        ]);
        $this->importCursor->expects(self::once())->method('set')->with('mails.example.org', '2026-11-01T00:00:00+01:00');

        $result = $this->subject->run(self::createOptions(partial: true, limit: 1));

        self::assertSame(1, $result->created);
        self::assertTrue($result->limitReached);
    }

    /**
     * @return list<array<string, mixed>> list entries of newsletters whose image cannot be downloaded
     */
    private function addFailingNewsletters(int $count): array
    {
        $this->assetDownloader->method('importFile')->willThrowException(new DownloadException('Download failed with HTTP 503.'));
        $image = ['images' => [['key' => 'a', 'url' => 'https://mails.example.org/mail/d/a/logo.png']]];
        return array_map(
            fn(int $id): array => $this->addNewsletter($id, sprintf('2026-10-%02dT00:00:00+01:00', $id), $image),
            range(1, $count)
        );
    }

    #[Test]
    public function failedNewslettersDoNotBlockNewerOnesByTheLimit(): void
    {
        $this->importCursor->method('get')->willReturn(null);
        $this->newsletterWriter->method('findImportedKeys')->willReturn([]);
        $this->importCursor->expects(self::never())->method('set');
        $this->setList([...$this->addFailingNewsletters(3), $this->addNewsletter(20, '2026-11-01T00:00:00+01:00')]);

        $result = $this->subject->run(self::createOptions(limit: 1));

        self::assertSame(3, $result->failed);
        self::assertSame(1, $result->created);
        self::assertFalse($result->limitReached);
    }

    #[Test]
    public function theLimitStopsTheImportAfterManyFailedNewsletters(): void
    {
        $this->importCursor->method('get')->willReturn(null);
        $this->newsletterWriter->method('findImportedKeys')->willReturn([]);
        $this->setList($this->addFailingNewsletters(12));
        $this->importCursor->expects(self::never())->method('set');

        $result = $this->subject->run(self::createOptions(limit: 2));

        self::assertSame(0, $result->created);
        self::assertSame(10, $result->failed);
        self::assertTrue($result->limitReached);
    }

    #[Test]
    public function anUnencryptedBaseUrlIsReported(): void
    {
        $this->importCursor->method('get')->willReturn(null);
        $this->newsletterWriter->method('findImportedKeys')->willReturn([]);
        $this->setList([]);
        $this->importCursor->expects(self::never())->method('set');

        $result = $this->subject->run(new ImportOptions('http://mails.example.org', 'secret', 5));

        self::assertCount(1, $result->warnings);
        self::assertSame($result->warnings, $this->loggedMessages);
        self::assertStringNotContainsString('secret', $result->warnings[0]);
    }

    #[Test]
    public function rejectedApiKeyStopsTheImport(): void
    {
        $this->importCursor->method('get')->willReturn(null);
        $this->newsletterWriter->method('findImportedKeys')->willReturn([]);
        $this->apiConnector->expects(self::once())->method('fetchNewsletterList')->willThrowException(new ApiAuthenticationException('denied'));
        $this->importCursor->expects(self::never())->method('set');

        $this->expectException(ApiAuthenticationException::class);

        $this->subject->run(self::createOptions());
    }

    #[Test]
    public function fileUrlsInTheHtmlArePointedToTheLocalFiles(): void
    {
        $this->importCursor->method('get')->willReturn(null);
        $this->newsletterWriter->method('findImportedKeys')->willReturn([]);
        $logo = $this->createFile(11, 'fileadmin/campus_mails/key-1/logo.png');
        $photo = $this->createFile(12, '/fileadmin/campus_mails/key-1/photo.png');
        $unlisted = $this->createFile(13, '/fileadmin/campus_mails/key-1/unlisted.png');
        $this->setList([
            $this->addNewsletter(1, '2026-11-01T00:00:00+01:00', [
                'html' => '<!-- SECTION_BEGIN:webViewLink --><p class="weblink">Zur <a href="https://mails.example.org/newsletter/web-view/t.html">Webansicht</a></p><!-- SECTION_END:webViewLink -->'
                    . '<img src="https://mails.example.org/mail/d/a1/logo.png">'
                    . '<img src="https://mails.example.org/mail/d/a2/photo.png">'
                    . '<img src="https://mails.example.org/mail/d/a3/unlisted.png">'
                    . '<a href="https://mails.example.org/mail/d/a4/expired.pdf">PDF</a>',
                'images' => [
                    ['key' => 'a1', 'url' => 'https://mails.example.org/mail/d/a1/logo.png', 'filename' => 'logo.png', 'hash' => 'h1'],
                    ['key' => 'a2', 'url' => 'https://mails.example.org/mail/d/a2/photo.png', 'filename' => 'photo.png', 'hash' => 'h2'],
                ],
                'mandator' => ['@type' => 'NewsletterMandator', 'id' => 2, 'name' => 'Mandator'],
            ]),
        ]);
        $this->assetDownloader->method('importFile')->willReturnCallback(
            static fn(string $url): File => match ($url) {
                'https://mails.example.org/mail/d/a1/logo.png' => $logo,
                'https://mails.example.org/mail/d/a2/photo.png' => $photo,
                'https://mails.example.org/mail/d/a3/unlisted.png' => $unlisted,
                default => throw new PermanentDownloadException('The file has expired in Campus Mails (HTTP 410).'),
            }
        );

        $this->importCursor->expects(self::once())->method('set')->with('mails.example.org', '2026-11-01T00:00:00+01:00');

        $result = $this->subject->run(self::createOptions());

        self::assertSame(1, $result->created);
        $record = $this->createdRecords[0];
        self::assertSame(
            '<img src="/fileadmin/campus_mails/key-1/logo.png">'
            . '<img src="/fileadmin/campus_mails/key-1/photo.png">'
            . '<img src="/fileadmin/campus_mails/key-1/unlisted.png">'
            . '<a href="https://mails.example.org/mail/d/a4/expired.pdf">PDF</a>',
            $record['fields']['html']
        );
        self::assertSame([$logo, $photo], $record['files']['images']);
        self::assertSame([$unlisted], $record['files']['inline_files']);
        self::assertSame(2, $record['fields']['cm_mandator_id']);
        self::assertSame('Mandator', $record['fields']['cm_mandator_name']);
        self::assertCount(1, $result->warnings);
    }

    #[Test]
    public function theStartDateIsUsedIfItIsLaterThanTheCursor(): void
    {
        $this->importCursor->method('get')->willReturn('2026-11-01T00:00:00+01:00');
        $this->newsletterWriter->method('findImportedKeys')->willReturn([]);
        $this->setList([], '2026-11-05T00:00:00+01:00');
        $this->importCursor->expects(self::never())->method('set');

        $result = $this->subject->run(self::createOptions(partial: true, since: new \DateTimeImmutable('2026-11-05T00:00:00+01:00')));

        self::assertSame('2026-11-05T00:00:00+01:00', $result->createdAfter);
    }

    #[Test]
    public function theCursorIsUsedIfItIsLaterThanTheStartDate(): void
    {
        $this->importCursor->method('get')->willReturn('2026-11-05T00:00:00+01:00');
        $this->newsletterWriter->method('findImportedKeys')->willReturn([]);
        $this->setList([], '2026-11-05T00:00:00+01:00');
        $this->importCursor->expects(self::never())->method('set');

        $this->subject->run(self::createOptions(partial: true, since: new \DateTimeImmutable('2026-01-01T00:00:00+01:00')));
    }

    #[Test]
    public function importsOfSelectedMandatorsHaveTheirOwnCursor(): void
    {
        $this->importCursor->expects(self::once())->method('get')->with('mails.example.org:mandator=1,2')->willReturn(null);
        $this->newsletterWriter->method('findImportedKeys')->willReturn([]);
        $this->setList([$this->addNewsletter(1, '2026-11-01T00:00:00+01:00')]);
        $this->importCursor->expects(self::once())->method('set')->with('mails.example.org:mandator=1,2', '2026-11-01T00:00:00+01:00');

        $this->subject->run(new ImportOptions('https://mails.example.org', 'secret', 5, mandators: [2, 1]));
    }
}
