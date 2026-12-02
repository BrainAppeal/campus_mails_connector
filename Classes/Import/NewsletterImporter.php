<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Import;

use BrainAppeal\CampusMailsConnector\Import\Exception\ApiAuthenticationException;
use BrainAppeal\CampusMailsConnector\Import\Exception\ApiException;
use BrainAppeal\CampusMailsConnector\Import\Exception\DownloadException;
use BrainAppeal\CampusMailsConnector\Import\Exception\ImportException;
use BrainAppeal\CampusMailsConnector\Import\Exception\PermanentDownloadException;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Resource\File;

/**
 * Imports the newsletters of one Campus Mails instance.
 *
 * By default, the complete list (within the start date, end date and mandators) is requested. Known newsletters are
 * skipped by their key, newsletters no longer listed are removed from TYPO3. Campus Mails does not report changes,
 * so existing newsletters are never updated.
 * A partial import requests the list only from the stored "createdAt" value onwards and does not remove newsletters.
 * The stored value only moves forward up to the first newsletter that failed, so that it is retried in the next run.
 */
class NewsletterImporter
{
    private const FILE_FIELDS = [
        'images' => 'images',
        'attachments' => 'attachments',
    ];

    public function __construct(
        private readonly ApiConnector $apiConnector,
        private readonly AssetDownloader $assetDownloader,
        private readonly NewsletterHtmlProcessor $htmlProcessor,
        private readonly NewsletterWriter $newsletterWriter,
        private readonly ImportCursor $importCursor,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * @throws ApiException if the list cannot be fetched or the API key is rejected
     */
    public function run(ImportOptions $options): ImportResult
    {
        $result = new ImportResult();
        $stateKey = $options->getStateKey();
        $knownKeys = $this->newsletterWriter->findImportedKeys($options->importSource);
        $storedCursor = $this->importCursor->get($stateKey);
        // The start date applies to every run: the list starts at the later of the start date and the stored state
        $result->createdAfter = $this->getLaterDate(
            $options->partial ? $storedCursor : null,
            $options->since?->format(\DateTimeInterface::ATOM)
        );
        $result->createdBefore = $options->before?->format(\DateTimeInterface::ATOM);

        $newCursor = null;
        $listedKeys = [];
        try {
            $isListValid = $this->importNewsletters($options, $result, $knownKeys, $listedKeys, $newCursor);
        } finally {
            // Keep the progress, even if the list could not be fetched completely
            if ($newCursor !== null) {
                $this->importCursor->set($stateKey, $newCursor);
            }
        }
        $result->cursor = $newCursor ?? $storedCursor;
        if (!$options->partial) {
            $this->removeObsoleteNewsletters($options, $result, $listedKeys, $isListValid);
        }
        $this->logger->info(sprintf(
            'Import from %s: %d created, %d skipped, %d unavailable, %d removed, %d failed.',
            $stateKey,
            $result->created,
            $result->skipped,
            $result->unavailable,
            $result->removed,
            $result->failed
        ));
        return $result;
    }

    /**
     * @param array<string, true> $knownKeys
     * @param array<string, true> $listedKeys receives the keys of all list entries
     * @param string|null $newCursor "createdAt" of the last newsletter before the first failed one
     * @return bool false, if the list contained invalid entries
     * @throws ApiException
     */
    private function importNewsletters(ImportOptions $options, ImportResult $result, array $knownKeys, array &$listedKeys, ?string &$newCursor): bool
    {
        $isListValid = true;
        $isCursorBlocked = false;
        foreach ($this->apiConnector->fetchNewsletterList($options, $result->createdAfter) as $item) {
            $key = (string)($item['key'] ?? '');
            $createdAt = (string)($item['createdAt'] ?? '');
            $iri = (string)($item['@id'] ?? '');
            if ($key === '' || $createdAt === '' || $iri === '') {
                $result->addError(sprintf('Invalid list entry without key, createdAt or @id: %s', json_encode($item['id'] ?? null)));
                $isListValid = false;
                continue;
            }
            $listedKeys[$key] = true;
            if (isset($knownKeys[$key])) {
                $result->skipped++;
            } elseif ($result->limitReached) {
                // A full import reads the rest of the list to find the newsletters deleted in Campus Mails
                continue;
            } else {
                // Failed newsletters count as well, so that a systematic error does not try all newsletters
                if ($options->limit > 0 && $result->created + $result->failed >= $options->limit) {
                    $result->limitReached = true;
                    if ($options->partial) {
                        break;
                    }
                    $isCursorBlocked = true;
                    continue;
                }
                try {
                    if ($this->importNewsletter($options, $iri, $key, $result) !== null) {
                        $result->created++;
                        $knownKeys[$key] = true;
                    } else {
                        $result->unavailable++;
                    }
                } catch (ApiAuthenticationException $e) {
                    throw $e;
                } catch (\Throwable $e) {
                    $result->failed++;
                    $message = sprintf('Newsletter %s (%s) could not be imported: %s', $key, $iri, $e->getMessage());
                    $result->addError($message);
                    $this->logger->error($message, ['exception' => $e, 'importSource' => $options->importSource]);
                    $isCursorBlocked = true;
                }
            }
            if (!$isCursorBlocked) {
                $newCursor = $createdAt;
            }
        }
        return $isListValid;
    }

    /**
     * Removes the newsletters in the scope of the run that are no longer listed by Campus Mails
     *
     * @param array<string, true> $listedKeys
     */
    private function removeObsoleteNewsletters(ImportOptions $options, ImportResult $result, array $listedKeys, bool $isListValid): void
    {
        $obsolete = $this->newsletterWriter->findObsoleteNewsletters($options, $listedKeys);
        if ($obsolete === []) {
            return;
        }
        if (!$isListValid) {
            $result->addWarning(sprintf('The list contained invalid entries, so %d newsletters no longer listed by Campus Mails were not removed.', count($obsolete)));
            return;
        }
        // An empty list may be caused by a wrong API key or mandator as well; deleting everything would be fatal
        if ($listedKeys === []) {
            $result->addWarning(sprintf('Campus Mails listed no newsletters, so %d existing newsletters were not removed for safety. Delete them manually if they were deleted in Campus Mails.', count($obsolete)));
            return;
        }
        try {
            $this->newsletterWriter->remove(array_keys($obsolete));
            $result->removed = count($obsolete);
            $this->logger->notice(
                sprintf('Removed %d newsletters no longer listed by Campus Mails: %s', count($obsolete), implode(', ', $obsolete)),
                ['importSource' => $options->importSource]
            );
        } catch (\Throwable $e) {
            $result->failed++;
            $message = sprintf('The newsletters no longer listed by Campus Mails could not be removed: %s', $e->getMessage());
            $result->addError($message);
            $this->logger->error($message, ['exception' => $e, 'importSource' => $options->importSource]);
        }
    }

    /**
     * @return int|null uid of the new record; null, if the newsletter is no longer available
     */
    private function importNewsletter(ImportOptions $options, string $iri, string $key, ImportResult $result): ?int
    {
        $newsletter = $this->apiConnector->fetchNewsletter($options, $iri);
        if ($newsletter === null) {
            $result->addWarning(sprintf('Newsletter %s is no longer available in Campus Mails (%s), skipped.', $key, $iri));
            return null;
        }
        if ((string)($newsletter['key'] ?? '') !== $key) {
            throw new ImportException('The key of the detail view does not match the list entry.', 1762862901);
        }
        $baseFolder = $this->assetDownloader->getFolder($options->folderIdentifier);
        $subfolderName = $this->getFolderName($key);

        /** @var array<string, list<File>> $filesByField */
        $filesByField = ['images' => [], 'attachments' => [], 'inline_files' => []];
        /** @var array<string, File> $filesByUrl */
        $filesByUrl = [];
        foreach (self::FILE_FIELDS as $apiField => $fieldName) {
            foreach ($newsletter[$apiField] ?? [] as $asset) {
                $url = is_array($asset) ? (string)($asset['url'] ?? '') : '';
                if ($url === '') {
                    throw new ImportException(sprintf('An entry of "%s" has no URL.', $apiField), 1762862902);
                }
                try {
                    $file = $this->assetDownloader->importFile($url, $asset['filename'] ?? null, $asset['hash'] ?? null, $baseFolder, $subfolderName, $options->downloadDelay);
                } catch (PermanentDownloadException $e) {
                    // Retrying would block all following runs; the newsletter is imported without this file
                    $message = sprintf('Newsletter %s: %s The file is missing in TYPO3%s.', $key, $e->getMessage(), isset($asset['expiresAt']) ? ' (expiry date in Campus Mails: ' . $asset['expiresAt'] . ')' : '');
                    $result->addWarning($message);
                    $this->logger->warning($message, ['importSource' => $options->importSource]);
                    continue;
                }
                $filesByField[$fieldName][] = $file;
                $filesByUrl[$url] = $file;
            }
        }

        $html = (string)($newsletter['html'] ?? '');
        $html = $this->htmlProcessor->removeWebViewLinks($html, $options->host);
        $html = $this->htmlProcessor->removeActiveContent($html);
        // Expired files are no longer listed as images or attachments, but may still be linked in the HTML.
        // Other files of Campus Mails linked in the HTML are downloaded as well.
        foreach ($this->htmlProcessor->findFileUrls($html, $options->host) as $url) {
            if (isset($filesByUrl[$url])) {
                continue;
            }
            try {
                $file = $this->assetDownloader->importFile($url, null, null, $baseFolder, $subfolderName, $options->downloadDelay);
                if (!$this->containsFile($filesByField, $file)) {
                    $filesByField['inline_files'][] = $file;
                }
                $filesByUrl[$url] = $file;
            } catch (DownloadException $e) {
                $message = sprintf('Newsletter %s: %s The link still points to Campus Mails.', $key, $e->getMessage());
                $result->addWarning($message);
                $this->logger->warning($message, ['importSource' => $options->importSource]);
            }
        }
        $replacements = [];
        foreach ($filesByUrl as $url => $file) {
            $publicUrl = $file->getPublicUrl();
            if ($publicUrl === null || $publicUrl === '') {
                throw new ImportException(sprintf('The file %s has no public URL. Use a public file storage.', $file->getCombinedIdentifier()), 1762862903);
            }
            // On the command line, FAL returns URLs relative to the public directory ("fileadmin/..."); the HTML is
            // displayed on pages with any path, so the URLs must start at the root of the domain
            if (!preg_match('#^(?:[a-z][a-z0-9+.-]*:)?//#i', $publicUrl) && !str_starts_with($publicUrl, '/')) {
                $publicUrl = '/' . $publicUrl;
            }
            $replacements[$url] = $publicUrl;
        }
        $html = $this->htmlProcessor->replaceUrls($html, $replacements);

        return $this->newsletterWriter->create($options, [
            'subject' => mb_substr((string)($newsletter['subject'] ?? ''), 0, 255),
            'dispatched_at' => $this->toTimestamp($newsletter['dispatchedAt'] ?? null),
            'source_created_at' => $this->toTimestamp($newsletter['createdAt'] ?? null),
            'web_view_url' => (string)($newsletter['webViewUrl'] ?? ''),
            'cm_mandator_id' => (int)($newsletter['mandator']['id'] ?? 0),
            'cm_mandator_name' => mb_substr((string)($newsletter['mandator']['name'] ?? ''), 0, 255),
            'html' => $html,
            'cm_import_source' => $options->importSource,
            'cm_import_id' => (int)($newsletter['id'] ?? 0),
            'cm_import_key' => $key,
            'cm_imported_at' => time(),
            'data_hash' => sha1((string)json_encode($newsletter)),
        ], $filesByField);
    }

    /**
     * @param array<string, list<File>> $filesByField
     */
    private function containsFile(array $filesByField, File $file): bool
    {
        foreach ($filesByField as $files) {
            foreach ($files as $existingFile) {
                if ($existingFile->getUid() === $file->getUid()) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * @return string|null the later of both ISO 8601 dates
     */
    private function getLaterDate(?string $date, ?string $otherDate): ?string
    {
        if ($date === null || $otherDate === null) {
            return $date ?? $otherDate;
        }
        return $this->toTimestamp($otherDate) > $this->toTimestamp($date) ? $otherDate : $date;
    }

    private function getFolderName(string $key): string
    {
        $folderName = (string)preg_replace('/[^a-zA-Z0-9_-]/', '', $key);
        return $folderName !== '' ? $folderName : sha1($key);
    }

    private function toTimestamp(mixed $value): int
    {
        if (!is_string($value) || $value === '') {
            return 0;
        }
        try {
            return (new \DateTimeImmutable($value))->getTimestamp();
        } catch (\Exception) {
            return 0;
        }
    }
}
