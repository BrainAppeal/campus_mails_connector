<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Import;

use BrainAppeal\CampusMailsConnector\Import\Exception\DownloadException;
use BrainAppeal\CampusMailsConnector\Import\Exception\ImportException;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\Enum\DuplicationBehavior;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\Folder;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Downloads images and attachments of the newsletters into FAL
 */
class AssetDownloader
{
    public function __construct(
        private readonly ApiConnector $apiConnector,
        private readonly ResourceFactory $resourceFactory,
        private readonly StorageRepository $storageRepository,
        private readonly ConnectionPool $connectionPool,
    ) {}

    /**
     * Returns the folder and creates it, if necessary
     *
     * @param string $combinedIdentifier e.g. "1:/campus_mails/"
     * @throws ImportException
     */
    public function getFolder(string $combinedIdentifier): Folder
    {
        [$storageUid, $path] = explode(':', $combinedIdentifier, 2);
        $storage = $this->storageRepository->findByUid((int)$storageUid);
        if ($storage === null) {
            throw new ImportException(sprintf('The file storage %d does not exist.', (int)$storageUid), 1762863101);
        }
        $folder = $storage->getRootLevelFolder(false);
        $folderNames = array_filter(explode('/', $path), static fn(string $name): bool => $name !== '');
        foreach ($folderNames as $folderName) {
            $folder = $folder->hasFolder($folderName) ? $folder->getSubfolder($folderName) : $folder->createFolder($folderName);
        }
        return $folder;
    }

    /**
     * Downloads the file into the subfolder of the base folder. A file with the same content anywhere below
     * the base folder is reused instead; the subfolder is only created, if a new file is stored.
     *
     * @param string|null $expectedSha1 SHA-1 checksum from the API, if known
     * @throws DownloadException
     */
    public function importFile(string $url, ?string $fileName, ?string $expectedSha1, Folder $baseFolder, string $subfolderName): File
    {
        $expectedSha1 = $expectedSha1 !== null ? strtolower(trim($expectedSha1)) : '';
        if ($expectedSha1 !== '' && ($existingFile = $this->findFileBySha1($baseFolder, $expectedSha1)) !== null) {
            return $existingFile;
        }
        $temporaryPath = GeneralUtility::tempnam('campus_mails_');
        try {
            $this->apiConnector->downloadFile($url, $temporaryPath);
            $sha1 = (string)sha1_file($temporaryPath);
            if ($expectedSha1 !== '' && !hash_equals($expectedSha1, $sha1)) {
                throw new DownloadException(sprintf('The checksum of %s does not match (expected %s, got %s).', $url, $expectedSha1, $sha1), 1762862701);
            }
            if (($existingFile = $this->findFileBySha1($baseFolder, $sha1)) !== null) {
                return $existingFile;
            }
            $targetFolder = $baseFolder->hasFolder($subfolderName) ? $baseFolder->getSubfolder($subfolderName) : $baseFolder->createFolder($subfolderName);
            return $targetFolder->addFile($temporaryPath, $this->buildFileName($fileName, $url), DuplicationBehavior::RENAME);
        } finally {
            // addFile() moves the temporary file; only a failed download leaves it behind
            if (is_file($temporaryPath)) {
                GeneralUtility::unlink_tempfile($temporaryPath);
            }
        }
    }

    private function findFileBySha1(Folder $baseFolder, string $sha1): ?File
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file');
        $uid = $queryBuilder
            ->select('uid')
            ->from('sys_file')
            ->where(
                $queryBuilder->expr()->eq('storage', $queryBuilder->createNamedParameter($baseFolder->getStorage()->getUid(), Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('sha1', $queryBuilder->createNamedParameter($sha1)),
                $queryBuilder->expr()->eq('missing', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $queryBuilder->expr()->like(
                    'identifier',
                    $queryBuilder->createNamedParameter($queryBuilder->escapeLikeWildcards($baseFolder->getIdentifier()) . '%')
                )
            )
            ->orderBy('uid')
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();
        return $uid !== false ? $this->resourceFactory->getFileObject((int)$uid) : null;
    }

    private function buildFileName(?string $fileName, string $url): string
    {
        $fileName = trim((string)$fileName);
        if ($fileName === '') {
            $fileName = rawurldecode(basename((string)parse_url($url, PHP_URL_PATH)));
        }
        // Never accept path segments from the API
        $fileName = basename(str_replace('\\', '/', $fileName));
        return $fileName !== '' && $fileName !== '.' && $fileName !== '..' ? $fileName : 'file';
    }
}
