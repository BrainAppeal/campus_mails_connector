<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Import;

use BrainAppeal\CampusMailsConnector\Domain\Repository\NewsletterRepository;
use BrainAppeal\CampusMailsConnector\Import\Exception\ImportException;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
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
     * so that newsletters deleted in TYPO3 are not imported again.
     * Newsletters removed by the import, because they were deleted in Campus Mails, are not included:
     * they are imported again if they reappear in Campus Mails.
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
                $queryBuilder->expr()->eq('cm_import_source', $queryBuilder->createNamedParameter($importSource)),
                $queryBuilder->expr()->or(
                    $queryBuilder->expr()->eq('deleted', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                    $queryBuilder->expr()->eq('cm_removed_at', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT))
                )
            )
            ->executeQuery()
            ->fetchFirstColumn();
        return array_fill_keys(array_map('strval', $keys), true);
    }

    /**
     * Returns the newsletters (including hidden ones) in the scope of the import run whose key is not listed by Campus Mails.
     * Newsletters that were removed by the import and restored in TYPO3 are not included, otherwise the next run
     * would remove them again.
     *
     * @param array<string, true> $listedKeys keys of all newsletters listed by Campus Mails in the scope of the run
     * @param int|null $createdSince only newsletters created in Campus Mails at or after this timestamp; null: all
     * @return array<int, array{id: int, key: string}> id and key in Campus Mails by uid
     */
    public function findObsoleteNewsletters(ImportOptions $options, array $listedKeys, ?int $createdSince): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(NewsletterRepository::TABLE);
        $queryBuilder->getRestrictions()->removeAll()->add(GeneralUtility::makeInstance(DeletedRestriction::class));
        $queryBuilder
            ->select('uid', 'cm_import_id', 'cm_import_key')
            ->from(NewsletterRepository::TABLE)
            ->where(
                $queryBuilder->expr()->eq('cm_import_source', $queryBuilder->createNamedParameter($options->importSource)),
                $queryBuilder->expr()->eq('cm_removed_at', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT))
            );
        if ($createdSince !== null) {
            $queryBuilder->andWhere(
                $queryBuilder->expr()->gte('source_created_at', $queryBuilder->createNamedParameter($createdSince, Connection::PARAM_INT))
            );
        }
        if ($options->mandators !== []) {
            $queryBuilder->andWhere(
                $queryBuilder->expr()->in('cm_mandator_id', $queryBuilder->createNamedParameter($options->mandators, Connection::PARAM_INT_ARRAY))
            );
        }
        if ($options->since !== null) {
            $queryBuilder->andWhere(
                $queryBuilder->expr()->gte('source_created_at', $queryBuilder->createNamedParameter($options->since->getTimestamp(), Connection::PARAM_INT))
            );
        }
        if ($options->before !== null) {
            $queryBuilder->andWhere(
                $queryBuilder->expr()->lt('source_created_at', $queryBuilder->createNamedParameter($options->before->getTimestamp(), Connection::PARAM_INT))
            );
        }
        $obsolete = [];
        foreach ($queryBuilder->executeQuery()->iterateAssociative() as $row) {
            $key = (string)$row['cm_import_key'];
            if (!isset($listedKeys[$key])) {
                $obsolete[(int)$row['uid']] = ['id' => (int)$row['cm_import_id'], 'key' => $key];
            }
        }
        return $obsolete;
    }

    /**
     * Deletes the newsletters by the DataHandler (restorable in the recycler) and marks them as removed by the import;
     * requires a backend user
     *
     * @param list<int> $uids
     * @throws ImportException
     */
    public function remove(array $uids): void
    {
        if ($uids === []) {
            return;
        }
        $commands = [];
        foreach ($uids as $uid) {
            $commands[NewsletterRepository::TABLE][$uid]['delete'] = 1;
        }
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([], $commands);
        $dataHandler->process_cmdmap();
        // Mark only the records actually deleted, even if the DataHandler reported errors for others
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(NewsletterRepository::TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $queryBuilder
            ->update(NewsletterRepository::TABLE)
            ->set('cm_removed_at', time(), true, Connection::PARAM_INT)
            ->where(
                $queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($uids, Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->eq('deleted', $queryBuilder->createNamedParameter(1, Connection::PARAM_INT))
            )
            ->executeStatement();
        if ($dataHandler->errorLog !== []) {
            throw new ImportException('The DataHandler reported errors: ' . implode(' ', $dataHandler->errorLog), 1764681601);
        }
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
            // Campus Mails has no hidden flag
            'hidden' => $options->hideNew ? 1 : 0,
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
