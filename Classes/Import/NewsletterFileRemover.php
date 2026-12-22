<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Import;

use BrainAppeal\CampusMailsConnector\Domain\Repository\NewsletterRepository;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\Exception\FileDoesNotExistException;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\Folder;
use TYPO3\CMS\Core\Resource\ResourceFactory;

/**
 * Deletes the files of newsletters removed by the import, so that they are no longer available by their direct URLs
 */
class NewsletterFileRemover
{
    /**
     * These tables describe a file, but do not use it
     */
    private const IGNORED_REFERENCE_TABLES = ['sys_file_reference', 'sys_file_metadata'];

    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly ResourceFactory $resourceFactory,
    ) {}

    /**
     * Deletes the files of the newsletters below the import folder, except those that are used elsewhere
     *
     * @param list<int> $newsletterUids newsletters already removed by the import
     * @return int number of deleted files
     */
    public function removeFiles(array $newsletterUids, Folder $baseFolder): int
    {
        $count = 0;
        foreach ($this->findFileUids($newsletterUids) as $fileUid) {
            try {
                $file = $this->resourceFactory->getFileObject($fileUid);
            } catch (FileDoesNotExistException) {
                continue;
            }
            if ($file->isMissing() || !$this->isInFolder($file, $baseFolder) || $this->isUsed($fileUid)) {
                continue;
            }
            $folder = $file->getParentFolder();
            if (!$file->delete()) {
                throw new \RuntimeException(sprintf('The file %s could not be deleted.', $file->getCombinedIdentifier()), 1766400101);
            }
            $count++;
            if ($folder instanceof Folder && $folder->getIdentifier() !== $baseFolder->getIdentifier()
                && $folder->getFileCount() === 0 && $folder->getSubfolders() === []
            ) {
                $folder->delete(false);
            }
        }
        return $count;
    }

    /**
     * @param list<int> $newsletterUids
     * @return list<int>
     */
    private function findFileUids(array $newsletterUids): array
    {
        if ($newsletterUids === []) {
            return [];
        }
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file_reference');
        // The references were deleted together with the newsletters
        $queryBuilder->getRestrictions()->removeAll();
        $uids = $queryBuilder
            ->select('uid_local')
            ->distinct()
            ->from('sys_file_reference')
            ->where(
                $queryBuilder->expr()->eq('tablenames', $queryBuilder->createNamedParameter(NewsletterRepository::TABLE)),
                $queryBuilder->expr()->in('uid_foreign', $queryBuilder->createNamedParameter($newsletterUids, Connection::PARAM_INT_ARRAY))
            )
            ->executeQuery()
            ->fetchFirstColumn();
        return array_map(intval(...), $uids);
    }

    private function isInFolder(File $file, Folder $folder): bool
    {
        return $file->getStorage()->getUid() === $folder->getStorage()->getUid()
            && str_starts_with($file->getIdentifier(), $folder->getIdentifier());
    }

    /**
     * Records in the recycler count as well, so that they can be restored with their files; only the newsletters
     * removed by the import do not.
     */
    private function isUsed(int $fileUid): bool
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file_reference');
        $queryBuilder->getRestrictions()->removeAll();
        $expr = $queryBuilder->expr();
        $references = $queryBuilder
            ->count('reference.uid')
            ->from('sys_file_reference', 'reference')
            ->leftJoin('reference', NewsletterRepository::TABLE, 'newsletter', (string)$expr->and(
                $expr->eq('reference.tablenames', $queryBuilder->createNamedParameter(NewsletterRepository::TABLE)),
                $expr->eq('newsletter.uid', $queryBuilder->quoteIdentifier('reference.uid_foreign')),
                $expr->eq('newsletter.deleted', $queryBuilder->createNamedParameter(1, Connection::PARAM_INT)),
                $expr->gt('newsletter.cm_removed_at', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT))
            ))
            ->where(
                $expr->eq('reference.uid_local', $queryBuilder->createNamedParameter($fileUid, Connection::PARAM_INT)),
                $expr->isNull('newsletter.uid')
            )
            ->executeQuery()
            ->fetchOne();
        if ((int)$references > 0) {
            return true;
        }

        // Links and other relations, e.g. in the text of a content element
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_refindex');
        $links = $queryBuilder
            ->count('*')
            ->from('sys_refindex')
            ->where(
                $queryBuilder->expr()->eq('ref_table', $queryBuilder->createNamedParameter('sys_file')),
                $queryBuilder->expr()->eq('ref_uid', $queryBuilder->createNamedParameter($fileUid, Connection::PARAM_INT)),
                $queryBuilder->expr()->notIn('tablename', $queryBuilder->createNamedParameter(self::IGNORED_REFERENCE_TABLES, Connection::PARAM_STR_ARRAY))
            )
            ->executeQuery()
            ->fetchOne();
        return (int)$links > 0;
    }
}
