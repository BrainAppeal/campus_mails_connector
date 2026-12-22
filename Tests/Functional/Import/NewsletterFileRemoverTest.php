<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Tests\Functional\Import;

use BrainAppeal\CampusMailsConnector\Domain\Repository\NewsletterRepository;
use BrainAppeal\CampusMailsConnector\Import\NewsletterFileRemover;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class NewsletterFileRemoverTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['brainappeal/campus_mails_connector'];

    #[Test]
    public function onlyUnusedFilesOfTheRemovedNewslettersAreDeleted(): void
    {
        // 1: removed by this run, 2: removed by a previous run, 3: visible, 4: deleted by an editor
        foreach ([1 => [1, 1], 2 => [1, 1], 3 => [0, 0], 4 => [1, 0]] as $uid => [$deleted, $removedAt]) {
            $this->insert(NewsletterRepository::TABLE, ['uid' => $uid, 'pid' => 1, 'deleted' => $deleted, 'cm_removed_at' => $removedAt]);
        }
        $files = [
            'campus_mails/a/own.txt' => [[NewsletterRepository::TABLE, 1]],
            'campus_mails/b/own.txt' => [[NewsletterRepository::TABLE, 1], [NewsletterRepository::TABLE, 2]],
            'campus_mails/b/visible.txt' => [[NewsletterRepository::TABLE, 1], [NewsletterRepository::TABLE, 3]],
            'campus_mails/b/recycler.txt' => [[NewsletterRepository::TABLE, 1], [NewsletterRepository::TABLE, 4]],
            // Same uid as a removed newsletter, but another table
            'campus_mails/b/content.txt' => [[NewsletterRepository::TABLE, 1], ['tt_content', 1]],
            'campus_mails/b/linked.txt' => [[NewsletterRepository::TABLE, 1]],
            'campus_mails/b/other.txt' => [[NewsletterRepository::TABLE, 2]],
            'other/own.txt' => [[NewsletterRepository::TABLE, 1]],
        ];
        $publicPath = Environment::getPublicPath() . '/fileadmin/';
        $uids = [];
        foreach ($files as $path => $references) {
            GeneralUtility::mkdir_deep(dirname($publicPath . $path));
            file_put_contents($publicPath . $path, $path);
            $uids[$path] = $this->getFileUid($path);
            foreach ($references as [$table, $uid]) {
                $this->insert('sys_file_reference', [
                    'pid' => 1,
                    'deleted' => $table === 'tt_content' || $uid === 3 ? 0 : 1,
                    'uid_local' => $uids[$path],
                    'uid_foreign' => $uid,
                    'tablenames' => $table,
                    'fieldname' => 'images',
                ]);
            }
        }
        $this->insert('sys_refindex', ['hash' => 'a', 'tablename' => 'tt_content', 'recuid' => 1, 'field' => 'bodytext', 'ref_table' => 'sys_file', 'ref_uid' => $uids['campus_mails/b/linked.txt']]);
        $this->insert('sys_refindex', ['hash' => 'b', 'tablename' => 'sys_file_metadata', 'recuid' => 1, 'field' => 'file', 'ref_table' => 'sys_file', 'ref_uid' => $uids['campus_mails/a/own.txt']]);

        $subject = new NewsletterFileRemover($this->get(ConnectionPool::class), $this->get(ResourceFactory::class));
        $baseFolder = $this->get(StorageRepository::class)->getDefaultStorage()->getFolder('campus_mails');

        self::assertSame(0, $subject->removeFiles([], $baseFolder));
        self::assertSame(2, $subject->removeFiles([1], $baseFolder));

        $remaining = array_values(array_filter(array_keys($files), static fn(string $path): bool => is_file($publicPath . $path)));
        self::assertSame(array_values(array_diff(array_keys($files), ['campus_mails/a/own.txt', 'campus_mails/b/own.txt'])), $remaining);
        self::assertDirectoryDoesNotExist($publicPath . 'campus_mails/a');
        self::assertDirectoryExists($publicPath . 'campus_mails/b');
    }

    private function getFileUid(string $path): int
    {
        $file = $this->get(StorageRepository::class)->getDefaultStorage()->getFile('/' . $path);
        return $file->getUid();
    }

    /**
     * @param array<string, int|string> $row
     */
    private function insert(string $table, array $row): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable($table)->insert($table, $row);
    }
}
