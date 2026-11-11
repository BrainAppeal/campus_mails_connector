<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Import;

use BrainAppeal\CampusMailsConnector\Domain\Repository\NewsletterRepository;
use BrainAppeal\CampusMailsConnector\Import\Exception\ImportException;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\StringUtility;

/**
 * Reads and writes the newsletter records
 */
class NewsletterWriter
{
    public function __construct(
        private readonly ConnectionPool $connectionPool,
    ) {}

    /**
     * Returns the keys of all newsletters of the import source, including deleted ones,
     * so that newsletters deleted in TYPO3 are not imported again
     *
     * @return array<string, true>
     */
    public function findImportedKeys(string $importSource): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(NewsletterRepository::TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $keys = $queryBuilder
            ->select('cm_import_key')
            ->from(NewsletterRepository::TABLE)
            ->where(
                $queryBuilder->expr()->eq('cm_import_source', $queryBuilder->createNamedParameter($importSource))
            )
            ->executeQuery()
            ->fetchFirstColumn();
        return array_fill_keys(array_map('strval', $keys), true);
    }

    /**
     * Creates the newsletter with its file references by the DataHandler; requires a backend user
     *
     * @param array<string, mixed> $fields
     * @param array<string, list<File>> $filesByField
     * @return int uid of the new record
     * @throws ImportException
     */
    public function create(ImportOptions $options, array $fields, array $filesByField): int
    {
        $newId = StringUtility::getUniqueId('NEW');
        $data = [];
        $record = array_merge($fields, [
            'pid' => $options->pid,
            'sys_language_uid' => $options->languageUid,
            // An empty slug is generated from the subject
            'slug' => '',
        ]);
        foreach ($filesByField as $fieldName => $files) {
            $referenceIds = [];
            foreach ($files as $file) {
                $referenceId = StringUtility::getUniqueId('NEW');
                $data['sys_file_reference'][$referenceId] = [
                    'pid' => $options->pid,
                    'sys_language_uid' => $options->languageUid,
                    'uid_local' => $file->getUid(),
                    'uid_foreign' => $newId,
                    'tablenames' => NewsletterRepository::TABLE,
                    'fieldname' => $fieldName,
                ];
                $referenceIds[] = $referenceId;
            }
            $record[$fieldName] = implode(',', $referenceIds);
        }
        $data[NewsletterRepository::TABLE][$newId] = $record;

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start($data, []);
        $dataHandler->process_datamap();
        if ($dataHandler->errorLog !== []) {
            throw new ImportException('The DataHandler reported errors: ' . implode(' ', $dataHandler->errorLog), 1762862801);
        }
        $uid = (int)($dataHandler->substNEWwithIDs[$newId] ?? 0);
        if ($uid <= 0) {
            throw new ImportException('The DataHandler did not create the newsletter record.', 1762862802);
        }
        return $uid;
    }
}
